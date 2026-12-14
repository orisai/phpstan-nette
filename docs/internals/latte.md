Maintainer documentation; the user-facing guide is ../README.md.

# Latte template analysis

Components in `src/Latte/` teach PHPStan to analyse `.latte` templates natively: each
template is compiled with the real Latte compiler, the compiled PHP is cleaned up into an
analysable shape, and the result is fed through PHPStan's normal pipeline (result cache,
baseline) with errors reported on the original `.latte` lines. Undeclared
template variables, wrong types passed into includes, calls to unknown macros/filters, and misuse
of anything PHP-visible inside a template are all caught statically instead of surfacing at
render time. (One family-wide exception: vendor `@internal`-API errors are ignored on `.latte`
paths, because generated template code necessarily calls internal Latte/Nette runtime APIs —
`orisai.nette.latte.internalAccess` below covers the user-written side of that gap.)

## What is analysed

`fileExtensions: [php, latte]` + `orisai.nette.latte.enabled: true` make PHPStan's file finder pick up
every `.latte` file under the analysed paths alongside `.php` files — no separate scan, so
parallelism, the result cache, and the baseline all apply uniformly. The library default
(`config/latte.neon`) ships `orisai.nette.latte.enabled: false`.

Every parameter this extension declares is namespaced under `orisai.nette.latte`.

Latte 2.11, 3.0 and 3.1 are supported; [latte-versions.md](latte-versions.md) describes the version seam, the shape
families, the Latte 3 compile and the upstream template corpus. In short: everything that reads Latte's own API or
depends on the shape of its generated code sits behind `LatteVersionAdapter` (`src/Latte/Version/`):
`compile()` returns a `CompiledTemplate` — the generated code and the `ExtractedFacts` (declarations, include edges, form-macro sites) from the
same parse — `extractFacts()` is the facts-only path, plus the line-marker pattern and the
`ShapeFamily` (Latte line + forms bridge, e.g. `2/macros`). The engine harvest is the sibling
`LatteEngineReader` (`Latte2EngineReader`, `Latte3\Latte3EngineReader`), whose `read()`
`CustomsHarvester` calls inside its own error containment.
`LatteVersionAdapterFactory` is the one version switch (installed `latte/latte` and `nette/forms`
versions). Nothing asks it while the container is built: the adapter is resolved by
`LatteVersionAdapterAccessor::get()` on the first `.latte` parse and the reader inside
`CustomsHarvester::harvest()` (first harvest; asked outside the containment window, so a missing
reader is a loud `LogicException` rather than an empty harvest). With `orisai.nette.latte.enabled` off no template is parsed and no
salt harvested, so an unsupported install is inert; with it on, `LatteConfigurationCheck` rejects the
install with its own message before any parse. `ExtractedFacts` resolves each fact on first
access, so the routing parser's `compile()` pays only for the declarations it reads. `Latte2Adapter` wraps the
classes described below (`FormSiteScanner` holds the Latte 2 form-macro token scan). The compile
cache key carries the family id and the adapter class, so a different adapter never serves
another's compiled output.

Template facts take the same route. `TemplateEdgeIndex::declarationsFor()` (and its nullable
`findDeclarations()`, null for an unreadable file) is the single declarations reader: contract
checks, declared-vars resolution, placement checks, the `{templateType}` collector and the debug dump
all read through it, and `factsFor()` caches under the content-addressed `latte-facts|<family>|<engine>` node
id (`LatteVersionAdapter::factsSalt()`, the harvested engine's salt: its syntax and tags decide the parse), so a
different family or engine never reads another's cached facts; `FormMacroCollector`'s sites are keyed the same way. The argument list an include-family
site carries (`IncludeTarget::getArgsSource()`) is read through `LatteVersionAdapter::parseTagArguments()`
into version-neutral `TagArgument`s (name, expression source, spread, and a lone variable or
literal classified), `MacroTokensArguments` on Latte 2 and `TagLexerArguments` on Latte 3;
`ArgTyper` is the only consumer, so no shared class tokenizes Latte syntax itself. `Latte2Adapter`
scans the token stream; `Latte3Adapter` reads the node tree of the one parse before the compiler passes mutate it
(`NodeFactsExtractor`): a `TagRecorder` turns every tag into a `TemplateEvent` stream, and the ported
scanners (`EventDeclarationScanner`, `EventFactExtractor`, `NodeFormSiteCollector`) apply the Latte 2
rules — including the Latte 2 head rule — to that stream, which is what keeps the two adapters'
`Declarations`, `TemplateFacts` and form sites byte-identical on every shared fixture
(`Latte3FactsParityTest`); the divergences Latte 3's own parsing forces are pinned in
`Latte3FactsDivergenceTest`.

The generated code itself differs by line, and `DeclarationInjector` normalises the layout before
anything else looks at it. Latte 2 emits `main(): array` with the whole template (the head `{var}`/
`{default}` statements included) and `prepare(): void` with the UI initialisation. Latte 3 emits
`main(array $ʟ_args): void` — prologue `extract($ʟ_args); unset($ʟ_args);` plus, under
`UIExtension`, an `if ($this->global->snippetDriver?->renderSnippets(...)) { return; }` guard — and,
only when the head has content or `{parameters}`, `prepare(): array` holding the head statements
and returning `get_defined_vars()`, which the runtime feeds back into `main()`. The injector keys on
`ShapeFamily::latteLine`: for a Latte 3 family it drops main's prologue, drops prepare's own prolog
(`extract($this->params)` or the `{parameters}` assignments and their `unset($ʟ_args)`) and its
`return get_defined_vars()`, moves the remaining head statements in front of main's body and removes
`prepare()` — the Latte 2 layout, so `latteMain`/`latteMain_ctx{i}` and the `block*` methods
carry the same typed parameters and the head `{var}`/`{default}` statements are typed in place
exactly as on Latte 2 (`{default}` is matched in both spellings: Latte 2's
`extract([...], EXTR_SKIP)` and Latte 3's `$x ??= array_key_exists('x', get_defined_vars()) ? null :
…`). The `@return array{}` doc follows the native `: array` return type, so Latte 3's `void` main
gets none. `DeclarationInjectorLayoutTest` pins the injector's output on the committed raw
snapshots of all three lines.

Line markers differ too: Latte 2 and 3.0 emit `/* line N */`, Latte 3.1 only `/* pos L:C */`. Each
adapter's `lineMarkerPattern()` names the `<line>` group `LineMapper` reads (the column is ignored),
and the `/** {block x} on line N */` doc comment every line writes above a block method is a marker
of its own: the method and its prologue take the body's first marker, or the tag's line when the
body has none, and the comment is a barrier the back-fill below never crosses, so a method's
trailing statements never borrow the next block's line.

For each `.latte` file on Latte 2, `LatteCompiler` (`src/Latte/Compile/`) runs the real
`Latte\Parser`/`Latte\Compiler` (no `Engine::compile`, no engine cache, no
application boot) with the five built-in macro sets (`CoreMacros`,
`BlockMacros`, `UIMacros`, `FormMacros`, `CacheMacro`), plus any macro sets harvested from the application's
real Latte engine (see *Custom filters, functions and macros* below). On Latte 3, `Latte3Compiler` calls the engine's
own `parse()` and `generate()` with the fixed or harvested extensions and `AnalysisExtension` (see
[latte-versions.md](latte-versions.md#latte-3-compile)). Macros
generate code, so compiling for real gives ground-truth semantics instead of a hand-maintained
re-implementation. The compiled class name is derived from the file path, never from content —
deterministic across runs, no efabrica-style non-determinism.

The compiled PHP then goes through post-compile passes (`src/Latte/Postprocess/`):

- **Line remap** — every generated node is retagged with its `.latte` source line, so all
  diagnostics land on template lines natively. Unmarked non-echo statements a macro emits before its
  marked statement take that marker's line, because Latte marks only the last statement of an
  attribute macro. The rule cannot tell such a prologue from an unmarked non-echo statement a macro
  emits AFTER its marked statement (for example the iterator restore after a `{/foreach}`), which
  therefore takes the next marker's line too, as do a method's unmarked non-echo prologue lines and
  the continuation lines of a multi-line statement. Findings can only relocate: the line map never changes a typing verdict.
- **Typed declaration injection** — the `extract($this->params)`/`extract($ʟ_args)` prologue Latte
  emits is replaced with explicit, typed parameters/locals (see *Typing templates* below), after the
  Latte 3 `main`/`prepare` split has been folded back into the Latte 2 layout (see above).
- **Plumbing elimination** — a registry of eliminators for each Latte line's finite set of emission
  patterns (escaping wrappers except `escapeJs()`, which JSON-encodes any value and therefore
  stays, `$ʟ_*` temporaries, snippet try/finally shells, `CachingIterator` wrapping,
  block-dispatch plumbing, forms/UI runtime calls, …) reduces generated scaffolding to the plain
  analysable expressions underneath it, so strict-rule noise doesn't leak through. A shape spanning
  several statements is matched in every statement list — a method, a closure, every `if`/`elseif`/
  `else` branch, `switch` case, loop body and `try`/`catch`/`finally` block — through
  `EliminatorVisitor::normalizeStatementList()`, the one place that lists the containers (the
  `statement-containers.latte` snapshot fixture and `StatementContainerTest` pin it). The shapes an
  eliminator matches are a `PatternSet` per `ShapeFamily`, kept in one table
  (`Eliminator/FamilyPatterns`): Latte 2 and 3.0 escape through `Latte\Runtime\Filters`, 3.1
  through `HtmlHelpers`/`XmlHelpers`/`Helpers` and prints an attribute whole
  (`formatAttribute(' title', $a)` reduces to `$a`; the list/style/data/json/aria/bool formatters
  accept arrays, so their value goes through a typed `Helpers::html*Attribute()` stand-in instead of
  a bare echo). 3.1.8 escapes `<title>` and `<textarea>` content with `escapeRcData()`, an attribute holding an
  HTML document (`srcdoc`, or one an extension declares through `getAttributeContentTypes()`) with
  `formatSrcdocAttribute()` and `escapeHtmlAttr()`, all reduced to the value, and applies the URL check null-safely,
  `(($ʟ_tmp = $url) === null ? null : checkUrl($ʟ_tmp))`: with `checkUrl` unwrapped the guard is the identity and
  goes too, while a null-safe filter the template writes (`{$s?|upper}`) keeps its guard
  (`EchoEscapingPositionsSpawnTest` pins the echoed types, `SupportedVersionsTest` the newest release checked per line);
  3.x iterates with
  `Latte\Essential\CachingIterator`, opens capturing shells with `ob_start(fn() => '')`, drops
  `{templatePrint}`'s `printClass(...); exit;`, and 3.1 minifies `{spaceless}` through
  `WhitespaceMinifier::start()/end()` and re-wraps a filtered `{capture}` in `Html` behind a
  `$ʟ_fi->contentType` guard (3.1.7: a ternary around the filtered value) that goes with the shell. The n:attribute, UI and block shells
  differ per line too: `n:attr` prints through `NAttrNode::attrs($ʟ_tmp, false)` (Latte 2
  `Filters::htmlAttributes(...)`) and the temp array is inlined into that call; `n:tag`'s
  closing-tag temps become `$latteTagN` (Latte 2 and 3.0 index `$ʟ_tag[N]`, 3.1 snapshots a scalar
  `$ʟ_tag` into `$ʟ_tags[N]`) and 3.x's `validateTagChange()` result temp `$latteTagName`;
  `n:ifcontent`'s shell opens with the line's no-op `ob_start()`; a dynamic `{control $obj}`
  is one `if (!is_object($ʟ_tmp = ...))` on Latte 3 (Latte 2: if/else); `{embed}` has no dead
  `if (false)` mirror on Latte 3; `{include parent}` is `renderParentBlock()` (Latte 2
  `renderBlockParent()`), its `get_defined_vars()` flattened like an unresolvable block dispatch;
  Latte 3's dynamic `{block $name}` unwraps `Helpers::stringOrNull($ʟ_tmp = $name) ?? throw ...`
  to the Latte 2 `addBlock($ʟ_nm = $name, ...)` shape and its anonymous filtered `{block |f}` IIFE
  to the body Latte 2 prints inline, so the filtered-block capture shell stays the same on every
  line; `{formPrint}`/`{formClassPrint}`'s `Blueprint::latte|dataClass(...); exit;` is dropped like
  `{templatePrint}`. A Latte 3 `{cache}` compiles through `DeterministicCacheNode`, keyed by tag
  position instead of `CacheNode`'s random bytes (Latte 2: `DeterministicCacheMacro`), and the
  `createCache()/end()/rollback()` calls stay analysed on every line. The forms shapes follow the
  forms bridge rather than the Latte line: Latte 2 `FormMacros` offsets
  `end($this->global->formsStack)['x']` into `$ʟ_input`/`$ʟ_label` temps, Latte 3 with
  nette/forms 3.1.7–3.2 resolves `FormsLatte\Runtime::item('x', $this->global)` into
  `$ʟ_label`/`$ʟ_elem`, and nette/forms 3.3 keeps the scope inside the `$this->global->forms`
  runtime (`begin($form = uiControl['x'], global: …)`, `get('x')`, `get('c', Container::class)`,
  `getScope()`, `renderFormBegin/End()`, `end()`); all three reduce to the same
  `Helpers::form('x')`/`formObject($var)`/`formContainer('c')`/`formField('x')` calls (a dynamic
  name goes through `formField($name)` too: on Latte 2 the `is_object($ʟ_tmp = …) ? $ʟ_tmp :
  end(…)[$ʟ_tmp]` ternary becomes `formField(…)`, and the `$latteInput` temp it binds stands for the
  field in the label and attributed-input stand-ins below, so a dynamic `{label $x}…{/label}` binds
  `formLabel($latteInput)` like a static one; an object argument keeps its own class through
  `FormHelperObjectReturnTypeExtension`), with `$ʟ_elem` renamed to `$latteElem`; nette/forms
  3.3's `{form scope x}` ternary (`isNested() ? forms->get($ʟ_tmp, Container::class) :
  uiControl[$ʟ_tmp]`) types as the form named `x`, `{form detached x}` as a plain `{form x}`. A
  paired `{label x}…{/label}` keeps its label in a temp on every bridge — Latte 2 guards it with
  `if ($ʟ_label = …->getLabel()) echo $ʟ_label->startTag()`, Latte 3 with
  `($ʟ_label = …->getLabel())?->startTag()` — and `BaseControl::getLabel()` returns
  `Html|string|null`, so both become one `$latteLabel = Helpers::formLabel('x')` statement (an
  analysis-only `Nette\Utils\Html` stand-in, what the vendor macro assumes at runtime) followed by
  plain `startTag()`/`endTag()` echoes, and a self-closing `{label x, attrs /}` (which chains
  `addAttributes()` onto the label the same way) binds the same stand-in; a bare `{label x /}`
  keeps its `formField('x')->getLabel()` read. `{input x, attrs}` chains `addAttributes()` onto
  `getControl()`/`getControlPart('part')`, declared `Html|string` on `BaseControl`, and reduces the
  read to the same kind of stand-in, `Helpers::formInput('x'[, 'part'])`; a plain `{input x}` keeps
  `formField('x')->getControl()`.
  `FamilyCoverageTest` fails when a family lacks a table or when a consumer's Latte 3 table is
  its Latte 2 one.
- **Filter-call rewrite** — `($this->filters->truncate)(...)` becomes the real callable
  (`\Latte\Runtime\Filters::truncate(...)` on Latte 2, `\Latte\Essential\Filters::truncate(...)` on
  Latte 3, `number_format(...)`, ...), so filter arguments check against real vendor signatures;
  harvested and per-template custom filters/functions rewrite the same way, against their own real
  signatures (see *Custom filters, functions and macros* below). The stock table comes from the
  adapter's `defaultCallables()`: Latte 2's `Latte\Runtime\Defaults`, Latte 3's compile engine
  (`CoreExtension` plus the bridges it carries), with typed `Helpers` standing in for the entries
  Latte wraps in closures (`|limit`, `hasBlock()`, `hasTemplate()`, `|translate`, `|modifyDate`).
  A Latte 3 function call passes the template first (`($this->global->fn->clamp)($this, $v)`); that
  argument is dropped before the signature is matched, and an instance-method entry such as Latte
  3's locale-aware `|number` dispatches through a typed receiver instead of a static call.
  The stock `slice` filter is redirected to a typed helper whose return follows the input (array in,
  an array whose values keep their type and whose keys widen to `int|string` out (refinements such
  as non-empty or list are dropped, because a slice can be empty and preserved keys need not be
  sequential); string in, string out) instead of the vendor's `array|string` (the widening is
  pinned by the `filter-slice` integration fixture).
- **Unread implicit bindings** — `ImplicitBindingPruner` runs last, after the edge anchors, over every method and
  closure body. It removes what Latte binds for the template's sake when nothing reads it, so PHPStan's unused-variable
  rules (`assign.unusedFlow`, `postInc.unusedFlow`, `variable.unused`, `assign.overwritten`, … under bleedingEdge's
  `featureToggles.unusedVariable`) report only what the template itself writes. The eliminators mark the bindings
  with the `latte.implicitBinding` attribute: `IteratorEliminator` marks Latte 2's `$iterations = 0` before every
  `{foreach}` and the `$iterations++` closing its body and its `{else}` branch (*counter*), and the hoisted
  `$iterator = new CachingIterator(EXPR)` (*statement*); `FormsMacroEliminator` marks the `$form`/`$formContainer`
  of `{form}`, `{formContainer}` and their dynamic spellings (*value*). Latte forbids `$ʟ_*` in templates on every
  line, so a `$ʟ_*` assignment is a *value* binding by its name. A counter is dropped unless the function reads
  `$iterations`; any other binding is dropped when no read is reachable from it — a backward liveness walk over the
  statement containers that unions both branches of every condition, iterates loops to a fixpoint, sends `break` and
  `continue` to their loop's exit and head, and keeps a `try` body's writes live for its `catch`/`finally`. A
  *statement* binding goes with its statement; a *value* binding leaves its value in place (`Helpers::form('f');`,
  `snippetId("item-{$id}")`), so the value is still analysed, and stays bound when the value would be left as a
  statement which does nothing. An edge anchor's manifest counts as a read of every variable the included block
  reads. `get_defined_vars()` does not: Latte passes it to the blocks, whose reads arrive as manifests. A function
  calling `extract()`, `compact()`, `parse_str()`, `eval`/`include`, using `goto` or a variable variable is left
  whole. The hoisted `$iterator` is built from `[]` (the stub types neither its keys nor its values), so `EXPR` is
  analysed once, by the loop, and a finding in a `{foreach}` expression is reported once — never again as
  `CachingIterator`'s constructor argument. The hoist carries the loop's line. `ImplicitBindingPrunerTest` pins the shapes and
  `GeneratedBindingUnusedSpawnTest` the findings of a real analysis.
- **Diagnostics materialization** — recorded diagnostics (unknown macro, unresolved include, ...)
  become synthetic calls that a small rule (`LatteDiagnosticRule`) turns into ordinary
  identifier-tagged, ignorable/baselinable PHPStan errors.

Everything not eliminated is native PHP as far as PHPStan is concerned: `variable.undefined`,
`method.notFound`, `argument.type`, etc. fire exactly as they would in a `.php` file, on the
`.latte` line that produced them.

## Typing templates

Latte 2.11 erases all type declarations at compile time, so the analysis reads them straight from
`.latte` source instead. A template with none of these declared gets the variables its renderers assign
in PHP (*Template variables assigned in PHP* below) and the factory's (*TemplateFactory-provided
variables*); every other variable is undefined — the intended, fully-strict default, not a bug.

- **`{templateType C}`** (head-only) — the declared parameter set becomes `C`'s public properties,
  inherited, static and trait ones included. Unknown class → `orisai.nette.latte.unknownType`. Since 2026-11-30 the
  set and the types are read through PHPStan's reflection (`TemplateClassProperties`, *Bootstrap files and the
  parse-time `{templateType}` lookup*): a property's type is its readable type as PHPStan resolves it — native type,
  `@var`, the class's own and imported type aliases, `@template` parameters bound by the `@extends` chain from `C`
  (`@extends UITemplate<FooControl>` makes `/** @var C */ public Control $control` a `FooControl`), a parameter
  nothing binds its bound — described by `ScopeValueTyper::describe()` and qualified for the compiled template's
  global namespace (`PhpDocTypeQualifier` with `ClassNameScope::global()`); a type the description cannot spell back
  is `mixed`. Before, the class was read with native reflection at parse time and each `@var` text was qualified
  against the declaring file's `use` statements (`PropertyTypeResolver`, still what a unit test without a container
  reads), with an alias name qualified like a class name. The surface is
  native reflection, so a purely virtual class-level `@property` tag with no backing property
  statement contributes **nothing** — see *Known limitations*.

  ```latte
  {templateType Acme\Control\Panel\PanelControlTemplate}
  {contentType html}

  <div class="panel" id="{$control->htmlId('root')}">
  	{$customerName}
  </div>
  ```

  `{varType SomeTemplate $this}` is **not** equivalent — it is a documented no-op for the `this`
  variable name (it never materializes as a parameter or property). Use `{templateType}` to type
  the template class itself.

- **`{varType T $v}`** — declares `$v : T`. In the header it joins the parameter set; mid-file it
  overrides `$v`'s type from that point on, trusted like an inline `@var`.
- **`{var $x = expr}` / `{var T $x = expr}`** — compiles to `$x = expr;`; the typed form also
  checks `expr` against `T` and narrows `$x` to `T`.
- **`{parameters T $a = default, ...}`** — the per-parameter extraction becomes a typed parameter
  list with defaults, checked like a real function signature.
- **`{default $x = expr}`** / **`{default T $x = expr}`** — becomes `$x ??= expr;`; the typed form
  checks like `{var}`. See *Known limitations* for the one place this diverges from runtime.

```latte
{templateType Tests\OriPhpstan\Nette\Unit\Latte\Fixtures\Support\FixtureTemplate}
{varType string $label}

{var $x = 1}
{var int $y = 2}
{default $z = 3}
{$label} {$x} {$y} {$z}

{default bool $flag = false}
{if $flag}on{/if}
```

Declaring `{templateType}` is not cosmetic: `{varType PanelControlTemplate $this}` (the no-op
form above) leaves every template variable undeclared and reported as `Undefined variable`, while
`{templateType PanelControlTemplate}` makes the class's public properties the declared, typed
parameter set. Declaring a template's type is usually a single-line change that removes a batch of
false undefined-variable errors at once.

**A declared property is a parameter whether or not it has a default.** `{templateType C}` where
`C` declares `public int $x;` — typed, never initialized — makes `$x` *definitely* defined in the
body: neither `Undefined variable: $x` nor `Variable $x might not be defined`. A header
`{varType T $x}` behaves the same way. `PropertyTypeResolver::resolveAllPublic()` filters on
visibility and nothing else; there is deliberately no `getDefaultProperties()`/`isInitialized()`
gate.

This is the point at which *declaring* and *inferring* are answered differently, on purpose.
`FactoryProvidedVars::readTemplateClass()` asks the opposite question — what does the template
factory actually write? — and therefore *does* apply that gate, dropping a typed-no-default
property from its scope as **absent** rather than nullable unless the write is statically proven
(`Certainty::HAPPENS`). An author writing `{templateType}` is stating a contract about what will
be there, not asking the analysis to work it out; taking that statement at face value is the whole
value of the tag. The price is a real one — see *A declared property is a parameter even when
nothing ever writes it* under *Known limitations*.

### Declaration consistency (native vs `{varType}` override)

A `{varType}` can coexist with a *native* declaration of the same variable — a file's
`{templateType}`-derived property, or a `{define}` block's own parameter type. When it does, the
`{varType}` is checked against the native type as an override, the same way PHPStan checks a `@var`
PHPDoc against a native property type. Only depth-0 declarations participate (the file's own
header — a mid-file `{varType}`, even at depth 0, is a flow re-type like an inline `@var` and is
never matrix-checked — or a block's own body top level) — the comparison never looks at include
edges or call sites, only at a single target's own two declarations of the same name:

| Relation (native vs override) | Identifier | Behavior |
|---|---|---|
| Exact match | `orisai.nette.latte.duplicateDeclaration` | Always reported — the `{varType}` adds nothing. |
| Override narrower (a subtype of native) | `orisai.nette.latte.narrowingOverride` | Reported unless `orisai.nette.latte.allowNarrowingOverride: true`. |
| Override wider or unrelated | `orisai.nette.latte.impossibleOverride` | Always reported — the override can never hold. |

An untyped native side (a block param without a type hint) plus a `{varType}` is **not** a
conflict — that is the ordinary block input-contract channel (the `{varType}` is the param's only
type, not an override of one), so it is never reported here; a `{block}` tag falls in this same
bucket unconditionally, since it never carries params at all (only `{define}` does). Same for a
`{varType}` naming a property `{templateType}`'s class doesn't have, or one that exists but
resolves to `mixed` (no native type hint, no `@var`) — indistinguishable from the untyped case at
this resolver's precision. An unresolvable type string on either side degrades to no report
(tight-catch, OPEN — never crashes, never false-closes).

`orisai.nette.latte.allowNarrowingOverride` (bool, default `false`) is the one knob: strict by default, matching
PHPStan's own trust-phpdoc stance on `@var` narrowing a native property type. A downstream
consumer that deliberately narrows a wider or cross-repo-vendored native type via `{varType}` (a
native type it cannot itself edit) opts in explicitly; `duplicateDeclaration` and
`impossibleOverride` are unconditional regardless of this flag — narrowing is the only relation
that's ever a legitimate choice, never a bug.

### Mid-file `{varType}` placement

A **header** `{varType T $v}` joins the parameter set and applies to the whole template. A
**mid-file** one only applies from its own position onward, which is easy to misplace: a developer
writes it somewhere in the middle expecting whole-file scope and gets a declaration that silently
covers only part of the file. Requiring it to sit directly above the construct that binds `$v`
makes its scope self-evident from where it is written.

The model, the identifier suffixes and the message shapes deliberately mirror PHPStan's own
`@var` rule, `PHPStan\Rules\PhpDoc\WrongVariableNameInVarTagRule` — a user who knows the PHP
behaviour should recognise these immediately. Latte's tag is **stricter about placement than that
rule is for a named `@var`**, and the reason is structural: PHP's `@var` may omit the variable
name, so upstream's anchor list mostly exists to decide *which* variable an unnamed tag means, and
a named tag above an arbitrary statement is only checked for the variable's existence. Latte's
compiler rejects a variable-less `{varType}` outright (`Unexpected content, expecting
{varType type $var}`, surfaced here as `orisai.nette.latte.parseError`), so every `{varType}` that reaches this
check is named, and the anchor list is repurposed as the placement contract it describes.

Two positions are **exempt entirely**, because they are parameter declarations rather than
mid-file locals:

- a **header** `{varType}` — the file's own parameter set;
- a `{varType}` at a `{block}`/`{define}` body's own **nesting depth** — that block's input
  contract, the one this extension already reads for include-site checking (see *Cross-file
  model*). This is a DEPTH test, not a position one: `{define b}{$q}{varType string $x}{$x}{/define}`
  is exempt even though the tag follows other content, because it still sits directly in the
  block's own body, one level deeper than the file itself — not nested inside a further
  `{if}`/`{foreach}` etc. *within* the block, which would push it one level deeper still and make it
  an ordinary mid-file declaration again. The block/define must be **statically named**: an
  anonymous `{block}` or a dynamically-named `{define $name}` is never a call site's own target, so
  it gets no exemption either — a `{varType}` at its own nesting depth is checked as an ordinary
  mid-file local, the same way `TemplateFactExtractor` never records a `blockDeclaredVar` for one.

Accepted anchors — the first non-`{varType}`, non-filler construct after the tag (comments and
blank text never break the run; several `{varType}` tags in a row share one anchor):

| Latte construct | Compiles to | Binds |
|---|---|---|
| `{var $x = e}` / `{var T $x = e}` | `Expression`-wrapping-`Assign` | every name the tag declares |
| `{default $x = e}` / `{default T $x = e}` | `Expression`-wrapping-`AssignOp` (`??=`) | every name the tag declares |
| `{capture $v}` | `Expression`-wrapping-`Assign` (post-elimination) | `$v` |
| `{foreach $items as $k => $v}` | `Foreach_` | `$items` (only when it is a bare variable), `$k`, `$v` |
| `<el n:foreach="…">` / `n:inner-foreach` | the same `Foreach_` | as above |
| `{php $x = e}` / `{do $x = e}` | `Expression`-wrapping-`Assign` | `$x`, or *nothing checkable* |

A `{php}`/`{do}` body that is not a plain `$name = …` (a list assignment, a property write, a bare
call) binds an unresolvable set: it still counts as an anchor, but the name is never checked, so an
unparsed expression can never manufacture a mismatch. Latte has **no equivalent of PHP's `static`
or `global`**, so upstream's two anchors for those have no counterpart here rather than an invented
one.

| Situation | Identifier | Message shape |
|---|---|---|
| No anchor at all (separated from its assignment, above a construct that assigns nothing, at end of template) | `orisai.nette.latte.varTypeMisplaced` | *Mid-file `{varType}` for `$x` must sit directly above an assignment to `$x`, not above `{if}`.* |
| Anchor binds exactly one variable, and it is not this one | `orisai.nette.latte.varTypeDifferentVariable` | *Variable `$x` in `{varType}` does not match assigned variable `$y`.* |
| `foreach` anchor that binds no such variable | `orisai.nette.latte.varTypeDifferentVariable` | *Variable `$x` in `{varType}` does not match any variable in the foreach loop: `$items`, `$item`* |
| Anchor binds several variables (or several tags share it), and none is this one | `orisai.nette.latte.varTypeVariableNotFound` | *Variable `$x` in `{varType}` does not exist.* — mirrors `processAssign()`'s own wording verbatim: with more than one candidate, upstream stops listing them and just says the name does not exist |

The dominant real-world trigger is not a misplaced local at all: it is a **template parameter whose
`{varType}` lost its header position** to a preceding non-header tag (a `{var}` above it is enough).
There the named variable is never assigned anywhere in the file, so the assignment the message asks
for cannot be written — the fix is to move the tag back into the header. `orisai.nette.latte.varTypeMisplaced`
detects that case (nothing in the whole template binds the variable) and adds a tip saying so:

> Variable `$items` is never assigned in this template - move the `{varType}` above the first
> non-header tag to declare it as a parameter for the whole template instead.

The tip is gated, not unconditional: a variable that *is* assigned somewhere is a genuine local
declaration in the wrong place, where the message's own remedy is the right one. A template
containing a construct whose bindings cannot be resolved (an opaque `{php}`/`{do}` body) suppresses
the tip entirely rather than claim a variable is never assigned when an unread statement might
assign it.

**`foreach` is a first-class anchor and no warning is emitted for declaring the ITEM rather than
the iterable.** `{varType string $item}` above `{foreach $items as $item}` is silent by design —
suggesting `{varType array<string> $items}` instead would be a style opinion, and PHPStan's own
rule does not make it either. Only the *name* is checked.

**A name mismatch is silent when the name is already known from earlier in the template**, mirroring
`processAssign()`'s own `!$scope->hasVariableType($key)->no()` guard exactly: a header parameter, a
`{parameters}` entry, or an earlier `{var}`/`{default}`/`{capture}`/`{foreach}`/`{php}`/`{do}`
assignment all count, regardless of whether that earlier binding is the one this particular tag was
even trying to describe.

```latte
{varType string $p}
{var $q = 1}
{varType string $p}
{var $other = 2}
```

The second `{varType string $p}` is anchored to `{var $other = 2}` and does not match it — but `$p`
is already known (it is a header parameter), so this is silent, exactly as PHPStan is silent on the
PHP analogue. Without the guard this would wrongly report `orisai.nette.latte.varTypeDifferentVariable`. The
guard is scoped to non-`foreach` anchors only, matching upstream precisely: `processForeach()` has
no such guard, so a `foreach` mismatch is reported even when the name is otherwise known. An earlier
construct whose bindings cannot be resolved (an opaque `{php}`/`{do}` body) counts as known too,
the same MAYBE-counts-as-YES direction `hasVariableType()->no()` takes on a scope it cannot fully
see through either.

Upstream's `varTag.noVariable` and `varTag.multipleTags` have **no Latte counterpart** and are
deliberately not implemented: both fire only for an *unnamed* `@var`, and Latte's grammar has no
unnamed form (see the compiler rejection above), so neither has a reachable input.

Placement is checked at the Latte **token** level, never against the compiled PHP. The pipeline
rewrites the very shapes an AST matcher would key on — `{capture}` is an output-buffering shell
before the eliminator pass and a plain assignment after it, `{foreach}` gains a `CachingIterator`
wrapper when the body uses `$iterator`, and a mid-file `{varType}` injects its own assignment at
the tag's own line — so a token-level answer is the only one stable across every pipeline stage.

### `{varType}` against the assigned expression

The third and last `{varType}` axis (the first two being the native-declaration override matrix
above and the cross-file include contract): once a mid-file `{varType}` has a valid anchor, its
declared type is compared against the **real inferred type of the expression that anchor assigns**.
This is a port of PHPStan's `VarTagTypeRuleHelper`, including both of its knobs:

| Identifier | Mirrors | Gate |
|---|---|---|
| `orisai.nette.latte.varTypeNativeType` | `varTag.nativeType` | always runs — but its own strictness on a *widening* declaration is toggled by `orisai.nette.latte.reportAnyTypeWideningInVarType` (see below); only an outright incompatible type is unconditional |
| `orisai.nette.latte.varTypeType` | `varTag.type` | `orisai.nette.latte.reportWrongPhpDocTypeInVarType` (skipped entirely when off) |

| Option | Mirrors | PHPStan core default | **Default here** |
|---|---|---|---|
| `orisai.nette.latte.reportWrongPhpDocTypeInVarType` | `reportWrongPhpDocTypeInVarTag` | `false` | **`true`** |
| `orisai.nette.latte.reportAnyTypeWideningInVarType` | `reportAnyTypeWideningInVarTag` | `false` | **`true`** |

Both default to **`true`**, deliberately stricter than PHPStan core. The reason is that a
`{varType}` has no runtime meaning whatsoever — Latte 2.11 emits no code for it, it exists purely
for the analyser — so a declared type that disagrees with what the anchor assigns is simply a
mistake, with none of the "the PHPDoc is the intended contract and the native type is incidental"
tension that makes these opt-in for real PHP code.

- `orisai.nette.latte.reportWrongPhpDocTypeInVarType` adds a second comparison, against the expression's
  PHPDoc-level type, once the native-type comparison — which always runs, regardless of either
  flag — has passed. It is what catches a `{varType}` that is not merely wider or narrower but
  **incompatible** with an expression whose precision lives in a docblock (`{varType array<int>
  $nums}` over `{var $nums = $rows}` where `$rows` came from an `@return array<string>` method
  whose native return type is a bare `array`).
- `orisai.nette.latte.reportAnyTypeWideningInVarType` drops the constant-value and generic-variance leniency, so
  a `{varType}` that **widens** a precisely inferred expression is reported too
  (`{varType int $n}` over `{var $n = $q}` where `$q` is the literal `1`).

Narrowing is always silent — that is what the tag is for. A literal on the right-hand side keeps
core's own leniency in both settings (`{varType int $n}{var $n = 5}` is never reported), matching
`VarTagTypeRuleHelper`'s special-casing of scalars, `array` literals and constant fetches.

Upstream's third identifier, `phpstanApi.varTagAssumption`, is not ported: it fires only when a
PHPStan `Type` object is the inferred type of the assigned expression, which is an
extension-authoring situation, never a template one.

**Several `{varType}`s on one anchor line.** The declaration a given assignment is compared against
is found by (anchor line, anchor kind, variable name). That normally identifies exactly one
declaration; it identifies several only when more than one `{varType}` for the *same* variable
shares one anchor line. Two shapes exist, and they are treated differently:

- Each declaration has its **own** `{var}`/`{default}`/`{foreach}` right there
  (`{varType int $x}{var $x = 1}{varType string $x}{var $x = 'a'}`) — assignments pair with
  declarations one-to-one in source order, so both are checked against their own type.
- A **run** of declarations anchored on one single statement
  (`{varType int $x}{varType string $x}{var $x = 1}`) — this re-declares one variable twice, which
  core's own `variable.overwrite` already reports. Only the first declaration of the run is
  compared against the statement; the rest are not re-checked on this axis. (Known limitation:
  before this was pinned, *which* declaration got compared depended on how many other templates
  happened to include this one — each include context is its own method clone re-traversing the
  same statements, and the pairing cursor kept advancing across those re-traversals. It is
  restarted per traversal now, so the answer is a pure function of the template's own bytes.)

A declaration is additionally matched only inside the **compiled method it was written in**. Latte
compiles the template body to `main()` and every named `{block}`/`{define}`/`{snippet}`/
`{snippetArea}` body to its own method, so a whole block written on a declaration's own line puts a
second assignment to the same variable on the same line in a *different* method — and a `{varType}`
at a block body's own top level is that block's input contract, never a placement of its own. Before
this was pinned, `{varType int $x}{var $x = 1}{block foo}{varType string $x}{var $x = 'a'}{/block}`
on one line reported `{varType} for $x with type int is not subtype of native type 'a'.` — the
block's assignment matched the main body's declaration. Known limitations of the boundary test:

- It distinguishes the main body from a block, not one block from another, so two *different* blocks
  on one source line, each declaring and assigning the same variable name, can still cross-match.
- A `{varType}` inside an `n:block`/`n:define`/`n:snippet` element, or inside a dynamically named
  `{snippet}`, is attributed to the wrong side of the boundary and is therefore not checked at all.
  Both degrade to silence, never to a wrong answer.

## Cross-file model — includes, layout, import, embed

Every included/extended/imported file is analyzed once per **distinct incoming context** it is
reached with (includer's effective scope ∪ explicit args), always trait-flattened — never a single
generic "included from somewhere" shape. Contexts dedupe by canonical hash, so a partial included
identically from several places is analyzed once. Each distinct context becomes one method clone
in the *included file's own* compiled class, so every error attributes to that file's own `.latte`
lines, never to the includer.

What context each construct passes to its target (verified against real Latte 2.11 runtime
behavior by paired execute-and-compare tests):

| Construct | Context provided to target |
|---|---|
| `{include file}` | includer's template params + explicit args (not includer locals) |
| `{include block}` (same-file block, no params) | caller's locals |
| `{include block}` (imported block) | importer's template params only — never the caller's locals, even though same-file blocks get them |
| `{include block}` (block with params) | declared params from the call's args only |
| `{include block from file}` | the file's edge with `{include file}`'s context; the block's params take the args and the includer's params |
| `{extends}` / `{layout}` | layout is analyzed per extender, with the child's finished main scope |
| block override body | owning template's scope merged with the render site's scope |
| `{import file}` | importer's params; imported blocks join the importer's block table |
| `{embed}` | embed-site locals; body blocks override the embedded template's blocks |
| `{sandbox file}` | explicit args only |

**Declarations are a checked contract.** A file's own `{templateType}`/`{varType}`/`{parameters}`
declarations are optional, but if present, every edge into that file is checked against them.
Contract errors report only definite violations: a mismatch must hold across *all* contexts that
reach the edge — if even one reachable context satisfies the declaration, the edge stays quiet
(OPEN discipline, no speculative errors):

- a provided type not assignable to the declared type → `orisai.nette.latte.includeTypeMismatch` at the include
  site;
- a declared, defaultless variable not provided by the edge → `orisai.nette.latte.includeMissingVariable` at
  the include site;
- a declared, defaultless variable the edge's arguments provide on some of their values only, or arguments that may
  provide any name → `orisai.nette.latte.includePossiblyMissingVariable` at the include site (see *Unpacked and
  keyed arguments* below);
- inside the file, the declared types govern the body, so a fully-declared partial analyzes
  identically from every compatible caller (one instantiation, not one per caller).

Static include/extends targets are resolved relative to the referring template's directory. A
target that doesn't exist on disk → `orisai.nette.latte.unknownInclude`.

**Targets outside the analysed paths** (a shared layout in another directory, a vendor template) are read for their
header only (`LatteUniverse::outsideFile()`, `TemplateEdgeIndex::headerFile()`): their `{parameters}`, `{varType}`,
`{templateType}`, their blocks and the blocks' parameters, and their own `{import}`/`{layout}` chain, so an include,
embed, import, layout or a block reached through one is checked against what the target declares exactly as for an
analysed target. Nothing inside such a template is analysed or reported, it gets no contexts, no edge anchor and no
narrowing slice, and its own include sites create no incoming edge of an analysed template. Only a `.latte` file
inside the project root qualifies (a path Latte resolves above the root is clamped to it, as before). PHPStan's
`excludePaths` decide as they decide for classes: a template excluded from scanning (`analyseAndScan`, or the plain
list) is not read at all — it is left out of `LatteUniverse` and its include is `unknownInclude` ("is excluded from
the analysis") —, one excluded from analysing only stays an include target of the universe. What a template reads of
templates outside the analysed paths (`TemplateEdgeIndex::outsideReads()`: its own static targets outside the
universe, present or not, and those its block tables reach through layouts and imports) is a value of its result
cache (`LatteTemplateValueExtension::outsideKey()`, the file's content hash, `absent` or `excluded`), as PHPStan
tracks no file outside the analysed paths: an edit, creation or deletion re-analyses exactly the templates reading it
(`OutsideHeaderInvalidationTest`), an edit of the body too, as the content hash cannot tell the header from the body.
Before 2026-12-11 such a target was `unknownInclude` ("exists but is outside the analysed paths") and a template
excluded from scanning was read as an analysed one. A target only known at runtime
(`{include $x->getTemplate()}`, `{extends $originalTemplate}`) → `orisai.nette.latte.dynamicInclude` /
`orisai.nette.latte.dynamicExtends`; the site's own argument expressions are still analyzed, the target itself
is not followed. `{include block from 'file'}` (Latte 2.11, 3.0 and 3.1, also `#block` and `block block`) renders the
named block of a new template of the file, with the arguments and the includer's parameters (`args + $this->params`,
as a file include): the site is an edge of the file (`IncludeTarget::getBlock()` names the block), so the file is
reached, analysed in that context, read for its header outside the analysed paths and `unknownInclude` when absent or
excluded, and the file's declarations are its contract as for `{include file}`; the block is looked up in the file's
own block table — its blocks and those its imports and layouts give it (`TemplateEdgeIndex::fileBlockOrigins()`),
never the includer's — and its parameters are checked as for a local block call (`includeTypeMismatch`,
`includeMissingVariable`, at `'file#block'`). A block the table lacks is `orisai.nette.latte.unknownBlock` ("is not
reachable from 'file'"), `possiblyUnknownBlock` when the table takes blocks from a dynamic `{import}` or `{layout}`; a
dynamic block name or file is `dynamicInclude`. Like `{import}`, the edge analyses the file's main body in its context
although the runtime renders the block only, and an edge back to the includer is an include cycle. Before 2026-12-11 the
site was read as a block of the includer (`possiblyUnknownBlock`, or `unknownBlock` where the includer is reached) and
its arguments, starting with `from`, proved nothing.
`{include #block}` against a block absent from every reachable block table →
`orisai.nette.latte.unknownBlock` (with the suppression carve-outs below); `{ifset #block}`/`{elseifset #block}`
are guards and never error, and an include of that block inside the guarded branch is not checked either —
`{ifset #name}`, `{ifset block name}`, `{elseifset #name}`, `n:ifset="#name"` and Latte 3's `{if hasBlock(name)}`
all compile to an `if` asking `$this->hasBlock('name')` (alone or as an `&&` operand), and `GuardedBlockScanner`
reads the `$this->renderBlock('name', …)` calls in that branch off the compiled code, by block name and line; an
`{else}` branch stays checked. Include chains that cycle are cut with `orisai.nette.latte.includeCycle` at the
closing edge.

### Unpacked and keyed arguments

The arguments of every include-family tag compile to one PHP array literal (Latte 3.1.11 wraps it in
`Helpers::checkArguments()`, which returns it unchanged), so `ArgTyper` reads them in that array's order: a later item
overrides an earlier one, a written `a: …` after `...$args` wins and before it loses. What an item provides is what
its type proves: of a lone variable the includer context's type; of an expression reading nothing but literals and
the context's variables the type PHP evaluates it to (`ArgTyper::evaluated()`): an array literal whose keys are
constant strings a sealed shape (its values typed as written arguments are, a repeated key taking the last value), a
string literal that constant string, an assignment `($x = …)` its value, a ternary the union of its results, and a
method call its declared return (`ArgTyper::callReturn()`, `TemplateClassProperties::methodReturn()`): a public method
of a variable whose context type is one class (`...$control->args()`), or a static method of a named class
(`...Helpers::args()`), with one signature whose return does not depend on its arguments (no template or conditional
type). The call runs once, where PHP evaluates the argument array; only its declared return is read, never what it does.
A call of a PHP function, or an array union `+`, whose arguments read nothing but literals, array literals, the
context's variables and such calls (`...array_merge($a, $b)`, `...array_filter([…])`, `...['a' => 1] + $rest`,
`(strtolower('A')) => …`) is typed as PHPStan types it in a scope holding the context's variables with their types
(`TemplateClassProperties::builtinCallType()`, a scope of the container's `ScopeFactory`, so PHPStan's own dynamic
return type extensions answer); a function of the project (its declaration would be a dependency of the template), one
reading the calling scope (`compact()`, `extract()`, `get_defined_vars()`, `func_get_args()`: the includer's locals are
no context variables) and a variable no context defines prove nothing. Since 2026-12-11; before, every function call
opened the set.
Anything else (a call of a project function, a call on a union or a nullable receiver, a constant, a property, an
integer key, a key with a quote or a backslash, Latte syntax PHP does not parse) proves nothing:

| Item | Provides |
|---|---|
| `name: expr`, `name => expr`, `'name' => expr` | `name`, the expression's type |
| `...$args` / `(expand) $args` of a sealed `array{…}` shape, `...['a' => …]`, `...($x = ['a' => …])`, `...$c->args()` / `...Helpers::args()` declared to return one, `...array_merge($a, ['b' => …])` / `...['b' => …] + $a` PHPStan types as one | each string key; an optional one possibly |
| the same of a union of such shapes | a key in every member certainly, in some possibly, with the union of its types |
| `$k => expr` with `$k` of a constant string type, `($k = 'a') => expr` | that name; of a union of constant strings (`($c ? 'a' : 'b') => …`) each possibly |
| a spread of any other type (a general array, `mixed`, an unsealed or a list shape, an expression proving nothing), a key of any other type | the set opens: any name possibly, the names provided so far and the target's inherited variables with an unknown type |

A possibly provided name a target declares (without a default) is `orisai.nette.latte.includePossiblyMissingVariable`,
the tip naming the item; an undeclared one is a possibly undefined variable in the target, and an open set makes every
undefined variable of the target `orisai.nette.latte.possiblyUndefinedVariable`, naming the site. A block's own
parameters take a key by name (Latte binds `$ʟ_args[N] ?? $ʟ_args['name']`), so a shape provides them as well; an
integer key would bind one by position, so a shape with one opens the set. The rows are pinned at runtime per Latte
line by `UnpackedArgumentsParityTest`; PHP before 8.1 throws on unpacking string keys, which PHPStan itself reports on
the compiled array (`arrayUnpacking.stringOffset`). The classes whose declared returns typed an argument on an edge reaching a template, at
any hop above it, are referenced from the template's compiled code (`ContextResolver::argumentCallClasses()`,
`DependencyEdgeEmitter::emitArgumentCallRefs()`): the includer calls the method itself, but the included template's
contexts depend on the declaration too, and PHPStan's result cache propagates one hop only
(`CalledArgumentInvalidationTest`).

A same-file block include becomes a direct call of the block method (`BlockDispatchEliminator`). Arguments unpacking an
array or keyed by an expression have no position or name the syntax tells, so they are evaluated once into
`$ʟ_blockArgs` and each own parameter is passed as `Helpers::blockArgument($ʟ_blockArgs, <position>, '<name>')`, which
`BlockArgumentReturnTypeExtension` types as Latte binds it (`$ʟ_args[position] ?? $ʟ_args['name']`): the value's type
where every array the type proves certainly has the position or the name, otherwise open (a key that might be missing
may leave the parameter's default; the contract above reports what is missing). PHPStan then checks the call on the
include's line as for written arguments (`argument.type`).

### Include isolation (`orisai.nette.latte.includeIsolation`)

Latte 2.11.7 compiles a file include to `$this->createTemplate($file, %node.array? + $this->params,
$mode)`: the target's scope is the includer's *entire* param set unioned with the site's explicit
args (explicit wins on key collision), so an included file's environment is always a superset of its
includer's. The flag was designed on the assumption that Latte 3 isolates include params to the
explicit args. It does not: a runtime probe (render param `a`, top-level `{var $b}`, then
`{include file 'inc'}` and `{embed file 'emb'}{/embed}` reading both) gives the same result on
2.11.7, 3.0.26 and 3.1.6 — the include sees `a` but not `b`, the embed sees neither — and
`IncludeSemanticsParityTest` passes unchanged on the Latte 3 profiles. `{layout}`/`{extends}` inheritance is a
different mechanism (`$this->params = $this->main()`, the child's finished scope flows into the
layout) and is separate from it; so is a block dispatch, which keeps receiving the
surrounding scope.

Both directions of that asymmetry are pinned as runtime probes against the real engine
(`tests/Integration/Latte/Parity/Includes/IncludeSemanticsParityTest.php`), which run on every
Latte line. The flag therefore stays off by default on every line; it models a stricter scope than
any supported Latte runs.

`orisai.nette.latte.includeIsolation` (bool, default `false`) switches `EdgeScope::resolve()`'s file-form
include/embed branch to the isolated shape — the one seam every consumer already routes through.
Turning it on reports, through the existing `orisai.nette.latte.includeMissingVariable` machinery, every edge
whose target **declares** a variable that today arrives only by inheritance — the declared-variable
slice of what fully isolated includes would miss. The undeclared remainder is invisible to this
identifier and surfaces as `variable.undefined` inside the target instead (see the table below). It
is a measurement tool, not a correctness gate — run it locally, read the findings, and do **not**
baseline them:

```neon
# a throwaway config next to the project's phpstan.neon
includes:
	- phpstan.neon

parameters:
	orisai:
		nette:
			latte:
				includeIsolation: true
```

The flag reports only through `orisai.nette.latte.includeMissingVariable`, which fires only when an
include *target* declares a variable the edge fails to satisfy. A project whose include targets
declare nothing therefore gets zero findings from it — and that is **not** evidence that isolating
includes is free. The flag's worklist grows exactly as `{varType}`/`{parameters}` coverage on include targets
grows, so re-run it after each declaration wave.

**The whole isolation worklist is visible today, under a different identifier.** With no declaration
on a target, an inherited variable never crossed the edge in the model either, so it is already
reported as `variable.undefined` (or `isset.variable`) *inside* the target. Intersecting the
file-form include edges with those findings enumerates the whole migration surface: every include
site whose target reads a variable that arrives only by inheritance needs an explicit argument, or
its target a `{default}`, before includes are isolated. `$presenter` is not exempt:
`Nette\Bridges\ApplicationLatte\TemplateFactory` sets it as a top-level template *parameter*
(`'presenter' => $presenter`), not as a Latte provider, so it stops crossing an isolated include
edge like any other variable — a partial reading it either takes `presenter: $presenter` at every
site or switches to the bridge's own `isLinkCurrent()` function.

Counting only *quoted* include literals understates this: Latte 2 accepts a
bare path as a file target (`{include parts/automatic-no-replay.latte}`), and
`TemplateFactExtractor::extractIncludeTarget()` classifies an unmodified target `KIND_STATIC_FILE`
whenever it fails `~^[\w-]+$~D` (a bare word is a *block* name, `parts/x.latte` is a file).

One deliberate divergence the flag exposes: `{embed file}` is isolated on every line (Latte 2's
`BlockMacros::macroEmbed` emits no `+ $this->params` term at all, like `{sandbox}`), but the
analysis models it as include-like union. That over-approximates the embed target's scope, which
can only *miss* findings, never invent them; with `orisai.nette.latte.includeIsolation` on, the embed edge
matches the runtime exactly. The default stays a union because `{embed}` is rare; correcting the default matters only for a
project that uses `{embed}`.

### `orisai.nette.latte.unknownBlock` vs `orisai.nette.latte.possiblyUnknownBlock`

Phase 1 only sees explicit Latte-tag edges (`{include}`, `{extends}`, `{import}`, ...); it has no
model of Nette's *convention*-based wiring — presenter auto-layout discovery, `setFile()`,
component render callbacks — which attach files to each other invisibly. Reporting
`orisai.nette.latte.unknownBlock` against a file phase 1 cannot prove is reachable-or-not would be a false
positive, so two categories report the weaker `orisai.nette.latte.possiblyUnknownBlock` instead — the block
may be defined by a template the analysis does not see, but nothing proves it is:

1. **Files with zero incoming edges** — nothing in the graph points at them, so an
   `{include #block}` inside could still be satisfied by a convention-wired extender the model
   can't see. *Template-file discovery* below is what shrank this category: a store-linked
   template has a real incoming discovery edge and is no longer exempt, so its block checks are
   live; only files no renderer links and no tag targets stay open.
2. **Files whose basename starts with `@`** — Nette's auto-layout convention attaches extenders to
   `@`-named templates (e.g. `@layout.latte`) by convention even when they *do* have incoming
   edges from something else, so incoming-edge count alone isn't enough to prove them standalone.
   Deliberately **kept** after discovery landed: discovery links only part of a real project's
   `.latte` files, so a layout's extender set is provably incomplete and the exemption still earns
   its keep.

### Possibly-undefined names

A name a template uses is reported when nothing provably defines it: certainly undefined with the
established identifier, possibly undefined — some path or some unseen code may define it — with an
identifier of its own, so a project can accept the weaker class wholesale. The audit of every place an
open, unknown or opaque state used to decide:

| Place | Before | Now |
| --- | --- | --- |
| Filter name, render-time set open (dynamic name, `addFilter(null, …)`, `addFilterLoader()`) | untyped, silent | `possiblyUnknownFilter`, naming the opener |
| Filter or function a render-time registration defines on some paths reaching the template only (a branch, a signal handler, another action, another renderer of a shared template) | known | `possiblyUnknownFilter` / `possiblyUnknownFunction`, naming a path lacking it; still typed |
| Filter registered only after the template's render on every path registering it | known | `unknownFilter`, naming the render |
| Function name, render-time set open (`addFunction($name, …)`) | PHPStan's `function.notFound` | `possiblyUnknownFunction`, naming the opener; PHP functions untouched |
| Engine-harvested callable with no referenceable declaration (Latte 2 instance-bound, invokable object, unreflectable) | `unknownFilter` / `function.notFound` for a registered name | known, untyped |
| A callable a filter loader answers that cannot be referenced | `unknownFilter` for an answered name | known, untyped |
| Filter loaders dropped because the template scan failed | `unknownFilter` | `possiblyUnknownFilter`, naming the reason: `HarvestedCustoms::getUnaskedFilterLoaders()` is a harvested fact in the harvest salt, shown as `loader filters: not asked, as …` in `dumpLatteCustoms()` |
| Block of an unreached template or an `@` layout | silent | `possiblyUnknownBlock` |
| Include target variable provided by only some contexts of the includer | silent | `includePossiblyMissingVariable` |
| Include target variable of a param-less same-file block, maybe provided by the includer's loop locals | silent (`missingExempt`) | unchanged: the ambient locals are not modelled, so a report would be blind, not "possibly" — needs a model of block-local ambient scope |
| Include target variable provided by none | `includeMissingVariable` | unchanged |
| Include argument type overlapping the declaration only partly | silent | unchanged: a type question, not an undefined name |
| Provider (`uiControl`, `uiPresenter`, `snippetDriver`) when only some renderers prove no control | silent | `providerPossiblyUnavailable`, naming the renderer |
| Provider when every renderer proves no control | `providerUnavailable` | unchanged |
| Provider in a template no include, layout or renderer reaches, or whose linked renderers all fail qualification | silent | `providerPossiblyUnavailable`, saying no renderer of the template is known (as `possiblyUnknownBlock` for unreached templates) |
| Provider when the renderers prove `self`, `other` or nothing (unobserved), or only includes reach the template | silent | unchanged: nothing proves a path without the provider |
| Template variable no context defines | PHPStan's `variable.undefined` | unchanged |
| Template variable some branch defines | PHPStan's "might not be defined" | unchanged |
| Template variable a renderer assigns in PHP on some paths reaching the template only (a branch, a signal handler, another action, another renderer, a method no path calls) | `variable.undefined` | `possiblyUndefinedVariable`, naming a path lacking it; still typed |
| Template variable a renderer assigns only after the render | `variable.undefined` | unchanged, the message naming the render |
| Template variable no renderer assigns while one assigns variables the trace cannot name (`$template->$name = …`, `setParameters($array)`, `render($file, $array)`) | `variable.undefined` | `possiblyUndefinedVariable`, naming the assignment; an `isset()`/`??`/`{ifset}` of it is not reported |
| Include target variable the includer has only possibly | silent | `includePossiblyMissingVariable`, naming why |
| Factory variable whose dependency may be unwired | present as nullable | unchanged: the runtime defines it as `null` |
| Open include edge (an unpacked or keyed argument whose type proves no names) | target's declared variables `mixed`; a declared variable not written `includeMissingVariable` | the declared variables stay `mixed`; a declared variable not written `includePossiblyMissingVariable`, naming the argument; the target's other undefined variables `possiblyUndefinedVariable` |
| Include target variable an unpacked shape or a key's constant string type provides on some values only | `includeMissingVariable` | `includePossiblyMissingVariable` (declared) or possibly undefined in the target, naming the argument |
| Unknown tag or `n:` attribute | `unknownMacro` | unchanged when no way registers it; known when every way registers it on its engine before the render; `possiblyUnknownMacro` when only some ways do, or a way registers tags the trace cannot read; the message names a registration made only after the render |
| Tag, provider, filter or function of the configured engine on a way rendering through a `Latte\Engine` of its own that does not register it | silent | `possiblyUnknownMacro` / `providerPossiblyUnavailable` / `possiblyUnknownFilter` when another way has it; `unknownMacro` / `providerUnavailable` / `unknownFilter` when no way has it |
| Dynamic include/extends target | `dynamicInclude` / `dynamicExtends` | unchanged |

## Call-site narrowing

Cross-file analysis (above) types every include/block edge from the target's own *declarations*
— a variable the target doesn't declare falls back to the includer's declared-wide type, and a
compound argument expression falls back to `mixed`. Call-site narrowing feeds the type PHPStan
has actually *proven at the call site* into the target's analyzed body instead, for exactly the
variables the target leaves undeclared:

```latte
{* includer *}
{if $user !== null}
	{include '_card.latte', user: $user, total: $order->getTotal()}
{/if}
```

If `_card.latte` doesn't declare `$user`, its body analyzes with `$user: User` (narrowed from
`User|null` by the surrounding `{if}`) instead of the wide declared type; `total` — a compound
expression, not a bare variable — analyzes with `$order->getTotal()`'s real inferred return type
instead of today's `mixed`.

**Per-variable declaration priority.** A target-declared variable — anything covered by its own
`{templateType}`, `{varType}`, `{parameters}`, or a typed block parameter — never takes a
captured type; only variables the target leaves undeclared do. `{parameters}` stays a closed
signature: narrowing never adds a variable to it, it only sharpens the *type* of a parameter
already in the signature using the call's real argument type instead of a generic classification.

### Opt-in flag

Narrowing is gated by `orisai.nette.latte.narrowing.enabled`, which requires `orisai.nette.latte.enabled`
(`LatteConfigurationCheck` rejects the flag on its own). The library default (`config/latte.neon`) ships it
**off**: off reproduces pre-narrowing behavior exactly (no anchors emitted, no collector captures, no
store reads or writes), because narrowing depends on a committed store (below) that a consumer
hasn't necessarily generated — a consumer that only turns on `.latte` analysis should get the safe,
declaration-only behavior, not an error or a crash from a store that was never produced.

```neon
parameters:
	orisai:
		nette:
			latte:
				enabled: true
				narrowing:
					enabled: true
					storePath: %currentWorkingDirectory%/phpstan-latte-store
```

### The committed store

Captured types live in a committed, generated slice directory at
`orisai.nette.latte.narrowing.storePath` — one PHP file per includer. It is versioned like a baseline
file: regenerated by normal analysis runs, committed alongside the change that moved it, conflicts
resolved by regeneration rather than merged by hand. The consumer-side lifecycle (plain runs until
the store settles, CI fails on a store change) is in the user guide's
[narrowing store lifecycle](../README.md#narrowing-store-lifecycle). There is no wrapper and no init
command: `LatteSiteScopeWriterRule` creates the directory with its first write.

`LatteSiteScopeWriterRule` reports every run which rewrote or removed at least one slice as one
non-ignorable `orisai.nette.latte.narrowingStoreChanged` error, on the first changed slice. It is the only
complete staleness check: a slice moves with PHP-side types too (a presenter property, a `{templateType}`
class, an upstream capture) while every includer sha still matches, so no comparison of recorded hashes
against template content can decide it — only "the analysis of this tree would rewrite the store" can. It is
non-ignorable because a baseline entry would silence a stale store for good. Only the coordinator writes:
`Rule<CollectedDataNode>` rules never run in workers.

The rule runs on every run because of what it tracks. With `reuseCollectedDataRuleErrors` (bleeding edge)
PHPStan reuses a `CollectedDataNode` rule's errors while its collected data and tracked values stay the
same — without running it, so without its writes. The rule tracks the slice directory
(`trackDirectoryDependency`) before writing, i.e. as the run found it, and after a write it also tracks one
written or removed slice file as the run left it. No store state matches both values, so a run which wrote
is never reused, and a reused run is one whose input would have written nothing. Without the second value
a store reverted by hand after a writing run would get the old error back on every run with nothing
rewritten; `NarrowingStoreRunsTest` pins both directions with the toggle on and off.

Each slice records its includer in an `INCLUDER` constant (ignored for shipmonk like `CAPTURES_HASH`).
After writing, the rule removes every slice whose recorded includer is not a file under
`%currentWorkingDirectory%` (`SiteScopeStore::pruneDeletedIncluders()`). The criterion is a fact on disk,
never "not analysed in this run", so a run over part of the paths or one restored from the result cache
cannot remove the slice of a template it merely did not see. The recorded path counts only when the slice's
file name is the one `SliceClassName` gives that path, so a copied or hand-edited file is never attributed
to another template. A slice written before the header existed is attributed through its first entry key;
one without entries records nothing and is removed only by a run whose normalised `%analysedPaths%` equal
`%analysedPathsFromConfig%` and which analysed at least one template without rewriting that file — every
live template's slice is rewritten with the header by such a run, so what is left belongs to a deleted
one. A template still on disk but moved out of `%paths%` keeps its slice; it is never read by an edge.

### Where captures are taken

An edge anchor is a statement `EdgeAnchorInjector` splices right before the include's own
statement, in the `latteMain_ctx{i}` clone of the context it records. A file include inside a
`{block}`/`{define}`/`{snippet}` body has that statement in the block's own method, so the anchor
goes there — one per context, since every clone visits the shared block method. Block params are
the union of the contexts' types (`DeclarationInjector::unionType()`: PHPStan's union of the parsed types,
`TypeDescriptionUnion`, so a member another one holds — `0` beside `int`, `\stdClass[]` beside `array<stdClass>` —
is not repeated, declared through `@phpstan-param` because it is the
analysis's union, not the author's, and PHPDoc style rules such as shipmonk's `nonNormalizedType` read
only `@param`), so such an anchor is emitted only when
every context declares the same type for each name it would record (the manifest, or every
provided name once explicit args are captured); otherwise the edge's per-context type already
beats anything the block scope could prove and the anchor is skipped — a missed capture, the safe
direction.

### One-run capture lag and convergence

A capture is born during analysis (a PHPStan Collector records the type proven at the edge) and
can only feed the *next* run's parse — nothing engine-level removes this lag. Editing a template
needs one further warm run to pick up its own new captures. For an include chain of
depth D, propagation is bounded by D+1 runs. Why more than one extra run (measured 2026-11-30,
`NarrowingConvergenceTest::testAnArgumentChainSettlesOneIncludePerRun`): the writer writes the store from the
captures of a run that parsed every template with the store as that run found it, so an includer whose own narrowing
the run changed captured its includes with its old types; its new captures come one run later, theirs another run
later. A chain A -> B -> C -> D handing on `$e->getMessage()`, `strlen($m)` changes the store on runs 1, 2 and 3 (3, 2
and 1 slices) and writes nothing on run 4. A fixpoint inside one run would need the writer (in the coordinator, after
the workers) to analyse the changed includers again with the new store, which PHPStan's finalizer cannot do; so the
writer states the bound instead: the tip of `narrowingStoreChanged` names at most `h + 1` more runs, `h` the longest
chain of file includes below a changed template (`TemplateEdgeIndex::outgoingSites()`, computed only on a run that
wrote), and says the number is not known where that chain passes a block include (its steps stay inside one file) or a
cycle — an upper bound, and in practice often fewer:
context resolution re-walks the whole include graph fresh each run, so narrowing that doesn't
depend on a previous hop's *captures* (only on its declarations) can travel several hops at
once; `NarrowingConvergenceTest` pins the bound on the fixture corpus. Runs stay
incremental throughout: every template depends on its own slice file and the slice files of its
transitive includers as plain file dependencies, so a changed slice re-analyses exactly its readers,
never a wholesale cache clear, wherever the store lives.

### Degradation direction

A missing store directory, a missing slice, or an entry whose `includerContentSha` no longer
matches the includer's current content is dropped for that variable — falling back to today's
declaration-derived (wider) type, never an error, never a crash.

Degradation is **not** one-directional, and an earlier version of this section wrongly said it was.
Widening to a narrower-but-still-typed value can ADD errors. Widening all the way to `mixed` HIDES
them: below level 9, mixed-type operations are not reported. So a lost capture
costs both directions — some findings appear, an unknown number are silently suppressed — which is
why the narrowing store is load-bearing rather than a pure optimisation.

## Access to runtime internals (`orisai.nette.latte.internalAccess`)

A compiled template's `$this` is Latte's generated `LatteTpl_*` runtime class, not your
presenter/control. Phase 1 doesn't model that boundary (phase 3 does), so `orisai.nette.latte.internalAccess`
flags every `$this->member` (method call or property fetch) that a template's own source literally
writes:

```latte
{if $this->getReferringTemplate()}
{$this->global->foo}
```

It does **not** fire for the `$this->...` calls the compiler itself generates for `{block}`,
`{define}`, `{include #x}`, `{snippet}`/`{snippetArea}`, or the standard
`UIRuntime::initialize()` prologue — those are recognized as compiler scaffolding by checking
whether the compiled node's template-mapped line + member name is literally present as `$this->
member` text in the template's own raw source, not by an allowlist of member names. Scaffolding
never appears as that literal text in the template source (it's synthesized by the compiler), so
it never matches and never warns.

The error is an ordinary ignorable/baselinable finding: every deliberate use of a Latte runtime
internal from template code is meant to surface once, get a conscious ignore/baseline entry (or
get removed), and any *new* use warns immediately instead of blending into normal template code.

The scaffolding itself is ignored by `config/latte.neon`, every entry `reportUnmatched: false`, so
a project on either line runs with PHPStan's default `reportUnmatchedIgnoredErrors` and never sees
an unmatched-ignore error. Latte 2's `prepare()` prologue `UIRuntime::initialize($this, $this->parentName,
$this->blocks)` — the runtime's layout lookup, reading the private `Template::$blocks` and writing `$parentName` by
reference — is dropped by `PrologEliminator` instead: at level max its `mixed` argument and `$parentName` write were
reported on every template. Latte 3 needs no entry of its own: its `Blocks`/`Source`/
`ContentType` template-class constants override the vendor `Template`'s, which shipmonk's vendor
usage provider counts as used, and 3.1's `$parentArgs` is declared on `Template`.
`RuntimeInternalsIgnoreSpawnTest` spawns each line's corpus with unmatched reporting on, with and
without the entries.

A spawned PHPStan runs from the library's own vendor directory, so it takes the library root as the
Composer project and reflects vendor classes through the composer file `COMPOSER` names. `ScratchProject`
sets `COMPOSER=composer.<profile>.json` for the spawn (`VendorDirectory::composerFile()`); without it the
spawn reflects vendor classes from the default `vendor/` — Latte 2.11 while Latte 3 runs — which is
where earlier Latte 3 ignore entries for those constants and `$parentArgs` came from
(`ScratchProjectVendorTest` pins it).

## Custom filters, functions and macros

Beyond the five built-in macro sets and Latte's stock filters/functions, an application registers
its own — a translation macro family (e.g. `h4kuna/gettext`), template-specific helpers, and
imperative `addFilter()` calls. Three channels are modeled:

- **Engine harvest** — construction-time registrations discovered by instantiating the application's
  real Latte engine and enumerating it (below).
- **Per-template customs** — Latte's own `{templateType C}` + `processParams()` mechanism, where
  `C`'s own tagged/attributed methods become filters/functions (below).
- **Render-time filters and functions** — `addFilter()`/`addFunction()` calls the renderer's PHP
  code makes on the template or its engine before rendering, read by the same render walk that records
  the template's variables and file (*Render-time filters and functions* below).
- **Render-time tags** — the same walk reads what a path installs on the engine it renders with
  (`TemplateEffects::tagRegistrations()`): Latte 2's `$latte->onCompile[] = function … { X::install($latte->getCompiler());
  $set->addMacro('name', …); }` (the closure body is read; any other handler opens the tag set), `X::install($engine->
  getCompiler())`, `addMacro('name', …)` on the engine or its compiler, and Latte 3's `addExtension(new X)` with the
  keys of `X::getTags()`, `getFilters()`, `getFunctions()` and `getProviders()` when each returns an array literal
  (an extension not overriding one declares none; anything else, or `addExtension($variable)`, opens those sets with
  `CallableFact::OPEN_UNREADABLE`). `X::install()`'s tags are its literal `addMacro()` names (and those of a
  `parent::install()` it calls). `addProvider('name', …)` registers a provider the same way (kept with the tags under
  `TemplateEffects::PROVIDER_PREFIX`). Registrations join per path like filters (`TemplateRegistry::TAG`), so a tag is
  known, maybe or late per way (`RenderTimeCustoms::availability()`), and `TagAvailabilityChecker` turns the
  compiler's `unknownMacro` into nothing, `possiblyUnknownMacro` or a late `unknownMacro`. The template still compiles
  with every engine-configured tag, and a render-time tag the compile does not know compiles as a passthrough, its
  arguments unchecked. A way through a `Latte\Engine` of its own (`RenderContextFact::isEngine()`) has only Latte's
  own core tags, filters and functions (`BareEngineCallables`) and what the way registers: the compile records the
  other tags it expanded (`CompileResult::getTagUses()`, by bare name), and those, the configured engine's filters and
  functions (`FilterRewriter::engineWayDiagnostic()`) and the `uiControl`/`uiPresenter` providers
  (`ProviderAvailabilityChecker::engineWayDiagnostics()`) are possibly missing where another way has them and missing
  where no way does.

### Engine harvest (global customs)

`CustomsHarvester` resolves a source in this order, degrading to an **empty harvest** (built-ins
only — today's behavior) whenever a step is unavailable, never erroring:

1. `orisai.nette.dic.containerLoader` (the loader the DI extension uses) — load the compiled container,
   `getByType(Nette\Bridges\ApplicationLatte\ILatteFactory::class)`, `create()`. `EngineSource` reads
   the same `orisai.nette.dic.containerLoader` option, so one loader serves both extensions.
2. `orisai.nette.latte.engineLoader` (optional, default `null`) — a PHP file path returning a bare
   `Latte\Engine` directly, for consumers without `nette/application` (mirrors PHPStan's own
   `symfony.consoleApplicationLoader` shape):
   ```neon
   parameters:
   	orisai:
   		nette:
   			latte:
   				engineLoader: %currentWorkingDirectory%/build/latte-engine-loader.php
   ```
3. Neither configured, or every step throws/returns the wrong shape → `HarvestedCustoms::empty()`.
   The extension stays correct with zero config either way.

Enumeration reads real vendor state, never re-implements it: filter names from
`Engine::getFilters()` with real callables resolved through `FilterExecutor`; functions via
reflection over `Engine`'s private function table; macros by running the engine's own `onCompile`
hooks against a throwaway `Compiler` and reading back `Compiler::getMacros()`. `addFilterLoader`
loaders cannot be enumerated; they are asked per name instead (*Loader-provided filters* below).

The harvest runs once per PHPStan process and is memoized; two harvests of the same state are
byte-identical (proven by a dedicated determinism test), which is what makes the salt in
*Invalidation* below meaningful.

### Latte 3 extension harvest

On Latte 3 the same two sources yield an engine whose customs live on its extensions.
`Latte3EngineReader` reads `Engine::getExtensions()` in registration order, the tag names from each
extension's `getTags()` keys (a later extension wins a name, as in `TemplateParser::addTags()`),
the static `getFilters()`/`getFunctions()`/`getProviders()` entries and the engine's feature flags
(read from `Engine`'s private `$features` as stored: 3.0 keys by the `Feature` constant's value,
3.1 by the enum case name). `HarvestedCustoms::fromExtensions()` carries them: the tag map reuses
the macro-name slot (`getMacroNames()`), and every generator tag parser also contributes the
`n:name`, `n:inner-name` and `n:tag-name` attributes Latte derives from it, recorded explicitly;
`getExtensions()`, `getFeatures()` and `getProviderTypes()` are new and empty for a Latte 2
harvest, whose salt is therefore unchanged. Filter loaders are invisible to `Engine::getFilters()`
and asked per name (*Loader-provided filters* below); Latte 3 has no function loaders, so functions
come from `getFunctions()` only.

The engine's content type and syntax (`setContentType()`, `setSyntax()`, private `Engine::$contentType` and
`$syntax`) are harvested too and applied to the compile engine, which parses with them, so a template's own
`{contentType}` and `{syntax}` still switch them as Latte lets them; both are in the harvest salt
(`HarvestedEngineSettingsSpawnTest`). On Latte 2 the content type (private `Engine::$contentType`) and the default
syntax of the engine's parser (`Parser::$defaultSyntax`) are harvested and applied to every Latte 2 parser and compiler
(`ConfiguredParser`: the compile, the declaration, fact and form-site scanners).

nette/application adds two extensions only at render time: up to 3.2 `TemplateFactory` adds
`UIExtension($control)` to an engine without one (3.3 leaves it to the DI extension's `LatteFactory`
setup, so an engine built without it has no `{link}` at runtime either), and `Template::setTranslator()`
adds `TranslatorExtension`. The reader appends `TranslatorExtension(null)`, and up to nette/application 3.2
`UIExtension(null)`, after the project's own extensions when the engine lacks them
(`PresenterTemplateCallablesParityTest` pins the factory on the installed release).

The compile then runs over the harvest instead of the fixed extension set: a fresh `Engine` (its
own `CoreExtension` and `SandboxExtension` stand for the project engine's), the harvested
extensions in the project's order, functions the project added directly with `addFunction()` (so
CoreExtension's `customFunctions` pass compiles their calls to `$this->global->fn->name(...)` like
the project's engine does), the harvested features copied as stored — strict types, strict parsing
and the rest follow the project's engine — and `AnalysisExtension` last. 3.1's
`Feature::ScopedLoopVariables` wraps every `{foreach}`/`n:foreach` in a
`try { $ʟ_fe_N = get_defined_vars(); unset(VARS); LOOP } finally { restore }` shell;
`ControlFlowEliminator` reduces it to the loop, so the analysis keeps the unscoped semantics (a
loop variable stays visible after the loop) — an approximation of the scoped runtime that never
reports on the shell itself. With nothing harvested
the fixed set stays: `UIExtension(null)`, `FormsExtension`, `CacheExtension` when nette/caching is
installed, `TranslatorExtension(null)`, strict types off on both lines. The filter/function tables
keep the fixed set's callables as the stock entries; harvested ones join as `HarvestedCustoms`,
and from an extension harvest an instance-bound `[$object, 'method']` array or a named-method
closure (`$this->method(...)`) resolves to that method with an instance dispatch, a plain-function
closure (`trim(...)`) to the function (Latte 2 harvests keep the static-only resolution).
`FunctionExecutor` hands the template only to a function whose first parameter's type prints
exactly as `Latte\Runtime\Template` (a nullable `?Template` does not count); such a harvested
function keeps the compiled call's leading `$this` (`FunctionTable::receivesTemplate()`), every
other one has it dropped.

`isLinkCurrent()`/`isModuleCurrent()` are registered only with a presenter — by `UIExtension` on Latte 3, by
nette/application's `TemplateFactory` on Latte 2 — which no harvest has; the function table of both lines therefore
always carries them as typed stand-ins (`Helpers::presenterIsLinkCurrent()`/`presenterIsModuleCurrent()`, the
`Component`/`Presenter` signatures). nette/application 3.2's `UIExtension` registers the `|absoluteUrl` filter the
same way, and the Latte 3 filter table carries `Helpers::absoluteUrl()` from nette/application 3.2 on
(`PresenterTemplateCallablesParityTest` runs the registrations on the installed release).

### Loader-provided filters

A filter name that neither the stock table, the harvest nor the template's `{templateType}` knows
goes to the harvested engine's filter loaders, the way the runtime asks them on the name's first
call. The engine reader hands `HarvestedCustoms` a `FilterLoaderProbe` (none when the engine has no
loaders, so without an engine loader this is a no-op); `FilterTable::resolveForTemplate()` asks it
on a miss and reflects the answered callable exactly like a harvested extension callable
(`resolveDefaultTarget()`: static, instance-bound or named-method; an anonymous closure is known but
untyped, `Helpers::untypedFilter()`), and a decline stays `orisai.nette.latte.unknownFilter`. Latte 3 asks
`FilterExecutor::__get()`, which consults the loaders in registration order (newest first) and
throws `LogicException` on a decline; the answered callable is read back from the executor's
`_static` because `__get()` wraps a FilterInfo-aware one. Latte 2's `__get()` only returns a lazy
closure that would call the filter itself, so the Latte 2 reader calls the loaders
`Engine::addFilterLoader()` wrapped (the `callback` of each wrapper closure in `_dynamic`, same
order); a bare `addFilter(null, ...)` dynamic filter computes the filtered value itself, is no
loader and is ignored. Case: both lines ask with the name as written, as the runtime does (a
filter name must start lowercase on Latte 3 or it parses as a constant). Latte 3 is case-sensitive
and stops there. Latte 2 files a loaded filter under its lowercase name, so a spelling the loaders
decline is asked once more, in lowercase only (`FilterLoaderProbe`'s `$lowercaseFallback`): at
runtime that spelling works only once another spelling has loaded the filter (and throws while
none has), an order the analysis cannot know, so it types it. The fallback is one-way — no other
spelling is tried: when the loaders answer only `formatDyn`, a written `{$s|formatdyn}` stays
`orisai.nette.latte.unknownFilter`, although at runtime it works once `{$s|formatDyn}` has loaded the
filter. Answers are memoised per written name for the process.

Limitation (Latte 2): a loader filter used only as a block filter (`{block|name}`) goes through
`filterContent()`, which on Latte 2 never asks the loaders, so it works at runtime only when an
earlier `{$x|name}` loaded it; the analysis types it either way.

The answers are part of the harvest salt: `CustomsHarvester` scans the analysed templates
(`LatteUniverse`) for every identifier after a `|` (`FilterNameScan`, a superset of the filter
names), asks the probe for those the static filters lack, and `HarvestedCustoms::withLoaderFilters()`
adds a `loaderFilter` line per answered name with the callable's descriptor and its declaring file's
`sha1_file()` (a closure's file and lines). A loader that starts or stops answering a name the
templates use therefore changes both the result-cache meta and the compile-cache key; the same
memoised probe serves the analysis, so the salt and the findings agree. When the scan fails (a
template outside the project root makes `LatteUniverse::files()` throw) the loaders are dropped
instead - their filters report unknown rather than risk a stale cache - and `dumpLatteCustoms()`
shows a `harvest note:` saying so. `dumpLatteCustoms()` lists
those names under `loader filters:` when the engine has loaders.

### Render-time filters and functions

`$template->addFilter()` delegates to the template's engine, so a filter PHP code registers on the
template, on `$template->getLatte()` or on a local holding either is an engine filter for that render:
known in the rendered template and in everything the engine renders for it — its `{include}`,
`{import}`, `{embed}` and `{layout}`/`{extends}` targets and the auto-layout.

`addFunction()` follows every rule below exactly as `addFilter()` does — receivers, callables, stubs,
merge, open sets, propagation and invalidation; its facts are `PhpRenderFacts::getFunctions()`. A
render-time function is compiled by none of the analysis engines, so its call stays a literal function call
in the generated code, which `FilterRewriter` rewrites when `FunctionTable::resolveForTemplate()` knows the
name; a registered name shadows a PHP function of the same name, as it does at runtime once Latte compiles
it as a registered function. A function taking the template as its first parameter (Latte 3's
`FunctionExecutor` passes it in) is checked without it. Every supported Latte line has `Engine::addFunction()`
(Latte 2 since 2.6; the supported Latte 2 line is 2.11).

**Harvest — the class-wide registrations.** The class-wide `filters`, `functions`, their open sites, the
`assignments` and the render sites come from the path trace ([tracing.md](tracing.md#the-latte-domain)), not from a
walk of their own: every effect a path applies to a template object of the renderer — its own template, the one a
`createTemplate()` override builds, a local holding one, a fresh one, the engine of any of them, but not an engine of
its own — is also applied to the path's `anywhere` registry (`TemplateTraceState::ANYWHERE`, seeded with what the
`createTemplate()` override registers). The registries of the paths returning from one way into the class — an
action, a render method, a method called from outside, a method no lifecycle path calls — join as every path does
(a registration one path lacks is `maybe`); a way leaving by a throw, an exit or an abort renders nothing and does
not count. Across the ways a registration is `happens` when one way always makes it: a renderer whose render the
trace does not see is rendered after one of them. Every statement the trace reads counts, so a registration in a
helper called conditionally is `maybe`, one in a followed vendor body, a foreign body or a closure handed to a call
counts like the others, and a template handed to code the trace does not read opens the set
(`CallableFact::OPEN_UNREAD_CALL`, `OPEN_STORED`, …) as it does in the render contexts. Within one path a later
registration of a name replaces the earlier one, as Latte's `addFilter()` does. The sites are every statement any
path applied the registration at. A statement in a `try`, `catch` or `finally` block is read where its paths run: a
registration in a `try` body with a `catch` is `maybe`, because the path through the `catch` lacks it. The result is
`PhpRenderFacts`' `filters` (one `CallableFact` per name) and `hasOpenFilterSet`, persisted with the facts
(`PhpFactsCache::FORMAT_VERSION` 31).

**Callables** (`TemplateRecognizer::classifyFilterCallable()`), all resolved through PHPStan reflection, never runtime
autoloading:

| shape | recorded as |
| --- | --- |
| `[Foo::class, 'm']`, `['Foo', 'm']`, `'Foo::m'`, `Foo::m(...)` | `static Foo::m` — a public static method |
| `[$this, 'm']`, `[$this->prop, 'm']`, `$obj->m(...)`, `[new Foo, 'm']` | `instance Foo::m` — a public method, dispatched as `Helpers::templateTypeInstance(Foo::class)->m()` |
| `'trim'`, `trim(...)` | `function trim` |
| an object with `__invoke()` | `instance Foo::__invoke` |
| a closure, an arrow function, a non-public method | `stub` — see below |
| anything else (a variable, a call result, a missing method, an instance method in static form) | `untyped` |

`self`/`static`/`parent` resolve against the class whose code holds the call, `$this` against the entry
class. A public method is called directly, so PHPStan checks the real method — its PHPDoc included —
and records the template's dependency on the declaring file itself. A first parameter typed
`Latte\Runtime\FilterInfo` makes the filter content-aware, as for harvested filters. The declaring file
of every resolved method or function joins the facts' read set.

**Stubs** (`FilterClosureStub`). A callable no template can call — an anonymous function, a private or
protected method — is replaced by a closure printed from its declaration's native signature, with a body
returning the declared type through a `@var` over `Helpers::untypedFilter()` (`void` returns nothing,
`never` throws, no return type returns `mixed`): the call's arguments are checked and its result is
typed, while nothing of the real body is analysed in the template. `self`/`static`/`parent` in a type
resolve to the declaring class (`static` widened to it); a parameter default is kept when it is a
literal, an array of literals or a public class constant, and any other default — or a type the printer
cannot qualify — leaves the filter untyped. PHPDoc types of a closure are not read. The stub source is
part of the facts, so its signature is part of the facts' hash; `AnalysisPipeline` parses each source
once and `FilterRewriter` gives every call site its own copy on the call's line.

**Merge.** A name registered twice with the same callable keeps it; with two different callables —
two branches, two methods, two renderers of one template — it keeps both as variants
(`CallableFact::mergedWith()`, `getVariants()`), since no order between those registrations is provable, each
variant with the renderers registering it (`RenderTimeCustoms` tags a fact with its context's label,
`renderedBy()`). A method two classes reach through one trait is the same callable: facts carry the declaration
they run (`file:line`), and the merge keeps the target first by name, so the class an error names does
not depend on the order of the renderers. `FilterRewriter` turns a call of a name with variants into one call per
variant, the arguments evaluated once into `$ʟ_fv*` temporaries, joined by `Helpers::oneOf()` (the union of their
results); each call carries the renderers of its variant, and `LatteProvenanceTipRule` names them in the tip
(`Generated by the |shout filter as action 'read' of DownloadPresenter registers it.`). An error is PHPStan's own,
with its own identifier: it is certain for the renderers the tip names, which register that callable. Latte 2 files
filters under their lowercase name (`RenderTimeCallableSet`), so two spellings differing in case merge the
same way there; Latte 3 keeps them apart, and a spelling differing only in case reports
`orisai.nette.latte.filterCaseMismatch` naming the registered one.

**Paths.** Which registrations reach a template depends on the path rendering it, so besides the class-wide
`filters`/`functions` above the facts carry the renders of the class, path by path (`getRenderContexts()`,
`RenderContextFact`, built by `RenderContextTracer` on the tracing core, [tracing.md](tracing.md)): each observed
render of a template object — a presenter's own template sent at the end of an action's path, or an explicit
`render()`/`renderToString()` — with a label naming the path (`action 'b' of App\FooPresenter (view 'a')`,
`App\FooControl::render()`), the view and file it renders when known, every filter and function registered on that
object at that moment (`always`, or `maybe` with the reason a joined way lacks it: a branch, a loop, a `catch`, a
signal handler, a method no lifecycle path calls), the openings, and the names the path registers on it only after the
render. This reverses the earlier rule that a conditional registration makes the name known: a registration on some
paths only is a possibly-undefined name, reported with the weaker identifier, never silenced. Contexts carry no lines,
so a line shift leaves the facts a template tracks unchanged.

**Open sets.** A dynamic name (`addFilter($name, …)`, `addFunction($name, …)`, Latte 2's
`addFilter(null, …)`) or an `addFilterLoader()` on such a receiver can register any name, so the facts
record the site opening the filter or function set (`getOpenFilterSites()`/`getOpenFunctionSites()`,
with the reason). An otherwise unknown name in a template the renderer reaches is then not certainly
missing, and not known either: `FilterRewriter` reports `orisai.nette.latte.possiblyUnknownFilter` /
`orisai.nette.latte.possiblyUnknownFunction` instead of `unknownFilter` / PHPStan's `function.notFound`,
naming the first opener by its renderer and registering method (sorted by renderer, method and reason) — the
call itself is typed through the
`Helpers::unknownFilter()` stand-in like an unknown one. A function call is only claimed when PHPStan
knows no function of that name (`RenderTimeCustoms::functionExists()`), so `strlen()` stays PHP's.
A name no template can write (not `[a-z_]\w*`) is ignored.

**Per template** (`RenderTimeCustoms`). The renderers reaching a template are its own discovery
records plus those of every template above it, transitively along the non-discovery incoming edges
(`TemplateNeighbourhood::renderingRecordsReaching()`, the same upward walk as `ancestors()`, keeping each record's
kind, view and carrying template): an included partial or a layout knows the registrations of every renderer of every
includer. Only qualifying facts count. Per record, the renderer's contexts that may render the carrying template are
selected (`RenderContextSelection`): of the record's view (a context of an unknown view qualifies), rendering the
carrying file, a file the walk cannot name, or — for a formula record — the view's convention template; a layout
record takes every context of the view. When none qualifies, the template objects other than its own that the
renderer hands on at the end of a path count instead (`getEndContexts()`, [tracing.md](tracing.md#the-latte-domain)):
a template a presenter builds in an action, sets the file of and hands to code its trace does not read (a response
whose `send()` is not read, stored in a property) counts in that file with what the action's paths registered on it, the set open for
the hand-over. A presenter no path of which sends a template (every one redirects) renders no view and no layout and does not count
at all (`RenderContextSelection::rendersNoView()`); a record of a presenter no path of which renders its template (a
view whose action ends the request in `beforeRender()`, while another action renders the same file as a string)
counts only when no rendered way reaches the template, as a template above does. When none of those qualifies either, no path of the renderer renders
the template: it exists
by convention (a view whose action changes the view, a `setFile()` after a redirect) and only a caller outside the
lifecycle may render it, so the renderer counts with its class-wide registrations, each `maybe` with the reason
`elsewhere, as no lifecycle path of X renders this template` — possibly unknown, never certainly, the level of the
other templates no known renderer reaches. A renderer whose methods no path calls change the view or the own
template's file (`getRenderTargetOpeners()`) may make any path render what they set, so there every context counts;
a renderer without any context (a control that renders only in a vendor base class) counts with the class-wide
registrations (`maybe` for a conditional one). Over the selected contexts a
name is known when every context registers it `always`; registered by some only, or `maybe` in one, it is known for
typing (the callables merged) and carries a witness — `it is registered when A renders this template, but not when B
does`, or `A registers it only <reason>` — which `FilterRewriter` reports as `possiblyUnknownFilter` /
`possiblyUnknownFunction` unless the name resolves without the render-time set (`{templateType}` customs, the engine,
a loader, a PHP function). A name no context registers before the render but one does after it is reported
`unknownFilter` naming that render. Witnesses are picked from contexts sorted by renderer and label, never by walk
order. `FilterTable::resolveForTemplate()` consults the render-time set after the `{templateType}` customs (which
`processParams()` registers later, at render) and before the harvested engine and stock filters (a later
`addFilter()` replaces an earlier one of the same name) and the filter loaders. The links come from the discovery
store, so the channel needs `orisai.nette.latte.discovery.enabled`; with discovery off it is empty.

**Invalidation.** A message never names a line of the renderer: the template tracks the facts without
sites, so a line shift re-analyses only the renderer, and a line in the message would stay stale warm while a
cold run moved it (`RenderTimeFilterInvalidationTest::testLineShiftAboveADynamicRegistrationKeepsTheMessage`).
A template already tracks the siteless render facts of every renderer in its include
component (`LatteDependencyRule`, `LatteRenderFactsValueExtension::sitelessKey()`), a superset of the
renderers reaching it, so a changed registration, a changed closure signature or a changed declaration
behind a stub re-analyses the component's templates; the facts' read set holds the registering file and
the callable's declaring file. A public method or function referenced directly is a PHPStan dependency
of the template file as well. `RenderTimeFilterInvalidationTest` pins each edit with cold == warm and the
exact set of re-analysed files, `RenderTimePathInvalidationTest` the path-dependent ones (a view change in another
action, a registration moved across the render, a terminator in front of a registration, a line shift);
`RenderTimeCustomsWorkerAgreementTest` pins a single-process run against spawned workers (identical findings, and a
warm run re-analysing nothing).

### Typed filters and functions

Harvested filter/function names join the existing filter-rewrite table with **real, reflected
signatures** — a call through a harvested name checks its arguments against the actual PHP
callable, exactly like a built-in. `orisai.nette.latte.unknownFilter` (and PHPStan's native `function.notFound`
for functions) stop firing for harvested names; an unrecognized name still reports as before. (Tag
*name* collisions — a harvested macro sharing a built-in's tag name — are a separate, macro-level
concern; see *Native macros* below.)

### Case-mismatch diagnostics (`orisai.nette.latte.filterCaseMismatch` / `orisai.nette.latte.functionCaseMismatch`)

Latte 2.11 resolves filter and function names **case-insensitively** —
`{$x|Upper}` and `{$x|upper}` are the same call. Latte 3 made resolution **case-sensitive**: a
spelling that doesn't exactly match the registered name throws a `LogicException` at render time,
invisible to static analysis without a purpose-built check. A dedicated token scan compares every
called spelling against the registered one (built-ins and harvested names alike) and reports when
they differ:

```latte
{$x|Webalize}     {* registered as webalize — flagged *}
{MyHelper($x)}    {* registered as myHelper — flagged *}
```

> Latte filter 'Webalize' differs in case from the registered 'webalize' - Latte 2.x resolves this
> case-insensitively, but Latte 3 makes filter resolution case-sensitive and will break on upgrade.

The scan runs on Latte 2 only (`LatteCompiler`). On Latte 3 the filter and function tables are
case-sensitive (`FilterTable`/`FunctionTable` built with `$caseSensitive`): next to each entry they
keep every registered spelling — the stock names, the bridge entries, the harvested names — and a
`{templateType}` entry matches its method name only; a loader is asked with the name as written
anyway. A call matches a registered spelling only. A spelling that differs in case alone
(`{$s|upPer}`, `{=cLamp(1, 2, 3)}` on 3.1) is reported by `FilterRewriter` with the same identifiers,
naming the registered spelling, and typed through the `Helpers::unknownFilter()` stand-in like an
unknown name:

> Latte filter 'upPer' differs in case from the registered 'upper' - Latte 3 resolves filter names
> case-sensitively.

Latte 3.0 still resolves a function spelled in another case in its `customFunctionsPass`, with a
compile warning that carries no line, and compiles the registered spelling: `Latte3Compiler` turns the
warning into `orisai.nette.latte.functionCaseMismatch` ("… - Latte 3.0 resolves it with a warning,
Latte 3.1 does not resolve it.") on the call's line, read from the node tree before the pass, and the
call keeps the registered function's signature. Probed on 3.0.26 and 3.1.6: a mis-cased filter throws
`LogicException` at render time on both, a mis-cased function is an undefined PHP function on 3.1. A
mis-cased tag (`{IF}…{/IF}`) is `orisai.nette.latte.unknownMacro`; a name after `|` which starts
uppercase (`{$s|Upper}`) is no filter call on Latte 3 (see *Loader-provided filters* above).

Latte's own `Defaults` deliberately double-registers some names under two valid spellings
(`dataStream`/`datastream`, `stripTags`/`striptags`, `breakLines`/`breaklines`,
`replaceRe`/`replaceRE`) — the scanner drops any lowercase key with more than one distinct
registered spelling rather than guessing, so it never false-positives against either equally-valid
form. The scan reads only `Latte\Token::MACRO_TAG` text — a filter/function name written exclusively
inside an `n:attribute` expression (`n:if="$x|upper"`-style) is not scanned; see *Known
limitations*.

### Native macros

Harvested macro sets install into the compiler alongside the five built-ins, deduplicated by class
— the five built-in classes themselves are protected, so a harvested set never reinstalls or
shadows any of them. Everything else — e.g. `h4kuna\Gettext\Macros\Gettext` — compiles through its
**real** macro code instead of falling through to the unknown-macro passthrough retry:

```latte
{_'Hello'}       {* compiles to a real gettext('Hello') call, not a Core-translate passthrough *}
{ng_ 'one item', 'many items', $count}
```

This matches runtime exactly: an application registering `Gettext` after `CoreMacros` on the same
compiler (from an `onCompile` hook) already has Latte's own name-collision handling shadow
`CoreMacros`' `_` (translate) with `Gettext`'s `_` (raw `gettext()`) — the harvest reproduces that
shadowing via Latte's own mechanism, not a special case.

A consequence, by design: the real compiled calls are analysed. A project that forbids
`gettext()` (e.g. with a function-call denial rule) sees one finding per translated string in
every template using the macro family — findings the passthrough shape never produced. They are
true positives; baseline them as a migration backlog rather than ignoring the identifier.

### Vendor error containment and `orisai.nette.latte.deprecated`

Vendor Latte code calls `trigger_error()` at 30 sites total, 22 of them reachable from a
compile-only invocation (deprecations, its own dormant case-mismatch checks, …). Left alone these
leak as raw PHP warning text on stdout
during cold/invalidated-cache runs, because PHPStan's result-cache machinery
(`ResultCacheManager`/`ExportedNodeFetcher`) invokes the routing parser outside its own
error-collecting handler. A scoped `set_error_handler` — installed and restored per call, never
chained to any ambient handler — wraps every vendor invocation this extension makes: template
compilation, engine construction/enumeration during harvest, and harvested macro-set installation.

`E_USER_DEPRECATED` captured during compilation becomes an ordinary `orisai.nette.latte.deprecated` finding at
the compiler's current line (falling back to line 1 when no position is available); every other
captured severity is silently dropped — vendor-internal noise, not a report. The one deprecation
class plausible in ordinary templates is `n:ifcontent` on a void/self-closing element.

### Provenance tips

Two decorators wrap every PHPStan rule (`registry!` in `config/latte.neon`, fix stripping innermost).
`LatteFixStrippingRule` drops the fix payload (`fixNode()`) of an error on a template file, and of an error whose
fix would write into one: a template is analysed as its compiled PHP, which has no token stream to print a fix
into (PHPStan's format-preserving printer crashes on it) and whose code is not the `.latte` source a fix would have
to change. `LatteProvenanceTipRule` appends to an error on a template file the tip below, naming the filter, function
or macro whose generated code the error is about, with the renderers registering a filter variant where they
differ. Both return the rule's result untouched when it is empty, the case of nearly every call (about 10 M per
analysis of an application, [profile of 2026-11-27](profile-2026-11-27.md)), and `LatteRuleDecoratorsCostTest` pins
that they then ask nothing of the scope.

An error on macro- or filter-generated code reports at the `.latte` line, but that line shows the
*tag*, not the generated call the error is actually about. A tip names the origin:

- **Filters** — node-precise (the rewrite step tags the exact node it builds):
  `Generated by the |webalize filter.`
- **Macros** — line-precise with column, from the fact extractor's own tokenization (pairing an
  error to one specific macro on a multi-macro line isn't possible — emissions only carry a line
  marker, not a per-macro one — so every macro on the line is listed, honestly, rather than
  guessed):
  - one macro on the line: `Generated by the {_} macro at column 5.`
  - several: `Generated by a macro on this line: {_} at column 3, {ng_} at column 20.`
- **Functions** — never tipped; the developer wrote the call directly.
- **`orisai.nette.latte.debugDump`** findings (below) are never tipped either, for the same reason — a debug
  dump is a diagnostic the developer wrote directly, not generated code.

A provenance tip **combines with**, never replaces, a tip the underlying rule already set (PHPStan
renders each as its own 💡 line). Tips are baseline/ignore-**invisible** — matching is message and
path only — so adding or wording a tip never ripples the baseline.

### Per-template customs (`{templateType}`'s own filters and functions)

Latte 2.11's `Engine::processParams()` is modeled faithfully, not invented: when an object (rather
than a plain array) is passed to `render()`, its own public methods tagged `@filter`/`@function` in
the docblock — or, only when PHP ≥ 8.0, attributed `#[Latte\Attributes\TemplateFilter]`/
`#[TemplateFunction]` — register as filters/functions for that render. A template declaring
`{templateType C}` gets `C`'s qualifying methods as per-template customs, typed with the method's
own real signature:

```php
final class MyTemplate
{
	/** @filter */
	public function myTplFilter(int $a): string { ... }

	/** @function */
	public function myTplFunction(int $a): string { ... }
}
```

```latte
{templateType MyTemplate}
{$value|myTplFilter}
{myTplFunction($value)}
```

Qualification mirrors the vendor condition exactly, verified against the real engine, not assumed:
`getMethods(ReflectionMethod::IS_PUBLIC)` — a **public static** method qualifies too — and the tag
check is a bare substring search (a docblock merely containing `@filterish` counts, same as
vendor's `strpos`). The attribute channel is honored only when PHPStan's configured `phpVersion` is
`80000` or above — below that only the docblock form is live, matching what actually runs at
render time on PHP 7.

**Scoping — a deliberate, strict divergence from runtime.** At real runtime,
`Engine::processParams()` mutates the *shared* engine: after a template first renders, its
`{templateType}`-declared filters/functions can silently leak into every *other* template rendered
afterward, in an order that depends on which template happens to render first — the same
order-dependence landmine as the imperative `addFilter()` sites. This pipeline never models that
leak. A per-template custom is visible only to templates whose own `{templateType}` is the exact
declaring class (and that file's include-context clones) — an unrelated template calling the same
name still reports `orisai.nette.latte.unknownFilter`/"function not found", even though the real runtime might
have accidentally made it work depending on render order. This is the documented recommendation
for new code: never rely on the runtime leak, declare `{templateType}` on every template that needs
a custom.

**Latte 3.** The mechanism stays: Latte 3.0 keeps `Engine::processParams()` (the docblock tags
raise a deprecation notice but still register, attributes are always read), 3.1 moves it to
`Helpers::resolveParams()`/`inspectParamsClass()`, which reads the attributes only.
`TemplateTypeCustoms` models the installed line; `ProcessParamsQualificationParityTest` pins the
model against the real registration on every line.

**Invalidation.** Every `.latte` file gets a direct dependency edge to every `{templateType}` class
reachable *anywhere* in its own transitive include graph (`{include}`/`{layout}`/`{extends}`/
`{embed}`/`{import}`, cycle-safe) — not only a class the file declares itself. PHPStan's own
dependency propagation is single-hop from a file whose content genuinely changed, so without this
direct edge an includer three hops from the declaring class would stay stale after a docblock-tag
edit; the direct edge makes a signature/docblock change on `C` reach every consumer at any include
depth, in one run.

### `dumpLatteCustoms()` — debug dump helper

Joins the existing `dumpLatteIncluders()`/`dumpLatteVarOrigin()` debug family
(`src/Latte/Testing/`) — a no-op function whose bare `{do ...()}` call is intercepted by a
rule and turned into a non-ignorable, always-reported finding (never baselined — it's a
developer-invoked dump, not a real error):

```latte
{do dumpLatteCustoms()}
```

prints the harvested **global** filters/functions/macros (orig-case spelling appended where it
differs from the lowercase key, e.g. `escapecss (escapeCss)`; a name that's already all-lowercase,
like `webalize`, renders bare) or the explicit
`no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)` state, followed by the
**current template's** own `{templateType}`-declared filter/function entries with their declaring
class — or `(none)` for each when there's nothing to show.

### Invalidation (harvest salt)

The global harvest feeds analysis facts, so it participates in both cache contracts that read the
compiled/analysed result back. `HarvestedCustoms::getSaltHash()` folds filters, functions and
macros into one hash:

- Filters/functions salt by name plus a callable identity descriptor (`Class::method`, or a
  closure's `file:startLine-endLine`).
- Macros salt by name plus the *providing class* plus a content hash (`sha1_file`) of that class's
  declaring file — not the tag name alone. Name-only salting would miss a same-name macro-set CODE
  change (a class swap, an edited `install()`/`nodeOpened()` body): `LatteCodeVersion` (the
  extension's own files-plus-composer-versions digest) only tracks first-party/`latte`/`nette`
  packages, never third-party macro providers (e.g. `h4kuna/gettext`), so nothing
  else would ever notice. The file-content-hash approach is deliberately structural rather than a
  composer-slice addition: it covers *any* provider package without maintaining a list, and it
  reacts to the thing that actually matters (the generated code changed), not a proxy for it (the
  package version bumped).

Two independent caches consume this salt:

- **PHPStan's own result cache** — every analysed template tracks the `harvest` value of
  `LatteTemplateValueExtension` (declared by `LatteDependencyRule`), valued by this salt: any harvest
  change (a config edit, a factory change, a `latte/latte`/`nette/application` update that changes what
  gets enumerated) re-analyses every `.latte` file and no PHP file.
- **`LatteCompiler`'s own compile cache** (`LatteAnalysisCache`, keyed under `LatteCodeVersion`) —
  the cached `CompileResult` bakes in harvest-dependent shapes (native macros vs. passthrough,
  `orisai.nette.latte.unknownMacro`, case-mismatch diagnostics), so `compile()`'s content-addressed key is
  `sha1($source) . '|' . $className . '|' . $harvestSalt`, not just source+class name. Without the
  salt in this key, a harvest change would invalidate PHPStan's result cache (forcing
  re-analysis) but the re-analysis would still read the STALE compiled PHP back out of this cache,
  silently keeping the old harvest's shape indefinitely — exactly the failure mode an application
  hits when it deregisters a macro extension.

A Latte 3 harvest adds one line per extension, one per feature flag and one per provider. An
extension's generated code lives in its node classes as much as in the extension, so its line
identifies the code, not the class: an extension declared inside an installed Composer package
(`ProjectInstalledVersions::packageContaining()`, the root package excluded) by that package's name,
version and reference; a first-party extension by the relative path and `sha1_file()` of every
`*.php` file under its class's directory, recursively — so an edited node class beside or below the
extension changes the salt even when no class or tag name does (`ExtensionSourceSalt`, applied by
`CustomsHarvester` through `HarvestedCustoms::withExtensionSources()`). The walk leaves out
PHPStan's `%tmpDir%`, the discovery and narrowing stores (`discovery.storePath`,
`narrowing.storePath`, rewritten by every run), installed package roots, Composer vendor directories
(a `composer/installed.json` inside) and a `composer` directory itself, dot-directories, symlinked
directories and nested projects (a `composer.json` of their own). When the extension's directory is
the project root (`%currentWorkingDirectory%`) or holds the `%tmpDir%`, or the walk passes
`ExtensionSourceSalt::MAX_FILES` (5000) `*.php` files (other files are not counted, so a tree heavy
in non-PHP files is still walked in full), the extension is salted shallowly: only its own
directory's `*.php` files, with a `harvest note:` line in `dumpLatteCustoms()`. Limitation: node
classes of such an extension in subdirectories do not invalidate the analysis — declare extensions
in a directory of their own. An unreadable directory in the walk is salted as `<path> unreadable`
(so a permission flip changes the salt), skipped, and reported once as
`orisai.nette.latte.customsHarvest` on line 1 of the analysed universe's first template (sorted, the
same file on every worker and run; `HarvestProblemReporter`) and as a `harvest problem:` dump line —
the harvest itself is kept. The reported path is relative to `%currentWorkingDirectory%` when it
lies inside it, so the message is stable in a baseline. A run which does not analyse that first
template (a partial run over some paths) carries the dump line but not the finding.

The Latte 3 compile joins `LatteAnalysisCache` under
`Latte3Adapter::compile()` with the key `sha1($source)|$className|$relativePath|$engineSalt|
$discoverySalt|$family|Latte3Adapter`, where `$engineSalt` is the harvest salt for an extension
harvest and, for the fixed set, a constant plus whether nette/caching (its `CacheExtension`) is
installed; the entry holds the `CompileResult` and the resolved facts.

A harvester with nothing configured and no harvester wired at all produce byte-identical salts
(both `HarvestedCustoms::empty()`) — wiring the harvester service by itself never causes spurious
invalidation in either cache. Per-template customs use the separate direct dependency edge
described above, not this salt.

`LatteCodeVersion` digests every `.php` file under the packages listed in
`LatteCodeVersion::SALTED_PACKAGES` (`src/Latte/`, the component shape vocabulary `src/Component/Shape/` and the
nette/component-model tables `src/Component/Model/` the component tree reads, the tracing
core `trace/src/` (`OriPhpstan\Trace`) and the Nette lifecycle model `src/NetteTracing/`, which shape the persisted render facts, and the
`src/Configuration/` base and `src/Support/`)
plus the installed `phpstan/phpstan`, `latte/latte`, `nette/application`, `nette/forms` and `nette/caching`
(`absent` when not installed; its bridge prints the Latte 3 `{cache}` code) versions.
Every area the Latte code can load must be listed, or its bug fixes never invalidate those entries;
`CodeVersionSaltReachTest` derives that set from the class references in `src/` (code and PHPDoc, transitively) and
fails on an area missing from the salt. A consumer outside Latte that writes entries of its own salts their keys
itself: the bridge's `FormMacroCollector` appends `LatteFormsCodeVersion` (the digest of every area the bridge can
load, `src/LatteForms/` included) to its node id, so Latte names no bridge directory. A listed directory that does not exist throws rather than hashing to an empty digest
(`SourceTreeDigest`), so a rename cannot silently drop it from the salt.

### `dumpLatteRenderFacts()` — PHP-side render facts dump

The fourth member of the debug family is the introspection window over the PHP-side fact
extraction (`OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler`): what the trace records about
one class's template usage. The argument must be a `::class` constant:

```latte
{do dumpLatteRenderFacts(\Acme\SomeModule\SomePresenter::class)}
```

Unlike the three template-centric dumps, this one fires from **any analyzed context** — the facts
describe a PHP class, not the hosting template, so the call can sit in the presenter's own PHP
file (via the fully qualified function name) with no scratch template needed.

The dump lists the facts by domain, one line each:

- the resolved **template class** with its provenance channel (`phpdoc`, `createTemplate`, `new`,
  `factoryStatic`, `genericBinding`, `factoryDefault`, `templateFloor`) and certainty,
- **template class candidates** — every observed candidate as `class (channel, certainty)` plus
  its observation lines (`@ 12, 30`), in the order of the class chain and of the bodies the trace ran; the block only
  appears when at
  least one candidate was observed (the fallback rungs `factoryDefault`/`templateFloor` are
  definitional, never observed candidates),
- **assignments** — `$var: type (certainty) @ file:line` per template variable, every recorded
  site,
- **setFile targets** — kind (`literal` with the resolved path, `convention`, `opaque`) plus
  certainty and site,
- **render sites** — `render()`/`renderToString()` calls the path trace observes: site plus the file argument when it
  resolves to one literal (a method returning a literal included), `(file arg, non-literal)` or `(no file arg)`,
- **filters** — only when the class registers any: `name: kind target (certainty) @ file:line` per
  filter (a stub prints its kind only), the header marked `(open: …)` for a dynamic name or a filter
  loader,
- **render contexts** — only when the class has any: one line per traced render, `label -> 'file'`, `label -> view v`
  (the view's convention template) or `label -> file unknown`, followed by the filters and functions registered at
  that moment (`(maybe: reason)` for one not every joined way registers, `(only after the render)`) and the openings;
  the header names the render-target openers (methods no path calls that set the view or the file).

An unknown class, a class reflection knows but has no source file for (`class has no analyzable
file` — runtime-defined classes; phpstorm-stubs-backed built-ins carry a stub file and report as
non-qualifying instead) and a class that does not qualify for extraction (no template surface, no
trusted `createTemplate()` call under `the first-party paths (the configured `paths`)`) each report their own explicit text instead
of an empty dump. Facts are read through `PhpFactsCache` — the read-set-validated persistence
layer — so repeated dumps of an unchanged class cost one extraction.

Two parameters feed the extraction (`config/latte.neon`): the first-party paths (the configured `paths`, `orisai.trace.projectPaths`) bound qualification and call-following to first-party code, and
`orisai.nette.latte.templateFactoryContainerLoader` (default `null`; it may point at the same file as
`orisai.nette.dic.containerLoader`) supplies the `factoryDefault` rung of the template-class resolution ladder.

## Template-class pairing

The first PHP-side diagnostics of the bridge: the render facts above record every observed
template-class candidate per class, and a per-run judge (`PairingJudge`) turns them into a
verdict — the resolved primary pairing plus conflict/opaque findings. Verdicts are computed
fresh every run and never persisted: subtype judgments reflect over candidate class
hierarchies — files outside the walk's read-set — so per-run judging means no cache can ever go
stale over them.

### Channels

Class-level channels describe *the* template class of the class:

- **Runtime-authoritative** (creation decides): `convention` — the `::class` return of the
  class's own resolved `getTemplateClass()`/`formatTemplateClass()` hook; `new` — the class's
  own `createTemplate()` override's creation (a direct `return new X` or its trusted factory
  call).
- **Declaration-side**: `phpdoc` — the `@property`/`@property-read` override on `$template`;
  `genericBinding` — the reflection-resolved template surface (a generic `@extends Base<X>`
  argument included). A surface nette/application's own classes declare (`NetteModel::MODELLED_CLASSES`) is the
  `templateFloor`, not a binding; one any other class declares, a library's base control too, is a binding. A
  `createTemplate()` a class inherits from outside `firstPartyPaths` and the Nette model does not claim is followed for
  its `new` and trusted factory calls (`parent::createTemplate(X::class)` included), its file in the read set
  ([tracing.md](tracing.md#vendor-bodies)).

Per-site channels pair one call site, never the class: `createTemplate` (a manual
`templateFactory->createTemplate($this, X::class)` outside the override) and `factoryStatic`.
A per-site class differing from the primary is a legitimate secondary template, never a
conflict.

The verdict's primary is the runtime-authoritative winner; the declaration side if no runtime
channel was observed; the facts ladder's `factoryDefault`/`templateFloor` rung if neither.

### Agreement rule (subtype-tolerated)

The declaration may widen; creation decides:

- the runtime class equals the declared class, or is a subtype of it: OK — silent;
- the declared class is a strict subtype of what creation produces (declared properties may not
  exist on the real object): conflict;
- no ancestry in either direction: conflict;
- two different classes observed within one class-level channel (e.g. two reachable
  `getTemplateClass()` returns): conflict;
- a class-level channel fed by a dynamic/unresolvable class expression: opaque.

### Pairing diagnostics

`LattePairingRule` fires on the PHP class — unlike everything in the *Error surface* table
below, these are reported on `.php` lines (the offending declaration/creation site), and unlike
the dump family they are ordinary, ignorable, baselinable errors:

- `orisai.nette.latte.pairingConflict` — e.g. `Template class pairing conflict: Acme\UserPanel\DetailTemplate
  (phpdoc, genericBinding) vs Acme\UserPanel\ListTemplate (new).` One message per
  (kind, declared, runtime) pair; every channel that observed a side is named on that side.
- `orisai.nette.latte.pairingOpaque` — e.g. `Template class pairing is opaque in channel convention.` A
  class-level channel whose class expression is not statically resolvable (the message never
  names a class — there is none to name).

Clean default-fallback classes (bare presenters/controls pairing to the factory default or the
`Template` floor) are silent; a strict mode that would require explicit pairing is future
scope. The rule is gated on `orisai.nette.latte.enabled`: with the flag off it is fully dormant — no
findings, no walk or cache cost.

### `dumpLattePairing()` — pairing verdict dump

The fifth member of the debug family renders the judge's verdict for one class. It dumps the
*verdict*, not the raw facts: a convention-only class shows its convention-resolved primary
where `dumpLatteRenderFacts()`'s ladder — which has no convention rung — would floor-resolve
the same class to the `Template` interface.

```latte
{do dumpLattePairing(\Acme\SomeModule\SomeControl::class)}
```

fires from any analyzed context (like `dumpLatteRenderFacts()`; the argument must be a
`::class` constant) and prints:

- `primary:` — the resolved pairing as `class (channel, certainty)`,
- `candidates:` — every observed candidate with channel, certainty and observation lines,
- `site pairings:` — per-site pairings as `class (channel) @ line`,
- `conflicts:` — merged conflict lines naming both classes and every observing channel (the
  same dedup the rule's messages use),
- `opaques:` — opaque channels with their site lines.

A convention hook whose return is not a resolvable `::class` constant surfaces as the literal
`*dynamic*` marker in the primary/candidate slots — never a real class name — with the opaque
line naming the channel. An unknown class reports `class not found`, a class without a source
file `class has no analyzable file`, and a non-qualifying class reports that explicitly —
non-qualifying classes never reach the judge.

## Template-file discovery

The bridge's third stage answers the question phase 1 had to leave open (*`orisai.nette.latte.unknownBlock`
suppression* above): **which `.latte` file does a given renderer render?** Every walked class
resolves a view set, a per-view list of candidate paths, and its layout candidates (the default layout and every
literal `setLayout()` a traced path of the presenter runs, each walked on its own; `setLayout(false)` adds none and a
dynamic argument is an opaque hole); the resulting
class→file links publish through a derived store and become real incoming edges in the
cross-file model, which is what lifts the convention-wiring blind spot for every linked template.

The links are **markers only** — a discovery edge carries a `{renderer class, view, kind}` triple
and *no variable payload*: what a renderer assigns to `$template->x` is read off its render facts by the
consumer (*Template variables assigned in PHP*), never carried on the edge.

### Discovery formulas (`orisai.nette.latte.discovery.formulas`)

A template path is a pure function of (class file, presenter/short class name or a resolved
property default, view name) — the formula. Nette's own two are recognized without configuration;
every *override* of
`formatTemplateFiles()`/`formatLayoutTemplateFiles()` and every convention `setFile()` helper
(`getTemplateFilePath()`-style) is app code this extension will not interpret — beyond a body that
is a single static `return` (below) — so it must be *assigned* a vocabulary name:

| Formula | Derives |
|---|---|
| `vendor-two-candidate` | `<dir>/templates/<Presenter>/<view>.latte`, then `<dir>/templates/<Presenter>.<view>.latte` (the vendor `formatTemplateFiles()`, `<dir>` ascending once when the class's own directory has no `templates/`; from nette/application 3.2.3, `<dir>/<view>.latte` when its parent has none either) |
| `vendor-layout-walk` | the vendor `formatLayoutTemplateFiles()` ascent: `<dir>/templates/<Presenter>/@layout.latte`, `<dir>/templates/<Presenter>.@layout.latte`, then `templates/@layout.latte` at each level upwards, one per module part; from 3.2.3 with no `templates/` in reach, `<dir>/@layout.latte` and `@layout.latte` upwards |
| `samedir-single` | `<dir>/<Presenter>.<view>.latte` |
| `dirname-lcfirst` | `<dir>/<lcfirst class name>.latte` |
| `dirname-templates-lcfirst` | `<dir>/templates/<lcfirst class name>.latte` |
| `dirname-templates-lcfirst-fallback` | the above, plus one fixed `is_file`-gated shared fallback (derived path when it exists, else the shared file, else the derived path anyway) |
| `dirname-property-lcfirst` | `<dir>/<nameProperty default>.latte`; when that default is `null`, `<dir>/<lcfirst directory basename>.latte` — the derived half names the **directory**, not the class, so a class whose directory is named differently takes the directory's name |

Assignment keys are **resolved declaring identities**, not the classes that use them: native
reflection reports a trait-declared method with the *using* class as its declaring class, so the
resolver re-attributes it by file — the key for a trait-declared locator is the **trait's** FQCN.
Recognition looks only at the resolved method; a dead overridden ancestor body never contributes.

```neon
parameters:
	orisai:
		nette:
			latte:
				discovery:
					formulas:
						Acme\Presentation\TemplateLocator: samedir-single
						Acme\Component\BaseControl: dirname-templates-lcfirst
						Acme\Component\BaseGridControl:
							formula: dirname-templates-lcfirst-fallback
							# @@ is the DI-argument escape for a literal leading @ (a single one is read as a
							# service reference) - the resolver receives '@grid.latte'.
							sharedFallback: '@@grid.latte'
						Acme\Component\ArticleControl:
							formula: dirname-property-lcfirst
							nameProperty: layout
```

Only `dirname-templates-lcfirst-fallback` takes `sharedFallback` and only
`dirname-property-lcfirst` takes `nameProperty`, which it also *requires*; pairing either key with
any other formula, naming an unknown formula, or applying a formula to the wrong axis (a convention
formula on `formatTemplateFiles()`) is reported as an opaque entry rather than guessed. **An
unassigned override is opaque, never guessed** — one config line is the whole fix, and the
diagnostic names the declaring class to put in it.

**A convention method needs no formula when its body is a single static `return <path>;`** — the
same string-literal/`__DIR__`/concatenation evaluation a literal `setFile()` argument gets, with
`__DIR__` taken from the implementing method's own file (`RenderFactsAssembler::conventionReturnPath()`).
It is resolved per entry class against the implementation that class actually has, so an abstract
`getFormTemplateFile()` implemented by each subclass links every subclass to its own template. An
assigned formula still wins, and any other body stays opaque. The implementing file joins the
facts' read-set, because the record now depends on it even where it is a trait or an ancestor the
walk does not iterate. On the abstract class itself the method is abstract: the resolver records
`DiscoveryResolver::ABSTRACT_CONVENTION_REASON` and `LatteDiscoveryRule` does not report it — the
class never runs, and each concrete subclass must implement the method and reports its own hole.
That decision needs no knowledge of the subclasses, so it is safe for the result cache.

`nameProperty` names a property, and the property's default is read off the **entry class, not the
declaring class** — the class being discovered, not the one the assignment is keyed on. A subclass
that inherits the locator method but overrides the property default names its own template, which
reading the declaring class would flatten: every subclass would inherit the base's default and be
linked to a template it never renders. The property's own declaration site is irrelevant; only the
value the entry class resolves to is.

Three shapes of property cannot be resolved to a name, and each records an opaque instead of a
candidate, per the usage-narrowing asymmetry — an unresolvable property yields **no** path, never a
fabricated one:

- the property is not declared on the entry class at all (`name property layout of formula
  dirname-property-lcfirst is not declared on Acme\Foo`);
- it is declared **without a default value** — a typed property, whose runtime read throws rather
  than yielding `null` (`name property layout on Acme\Foo is declared without a default value`).
  This one cannot be answered by key presence: PHPStan's reflection is BetterReflection, whose
  `getDefaultProperties()` maps *every* declared property to a value, so a typed property with no
  default reads back as `null` there — indistinguishable from an explicit `null` default, which is
  the value that *derives* a name;
- its default is neither a string nor `null` (`name property layout on Acme\Foo has a default that
  is neither a string nor null`).

An `is_file($this->layout)`-style early return in front of the derivation — the origin treats a
property value that is already a readable path as the template itself — is **deliberately not
modelled**, following the same precedent as the `$this->file` override gate the convention formulas
already carry: the existence gate is invisible per-class, so the derived convention path is the
candidate.

Presenter names come from the application's own mapping, read through the same container-loader
seam the pairing ladder uses (`orisai.nette.latte.templateFactoryContainerLoader`): the resolver mirrors the
deprecated vendor `unformatPresenterClass()` inverse and hardens it with a forward round-trip, so
a class whose inverse name does not format back to the identical class does not reverse-map at
all (opaque, never a wrong name). With no loader configured, every presenter's discovery is
opaque — controls, which need no name, still resolve. That opaque stays in the cached
`DiscoveryFact`; `LatteDiscoveryRule` only suppresses its *report* when no
`orisai.nette.latte.templateFactoryContainerLoader` is configured
(`ConfigurationGuard::hasTemplateFactoryContainerLoader()`). The suppression must not move into
`DiscoveryResolver`: a cached fact that depended on configuration the cache envelope does not
compare would make a warm run disagree with a cold one after a loader change, and
`orisai.nette.latte.templateMissing` would lose its opaque escape (a false close).

The mirrored path algebra is a committed tripwire: `FormulaParityTest` byte-compares this
extension's output against the **real** vendor `formatTemplateFiles()`/`formatLayoutTemplateFiles()`
on reflection-set fixture presenters, so a vendor upgrade that moves the formula fails a test
instead of silently mis-resolving every presenter template.

### Proven lifecycle windows

Discovery has to know *when* a `setView()`/`changeAction()`/`setFile()` call still affects the
rendered file. Those windows are not assumed — they are pinned by runtime probes against the real
`nette/application` (`tests/Integration/Latte/Parity/Lifecycle/`), committed as vendor-upgrade
tripwires the same way the include-semantics probes are. The facts the model encodes:

- **Order**: the constructor and the inject methods, then `run()` sets the action and the view of the request,
  `checkRequirements()` for the class, `startup()`, per-method `checkRequirements()` via `tryCall()`,
  `action<Action>`, component signal processing (form `onSuccess` callbacks included), `beforeRender()`,
  `render<View>`, `afterRender()`, then the `sendTemplate()`-time evaluation of `formatTemplateFiles()`, and
  `shutdown()` last.
- **`setView()` / `changeAction()` are effective from `checkRequirements()` until that resolution** — a write in the
  constructor or an inject method is overwritten by `run()`, a write in `shutdown()` is too late; a write in
  `afterRender()` is not (it still precedes the resolution).
- **`setFile()` has no too-late window at all in full-render flows** — the template file is read
  lazily when the response sends, after `shutdown()`, so the file `shutdown()` sets is the one rendered. (AJAX snippet
  responses send earlier, inside `run()`.) A `setFile()` in a presenter's constructor fails: the template factory is
  injected later.
- **`changeAction()` rewrites action *and* view, last write wins** — it overwrites a preceding
  `setView()`. There is no `setAction()` on a presenter at all
  (`Nette\Application\UI\Form::setAction()` is an unrelated method on a different class).
- **`switch()` (nette/application 3.2) is a view write too** — `run()` turns its `SwitchException`
  into `changeAction()` from an action method and `setView()` from a render method, and fails the request anywhere
  else; the trace re-dispatches the path (`NetteModel::ABORT_SWITCH`), so nothing after it in the body runs.
- **A path renders the file it set last, or the formula's** — the candidates are what each path sends: a path
  rendering the own template carries the `setFile()` site that set its file (`LatteTraceHooks::VAR_FILE_SITE`, on
  each render as `TemplateObservation::getFileSite()`), so a `setFile()` is chosen where a path running it renders
  it, and not where every path running it renders a file set later; the formula's files are candidates of a view
  some path renders with no file set, or no path renders, and not of one every path renders with a file set
  (`LifecycleSiteFacts::getFormulaViews()`). A file set on another template object, or rendered with a file
  argument, is chosen wherever it runs. A file `createTemplate()` sets is chosen where a path through it ends with
  that file (an override setting another replaces it) and a render renders the file the template was created with,
  or no path renders the template. A file a method called from outside sets is a candidate of every view that is
  never chosen (ruling 2026-11-19).
- **A control links every template its render methods render** — `render()` and `renderX()` are
  separate entry points (`{control x}` vs `{control x:y}`), so each method's candidates are the files its renders
  render (ruling 2026-11-19).
- **A render with a file argument links like `setFile()`** — `$template->render($file, $params)` and
  `renderToString($file, $params)` add the same discovery entry a `setFile($file)` on that path adds, with the same
  argument classification (literal, convention, opaque). They are no `SetFileFact` and no mutation: the call renders
  the file without setting it, so the template's own file is unchanged. A literal-keyed `$params` array is
  recorded as the template's variables, like `$template->name = …`. A render on the engine
  (`$template->getLatte()->render($file)`) links nothing.

### Lifecycle sites

The trace observes each of those calls on the paths that run it ([tracing.md](tracing.md#the-latte-domain)), and
`LifecycleSiteFacts` reads the facts off where the paths ended:

- a mutation (`MutationFact`) has the earliest step a path ran it in (`createTemplate`, `construct` for the
  constructor and the inject methods, `startup` for `checkRequirements()` and `startup()`, `action`, `signal`,
  `beforeRender`, `render`, `afterRender`, `shutdown`, `outside` for a method called from outside) and is effective
  `yes` in the window above, `no` before or after it, `maybe` from outside or where its steps disagree; a
  provably ineffective call is reported (`orisai.nette.latte.ineffectiveTemplateMutation`);
- a `setFile()` or a render with a file argument is a candidate of the view each path running it sends (of the action,
  for a path ending with a response), chosen where such a path renders it, certain where every path sending that view
  ran it — a path ending with a
  redirect, or a response it did not run the site on, renders nothing of it and lowers nothing; one every rendering
  path of every action runs, and one in `createTemplate()` or in a presenter hook run from outside, is a candidate
  of every view; a control's is a candidate of each render method running it;
- a `setFile()` or a render with a file in a method that runs, past the point every path left it (after a redirect or a
  throw), is a chosen candidate of the view of the paths that left, which none of them renders; a body no path enters
  (an overridden method nothing calls, a static method nothing calls) gives no site at all.

A site is one finding however many paths run it: the discovery opaques are distinct by reason and line.

### Views: method-derived, write-derived, file-derived

A view enters the set from three channels: an `action<View>`/`render<View>` method; a literal
`setView()`/`changeAction()`/`switch()` write a path sends — certain where every path of an action sends it, so a
view written and then overwritten on every path is no view, and a write in a signal handler is only possible; and —
because **both dispatch methods are optional in Nette** — the formula's own *inverse*: listing the directory the
fixed part of the formula names and recovering the view from what remains. A template file sitting where the
presenter's formula would put it renders on request with no `action`/`render` method anywhere, so method-derived views
alone would under-approximate the renderable set. Recovered names are held to the vendor's own
action-name grammar (the `initGlobalParameters()` guard), which keeps `@layout.latte`, block
partials and dotted leftovers out. The trace runs every action a method or such a file gives (a written view is no action of its own,
[tracing.md](tracing.md#the-nette-lifecycle));
which written views are sent is read after it.

A path sending a view no literal names (a **dynamic** `setView($x)` not overwritten later), or a dynamic write from
outside, *opens* the view set: the real set is unknown, not empty, so every per-view check
(`orisai.nette.latte.templateMissing` above all) skips that class entirely rather than answer from a set it knows to
be incomplete.

### Which paths render a candidate

The candidates above are the class-wide answer; the render contexts ([tracing.md](tracing.md)) say which lifecycle
path renders which file, and the discovery fact is reconciled with them after the trace:

- a `setFile()` or render-file candidate some path renders is **chosen** for the view it is rendered with, however
  conditional the write (`DiscoveryFact::withRenderedCandidates()`): `if ($x) $this->template->setFile(A)` links A to
  the action's view, and the paths taking the branch and those skipping it stay apart (the own template's file is a
  path variable), so A is rendered with what the taking path registered and the convention template with what the
  skipping one did;
- a chosen record no path renders keeps its link — the template is still includable and renderable from outside
  the lifecycle, so it is neither orphaned nor unlinked — and is recorded with certainty `never`
  (`DiscoveryRecords`): the view of an action that changes the view, a file set after a redirect or a `throw` in a
  method that runs (`TraceHooks::unreachable()`: the code a running body holds past the point every path left it,
  handed to the paths that left). The
  render-time consumers treat such a renderer as one rendering the template only elsewhere (*Render-time filters and
  functions*);
- a file argument that is not one literal is read for the files it may name (`TemplatePathResolver`): every
  alternative of a `??`, a `?:` or a local assigned more than once, the return values of a method of the traced
  object (late-bound, so a followed vendor body reaches the subclass's override), the name of a class
  (`static::class`, `$this::class`, `get_class($this)` and `get_called_class()` the traced class, `self::class` the
  class whose source holds it), its last `explode()` segment (`array_pop()`, `end()`) and `lcfirst()`, `ucfirst()`,
  `Strings::firstLower()`, `Strings::firstUpper()` of it, so a base class's `createTemplate()` naming the file after
  `static::class` names each subclass's own file, and a pattern where some parts are
  not literal (`__DIR__ . '/pdf/agreement-' . $type . '.latte'`, `sprintf('%s/pdf/%s.latte', __DIR__, $name)`: `*`
  for each unknown part of a `.latte` file name in a literal directory; an unknown directory part, and a name unknown
  but for its suffix (`__DIR__ . '/' . $name . '.latte'`), leave the file unknown). Every existing file a render names this way is a chosen candidate of the view rendering it
  (`RenderFactsAssembler::withRenderTargets()`); a pattern links the files its directory lists that match it, up to
  `RenderFactsAssembler::MAX_PATTERN_FILES` (64) — beyond, it names too little and links nothing. The probes (`is_file` of a
  literal, the listing digest of a pattern's directory) join the facts' existence set, so creating or deleting a
  matching template recomputes the facts (`RendererVariablesInvalidationTest::
  testTemplateMatchingAPathPatternCreatedAndDeleted`). A render naming alternatives reaches the templates any of them
  matches; one with an unknown alternative reaches every template of its renderer, as an opaque file did. Paths
  setting different files on one template object stay apart until it renders (up to `Flow::MAX_PARTITIONS`, past
  which they join with the file unknown), so each file renders with what its own path assigned; the paths returning
  from a `createTemplate()` override join as the alternatives of their files, a path setting none as an unknown one
  (`TemplateFiles::either()`), and a literal alternative some render names chooses that candidate;
- a first-party method no lifecycle path calls that sets the view or the own template's file opens the answer
  (`PhpRenderFacts::getRenderTargetOpeners()`, shown by `dumpLatteRenderFacts()`): its files are chosen, and no record of
  the class is `never`.

### The derived discovery store

Class→file links live in a generated directory at `orisai.nette.latte.discovery.storePath` (default
`%tmpDir%/orisai-nette/latte-discovery`), one PHP file per template plus a class index. It is **not committed and not an input**: every run
rebuilds it from the configured universe before its own first parse, so a run never depends on an
artifact a previous run left behind. Deleting the directory costs nothing but the rebuild.

- **Setup**: none. There is no `*-init` target and no freshness gate, because there is nothing to
  drift from.
- **Who writes it**: `PreAnalysisIndexBuilder`, once, coordinator-side, triggered as a side effect of
  `LatteResultCacheMeta::getHash()` — the one seam that runs before any file is handed to the analyser
  (a deprecated `ResultCacheMetaExtension` whose hash is a constant; PHPStan 2.3 has no other
  pre-analysis hook). It needs only a `ReflectionProvider` and its own parser: the scope-free
  `RenderFactsAssembler` consumes no analysis results, which is what makes the placement possible. The
  build contributes **no term** to the meta hash, because a meta hash that moved would wipe the whole
  result cache.
- **Its universe is `%paths%` minus `%excludePaths%`**, never the CLI-narrowed analysed set, for both
  halves: the classes it indexes and the templates it materializes a (possibly empty) file for. That
  is what makes a path-narrowing spawn derive the same index a full run does. An excluded template
  gains no store file even when an analysed template includes it; a template whose findings are all
  silenced by `ignoreErrors` is analysed normally and still gets one.
- **Classes are told from interfaces and traits by their declaration** (`Tracing\Support\ClassLikeDeclarations` over the
  tokens `Tracing\Support\TokenFactsStore` keeps; `FileClassScanner` only asks it), not by reflection: the build runs in the coordinator on every run, where reflecting each class parses
  every analysed file (seconds on an application). A name declared more than once is left to
  reflection, and a class reflection cannot find still gets no discovery from the walk. On a warm run
  the facts come from the `PhpFactsCache` envelopes, so the build reflects only what changed.
- **A pass over the files runs ahead of the walks** (`readAhead()`, [parses](tracing.md#parses)): the facts of every
  class and script that renders nothing are found there, and the areas reading every first-party file (Forms'
  registration facts) read it from the same parse; the renderers are walked afterwards in class-name order, as before.
- **A first run computes the facts in forked workers** (2026-11-28, `orisai.trace.buildWorkers`,
  `Tracing\Support\ForkedRunner`). `PreAnalysisIndexBuilder::computeAhead()` runs twice when a runner is wired: before
  the read-ahead (units: the render-side classes and scripts of every file, `nonRenderingFactsFor()`), and between the
  read-ahead and the walks (`factsFor()`). A unit is pending when `PhpFactsCache::cached()` (the in-process memo or a
  fresh envelope, nothing computed) has no facts; below 16 pending units per worker nothing forks, so a cold or warm
  run with kept stores forks nothing and walks nothing (`PreAnalysisParallelBuildTest`). The read-ahead's workers fork
  before the `FirstPartyFileReader`s run, and this process runs the readers meanwhile in the serial order
  (`RegistrationIndex` primes the prefix of its own universe, so it cannot be split per file without per-file
  priming); the facts found without a walk read nothing of the readers. The walks' workers fork after the read-ahead,
  so they inherit the primed registration index exactly as the serial walks see it. The serial build then runs
  unchanged and reads every unit from the memo or the store; a unit a dead worker left uncomputed (or one with an
  empty read set, never stored) is computed there. The discovery store is written by this process only
  (`replaceWith()`). Workers inherit no per-unit state that changes a result beyond what the serial build already
  carries from one unit to the next (the walk's summaries, reflection, the probe memo): a unit's facts are a function
  of the files they read, checked by the cold-run invariant and the differential test. The runner: workers take the
  next job of a shared queue, results go through files, a failed worker's jobs run again in the main process, OPcache
  is off in every worker, a worker ends with SIGKILL to itself (no shutdown functions, no destructors), every worker
  is reaped; without `pcntl`/`posix` (or with `pcntl_fork` disabled) the build spawns its workers instead (below). A
  read-ahead worker returns whether the unit has facts found without a walk, and the serial read-ahead skips the units
  a worker found rendering, which it would otherwise check again for nothing. Measured on the
  profiling application (`120 200 60 120 2000`, 8 processes, load 12–60): the build of a first run 14.8–21.5 s →
  7.4–9.4 s wall, the main process's CPU 14.0–20.4 s → 5.9–7.4 s and its peak 1,229 → 961 MB; cold and warm runs
  unchanged; findings identical.
- **Where PHP cannot fork, the workers are spawned** (2026-12-13, `Trace\Support\SpawnedRunner`). The same two
  `computeAhead()` steps run `PreAnalysisFactsJob` (`latteDiscoveryPreAnalysisFactsJob`) in subprocesses: PHPStan's
  main script with the `diagnose` command and the configuration, level and autoload file of this command line,
  started with the PHP binary and settings PHPStan's own spawned workers get and the environment the main process
  built its container in; each boots the main process's container (building it again where the command line names
  paths, generates a baseline or is in editor mode, and refusing another, the core's `architecture.md` "Spawned
  workers") and its `SpawnedJobs` diagnose extension runs the jobs of the share its command line names. Each subprocess takes every
  n-th pending unit; the facts reach the main process through `PhpFactsCache`'s store, the jobs and the read-ahead's
  answers through files named by a digest of the share. Before spawning, the class hierarchy's snapshot is named on
  the subprocesses' command line, so none builds it again. A subprocess that fails or dies leaves its units to the main
  process. A subprocess's boot costs about what 128 units found without a walk or 32 walked ones cost
  (docs/internals/performance.md#pre-analysis-without-forks), the least each must get
  (`nonRenderingUnitsPerSpawnedWorker`, `walkedUnitsPerSpawnedWorker`). `PreAnalysisSpawnTest` pins it in both modes,
  with the paths in the configuration and on the command line: every unit a worker takes computed once, there, and
  not again in the main process, the findings the same; a warm run and a project below the thresholds spawn nothing.
- What a template reads from the store is tracked per template: its `neighbourhood` value (below)
  folds the records, discovery edges and auto-layout ancestors of every template it is connected to,
  so a record change re-analyses exactly those templates on the same run, wherever the store lives.
  Each store file still exports a `RECORDS_HASH` constant, which the compiled template fetches. Every template
  in the universe gets a file, linked or not — an empty one is the recorded fact that nothing links
  that template, not a gap.
- The whole feature is gated by `orisai.nette.latte.discovery.enabled` (library default **on**) and is
  inert while `orisai.nette.latte.enabled` is off. It defaults on because it needs no setup — the store
  lives under `%tmpDir%` — and it is what links presenter templates; `ConfigurationGuard` has no
  "discovery requires latte" row, since the defaults would violate it
  (`testDiscoveryWithoutLatteIsInert` pins the inert combination). Off means literally no store read
  or write anywhere — every consumer short-circuits before touching the store, whose own directory
  load is lazy, and the build itself never runs — and `orisai.nette.latte.fileDiscoveryOpaque` is not
  reported.
- **Until the store has links, all four store-consuming diagnostics stay silent.**
  `orisai.nette.latte.orphanTemplate`, `orisai.nette.latte.templateMissing`, `orisai.nette.latte.templateTypeMismatch` and
  `orisai.nette.latte.templateTypeRequired` are answered from the store's class→file links, so a run that finds
  none — a corpus with no renderers at all, or a store whose per-template files exist but carry no
  records — reports nothing at all rather than declaring every analysed template unreachable. The
  precondition is phrased on the LINK SET, never on the directory, which is what makes it independent
  of whether the directory exists.
- **The store directory is created if absent.** The build has no "inert until someone mkdirs it"
  gate; that was the aggregate writer's, and inheriting it would make the first run poor again for a
  new reason.

Ingested records become incoming edges with an important carve-out on the layout side, every rule of
it pinned against the real runtime by `LayoutSuppressionParityTest` — one case excepted, called out
below. `{layout auto}` is the one declaration that *requests* the walk: it attaches the auto-layout
edge **unconditionally**, whatever else the template declares or contains. For every other template
an **auto-layout edge attaches only to one that declares no `{layout}`/`{extends}` of its own** (an
explicit one wins, `{layout none}` means none), and then only when it actually registers a block —
`{block}` *or* `{define}`, both of which enter the same block set — because a template registering
neither never consults the layout at runtime (`UIRuntime::initialize()` bails on an empty block
set). The `{layout auto}` exception is rare in practice; it is stated because the rule must hold
wherever it appears.

A dynamic `{layout $x}` also suppresses the auto edges, and that one is **not parity — it is a
deliberate divergence** from the runtime, which the same probe pins from the other side. See *A
dynamic layout argument suppresses the auto-layout edges and the runtime does not* under *Known
limitations*.

### Layout reachability (a class that renders no view cannot reach its layout)

`getLayoutCandidates()` is view-independent by vendor design, so a directory walk that produces a
layout candidate proves nothing about whether the layout is ever loaded. `DiscoveryRecords::forClass()`
therefore appends a layout record only when `mayReachALayout()` holds, which rests on a runtime proof:
`Presenter::findLayoutTemplateFile()` is called from more than one live site in the vendor tree —
`UIRuntime::initialize()` and the `{extends auto}`/`{layout auto}` macro compiled by `UIMacros`
(plus two Latte-3-only sites in `UIExtension.php` that never execute against the installed
`latte/latte` v2.11.7) — but what the proof rests on is not the count: every one of them sits
**inside a compiled template's own initialization**, so a layout is only ever resolved while some
template is already rendering — code that a class which never renders a view never reaches.
`sendTemplate()` also errors on the missing view first (`findTemplateFile()`'s `$this->error(...)`),
before `findLayoutTemplateFile()` is ever called, so there is no partial-render path that reaches the
layout without a resolved view either.
A layout candidate is therefore only ever a real edge when at least one of three conditions holds:

- **the class renders a view** — a chosen, existing view candidate (`rendersAView()`, read off the
  candidates rather than the records, so a candidate that escaped the project root still counts);
- **its discovery is opaque** (`getOpaques() !== []`) — an unresolvable channel is not proof of
  viewlessness, so the link stays exactly as before;
- **its view set is open** (`PhpRenderFacts::hasOpenViewSet()`) — a dynamic `setView()` argument
  means the real set is unknown, not empty.

The last two are what keep this from false-closing on a class that really does render something
through a path the walk can't prove statically — typically a presenter picking its template
dynamically: a computed `setView($finalView)` opens the view set (condition 3), and
`$this->template->setFile(__DIR__ . '/../templates/' . $this->name . '/' . $this->view . '.latte')`
is not statically resolvable (opaque, condition 2). Either way the layout link survives.

The classes the gate drops are genuine non-renderers: base presenters never instantiated directly
and API-only presenters that respond with JSON/redirects and never reach `sendTemplate()`.
`orisai.nette.latte.orphanTemplate` reachability only needs one surviving live edge, so a layout that keeps
several concrete renderers is unaffected, and `orisai.nette.latte.unknownBlock`'s "zero incoming edges"
exemption (*`orisai.nette.latte.unknownBlock` suppression* above) applies only to a layout that dropped to
zero.

**Consequence for `orisai.nette.latte.templateMissing`.** A class whose only discovery record was ever the
layout one — a class this gate now correctly links to nothing — can no longer host that finding, and
this DOES create new instances of the hole *Known limitations* already documents for
`missingByHost()` (it iterates only `firstLinkedTemplates()`, so a renderer linking no template hosts
nothing). `TemplateTypeChecker::missingDiagnostics()` (`:385-435`) fires for a view whose candidates
all answer `exists() === false`, and `resolvesATemplateFile()` (`:449`) answers true off a live,
non-terminating `render<View>` hook alone — no template file has to exist for that. So a presenter
with `renderFoo()` and no `foo.latte` anywhere DOES satisfy `orisai.nette.latte.templateMissing`'s own
precondition, regardless of its layout link: before this branch its (unconditional) layout record
made it that class's first linked template, hosting the finding there; now that link is gone, the
class has no record at all, it never reaches `firstLinkedTemplates()`, and `missingByHost()` never
iterates it. That is the canonical "forgot to create the template" case, and it WAS reported (hosted
on the layout) before this branch. The direction is a detection loss, never a false positive — the
class stops being reported, it is never wrongly reported — and it is accepted for that reason, the
same trade the pre-existing hole already makes.

**Consequence for the multi-renderer merge.** Before the merge rule (below) existed, this precision
was only an edge-count property: wrongly dropping a renderer's layout link cost at most a missed
detection, which is safe. `FactoryProvidedVars::intersect()` now folds `$presenter`'s type over
exactly the renderer set a template links, read straight from the store, so a wrongly dropped link
also moves that folded type — and a wrongly-narrowed type invents findings rather than merely missing
one. Layout reachability's correctness is therefore now a false-positive-safety property for the
merge, not only a detection-completeness property for `orisai.nette.latte.orphanTemplate`/`orisai.nette.latte.unknownBlock`.

### Store location

The default `orisai.nette.latte.discovery.storePath` (`%tmpDir%/orisai-nette/latte-discovery`) sits outside the
analysed `%paths%`, and that costs nothing: a template's dependency on the store is a value
(`LatteTemplateValueExtension`'s `neighbourhood`), which PHPStan compares wherever the store lives, not an exported
node of an analysed file. A store placed inside `%paths%` additionally sweeps its generated files into the analysed set,
where PHPStan re-analyses each rewritten one and the templates referencing it on the following run: since 2.3.6
PHPStan saves a file written after it took its `stat()` as "changed during the analysis", and the build rewrites the
store after that ([engine behaviour](phpstan-engine.md#result-cache)), on a cold run too. A warm run after a run
that changed the store then re-analyses those files once more; the error sets stay equal. The files contribute no
finding of their own (apart from dead-constant reports a dead-code detector may raise on their `RECORDS_HASH`
constants). The invalidation tests keep the store outside the scratch `%paths%`, as the default does.

Class resolution does not depend on the location either: `LatteTemplateSourceLocator` reflects the store's generated
classes straight out of the store directory.

### Discovery diagnostics

All of them need `orisai.nette.latte.enabled`; the four Latte-side ones additionally need
`orisai.nette.latte.discovery.enabled` (no records, no linked templates, nothing to check).

- **`orisai.nette.latte.fileDiscoveryOpaque`** (PHP side, on the class) — a channel discovery could not resolve:
  `Template file discovery is opaque.`, with the channel in the tip: `formatTemplateFiles override declared by
  Acme\Control\FooBase has no assigned discovery formula.`, `setFile argument is not statically resolvable.`,
  `presenter name unresolved: no mapping reverse-maps class Acme\Module\BarPresenter.`
- **`orisai.nette.latte.ineffectiveTemplateMutation`** (PHP side, at the call) — a write proven outside its
  window: `Call to setView() has no effect at this point of the presenter lifecycle.`, the tip naming why — in the
  constructor or an inject method the request sets the action and the view afterwards, in `shutdown()` the template
  file is already chosen. Only provably-out-of-window calls report; the ambiguous state (`maybe`) is silent by
  construction.
- **`orisai.nette.latte.unsentTemplateSetup`** / **`orisai.nette.latte.possiblyUnsentTemplateSetup`** (PHP side, at
  the write; ruling 2026-11-19) — an assignment to a variable of the presenter's own template, or a `setFile()` on
  it, that only paths sending no template run: every path running it redirects, forwards, terminates or sends JSON or
  a payload (certain), or sends a response that may be the template (`sendResponse()` of a response the trace does
  not see render it: possibly). A path that sends or renders the template (`(string) $this->template`, a
  `TextResponse` of it), one run from outside, a hook run on its own, or the template created by
  `createTemplate()` keeps it silent; a write past the point every path left its method is no write a path runs
  (`LifecycleSiteFacts::unsentSetup()`, over the `LatteTraceHooks::SITE_ASSIGN` / `SITE_OWN_FILE` sites).
  `Template variable $exported is assigned on paths that send no template.`, the tip naming the actions. Reported in
  the file of the write only, so an inherited write is reported once, on the class declaring it; one in a trait is
  not reported.
- **`orisai.nette.latte.viewMissing`** / **`orisai.nette.latte.actionMissing`** (PHP side, at the call; ruling
  2026-11-19) — a literal `setView('x')` whose view has no existing candidate (a view exists when its template file
  does), and a literal `changeAction('x')` whose action has neither `action<X>()` nor `render<X>()` nor an existing
  candidate (an action with a method needs no template, it may send another response): `Call to setView() names view
  'ghost', which has no template file.`, the candidates tried in the tip. The real framework fails both with a 404 at
  the render (`LifecycleStepsParityTest`). A write proven ineffective, an abstract class, an opaque discovery and an
  open view set report nothing; a write in an ancestor's file anchors on the class.
- **`orisai.nette.latte.templateTypeMismatch`** (template side) — `Template declares {templateType
  Acme\UserPanel\ListTemplate} but renderer Acme\UserPanel\ListControl pairs
  Acme\UserPanel\DetailTemplate.` Checked against *every* linked renderer; a declaration may widen
  (subtype-tolerated, the pairing rule above), and an opaque or `*dynamic*` verdict skips.
- **`orisai.nette.latte.templateMissing`** (template side, hosted on the renderer's first linked template) —
  `No template file found for Acme\Module\FooPresenter::bar (tried: templates/Foo/bar.latte,
  templates/Foo.bar.latte).` The runtime-500 catch: every candidate missing, for a view that
  reaches file resolution: an explicit `setFile`/convention write, or a traced path sending the view's template
  with no file set (a render context of the view that is conventional) — an action or render method that redirects
  or sends another response on every path sends none, whatever methods the view has. Opaque discovery, an open view
  set and abstract renderers all skip.
- **`orisai.nette.latte.templateTypeRequired`** (template side, opt-in) — `Template has no {templateType} and
  renderer Acme\Module\FooPresenter pairs the default template class.` Behind
  `orisai.nette.latte.templateTypeRequired` (default **off**): it is a
  migration nudge toward typed templates, not a defect.
- **`orisai.nette.latte.orphanTemplate`** (template side) — `No analysable render, include or layout path
  reaches this template file.` Computed as a reachability fixpoint over the whole template graph:
  live roots are templates a PHP renderer renders, liveness propagates through
  include/import/extends/layout edges, and anything in app scope not reached is reported, with a
  tip naming the uncalled methods rendering it (`RenderContextTracer::uncalledRenders()`, stored per renderer in
  `DiscoveryFact`) and its unreachable includers when it has any. **Advisory only — see the limitations
  below for why it is never auto-fixable.** A template certainly an orphan (`OrphanTemplates::isCertain()`) keeps
  only what holds however it is rendered: its includers give it no context (`ContextResolver`), and
  `OrphanTemplateIgnoreExtension` drops the findings an unknown renderer decides (undefined and possibly undefined
  variables, filters, functions, tags, blocks and providers; the variables only where no `{templateType}` or
  `{parameters}` declares the variable set). The verdict is per file, so it is decided from an over-approximation of
  the aggregate's roots that the coordinator writes to the store (`rendered-roots.php`: every candidate file of a
  renderer, and every template of a directory holding a convention candidate named after its class); a template
  certain by it is an orphan for the aggregate too, and one in such a directory keeps its findings. A template tracks
  its verdict (`LatteTemplateValueExtension::orphanKey()`), so a render added or removed re-analyses it.

### `dumpLatteDiscovery()` — discovery dump

The sixth member of the debug family renders one class's discovery, the way
`dumpLattePairing()` renders its verdict:

```latte
{do dumpLatteDiscovery(\Acme\SomeModule\SomePresenter::class)}
```

It fires from any analyzed context (the argument must be a `::class` constant) and prints, in
order: `open view set:` (`yes` means every per-view check skips this class); `views:` — each view
as `name (certainty) @ sites from <sources>`, where a source is either the deriving method name
(`actionDefault`) or the writing call (`setView:29`); `view candidates:` — one block per view
(`(no view)` for the viewless bucket a control or a class-level write lands in), each candidate as
`path (kind, exists|missing[, chosen])` with `kind` one of `formula`/`setFile`/`convention`;
`layout candidates:` in the same shape (kind `layout`); `opaques:` — each reason, with its site line where it has
one; and `ineffective mutations:` — the provably ineffective writes as `setView (shutdown) @ 13`.

A file-derived view shows up under `view candidates:` while `views:` stays `(none)` — that is the
method-less presenter case above, not a bug. An unknown class reports `class not found`, a class
without a source file `class has no analyzable file`, a non-qualifying class says so explicitly,
and facts that carry no discovery fact at all (hand-built or restored from an older envelope)
report `facts carry no discovery fact` rather than an all-empty dump.

## Error surface

A message is the claim alone, naming what it is about (`Variable $x might not be defined.`, `Latte filter 'foo' might
not exist.`, `Unknown Latte filter 'late'.`); why — which way assigns or registers it and which does not, a
registration only after the render, the registration opening a set, the channel discovery could not read — is the
tip. Baselines match the message, so they stay stable when the explanation changes. A provenance tip
(`LatteProvenanceTipRule`) is appended on a line of its own after the explanation; `PathVariableIgnoreExtension`
tells PHPStan's own `variable.undefined` (no tip, or only a provenance one) from `PathVariableRule`'s by the tip.

Latte-specific identifiers (all ordinary, ignorable, baselinable, reported on `.latte` lines):

| Identifier | Meaning | Reported at |
|---|---|---|
| `orisai.nette.latte.parseError` | template failed to tokenize/compile, a vendor throwable during the compile (`Thrown exception '…'`), or generated PHP which does not parse (`Error in template: …`; `Template needs PHP 8.5, the analysed PHP version is 8.4.` when a newer PHP parses it) | offending line (file-level fallback line 1) |
| `orisai.nette.latte.unknownMacro` | tag / n:attribute not in the registered set | tag site |
| `orisai.nette.latte.unknownFilter` | filter name not in the known set | filter site |
| `orisai.nette.latte.possiblyUnknownFilter` / `orisai.nette.latte.possiblyUnknownFunction` | name in no known set, while a renderer reaching the template registers filters/functions with a dynamic name or a filter loader, or (filters) the engine's filter loaders are not asked because the template scan failed | call site |
| `orisai.nette.latte.possiblyUndefinedVariable` | a variable the renderers assign in PHP on some paths rendering the template only, or an otherwise undefined one while a renderer assigns variables with a dynamic name (see *Template variables assigned in PHP*) | read site |
| `orisai.nette.latte.unknownType` | `{templateType}`/`{varType}` references an unknown class | declaration site |
| `orisai.nette.latte.dynamicInclude` | include target not statically determinable | include site |
| `orisai.nette.latte.dynamicExtends` | extends/layout target not statically determinable | tag site |
| `orisai.nette.latte.unknownInclude` | static include target file does not exist | include site |
| `orisai.nette.latte.unknownBlock` | block include target exists in no reachable table (see suppression above) | include site |
| `orisai.nette.latte.possiblyUnknownBlock` | the same in an unreached template or an `@` layout, whose extenders are not all known | include site |
| `orisai.nette.latte.includeCycle` | include chain cycles | closing edge site |
| `orisai.nette.latte.includeTypeMismatch` | provided context incompatible with target's declaration | include site |
| `orisai.nette.latte.includeMissingVariable` | declared (defaultless) variable not provided by edge | include site |
| `orisai.nette.latte.includePossiblyMissingVariable` | declared (defaultless) variable provided by some contexts of the includer only, or by some values of the arguments only | include site |
| `orisai.nette.latte.internalAccess` | template source writes `$this->member` on the compiled runtime class | access site |
| `orisai.nette.latte.duplicateDeclaration` | `{varType}` override exactly matches its native declaration | `{varType}` site |
| `orisai.nette.latte.narrowingOverride` | `{varType}` override narrows its native declaration (see *Declaration consistency*) | `{varType}` site |
| `orisai.nette.latte.impossibleOverride` | `{varType}` override is wider than or unrelated to its native declaration | `{varType}` site |
| `orisai.nette.latte.varTypeMisplaced` | mid-file `{varType}` is not directly above an assignment to its variable (see *Mid-file `{varType}` placement*) | `{varType}` site |
| `orisai.nette.latte.varTypeDifferentVariable` | mid-file `{varType}` names a variable its single anchor does not bind | `{varType}` site |
| `orisai.nette.latte.varTypeVariableNotFound` | mid-file `{varType}` names a variable none of its anchor's several bindings match | `{varType}` site |
| `orisai.nette.latte.varTypeNativeType` | `{varType}` conflicts with the native type of the expression its anchor assigns | `{varType}` site |
| `orisai.nette.latte.varTypeType` | `{varType}` conflicts with the PHPDoc type of that expression (`orisai.nette.latte.reportWrongPhpDocTypeInVarType`) | `{varType}` site |
| `orisai.nette.latte.filterCaseMismatch` | called filter spelling differs in case from the registered one (Latte 2: token scan, breaks on Latte 3; Latte 3: `FilterRewriter`, throws at runtime) | filter site |
| `orisai.nette.latte.functionCaseMismatch` | called function spelling differs in case from the registered one (Latte 2: token scan; Latte 3.0: the compile warning; Latte 3.1: `FilterRewriter`) | function call site |
| `orisai.nette.latte.deprecated` | vendor `E_USER_DEPRECATED` captured during compilation (see *Vendor error containment*) | compiler's current line (fallback line 1) |
| `orisai.nette.latte.internalError` | the analysis pipeline's own diagnostic-materialization invariant was violated | offending node |
| `orisai.nette.latte.customsHarvest` | a directory under a harvested Latte 3 extension could not be read for the harvest salt (see *Invalidation*); the path is relative to `%currentWorkingDirectory%` when inside it | line 1 of the universe's first template (sorted) |
| `orisai.nette.latte.templateTypeMismatch` | `{templateType}` outside what a linked renderer pairs (see *Template-file discovery*) | `{templateType}` site |
| `orisai.nette.latte.templateMissing` | a renderable view whose every candidate file is missing | renderer's first linked template, line 1 |
| `orisai.nette.latte.templateTypeRequired` | linked template with no `{templateType}`, renderer pairs the default class (opt-in) | line 1 |
| `orisai.nette.latte.orphanTemplate` | no render, include or layout path reaches this template (advisory) | line 1 |
| `orisai.nette.latte.providerUnavailable` | a `uiControl`/`uiPresenter`/`snippetBridge`-requiring macro whose every linked renderer proves `CONTROL_NONE` (see *Provider-availability guard*) | macro site |
| `orisai.nette.latte.providerPossiblyUnavailable` | such a macro where only some linked renderers prove `CONTROL_NONE`, or no renderer of the template is known (unreached, or no linked renderer qualifies) | macro site |

Everything else is native PHPStan (`variable.undefined`, `method.notFound`, `argument.type`,
`booleanAnd.leftNotBoolean`, ...) with standard identifiers, reported on `.latte` lines exactly as
it would be on a `.php` line.

`orisai.nette.latte.debugDump` (the `dumpLatteCustoms()`/`dumpLatteIncluders()`/`dumpLatteVarOrigin()`/
`dumpLatteRenderFacts()`/`dumpLattePairing()`/`dumpLatteDiscovery()` family, see above) is a
deliberate exception to "ordinary, ignorable, baselinable": it is a developer-invoked,
non-ignorable finding by design — a debug print, never meant to be silenced or baselined.

`orisai.nette.latte.pairingConflict`/`orisai.nette.latte.pairingOpaque` (see *Template-class pairing* above) plus
`orisai.nette.latte.fileDiscoveryOpaque`/`orisai.nette.latte.ineffectiveTemplateMutation` (see *Template-file discovery*)
are the PHP-side surface: ordinary, ignorable and baselinable like the table, but reported on
`.php` class/site lines, not `.latte` lines.

The five `orisai.nette.latteForms.*` identifiers (`unknownControl`, `unknownForm`, `containerAsControl`,
`controlAsContainer`, `labellessControl`) come from the Latte+Forms bridge (`src/LatteForms/`), a
separate area joining this extension's discovery store to the Forms extension's shapes — see
[latte-forms.md](latte-forms.md).

## TemplateFactory-provided variables

**Every renderer in turn.** A template linked to several renderers is rendered by each of them: a factory variable
every renderer's template class declares joins their answers (certainty and the deepest common class), one some
renderers' template classes lack — or that a renderer whose template class is not known may lack — is possibly
undefined, naming that way (`FactoryProvidedVars::joinedRenderers()`); a template no renderer with a known template
class reaches gets none. A static `X::create()` pairs a template class only when `X` is a template class
(`Nette\Application\UI\Template` or `Latte\Runtime\Template`), never any class with a static `create()`.

`Nette\Bridges\ApplicationLatte\TemplateFactory` writes a fixed set of variables into every template
it creates, under two conditions the analysis mirrors exactly
(`TemplateFactory.php`, the `foreach ($params …)` loop):

```php
if ($value !== null && property_exists($template, $key)) { $template->$key = $value; }
```

**Modelled from the wired container: `user`, `baseUrl`, `basePath`, `flashes`.** Availability is
decided per template:

- the property must be declared by the RESOLVED template class — the full resolution ladder. Where the ladder answers
  with a fallback rung (the factory's default, the bare `Template` floor: no first-party channel names a class), the
  class is the one Nette creates (`FactoryProvidedVars::createdClassOf()`): what Nette's own `formatTemplateClass()`
  gives, `<Name>Template` (`Control`/`Presenter` suffix dropped) where that template class exists, else the factory's
  own class, which is Nette's `DefaultTemplate` where no template factory is read (no
  `templateFactoryContainerLoader`, its default on every supported line — before 2026-12-13 no class, so no factory
  variables, and PHPStan reported every one of them `Undefined variable` in the template of every control and
  presenter naming no template class). A presenter's `<Name><Action>Template` and a hook overridden outside the
  project are not resolved: the factory's class. A dynamic or opaque pairing means no factory variables at all. A
  `<Name>Template` is a typed template class, so the contract below holds for it as for a declared one.
- the factory's own value must not be null. `flashes` falls back to `[]` and so is unconditional;
  `user` and the `httpRequest`-derived `baseUrl`/`basePath` are nullable constructor dependencies,
  so their availability is read from the **compiled container** — the same seam that already
  supplies the factory's configured template class. A dependency the container wires makes the
  variable definitely available; one it does not leaves it merely possible (null on 3.1, undefined on 3.2+, where
  the property is typed). Without a container read neither is known: null on 3.1, and on 3.2+ possibly undefined
  with the reason (`the template factory sets it only where the container wires Nette\Security\User, not known
  without orisai.nette.latte.templateFactoryContainerLoader`), typed as declared — never null where defined.

Reading the container matters more than it looks: PHPStan reports a merely-possible variable too
("Variable $x might not be defined"), so a MAYBE answer only rewords the finding. Only a
definitely-available answer removes it.

The wired object's concrete class **refines** the type when the template class's own `@var` admits
it, and never contradicts it — a template declaring its own narrower `$user` keeps its declaration.

**Also modelled: `control` and `presenter`, through the recorded `createTemplate()` control
argument.** `createTemplate()`'s first argument decides both
(`$presenter = $control ? $control->getPresenterIfExists() : null`), so `RenderFactsAssembler` records it
per renderer class as one of four answers:

| answer | how it is reached |
| --- | --- |
| `self` | the renderer's own instance reaches the factory — the vendor `Control::createTemplate()`/`Presenter::createTemplate()` body a component INHERITS (both pass `$this`), or an explicit `$factory->createTemplate($this, …)` |
| `none` | a standalone `$factory->createTemplate()` with no control argument, or an explicit `createTemplate(null, X::class)` |
| `other` | an argument that resolves to neither — including a call on another component's instance, and **two call sites of the same class disagreeing** |
| absent | no `createTemplate()` path observed at all |

A call delegating to an app-level `createTemplate()` override on the same instance records nothing:
that override's own body is walked in the same pass, so a `parent::createTemplate()` chain resolves
to whatever it really ends in however many app classes deep it runs. The disagreement rule is what
keeps this off "the renderer is a component, therefore it has a control" — a component that also
calls the factory standalone lands on `other` and claims nothing.

`control` follows from that answer directly, because the recorded argument IS the control:

- `self` → **definitely present, and it IS the renderer.** No hierarchy question arises on an
  argument that is `$this`, so nothing further has to be proven. The renderer's own class refines
  the declared `@var` where that `@var` admits it, which is the whole value of the key: the template
  class declares only `Nette\Application\UI\Control`, and every control-specific member a template
  calls (`getDir()`, `htmlId()`, `hasBadges()`, …) resolves solely because of the refinement.
- `none` → present and null, the same untyped-property rule `presenter` uses below — and with the
  same `isInitialized()` exception, a natively typed property with no default being ABSENT.
- `other` / absent → nothing claimed.

`presenter` follows from the same answer one hop further, and that hop can fail:

- `self` **and the renderer is a `Nette\Application\UI\Presenter`** → definitely present, and it IS
  the renderer: `Presenter::getPresenterIfExists()` is a final override returning `$this`. The
  renderer's own class refines the declared `@var` where that `@var` admits it.
- `self` on a plain control → **not known.** A detached control has no presenter and attachment is runtime state:
  3.1's untyped property is null then, so the variable is nullable; 3.2's typed one is absent then, so the variable
  is possibly undefined (`the template factory sets it only while X is attached to a presenter`), typed as declared.
  Before 2026-12-13 nothing was claimed, which PHPStan reported as a certain `Undefined variable: $presenter` on
  every line reading it, on 3.1 too, where the variable always exists.
- `none` → present and null. The vendor declares the property untyped, so it keeps its implicit
  null and `getParameters()` still exports it — maybe-defined, never a claim that `isset()` holds.
  A natively typed property with no default is instead ABSENT, the same `isInitialized()` rule the
  dependency-backed variables use.
- `other` / absent → not known, for both keys, as `self` on a plain control (`the control X creates its template
  for is not known`).

`control` and `presenter` are **edge-local**: unlike the ambient variables they name the renderer's
own identity, so they are dropped when a context crosses an include edge and each template answers
from its own store records. Latte 2 really does hand an include the includer's whole parameter set,
so keeping them would not be wrong — it would be one context per includer for every shared partial,
multiplying a shared layout's contexts, findings and baseline counts roughly tenfold.

**`{templateType}` overrides both, and that is a lever with a price.** `overlayFactoryVars()` is the
weakest layer in the context: it only ever fills keys nothing else declared, so a
`{templateType X}` whose `X` declares `$control` pins `$control` to `X`'s own declaration and the
factory answer is never consulted. Useful when a template wants a type of its own — but the
declaration is often strictly *wider* than what the factory resolves: declaring
`{templateType Nette\Bridges\ApplicationLatte\DefaultTemplate}` on a grid template shared by a base
grid control and its subclasses takes `$control` from that base class down to the declared
`Nette\Application\UI\Control`, losing every control-specific member, and reports one
`orisai.nette.latte.templateTypeMismatch` per renderer (they pair to the bare `Template` floor, which a
narrower declaration contradicts). To narrow rather than widen, write
`{if $control instanceof FooControl}` — an ordinary `instanceof` on the refined type, which needs no
declaration at all.

**What typing `control` surfaces.** Typing `$control` removes `Undefined variable: $control` from
every template whose renderers agree on `self`, and in exchange makes previously `mixed` expressions
concrete. Expect three kinds of new findings:

- vendor docblock imprecision — e.g. `Cannot call method addAttributes() on Nette\Utils\Html|string`,
  because `BaseControl::getControl()` is docblock-typed `@return Html|string`;
- redundancy checks on code Nette's own `FormMacros` GENERATES — `is_object($tmp = <expr>) ? $tmp :
  end(…)[$tmp]` for every `{input}`/`{label}`/`n:name`, plus the `if ($_label = …->getLabel())` a
  `{label}` expands to; once `<expr>` types concretely the check is provably redundant
  (`ternary.alwaysTrue`, `function.alreadyNarrowedType`) and no developer can act on it;
- author-written loose truthiness and wrong arity on now-typed expressions — real findings.

One real bug class is worth naming: `Kdyby\Replicator\Container::getContainers()` returns a
`CallbackFilterIterator` that is not `Countable`; SPL forwards `count()` to the *unfiltered* inner
iterator, so `getContainers()->count()` counts the replicator's own non-row children too. The
reported `Call to an undefined method Iterator<…>::count()` is correct — do **not** silence it with a
`Countable` stub.

What stays undefined, by design: partials included from a control template (`control` is edge-local,
so the includer's `$control` is dropped at the edge and the partial carries no discovery records of
its own), which needs per-includer contexts (refused above). Templates whose renderers land on `other`/absent
have `$control` nullable (3.1) or possibly undefined (3.2+); typing it needs the renderers to agree on one
`createTemplate()` shape.

**A finding may have two message variants depending on cache warmth.** A narrowing that `control`
feeds into a `.php` file (e.g. `Instanceof between <FormContainer subclass> and Nette\Forms\Container`)
holds only once the shared `FormShapeCache` has been warmed by a template's analysis. On a cold cache
with only that `.php` file analysed, the un-narrowed variant is reported, and PHPStan's parallel
scheduler does not guarantee that a warming template runs first even on a whole-project run. A
consumer baselining such a finding needs both variants (with `reportUnmatchedIgnoredErrors: false`
the unmatched one costs nothing); regenerating the baseline drops whichever variant that run did not
see.

**The one structural residual: the `IComponent` asymmetry.** When `ContainerModel::walk()` cannot
prove a child, the existence axis answers OPEN (correctly — no `orisai.nette.component.noSuchComponent` or
`orisai.nette.component.possiblyNoSuchComponent` arises from it) but the type axis has no equivalent: phpstan-nette's
`ArrayAccess<string, IComponent>` stub stands, and `IComponent` is a closed, narrow interface, so
"I don't know" reads as "definitely an `IComponent`" and every member access reports. `control`
routes a few more sites into that floor; it does not create it. Closing it means yielding the
replicator's inner `FormShape` as the iterator/element type instead of the bare container class.

**Version-gated.** Newer nette/application also type-checks each property before writing it, so a
template declaring `$user` as something other than the wired class would not receive it. The
installed version (v3.1.15) has no such check and this model matches the installed behaviour;
`TemplateFactoryInjectionParityTest` is the tripwire for that upgrade.

**Multiple renderers, one template: the merge rule.** A template linked from more than one
renderer class (a shared layout is the common case) resolves each variable once per renderer, then
folds the answers pairwise (`FactoryProvidedVars::intersect()`, `CommonClassAncestor::of()`).
Three cases:

- **Equal.** Both renderers agree on the exact same type string — returned verbatim, no widening.
- **Common class ancestor.** The types disagree but share a class ancestor — widen to the
  *deepest* one (`CommonClassAncestor::chain()` walks `get_parent_class()` outward from `$a`,
  whichever side that happens to be, testing each ancestor against `$b`; the walk itself is not
  "narrower first" — the result is symmetric regardless of argument order
  (`testArgumentOrderDoesNotMatter`) — so the first match found is still the tightest).
- **`mixed`.** No shared class — including two types that share only an *interface*
  (`class_exists()` answers `false` for an interface, so it can never stand in as a common
  ancestor) and non-class disagreements (array shapes, scalars, `mixed` itself).

**Soundness.** `typeOf()`/`controlArgumentTypeOf()` only ever replace a renderer's own template
class's declared `@var` with something that `@var` *admits* — a per-renderer refinement always stays
a subtype of that renderer's own declaration, never a sibling or a wider type. In general the two
merged renderers resolve to different template classes with their own separate declarations, not one
shared declaration to fall back on — but the soundness argument does not need one: each side is
independently a sound bound on its own renderer, and any common supertype of two independently sound
bounds is itself sound. The deepest common CLASS ancestor is the tightest such supertype, so it is
always at least as precise as either side's own declaration, and strictly more precise whenever the
renderers share a narrower ancestor beneath them.

**Determinism.** `chain()` walks a single-inheritance parent list, and common ancestors of a class
form a total order along that chain, so the pairwise fold is associative:
`of(of(A, B), C) === of(A, of(B, C))` (`testFoldIsAssociative`). `intersect()` folds renderers in
`SORT_STRING` class-name order, so this guarantees the merged type — and the `EdgeFingerprint`
derived from it — never depends on which renderer happened to be processed first.

**Why not a union.** A precise union is tighter still, and was rejected on message size: a layout
shared by dozens of presenters would carry a dozens-member union in its injected `@var` and in
every error message that mentions the variable. The deepest common class ancestor keeps the
answer to one name.

Typing `$presenter` on a shared layout as the module's base presenter instead of `mixed` can surface
pre-existing docblock looseness — e.g. a base presenter method declared `@return bool|string` passed
to the `|lower` filter's `string` parameter. That is a real finding, not a defect in the merge rule.

**`control` rides the identical fold, which is why a multi-renderer template gets ONE `$control`
type rather than one per renderer.** Each renderer refines `$control` to itself and `intersect()`
widens the pair through `CommonClassAncestor::of()` exactly as it does for `$presenter`; contexts
are never multiplied per renderer (`resolveContextsTracked()` drops discovery edges before any
context bookkeeping, and `overlayFactoryVars()` maps 1:1 over the existing context list and only
ever *adds* absent keys). A grid template linked from a base grid control and its subclasses resolves
`$control` to the base class in **one** context; a layout linked from many presenters resolves it to
their common base presenter, the same class its `$presenter` merges to.

**Two limitations.** Interfaces are not considered — two renderers sharing only an interface (not
a class) widen to `mixed` even though the interface would be a sound, if less precise, answer. And
a genuine disagreement with no common class at all — unrelated hierarchies, or either side not a
class — still answers `mixed`; the merge only improves the case where a common ancestor exists, it
never invents one.

A third, milder one: `ContainerModel::classComponentShape()` resolves a `createComponent*()` factory
off the exact class it is given, native-reflection-anchored (never virtual dispatch), so when the
widened common ancestor itself declares the factory and a subclass renderer OVERRIDES it, a component
reached through `$control['form']` on that template is classified against the ancestor's shape, not
the overriding subclass's — the object type stays sound, only the shape derivation is optimistic. The read itself
does not go through it: the component–Latte bridge types a read of the renderer's children (`$control['form']`,
`$presenter['grid']`) per class rendering the template, each renderer's factory and its override included, and judges
its existence per renderer ([component.md](component.md#reads-in-templates)); in an open project a renderer extending
another renderer of the template is read through that renderer. Latte offers it the renderers' classes
(`FactoryProvidedVars::rendererClassesFor()`); a template value assigned a child in PHP is typed by the renderer's own
scope, as before.

## Template variables assigned in PHP

What a presenter or control assigns to its template before rendering it types the template — on by default
whenever discovery is on (`orisai.nette.latte.discovery.enabled`), since the links come from the store. It is the
same trace as the render-time filters ([tracing.md](tracing.md), *Render-time filters and functions* above): the
render contexts carry, besides the filters and functions, every template variable assigned on the object at the
moment of the render.

**Component factories.** A `createComponent<Name>()` factory runs where a path reads its child (`$this['grid']`,
`getComponent('grid')`), once per path, so a variable or filter it sets on the renderer's own template is defined on the
paths that read the child before the render and possibly defined where the read is conditional; every factory also
runs in the signal step, which creates the child a signal is sent to, so what a factory sets is possibly defined on
every path ([tracing.md](tracing.md#the-latte-domain)).

**The renderer's template property.** A renderer redeclaring `$template` and storing a template into it (a
constructor calling `$this->template = $this->templateFactory->createTemplate()` and assigning the variables) renders
its own template: every variable assigned on each path reaching the render is defined, one some constructor paths
assign possibly, one only a method no lifecycle path calls assigns possibly. A template stored into the property
brings what was registered on it (`$t->a = …; $this->template = $t;`), its file and the setFile() site that set it, and
where it was created (`LatteTraceHooks::adopted()`): a later `setFile()` on the own template replaces the file, a store
on some paths brings it on those paths only, and a local holding the stored object holds the own template from there on
(`$t->a = …` after the store defines `$a`); an object the trace does not follow stored into
it (a setter's parameter) replaces the template with one it knows nothing of: what was registered before is possible
only and the variables are open (`CallableFact::OPEN_REPLACED`). A method run from outside that stores into the
property (a setter, a `reset()` creating a new template) may run before any render, so nothing registered elsewhere is
certain at a render (`LatteTraceHooks::getReplacements()`). The property and an engine property are the
Latte domain's names, which the tracing core keeps no field for (ruling of 2026-12-12,
[design-rulings.md](design-rulings.md#the-renderers-template-property-is-the-latte-domains-coordinators-defaults-of-2026-12-12-owner-to-confirm));
a template stored into any other property of the renderer is open from there on
(`RendererTemplatePropertySpawnTest`).

**Component existence in templates.** A component a template reads (`{control grid}`, `$control['grid']`,
`$presenter['grid']`) is not judged for existence: the component tree's rule (`ComponentExistenceRule`) leaves
`.latte` files to this area, which reads the component area only through `Component\Shape`, and a form's reads keep
the Forms shape's findings through the bridge. Judging them needs the tree's presence per renderer class through an
interface of `Component\Shape` (open, [follow-ups](follow-ups.md#component-tree)).

**Entries outside presenters and controls.** A class rendering through a Latte engine of its own — one it creates
(`new Latte\Engine()`, a local the typer types as one) or holds in a property — qualifies like one creating a template
(`RenderFactsAssembler::usesAnEngine()`), and every public method of a class that is neither a presenter nor a control is an
entry of its own (`Lifecycle::external()`). Such a class has no lifecycle: an outside caller may run its public methods
in any order and any number of times, so what each of them registers on the own template (a method of a parent class
or a trait, a private method it calls included) is joined as possible at every render, the rendering method's own
too (a variable it assigns after its render is possibly defined at its next one): a variable only another method
assigns is possibly undefined (`… assigns it only in X::fill(), which a caller may run before`), one the constructor
assigns on every path stays defined, one nothing assigns stays undefined. A public static method creating an object of
the class (`new self`, `new static`, its name) is a way in too, and the template of the object it creates is the
renderer's own (`TemplateEffects::isCreatedRenderer()`): `$created->template->x = …` is possible at a render; so is it
for a control or a presenter, as a method no lifecycle path calls. The cost is that of a control's methods no
lifecycle path calls: one join per path returning from a way in (`RendererTemplatePropertySpawnTest`). The engine is
a template object of its own (`engine:` identities): its
`addFilter()`/`addFunction()` register on it, its `render($file, $params)` / `renderToString($file, $params)` render
with them, the parameters assigned right before the render. No template factory sets such an engine up: a render
through it is marked (`RenderContextFact::isEngine()`), and the factory's variables (`$user`, `$baseUrl`,
`$control`, …) are claimed only on the other ways. A factory variable an engine way does not pass is possibly
undefined, one it passes joins its type with the factory's, and one an engine way may pass in an array it does not
spell out is `mixed` there (`FactoryProvidedVars::joinedWithEngineWays()`); a template only engines render gets none.
A renderer whose template class declares its variables keeps its engine renders traced. The factory's providers
(`uiControl`, `uiPresenter`) and the configured engine's filters are not on a bare engine either; the analysis keeps
them for every template, which misses an error there rather than inventing one.

**Functions and scripts.** A first-party function a traced body calls is entered with its arguments bound, so what it
assigns on a template parameter lands on the caller's object ([tracing.md](tracing.md#composing-paths)). A PHP file
declaring no class-like is a candidate script (`PreAnalysisIndexBuilder::scriptFiles()`): named by its
project-relative path (`RenderFactsAssembler::scriptName()`, `ScriptUnit::is()` tells the name from a class's), it qualifies
when its top level or a function calls a method a locator lists (by name), `createTemplate()`, or creates a Latte
engine (`RenderFactsAssembler::scriptQualifies()`), and its facts (`factsForScript()`) carry only the render contexts and the
discovery the render targets and located calls give: no views, no class-wide assignments, the template class floor
(or the factory default). Its record names it like a class: the value extension tracks it under that name, the facts
cache keys it by it, and its read set is the script and the bodies it enters, so editing the script, a function it
calls or deleting it recomputes the facts and re-analyses the templates it reaches
(`ScriptUnitInvalidationTest`). Consumers never ask reflection or the autoloader for a script name. An inline
`/** @var T $local */` of a statement types the local (PHPStan's `FileTypeMapper`, the declaration winning over the
assignments), which is how a script's untyped service lookup becomes a typed receiver a locator can match. An
`echo` of a render (`echo $latte->renderToString(…)`) is a render. Includes are not followed (an include opens the
template objects locals hold, *Limitations*).

Whether `content/`-like script directories are analysed is the application's choice of `paths`: the scripts the
pre-analysis index reads are those of the configured paths minus `excludePaths`, the same universe as the classes; a
script outside them is no renderer.

**Only patterns.** A template every known way reaches only through a pattern or an unknown file alternative — a
dynamic name, nothing naming the template itself — may have renderers the trace does not know (a procedural script, a
name from the database): its variable set is open (`RendererVariables`, `RenderContextSelection::reachesOnlyByPattern()`),
so a variable none of those ways assigns is possibly undefined, never undefined.

**Template locators.** A call a registered `TemplateLocator` lists (`TemplateLocators::forMethod()`, matched on the
declaring class of the method the call reaches — on `$this` as the trace resolves it, on any other receiver by its
type) is a render of a template object of its own (`TemplateEffects::locatedRenders()`): `fresh:located:…` when the
locator says the factory sets it up, `engine:located:…` otherwise. Its files become the render's file alternatives
(literals and patterns, the same `RenderFactsAssembler::withRenderTargets()` linking), the argument it names the parameters.
A class qualifies as a renderer when it calls such a method, or a method of that name on a receiver the walk cannot
type. `RenderFactsAssembler::withLocated()` records a call the locator could not locate as an opaque, a named file that does
not exist as `DiscoveryFact::getMissing()` (reported by `LatteDiscoveryRule` as `templateMissing` at the call), and the
listings the locator declared as existence probes; the locator's source and the files it declared are content probes of the existence set (`DiscoveryFact::PROBE_CONTENT`), never read-set files: a template's discovery references name the classes of the first-party files of its renderers' read sets (`DiscoveryRefResolver`; a followed vendor file is no dependency of a generated template, and its class is never loaded to check it), and a locator is tooling no template code depends on,
and the facts cache envelope carries the registered locator classes. A locator throwing is a call it could not locate.

**Where a template is created.** A `createTemplate()` creates a template object wherever the receiver is a factory the
trace can type: the recognizer's own typing (`$this->templateFactory`, a getter, `$this`), or the frame's
(`AssignedValueTyper`): a constructor or method parameter, a local, a static locator's declared return, an array
item, a nullsafe call, `ITemplateFactory` as `TemplateFactory`; the creation is the factory's, so `$control` and the
other factory variables are claimed as for a property-held factory (`TemplateEffects::createdBy()`). A creation the
trace cannot attribute - a `createTemplate()` on a receiver nothing types (a service locator returning `mixed`), or on
an interface whose method declares no template -, and a local typed as a template the trace holds no object in (a
parameter, the result of a call it does not read) are template objects of their own that are open
(`CallableFact::OPEN_UNATTRIBUTED`): what is assigned on them is defined, every other variable possibly undefined,
never certainly; before, they were no template the trace followed, so a template only they rendered was an orphan
with every variable undefined. A class qualifies as a renderer when it calls `createTemplate()` on a receiver the
scope-free recognizer cannot type, so the trace decides (`RenderFactsAssembler::onAnUntypedReceiver()`). A write into
a property of a local (`$t->a = …`) no longer makes the local untypeable (`AssignedValueTyper::boundBy()`)
(`RendererTemplatePropertySpawnTest`).

**Harvest.** `TemplateEffects` reads, on the same template receivers as the filters (never the engine):
`$template->x = …`, `??=` and a compound assignment, a write into an element (`$template->x[] = …`, an array that
keeps what `x` held), `setParameters(['x' => …])`, `add('x', …)` and `render($file, ['x' => …])` /
`renderToString($file, ['x' => …])` — whose parameters stay on the template object for later renders, as
`Template::render()` copies them there. The parameters may be an array literal, a `+` of them, a local the method
builds an array in (one literal, then element writes `$data['x'] = …` — each maybe unless written by a statement of the
method body itself), an array a method of the traced object returns (a key some return lacks is maybe), or an object,
whose public properties are the parameters. A parameter of the method itself takes what each call passes for it
(`Frame::boundParameter()`): the composer enters a first-party method once per call site, with the caller's frame
and the call, so each call site is a way of its own and the join decides — a key one call lacks is maybe, an argument
the trace cannot read opens that way. A body entered from outside (a public method as an entry, a method no path
calls) has no call, so its parameter opens the set; a public method also called inside keeps the keys its inner
callers pass, typed and possibly undefined. A method outside code cannot call — not public, and named by no callable string or
first-class callable in its file — is not entered on its own when only traced calls reach it
(`RenderContextTracer::runsOnlyThroughItsCalls()`): it runs with what those calls bind. A dynamic name (`$template->$name = …`, `add($name, …)`) or an array whose keys
are not literal (`setParameters($values)`, `render($file, $values)`) opens the variable set of that object
(`CallableFact::OPEN_DYNAMIC_NAME`, `OPEN_PARAMETERS`). An assignment after the render is `late` for it, like a
filter.

**Types from the scope.** A value is typed by PHPStan's own scope at the expression (`ScopeValueTyper`): a scope
pass over the method, function or script top level holding it, entered for the class declaring the method (a trait
method for the class using it, under the name and visibility its aliases give it), with every extension of the
configuration. One pass types every assigned value, array item and argument of the body; the description is
PHPStan's precise one, with the exact literal types (`$x = true` is `true`, `['a' => 1]` is `array{a: 1}`), narrowing,
generics, dynamic return type extensions and assertions as PHPStan applies them. What the description changes is only
what a template's PHPDoc cannot declare: `static`/`$this` become their class, a template type its bound, a conditional
return type its resolution, an error, never, a signature-less callable or a `Closure` object `mixed`, an array of
unknown items `array<mixed>`, and a description the template's PHPDoc cannot parse back `mixed`. A description is
turned back into a type (`TypeStringResolver`), so a trace reading a kept entry and one computing it join the same
types. The round trip keeps the type: a sealed array shape stays sealed (the never PHPStan's bleeding edge seals a
shape with is not taken for a value that is never, so `[$service, 'method']` stays callable), and lists, optional and
nested keys, class strings, integer ranges, literals and `non-empty-*` types come back equal
(`ScopeValueTyperTest`); what the PHPDoc cannot spell is mixed, wider and never wrong. Types joined from several
renders, an engine render, include sites and block calls (`RendererVariables`, `FactoryProvidedVars`,
`DeclarationInjector`) are PHPStan's union of the parsed types in its description (`TypeDescriptionUnion`), in an
order the renders do not decide; a description PHPStan cannot read is joined as written.

- **Kept per body.** The descriptions of a body are kept in the Latte analysis cache under a key of the body's source,
  its file, the class it is entered for and `PhpstanConfigSalt` (what PHPStan's own result-cache metadata holds about
  types: the PHPStan and PHP versions, the PHP version analysed for, the extension versions selecting PHPStan's stubs and the internal symbols missing
  from them that the configured paths mention, the parameters minus
  `parametersNotInvalidatingCache` at any depth (`[parameters, orisai, nette, x]` included), the installed packages, the bootstrap, stub and scanned files and the files of the
  registered type extensions). An entry is valid while its file — without the bodies of its other methods and
  functions, a constructor's aside — every file PHPStan records the pass depends on and every value an extension
  declared through `DependencyTracker` stay the same. The facts envelope carries the salt and those values too, and
  the files join the facts' read set (first-party ones; an installed package's change with the packages, which the
  salt holds), so an edit PHPStan's dependencies name, or a declared value's change, recomputes the facts and
  re-analyses the templates tracking them (`ScopeTypedValueInvalidationTest`).
- **Where it runs.** Wherever the facts are computed: in the coordinator before the analysis (the discovery build and
  the value extensions PHPStan asks while restoring its cache, after the bootstrap files are run for it), or in a
  worker inside the analysis of a file when the facts are not kept (discovery off, a class computed there first). A
  pass there runs nested in that file's analysis: it resets no per-file state of PHPStan and records the extensions'
  values into a record of its own, the file's record restored after it. The types are the same in every case
  (measured on the reference application, [phpstan-workarounds.md](phpstan-workarounds.md#template-values-typed-by-a-per-body-scope)).
- **What the scope-free typer still types.** `AssignedValueTyper` types, without a scope, what the trace needs a
  class or a constant of rather than a template value: the receiver a call goes to, whether a value is a Latte
  engine, the constant strings naming a template a locator renders. A parameter the body reassigns holds what it is
  assigned there too; an inline `@var` still applies to every read of the local in the body and locals are a
  flow-insensitive union, which can only make a receiver unknown or wrong where PHPStan narrows.

**Limitations of the scope typing.**

- An inherited body is typed for the class declaring it, not for the traced subclass: `static::label()` in a parent
  method is the parent's `label()`, even where the subclass overrides it with a narrower return type
  (`SoundnessTest::testAnInheritedBodyIsTypedForTheClassDeclaringIt`). PHPStan has no scope typing a parent's body for
  a subclass with the parent's visibility.
- A local handed to a method PHPStan cannot find keeps its type: PHPStan takes no parameter of an unknown method by
  reference (`SoundnessTest::testAssignedValuesAreTypedByTheScope`, `value: 1`).
- Exact literal types reach the template: a variable assigned `true` is `true`, so PHPStan's own rules report
  conditions on it as always true in the template (`identical.alwaysTrue`, `ternary.alwaysTrue`, …,
  `RendererVariablesSpawnTest`).

**Joins.** A variable assigned on every joined path keeps `always` and the union of the assigned types; on some only,
it is `maybe` with the first reason (`conditionally in Class::method()`, `in the signal handler …`, `in …, which no
lifecycle path of Class calls`). Joins compare types by identity and `equals()` before `TypeCombinator::union()`, so a
join of equal facts is free and a fact never grows by being joined with itself (`RenderContextTracerTest::
testManyActionsAndSequentialBranchesStaySmall` pins forty actions under a twenty-four-branch `beforeRender()`).

**Per template** (`RendererVariables`). A variable is certain in a template only when every way the template is
rendered assigns it, so the renderers are those of every way reaching it: its own discovery records and, walking up
every include, embed, import and layout edge, the records of every template above it — the template the engine renders
it for passes it its variables. A way that hands the template none of the includer's variables (a `{sandbox}`, an
include under `includeIsolation`) counts as a render assigning nothing, so what the others assign is possibly
undefined there, never certain; a template above it no known renderer renders is no way the trace knows of (as for the
render-time filters) and adds nothing, and a template above it no path of its renderer renders counts only when no
other way reaches this one (then, as for that template, what its renderer assigns anywhere might be defined). Two renders under the same label (two render calls of one method, or one
render reaching the template through two templates above it) differing is said once: `X::render() assigns it on some
of its renders reaching this template only`. Per record the same
render contexts are selected as for the filters (`RenderContextSelection`, *Which paths render a candidate*): a view
no path renders counts with the class-wide assignments, each `maybe` because the template is only rendered elsewhere.
A renderer whose resolved template class is neither Nette's `DefaultTemplate`, the bridge's `Template` it extends nor the bare `Template` floor (nor
unresolvable) declares the template's variables in that class: the class is the interface and nothing it assigns is
traced — that renderer counts as a render assigning nothing. Over the selected contexts a variable assigned `always`
by every one is defined with the union of the type strings; assigned by some only, or `maybe` in one, it is
possibly undefined with a witness (`it is assigned when A renders this template, but not when B does` /
`A assigns it only <reason>`, the reason shortened to `conditionally` when the branch is in the very method the render
is named by); a name only some context assigns after the render, and none before, is late; the first
opening (sorted by renderer and label) is the reason the set is not known completely.

**Into the contexts** (`ContextResolver::overlayRendererVars()`). The weakest layer, after the factory's: an include
argument, a declaration, an includer's variable and a factory variable win. A template declaring `{templateType}` or
`{parameters}` states its whole variable set and gets nothing. Only the names the template can read are added —
`MentionedVariables`: every `$name` its source spells and the sources of the templates it includes, embeds, imports
or extends, transitively (a variable variable, `${…}`, `get_defined_vars()`, `extract()` or `compact()` in a source
means any name) — and an include edge drops what the includer's renderers assign (`renderer:php` provenance) unless
the site passes it: the target joins those over every way reaching it instead, so its contexts carry the same layer and
do not multiply per includer. Before, a layout every view extends got the union of every presenter's variables in
every one of its contexts, and one context per extending view, since each view carried its own presenter's variables: on a real application the layout's compiled class held tens of thousands of
possibly-undefined variables and PHPStan ran out of 2 GB analysing it
(`RendererVariablesSpawnTest::testASharedLayoutOfManyPresentersAssigningManyVariables`: sixty presenters assigning
forty variables each, within a 512 MB limit). `TemplateContext` carries the possibly-undefined
names with their reasons, the late names and the open reason — part of its canonical hash only when present, so
every other context keeps its hash (the narrowing store is keyed by it). An include edge hands the target the
includer's possibly-undefined names other than the renderers' (not those the site passes or the target declares).
`IncludeContractChecker` reports a declared, defaultless target variable the includer has only possibly as
`includePossiblyMissingVariable`, naming why.

**In the compiled template** (`DeclarationInjector::prependPathPrologue()`). A defined variable is a typed parameter
as before. A possibly-undefined one is not a parameter: the method (each `latteMain_ctx` clone, and every block method
for the names possibly undefined in any context — in a clone too, for a variable the renderers assign, so an existence
check is not redundant in the renders assigning it) starts with

```php
$ʟ_pathMaybe_x = 'reason';
$ʟ_pathLate_y = 'reason';
$ʟ_pathOpen = 'reason';
\OriPhpstan\Nette\Latte\Runtime\PathVariables::mark($ʟ_pathMaybe_x, $ʟ_pathLate_y, $ʟ_pathOpen);
/** @phpstan-var array{x?: T} $ʟ_pathValues */
$ʟ_pathValues = \OriPhpstan\Nette\Latte\Runtime\PathVariables::values();
\extract($ʟ_pathValues);
```

so PHPStan itself sees `$x` maybe defined and typed `T`: `isset($x)`, `$x ?? …` and `{ifset $x}` narrow it as any
such local, and a read inside them is no read. Only the variables the method names are written (none, when it names
one dynamically). The shape is one statement per reason and one `extract()` of an optional-key shape for all the
variables: PHPStan defines each as maybe without merging branches, so the cost grows with the variables read, not
with their square (a branch per variable kept every earlier scope alive), and the reasons are constant strings of
their own locals (a constant array of more than 256 entries would be generalised and lose them).
`ImplicitBindingPruner` does not treat this `extract()` as one that poisons the method. `PathVariableRule` reports a read of a maybe-defined variable a marker names — once per read, not once per context
clone — as
`orisai.nette.latte.possiblyUndefinedVariable` (`Variable $x might not be defined.`, the reason as the tip), a never-defined
late one as `variable.undefined` naming the render, and a never-defined name in a method whose marker carries an
opening as `possiblyUndefinedVariable` with the opening; `PathVariableIgnoreExtension` drops PHPStan's own
`variable.undefined` message for exactly those reads, and for an open set PHPStan's `isset.variable`,
`empty.variable` and `nullCoalesce.variable` "is never defined". Template-side guards are not related to the paths:
`{if $presenter->getAction() === 'add'}{$forcedUser}{/if}` still reports `$forcedUser` possibly undefined when another
action renders the template without it — the fix is an existence check.

**Invalidation.** Messages name classes and methods, never lines, and the template tracks the facts without sites,
so a line shift re-analyses only the renderer; the type strings and reasons are part of the siteless facts, so a
changed assignment, a changed path and a changed type source re-analyse the template.
`RendererVariablesInvalidationTest` pins an edit of the assigned expression's return type in another file, a line
shift above an assignment and an assignment moved across the render; `RendererVariablesWorkerAgreementTest` a single
process against spawned workers.

**Creating a template.** A new analysed file makes PHPStan re-analyse every file that has an error, an ignored one
and a collected-data rule's (shipmonk/dead-code-detector's) included, since the new file may declare a symbol one of
them misses. The generated classes — a compiled template's `LatteTpl_*`, a discovery store file's `LatteDiscovery_*`, a
narrowing slice's `LatteSlice_*` — are `@api` (`LatteRoutingParser::markedAsApi()`, the store writers), which
dead-code-detector reads as used, so they carry no such error and a created template no longer re-analyses every
template and store file. The template-side value of a renderer's facts (`LatteRenderFactsValueExtension::sitelessKey()`)
leaves out the discovery candidates and probes: which renderers reach a template comes from its store file, so a
template matched by a pattern appearing re-analyses the renderer, the new template and the templates whose records
change, not every template the renderer reaches. A template with an error of its own is still re-analysed when any file
appears — PHPStan's own rule (the pattern test's `agreement-cs.latte`). The `ignoreErrors` entries for the generated
members stay for a consumer that turns the `@api` provider off.

**Limitations.**

- Only statement-level writes are read: an assignment inside an expression (`$a = $template->x = …`, a condition) is
  not, and `unset($template->x)` is not modelled.
- A template of another object (`$control->template->x = …` in a `createComponent*()` factory) is not traced. A
  template handed to code the trace does not read (a service it cannot type, a method called dynamically, a callable)
  is open from there on ([tracing.md](tracing.md#opaque-calls)).
- Scripts: a file declaring a class-like and top-level statements is not a script; a closure a script stores is not
  run; a `global` is `mixed` without an inline `@var`; an include is not followed — the included file is a way of its
  own when it qualifies, and a template object a local of the includer holds is open after it (its variables,
  filters, functions and tags might not exist, never certainly not); in a method the renderer's own template is open
  too, as the included file runs with its `$this`. A local array passed to a call the trace cannot resolve is taken as
  unchanged. A template a script's located call names that does not exist, and a call the locator cannot locate,
  are not reported (`LatteDiscoveryRule` reads class nodes only).
- The typer reads no flow: a local's type is the union of everything it is ever assigned in the method (a captured
  one: in the enclosing body, whatever its value when the closure was created), a local bound by reference, a list or
  a closure parameter is `mixed`, a literal array is `array<mixed>` without its shape, a
  closure or arrow function is `mixed`. PHPStan's own scope analysis of the renderer method is not used: the facts are
  computed before the analysis, in the coordinator too, and running the node scope resolver over another file there
  would need its own dependency collection and is not reentrant inside a file's analysis. Vendor declarations are not
  in the read set.
- Block methods take the union of the contexts, so a variable possibly undefined in one context is possibly undefined
  in every block.
- Callables (`Closure`, `callable` without a signature) assigned to a template are `mixed`, so the template's own
  declarations have no missing signature.
- The compiled template grows with the variables read times the contexts (measured before the join over the ways:
  960 variables read over 25 contexts, about 11 s; the join keeps the contexts of a shared layout at their count without
  the PHP layer).
- Joining over every way reaching a template loses per-way precision: a variable one extending view's presenter always
  assigns is possibly undefined in the shared layout as soon as another extender's presenter does not
  (`RendererVariablesSpawnTest::testEveryWayReachingATemplateDecidesItsDefinedness`).
- A renderer whose template class declares the variables (anything but `DefaultTemplate`, the bridge's `Template` and the
  floor) assigns nothing the trace follows: its way is the interface context, which defines every public property of
  the class, the factory's (`FactoryProvidedVars::VARIABLES`) included since the contract ruling of 2026-11-30, with
  the property's type, read as `{templateType}` reads it (`FactoryProvidedVars::declaredVariablesOf()`, `PropertyTypeResolver`, the
  class the factory really creates); whether a render assigns it is the template properties' question
  (`TemplatePropertyJudge`), never an undefined variable (rule of 2026-11-30, `TemplateClassVariablesSpawnTest`). A
  template shared with a `DefaultTemplate` renderer reports a variable one side lacks as possibly undefined, naming the
  other renderer `(whose template class declares its variables)`. Since 2026-11-30 the class is read through PHPStan's
  reflection (`TemplateClassProperties`, below), so only a class the analysis does not know at all opens the variables;
  before, a class PHP cannot load at analysis time (it is read
  at runtime, like `{templateType}`'s) opens the variables (`CallableFact::OPEN_UNLOADABLE_TEMPLATE_CLASS`): possibly
  undefined, never undefined. Before, the interface context defined nothing, so a template of a typed template class
  without `{templateType}` reported every variable of the class as undefined, the one `render()` assigned included.

### A template parameter

A method taking the template in a parameter (`function show(Template $template)`) is entered from outside too:
a plain class's public method is an entry of its own, a control's a method no lifecycle path calls. Before
2026-12-13 that entry's template, an object the trace holds nothing of, was what the method registered on it, so
a variable only the callers assign was certainly undefined in an open project wherever the class qualified, and a
class whose file creates no template and no engine did not qualify at all — its template was joined over the traced
callers only, by file layout. Now a class with a first-party method taking a template parameter qualifies
(`RenderFactsAssembler::takesATemplate()`, `TemplateParameters::takesTemplate()`), static methods are entries too, and
the parameter of an entry is a held template (`TemplateEffects::heldTemplate()`, `OPEN_UNATTRIBUTED`): open.

A render context carries where its outermost call entered the method chain (`RenderContextFact::getPassedAt()`,
from `TemplateObservation::getThrough()`) and, for the method's own entry, the call sites of its name
(`getCallers()`, `MethodCallIndex::sitesOf()`). `TemplateParameterJoin::joined()` drops an entry's context when
every call site is the outermost entry of a context reaching the same template, so the template is the join over its
callers (`RendererVariables`, `RenderTimeCustoms`): a variable every caller assigns is defined, one some assign is
possibly undefined (the tip names a caller that does not), one none assigns undefined. The entry is kept — open —
unless all of these hold:

- the project is closed (`Finality::isClosedProject()`), or the method is private;
- the method is no magic method, carries no PHP 8 attribute, is no lifecycle method or factory of a component, and no
  vendor ancestor or interface declares its name (`RenderContextTracer::callers()`);
- every call that may enter it (`PossibleCallers::sitesOf()`, [below](#a-method-no-call-reaches)) is a direct call
  inside a named method or function, and no string, first-class callable, template, DI configuration (`ConfiguredCalls`)
  or call by a built name may reach it;
- the method has a call site at all (no call that may run: it renders nothing, below);
- each call site passes a template the trace follows (not another method's parameter, a held object, an unread
  call's result — `TemplateEffects::getUnattributedEntries()`), and the template the method renders is that one: a
  parameter written in the body (reassigned, by reference, variadic, `extract()`) stays the held parameter.

The bound is one hop: a call site counts only as the outermost entry, so a chain of two methods passing the template
(`relay(Template $t) { $this->show($t); }`) keeps both open, as an unattributed caller of the relay could not be told
from an attributed one — unless the relay is [generic](#generic-renders). A constructor storing its template parameter
into the template property, promoted ones too, replaces the template (`LatteTraceHooks::replaced()`). The call index is
a pre-analysis reader (`MethodCallsReader`) cached per file content; a context's callers are a value dependency
(`MethodCallsValueExtension`, keyed by the method name), so a caller added, edited or deleted re-analyses the method's
class and the template, and a line shift re-analyses the caller only, as a call is known by its ordinal among the calls
of the name in its method (`TemplateParameterInvalidationTest`). The shapes and their open/closed answers are pinned by
`TemplateParameterSpawnTest`; the cost is one index pass over the project's files and one set lookup per context.

### Generic renders

`@orisai-latte-generic-render $t` on a method says it renders, or passes on, what its callers pass in `$t`.
`GenericRenders` reads the tags with PHPStan's own PHPDoc parser (a `GenericTagValueNode` per tag, several per
docblock); `GenericRenderAnnotationRule` reports a tag naming no parameter, a parameter not of a `Template` type, or one
the body neither renders (`render()`, `renderToString()` on it) nor passes as an argument — a promoted constructor
parameter included, as the property holding it is no parameter of the rendering method.

- **Through relays** (`RenderContextTracer::throughRelays()`): a call site inside a tagged method stands for the call
  sites of that method, recursively. For `getCallers()` each relay must itself be private or in a closed project and
  called only as written, so a chain of tagged methods joins into its outermost callers; an untagged relay ends the
  expansion, leaving the site — the one-hop bound.
- **At the caller** (`RenderContextFact::getGeneric()`, in any project): a tagged method, or one whose calls expand
  through a tagged relay, records its visible call sites. Where the join keeps the method's own context — a public
  method of an open project — `TemplateParameterJoin::genericCallers()` pairs it with each context whose outermost call
  is one of those sites, and `RendererVariables::callerChecksFor()` keeps what each assigns. The template's own findings
  are unchanged (no variable only callers assign becomes defined or undefined there); `GenericCallerVariableCollector`
  collects, per template read not certainly defined, the callers lacking the variable, and
  `GenericCallerVariableRule`, a collected-data rule, reports at the call site (`MethodCallIndex::locationOf()`), so the
  line is the caller's current one on a warm run too. A caller with a variable it cannot name is not checked.
- **Invalidation** (`GenericRenderInvalidationTest`): the tag added or removed re-analyses the method's file, its
  caller (PHPStan's own dependency on a changed method) and the template; a caller assigning or no longer assigning
  re-analyses the caller and the template; a line shift in the caller re-analyses the caller only, the finding moving
  with it. The sites are in the facts the parameter join already keeps (`LatteRenderFactsValueExtension`).

### A method no call reaches

In a closed project, and for a private method in any, a method the Latte domain enters on its own renders only where a
call may enter it ([design-rulings.md](design-rulings.md#an-uncalled-method-renders-only-where-a-call-may-enter-it)).

- `RenderContextTracer::mayRun()` skips such a method in `publicMethods()` and `unreachedMethods()`.
- `PossibleCallers::isCalledOnlyAsWritten()` excludes the methods the framework calls and `@api` ones
  (`PossibleCallers::isApi()`): the method's doc comment or its class's containing `@api`, or those of a first-party
  ancestor or interface declaring the method itself, as dead-code-detector's `ApiPhpDocUsageProvider` reads them (raw
  doc comments, no PHPDoc inheritance); the files read join the facts' read set.
- `MethodCallIndex` (format 3) stores per file each call's site, lowercase name (`*` for a built name) and the classes
  its receiver may be.
- A receiver is known from the code for `$this` in a method of a named class, an unwritten parameter, a natively typed
  own property, `new X`, `X::m()`, `self::`, `static::` and `parent::`.
- Any other receiver of a call in a method or function is typed when its name is asked (`ReceiverTypes`): a variable as
  PHPStan's scope types it (`ScopeValueTyper`, so `@var` and `@param` count), a call's result and a property by the
  reflection of the classes their object may be (`@return`, `@property`). An object of classes only gives them; a type
  with no object member no call; `mixed`, `object`, an unbound template type or a union with such a member stays null,
  any object; a bound template type counts as its bound. The entry is cached per file with the hashes of the
  first-party files the pass and the reflection read, which join the facts' read set, and it is not stored with a
  question cut beneath it. The value of the method name hashes the typed receivers, so changing only a PHPDoc type
  re-analyses the renderer and the template.
- A closure reads only its own parameters, as it may be rebound.
- The index also records names written without a call: strings, code inside strings, first-class callables.
- A template's source is scanned for `->name(`, `::name(` and quoted names inside tags and n:attributes, as it spells
  every first-party call its compiled code makes.
- `PossibleCallers::sitesOf()` resolves the receivers against the method's class with PHPStan's reflection.
- `PossibleCallers::bodyMayRun()` searches back over the callers to a way in, memoised per body, so the answer does not
  depend on the order of traces.
- The facts record the method name's `MethodCallsValueExtension` dependency, every name the search read, the first-party
  files of the receivers' classes and ancestors, and `Finality::dependency()` for an interface receiver.
- `UncalledEntryInvalidationTest` pins the re-analysed files: 3 for a call added, 1 for a line shift in the caller, 3
  for a receiver changed to an unrelated final class, 3 for one changed to `object`, 2 for the caller deleted, and 3
  for a `@param` type changed, 1 for a line shift under it.
- A warm run reads the index's cached facts through the value extension and reflects nothing.
- `UncalledEntrySpawnTest` pins each kind of call in both project types.
- Not read: receivers outside a method or a function (a script's top level), templates outside the analysed paths, and
  vendor code building a first-party name.

## Template properties

`Bridge\TemplateProperties\TemplatePropertyJudge` runs at the end of the discovery build
(`PreAnalysisIndexBuilder::build()`, coordinator-side), over the facts of every render-side class the build read. It
stores its answers beside the discovery store (`TemplatePropertyStore`, `template-properties.ser`) under a key of the
facts' canonical hashes, the token digests of the universe's PHP files, `LatteCodeVersion` and the factory default and
wiring; when the key is unchanged nothing is computed (`OpenQuestions::computing('template properties')` counts a
computation). Rulings: [design-rulings.md](design-rulings.md#template-properties-2026-11-29);
the user guide: [README](../README.md#latte-typed-template-properties).

- Renderers: non-abstract classes; per renderer the classes it may create its own template of (class-level channels,
  the factory default when none names one, Nette's `<Name>Template` convention for a control and `<Base>Template` with
  the per-action classes for a presenter, below) and those it creates at a site (`createTemplate`, `factoryStatic`, and the classes of its contexts'
  creations). Its own render contexts (`RenderContextFact::isOwn()`, the `own` identity of the trace) count for the
  first; another non-engine context counts for the classes its creations name (`RenderContextFact::getCreations()`,
  `createdClasses()`), or for every class of the renderer where a creation names no class the trace knows or the trace
  did not see the object created (a failing such context leaves the class to PHPStan, as before).
- Creations (contract ruling of 2026-11-30 for templates created at a site): `TemplateEffects::creation()` reads where a
  template object other than the renderer's own is created — `TemplateFactory::createTemplate($control, $class)` (kind
  `factory`, the class constant or null for the factory's own class, the control `self`/`none`/`other`), a control's
  `createTemplate($class)` on itself (kind `control`, null for the control's own template classes), `new X($latte)` of
  a non-abstract template class (kind `new`; a `new` template is a template origin of the trace since then, in a
  `createTemplate()` override the `created` identity) — and anything else (a non-constant class, a spread argument,
  another object's `createTemplate()`) as `unknown`. A local's registry keeps it from its `init` effect
  (`TemplateRegistry::getCreations()`, a set joined over paths), an object created in place from
  `TemplateEffects::creationOf()`; the observation carries it into the context. The factory's writes follow the
  creation: as for the own template for kind `control`, by the creation's control for kind `factory`
  (`other`: `$control`/`$presenter` unknown, the rest as always), none for `new`; creations disagreeing leave the
  property unknown. A presenter's non-own context keeps its render statement (`site`), so its finding stands at the
  call, not at the view's method; a render inside a call that ends the request (`sendJson(['html' =>
  $template->renderToString()])`) has its statement too. The tip of such a finding ends with `The template is created
  in File.php:N.` A renderer is not followed when its class is dynamic, it hands templates on (end contexts), it renders no
  template, a presenter has per-action template classes whose action is not provable (below) or no traced lifecycle; a
  template class with such a renderer gets no answer.
- A presenter's template class is chosen by the ACTION, never the view (verified 2026-12-12 in nette/application
  3.1.15, 3.2.13 and 3.3.1, identical): `Presenter::formatTemplateClass()` returns
  `checkTemplateClass($base . ucfirst($this->action) . 'Template') ?? checkTemplateClass($base . 'Template')`
  (`$base` = `static::class` without `Presenter`), `checkTemplateClass()` accepting a class that exists and implements
  `Nette\Application\UI\Template` (else null, with an `E_USER_NOTICE` when it exists but does not implement it) and
  `TemplateFactory::createTemplate()` throwing for one not extending `Nette\Bridges\ApplicationLatte\Template`; null
  makes the factory use its own `templateClass`. `createTemplate()` runs once, at the first `getTemplate()` (also
  `$this->template`, `flashMessage()`, and `sendTemplate()` at the end of `run()`), so the class is fixed by the action
  in effect then. `run()` sets the action from the request (`initGlobalParameters()` → `changeAction()`) before
  `startup()`, so `startup()`, the action, signal and render methods all see the request's action unless
  `changeAction()` (or 3.2's `switch()` from an action method, which `run()` turns into `changeAction()`) ran before;
  `setView()` and `switch()` from a render method change the view only; `forward()` ends the request with a
  `ForwardResponse` (the next presenter run creates its own template); before `run()` (a constructor, an inject
  method) the action is `''` (null on 3.1), so a template created there is `<Base>Template`.
  `TemplatePropertyJudge::actionClasses()`: where no `changeAction()`/`switch()` is on the presenter's paths
  (`MutationFact::KIND_SET_ACTION`/`KIND_SWITCH`), no first-party file calls one on another object than `$this`
  (`FileUses::changesAction()`, the files mentioning the names), no first-party constructor or inject method touches
  the template, `formatTemplateClass()` and `checkTemplateClass()` are Nette's and every own context has an entry action,
  each own context renders exactly its entry action's class (`<Base><Action>Template` where it is a template class,
  else `<Base>Template`, else the factory's), and each of these convention classes is judged over the contexts of the
  actions it is the class of; a per-action class of a view or action no own context enters by (a request may still
  enter by it) is left to PHPStan. Otherwise the per-action classes are left to PHPStan with the note, as before
  2026-12-12; until then the per-action classes were looked up by the views (`setView()` targets), which the class
  never follows.
- A first-party file outside the render paths mentioning the template class's short name is scanned (`FileUses`: the
  classes it creates and exposes, each use of a value with its declared classes, a method result as `class::method`
  resolved by reflection); it blocks the class when it may create it (`new`, `::class`, static call), expose it
  (non-private return type), call a method on or hand on a value of it, or names it where the scan cannot place it.
  Test code is skipped unless `component.adds.fromTests` counts it (`orisai.nette.component.testCode`).
- Per template class (owner's request of 2026-11-30, the property of a shared base template class): every first-party
  template class a renderer creates is judged on its own (`firstPartyClass()`: the exact class, never its ancestors),
  with the properties of its first-party lineage (`judgedProperties()`: property => declaring class; a constructor of
  the declaring class or the one the class runs that writes it excludes it), over the renderers creating exactly that
  class; `allowedFiles()` scans the files naming the class or any first-party ancestor, since a value typed as the
  ancestor may be an object of the class. The answer stored is the declaring class's, which PHPStan asks
  (`declaredState()`): every concrete first-party class extending it (`concreteSubclasses()`, found through the files
  naming each parent's short name; the declaring class too where it is concrete) is judged, or no renderer creates it
  and no file may (`allowedFiles($class, [])`); reported when one of them is. Findings name the judged class.
- Per property: assigned (`always` in the context's variables, or written by the factory per
  `factoryAssigns()`), maybe (assigned on some ways, or a variable opening), missing, unknown (factory state the
  analysis cannot see). Unknown, or a failing non-own context, leaves the property to PHPStan; all assigned is
  `initialised`; otherwise `reported` with one finding per place the contract is called (`locate()`): the render
  statement of the context (`RenderContextFact::getSite()`, recorded by `LatteTraceHooks` on the observation: file,
  statement line and the class whose code holds it) where that class is first-party and the line is in its own file;
  for a presenter, whose contexts have no site (Nette sends the template), the `render<View>()` method of the context's
  view, else its `action<View>()` method (the view locates the finding, though the action chose the class:
  `actionEdit()` calling `setView('preview')` is located by `renderPreview()`/`actionPreview()`), declared in the presenter's own first-party file or an
  ancestor's, else the entry action's `action<Action>()` method (`RenderContextFact::getAction()`, coordinator's
  default of 2026-11-30); otherwise the renderer's class line, with a tip naming the site (a trait, vendor code, a function) or
  the missing method. Failing contexts of one renderer at one location make one finding (`path` the first label,
  `others` the count of the other labels); findings at one line, property and kind from several renderers (a base
  class's `render()`) are merged into the first renderer's, the tip naming the rest. Certainty stays per renderer: a
  property no context of the renderer touches is certain at every location. Findings are stored keyed by the class
  whose code holds their line (`line` null for the class's own line). The factory's value is checked against the
  property's native type (`fits()`): accepted is assigned, rejected is a mismatch (before nette/application 3.2.7 a
  `typeError` finding, since then nothing assigned), maybe is unknown. `$presenter` of a control: `attachment()` — every
  use of the control (and of the classes whose non-component-factory methods return it, one hop per factory) in
  first-party non-test files: `render*()` called on it is `outside` (the site), unless the variable holds an object
  `addComponent()` attached on every path to the render (`FileUses` kind `attach`, the receiver a creator; the flow
  below). A render of a `new` object of the control no path attached (`$c = new X; $c->render()`, `(new X)->render()`)
  is a fresh render, listed with the attachment verdict unless code of the control's first-party lineage or traits
  hands `$this` on (`FileUses::passesItself()`: an argument, an assigned or stored value; a receiver, `return $this`,
  `instanceof` and `===` do not). Where every outside render is fresh, no object of the control is attached or handed
  on anywhere (no creator, any attach counts, also one whose local was reassigned since; nothing unknown) and the
  container gives none (`registered()`, over the containers `TemplateFactoryDefaultResolver` loads: their class's code
  names the control (`resolveContainerSources()`: a service, a generated factory, an object a setup creates inline), or a
  service type, `resolveServiceTypes()` (the public `createService<Name>()` return types), is a subclass, a supertype or
  no class, or has a `create()`/`get()` returning one, a generated factory or accessor; no containers or a container
  without a readable file: any), it is `never` attached and the factory's `$presenter` is missing on every render path (a certain
  finding at the control, the site in the tip). Otherwise one outside render makes the class's finding possible, and
  each fresh render is judged again with no `$presenter` from the factory (`judgeRenderer()` with `$unattached`): if
  every render path then misses the property certainly, the render gets its own certain finding at its site (kind
  `unattachedRender`, at the class holding the line, else the control; `unattachedRenders()`), the owner's ruling of
  2026-12-12 (design-rulings.md). `AttachmentFlow`, a forward pass over each method, function and the file's script
  statements (closures inside it): a fact per local — attached, fresh (the class) — killed by any other mention (a call
  argument, an alias, `setParent()`, a dynamic method name); a branch keeps what every way agrees on (a way ending in
  `return`/`throw`/`exit`/`break`/`continue` is none); a loop, `switch`, `try`, `declare` or `match` opens the
  variables it mentions inside and after it; a closure starts with the attached facts of its by-value captures and opens
  a fresh capture outside; a local bound by reference or passed to any call but `addComponent()`'s first argument is
  open in the whole body, and every local of a body with a variable variable, `$GLOBALS`, `compact()`, `extract()`,
  `get_defined_vars()`, `parse_str()`, `eval`, `include` or `goto`. Before 2026-12-12 the attach and the render were
  matched by line (an attach on some paths counted as attached, a by-reference write was not seen) and every outside
  render was possible; on 2026-12-11 a reassignment between them made the render outside;
  a return in `createComponent*()` names a creator, a pass to a call, a return elsewhere, `::class` or a static call is
  unknown; creators must be presenters or attached controls (recursive, a cycle is unknown). A `::class` argument of
  `getComponents()`, `lookup()`, `lookupPath()`, `monitor()` or `unmonitor()` selects existing components and is no
  creation (`FileUses::CLASS_FILTERS`); a PHPDoc `X::CONST*` names no class.
- The parse of outside files happens only when the store key changes (`build()`), through the shared rich parser; the
  key also holds each file's test-code exclusion, the containers' service types and code hashes and the installed
  nette/application version. `TemplatePropertyJudge::FORMAT_VERSION` 8 (notes; findings keyed by location, `renderer`
  and `line`; contexts judged by their creations; classes judged per concrete class, answers per declaring class;
  `PhpFactsCache` 73 for the contexts' `site`, `creations` and `action`; 7: the attachment flow and the per-action
  classes; 8: the render's own finding, the container's services).
- Notes (`notFollowed()`, the owner's principle that silence has a visible reason, 2026-11-30): per renderer, a creation
  of kind `unknown` in any of its contexts (at the creation's site in the renderer's or an ancestor's own file, else the
  class with the site in the tip), and where the renderer creates a first-party template class with judged properties
  and has discovery, each end context (at the method the first `stored`/`unread call`/`include` opening names, else its
  label's method) and a presenter's per-action template classes of its views and entry actions whose action at the
  template's creation is not provable (at the class): `TemplatePropertyStore::KIND_NOT_FOLLOWED`
  findings, `template` the subject, `property` the reason (`TemplatePropertyJudge::NOTE_*`), deduplicated per line and
  reason without the "other renderers" tip; `TemplatePropertyRule` reports them as
  `orisai.nette.latte.templatePropertiesNotFollowed`. A template handed in as a typed parameter, a dynamic template class
  (`pairingOpaque`), a lifecycle the trace has no path for and factory state get none.
- `TemplatePropertyRule` (InClassNode) reports the findings stored at the class at their line and tracks
  `TemplatePropertiesValueExtension` (keyed by the class) on every class, so an answer changing in another file
  re-analyses the template class (PHPStan's own `property.uninitialized` there) and the class whose code holds a new or
  gone render call finding. A line shift is a change of the file's token digest, so the build recomputes and the
  stored lines never go stale. `TemplatePropertiesExtension::isInitialized()` answers PHPStan.
- The consumer side (`FactoryProvidedVars::contractOf()`): a renderer whose template class is the project's own
  (`declaresVariables()`, the same test as `RendererVariables::tracesVariables()`) gives the template every factory
  variable its class declares as certain, with the declared type, unless the factory's own rules give it certainly
  (then their narrower type); `declaredVariablesOf()` no longer leaves the factory's out. `{templateType}` already
  declared them (the declared layer wins over the factory overlay in `ContextResolver`).
- Gated on `orisai.nette.latte.enabled`, `orisai.nette.latte.discovery.enabled` and `checkUninitializedProperties`.

## Provider-availability guard (`orisai.nette.latte.providerUnavailable`)

`Nette\Bridges\ApplicationLatte\TemplateFactory::setupLatte2()` adds three more Latte providers
inside the SAME `if ($control)` conditional the `presenter` variable above is read from
(`TemplateFactory.php`, ~lines 158-169):

```php
if ($control) {
    $latte->addProvider('uiControl', $control);
    $latte->addProvider('uiPresenter', $presenter);
    $latte->addProvider('snippetBridge', new SnippetBridge($control));
}
```

`{control}`, `{link}`/n:href and `{form}` compile to `$this->global->uiControl->…`; `{plink}` and
`{ifCurrent}` to `$this->global->uiPresenter->…`; `{snippet}`/`{snippetArea}` to
`$this->global->snippetDriver->…`, a provider Latte's own `Template::doRender()` builds from
`snippetBridge` lazily (`isset($this->global->snippetBridge) && !isset($this->global->snippetDriver)`)
— so it exists under the exact same condition, one hop removed. A template rendered only through a
standalone `$factory->createTemplate()` call never gets any of the three, and the macro dereferences
null at runtime — `Undefined property` followed by `Call to a member function … on null`.

**The check.** `ProviderAvailabilityChecker` reports one of these macros when **every** renderer the
discovery store links to the template proves `PhpRenderFacts::getCreateTemplateControl() ===
CONTROL_NONE` — the exact recorded axis *TemplateFactory-provided variables* above already reads for
`presenter`, and the same all-renderers discipline `FactoryProvidedVars::resolve()` applies: a
template is rendered through every linked renderer in turn, so only one of them owning a control at
all makes the claim wrong.

**Some renderers.** When only some linked renderers prove `CONTROL_NONE`, the paths through those
renderers still lack the providers: `orisai.nette.latte.providerPossiblyUnavailable` reports the site,
naming the first such renderer.

**No renderer known.** A template no include, layout or renderer reaches (`TemplateEdgeIndex::incomingEdges()`
empty, the predicate `possiblyUnknownBlock` uses), or whose linked renderers all fail qualification, has no renderer
known to give it a control: the site is reported as `providerPossiblyUnavailable` with that reason. Linked renderers
proving no `CONTROL_NONE` (any mix of `CONTROL_SELF`, `CONTROL_OTHER` and no observed `createTemplate()` call), and a
template only includes reach (its includers' renderers are not consulted), mean silence, never a guess.

**Macro sites, read from the pipeline's own eliminators rather than a second hand-parse of the
`.latte` source.** `UiMacroEliminator` and `FormsMacroEliminator` already tell every one of these
constructs apart precisely (that is their whole job — rewriting them into an analyzable shape); this
guard's `ProviderMacroScanner` reads the same distinctions rather than re-deriving them:

- **`{form x}` vs `{form $var}`.** Both compile through a `$this->global->uiControl[…]` access
  (`{form x}` directly, `{form $var}` inside `is_object($var) ? $var : uiControl[$var]`), but only
  the first needs `uiControl` *unconditionally* — the second may always hand it an already-resolved
  object, which never touches `uiControl` at runtime. FormsMacroEliminator already rewrites the two
  to different helpers (`Helpers::form()` / `Helpers::formObject()`), so the scanner reads its
  POST-elimination output and only counts the first — reading the raw, pre-elimination
  `uiControl[…]` access instead would flag `{form $var}` too, a genuine new false-positive class.
- **`{control name}` vs `{control $var}`.** The same object-or-name ambiguity exists here
  (`is_object($var) ? $var : uiControl->getComponent($var)`), but UiMacroEliminator itself never
  keeps the two apart — both collapse into the identical `Helpers::component()` downstream. The
  scanner matches this precision exactly: every `uiControl->getComponent()` call counts, static or
  dynamic name alike.
- **`{control}`/`{link}`/n:href/`{plink}`/`{ifCurrent}`/`{snippet}`/`{snippetArea}`** have no such
  ambiguity, so the scanner reads them straight off the RAW, pre-elimination AST — necessary for
  `{snippet}` in particular, since `BlockDispatchEliminator`'s own `snippetDriver->enter()`/`leave()`
  shell is dropped entirely (only the try body survives elimination), leaving no post-elimination
  trace to read at all.

**Why `{plink}`/`{ifCurrent}` are not treated more finely.** `uiPresenter` is added inside the SAME
`if ($control)` block, from a POSSIBLY-NULL `$presenter`
(`$presenter = $control ? $control->getPresenterIfExists() : null`) — so a detached, non-`Presenter`
control (`CONTROL_SELF` on a plain `Control`) has `uiPresenter` *present but null*, which would ALSO
fatal on `->link()`/`->isLinkCurrent()`. That is exactly the presenter-availability question
*TemplateFactory-provided variables* above already declines to answer for a plain control (its own
`presenter` row: "nothing claimed" — attachment is runtime state no walked fact can prove), and this
guard declines it again rather than inventing an unproven finer condition. `{plink}`/`{ifCurrent}`
are reported on the SAME `CONTROL_NONE`-everywhere condition as every other macro here, no finer one.

**The domain is small by construction.** Most renderers either never call `createTemplate()` in a
way the walk observes at all, or share a template with a `CONTROL_SELF`/`CONTROL_OTHER` renderer —
either one, on ANY linked renderer, silences the whole template under the all-renderers rule above.
A project may well get zero findings, and that is a checked answer, not evidence the guard is
vacuous: its value is prospective, like `orisai.nette.latte.templateTypeRequired`'s. A consuming
application can pin its own domain (the templates proven `CONTROL_NONE` everywhere) in its own tests,
so that a change to the walk that silently shrinks or grows it is noticed.

## Dead-code usages

`config/dead-code.neon` (opt-in, like `dic-dead-code.neon`: it names shipmonk/dead-code-detector's classes) registers
`Latte\DeadCode\TemplateUsageProvider` as a `shipmonk.deadCode.memberUsageProvider`. It uses only API every supported
detector line shares (0.15 and 1.x: `MemberUsageProvider::getUsages()`, the positional `ClassPropertyUsage` and
`ClassPropertyRef` constructors, `AccessType::READ`/`WRITE` — interface constants on 0.15, enum cases on 1.x, spelled
the same —, `UsageOrigin::createVirtual()`/`createRegular()`, `VirtualUsageData::withNote()`), so the floor is 0.15.0
and nothing is gated. The detector 1.5's own `LatteUsageProvider` (on by default with latte/latte installed) reads every
public property of a typed template, which leaves these reads nothing to decide: the user guide asks to switch it off
(`shipmonkDeadCode.usageProviders.latte.enabled: false`), the tests pinning template property findings do (`Toolkit\DetectorLatteProvider`), and
`TemplateUsageProviderSpawnTest` pins what it hides (finding S1 of [supported-versions.md](supported-versions.md), ruled
2026-12-06: a notice in the user guide only, with the parameter to add on 1.5+; no runtime notice, no rule).

- **Template reads.** On the `InClassNode` of a compiled template (the `.latte` file's own analysis), the variables the
  compiled class reads by name (`TemplateVariableReads`: a write target, a parameter, `$this` and `$ʟ_*` excluded; a
  variable variable's expression, `get_defined_vars()` and `extract()` read no name) are reads of the public non-static
  property of that name on every template class the template may be rendered with: the `{templateType}` of the template
  and of every template above it (`TemplateNeighbourhood::ancestors()`: includers, the views of a layout), and the
  template classes of their renderers (`FactoryProvidedVars::templateClassesFor()`, the pairing verdict per renderer);
  an interface (the `Template` floor) and a class without the property give none. One usage per declaring class and
  name, with a virtual origin noting the template ("Read by template x.latte"): a regular origin would name the
  compiled class's method, which the detector would need to see as alive. The read is attributed to the template's
  file, so PHPStan's result cache invalidates it with the template; the template classes come from the files its
  analysis already depends on (its neighbourhood, its renderers' facts, its ancestors' files), and the provider
  declares the files of every first-party class it read properties from and their parents
  (`trackFileDependency()`), so a property added to an includer's template class re-analyses the template.
  `TemplateUsageProviderSpawnTest` pins both channels, an include, an orphan, a dynamic read, and a warm run after a
  template edit against a cold one.
- **Template writes.** On the `InClassNode` of a first-party subclass of `Nette\Bridges\ApplicationLatte\Template`, the
  properties of `FactoryProvidedVars::VARIABLES` it declares are written ("Set by the Nette template factory";
  `TemplateFactoryInjectionParityTest` runs the real factory per line with a user, an HTTP request and a presenter and
  compares what it writes). A call of `setParameters()` (DefaultTemplate, nette/application 3.2+, or a method of that name a project template class declares: DefaultTemplate is final on every supported line),
  `render()` or `renderToString()` on a receiver typed as `Nette\Application\UI\Template` writes each literal key of
  its parameter array on the receiver's classes, as `$template->x = …` is recorded by the detector (a possible
  descendant unless final). `add()` throws for a declared property and writes none.

The soundness direction: a usage emitted wrongly only hides a dead property; a missing one is a false "dead". Where
the template's class is unknown (a renderer with the floor or a dynamic pairing, discovery off), nothing is emitted. A
read of a variable the template itself assigned first (`{var $title = …}{$title}`) still counts, and so does a variable
an include passes explicitly while the includer's template class also declares it.

Consuming the detector's verdicts in turn (a template rendered only by dead PHP reported as orphaned) would yield little
for presenters and controls: the detector's `NetteUsageProvider` marks their convention methods as used by name, by
design.

## Recursive types (phpstan-src#7257)

PHPStan 2.4.0 ships recursive types and type aliases referring to themselves. The library adopts no recursive type
of its own; it stays correct with them (`../../phpstan-trace/docs/internals/recursive-types-study.md`, "Must do"):

- **Read-back guard.** A type printed for a template (`ScopeValueTyper::describe()` with the analysis's
  `TypeStringResolver`: the scope pass's value types, the render facts' variable types, `TemplateClassProperties`;
  `TypeDescriptionUnion::of()` for a joined union) is kept only when the description reads back in the template's
  global namespace as a supertype of the described type (`ScopeValueTyper::readsBack()`); otherwise it is `mixed`
  (a union: the descriptions joined as written). A recursive alias is printed by its name, which reads back as a class
  of that name (`ObjectType('Item')`), or as a class nobody declares. `LatteEdgeScopeCollector::describeCapped()` (the
  opt-in narrowing) drops a description with `*` or `@`, one phpdoc-parser cannot parse and one that does not read
  back (the same `readsBack()`, 2026-12-04), so a named recursive alias (`list<array{…, children: list<Item>}>`)
  reaches no narrowing slice, an anonymous `__recursive<…>` does
  (`LatteEdgeScopeCollectorTest::testARecursiveAliasIsCapturedOnlyWhereItsDescriptionReadsBack`). `ScopeValueTyper`'s cache
  format 5. Pinned by `ScopeValueTyperTest::testADescriptionReadingBackAsAnotherTypeIsMixed` and
  `RecursiveTypesSpawnTest` (a class-local recursive alias reaches the template by its name, which reads back as a
  class there, so mixed).
- **Keywords.** `ClassNameScope::KEYWORDS` holds `__recursive` and `__recursion` (PHPStan reads both case-insensitively,
  `__recursion<N>` too), so qualifying a type for a template leaves a recursive type's binder and references as they
  are instead of reading them as classes (`ClassNameScopeTest`).
- **Depth cap.** `VarTypeExpressionChecker::isValidSuperType()` (only without `reportAnyTypeWideningInVarType`)
  descends into iterable value types; past depth 8 it compares the types whole
  (`VarTypeExpressionCheckerDepthTest`: two array types each other's value type, which ran 8 million levels deep
  before the cap).
- **The other hand-written descents over value or offset types**, audited 2026-11-30, are single steps or capped:
  `ComponentAdds::resolve()` (the 'dims' fixpoint, 8 rounds), `ContainerModel::walk()` (`RecursionCtx::DEPTH_CAP`
  8), `FormShapeProjection::container()` (depth 8), `TemplateEffects::carriers()` (depth 8, over expressions); one
  step each: `DynamicChildRead::type()`, `GetParametersReturnTypeExtension`, `ComponentAccessTypeResolver::lookupChild()`,
  `ComponentModelAccessDynamicReturnTypeExtension::replicatorComponents()`, `FormAccessExpressionTypeResolver::offsetType()`,
  `ChoicePartKeyRule::itemKeys()`, `FormWriteAccessRule::writeErrors()`, `FieldValues::enum()`,
  `FormValuesObjectShapeType`'s offset and iterable methods, `AssignedValueTyper::resolve()`/`assignedType()`/
  `withElements()`, `FormMacroTypeResolver::offsetType()`, `Lifecycle::requiredActions()`; every `TypeTraverser::map`
  stops at a reference.
- **Identities.** `FormShapeType` (`sameShape()`, `equals()`, the cache description's hash), `FormReplicatorType`
  (`equals()`, the cache description) and `FormMappedValuesType::equals()` compare and hash by
  `VerbosityLevel::cache()` descriptions, as `ContainerValueExtension::type()` keys a value: two differently bound
  recursive types printing alike at the precise level stay apart.
- **Classes of a parameter.** `ClassProfiles::atoms()` answers "no class" for a member that is no object
  (`isObject()->no()`) before giving up on a compound type, so an accessory array or a recursive array alias is no
  possible container (`ClassProfilesAtomsTest`).
- **Smoke.** `RecursiveTypesSpawnTest::testARecursiveAliasThroughEveryEntryPointEnds` passes a global recursive alias
  through a form's default values (`setDefaults()`, `setDefaultValue()`), a `{varType}` and a `@form-read-type`
  tag. On 2.4.0 the alias resolves everywhere (`array{title: string, children: list<Tree>}` in the form's shape and
  values, `string` for `$tree['title']`), no recursion marker, no internal error, the same warm and cold.

## Known limitations

- **A view built from parts (`setView($view . '-' . $lang)`) opens the view set; it does not become a pattern.**
  Path patterns cover file arguments (`setFile()`, engine renders); a computed view name links no template, so the
  templates such a presenter really renders keep their `Undefined variable` findings.
- **Templates rendered by name through a library are not traced.** A mail library resolving
  `<configured directory>/<name argument>.latte` with an `is_file()` check, keeping the template object in another
  object and rendering it later, crosses a vendor boundary at a configured directory and a cross-object receiver;
  neither is followed. Such templates are untraced entries: declare their variables in the template.
- **Event and callback renders are not entries.** Handlers registered on `onAnchor[]`/`onRender[]` and other
  callables writing the template are not followed; a template property written in one object and rendered by
  another is not linked.
- **Tags are matched by bare name.** A Latte 3 extension declaring only `n:name` also counts for `{name}`, which Latte
  rejects; that misses an error, never invents one. A renderer the walk describes no render of (its class context)
  registers no tags, as before tags were traced.
- **A provider an extension declares counts whatever its value.** Latte 3's `UIExtension(null)` declares `uiControl`,
  so a bare engine adding it is not reported, though the provider is `null` there.

- **Latte 2's `$iterations` counters are kept function-wide.** A counter's increment reads the counter, so liveness
  cannot tell a counter feeding only itself from one the template reads; `ImplicitBindingPruner` keeps every counter
  of a method or closure which reads `$iterations` anywhere and drops them all otherwise. A template reading the
  counter after one loop still gets the unused-value findings of the other loops' counters. Latte 2 deprecates
  reading `$iterations`, so the kept case is rare.
- **The hoisted `$iterator` is not restored after a nested loop.** Latte restores the outer loop's iterator after
  `{/foreach}`; the analysis drops that restore, so a read of `$iterator` after an inner loop types as the inner
  iterator — the same class — and the pruner, which follows the generated code, drops an outer `$iterator` that
  only such reads use.
- **A template property declared as a SUPERTYPE of the factory's configured class gets no factory
  variables.** The gate honours the declared type, but the factory instantiates its own configured
  class. A control declaring `/** @var Template */` — the base `Template`, which declares none of
  the six — while the factory really creates `DefaultTemplate`, which declares all of them, does
  receive `$user` at runtime. So the variables are present at runtime and absent from the analysis.
  This under-claims, which is the safe direction, and it is the dominant shape of the remaining
  `Undefined variable` findings for factory variables. Closing it
  means preferring the factory's configured class when the declared type is a supertype of it AND
  the value provably came from the factory.
- **`orisai.nette.latte.templateMissing` cannot fire for a renderer that links no template at all.**
  `TemplateTypeChecker::missingByHost()` iterates only `firstLinkedTemplates()`, so the finding is
  hosted on the renderer's first linked template — and a renderer whose *only* candidate is missing
  links nothing, which is exactly the case the diagnostic describes. Hosting such findings on the
  renderer's own `.php` file would close the hole, but the first real case it surfaces is a false
  positive: a base control deriving a template that does not exist, while the class is
  concrete-but-never-instantiated (no `new`, no DI registration — it exists
  only to be extended) so it never runs as itself. Suppressing that correctly needs an
  "is this class ever instantiated" analysis — effectively-abstract detection, which is dead-code
  territory this extension deliberately leaves to shipmonk/dead-code-detector. Reporting on it
  without that capability would trade a silent miss for a false positive on correct code, which
  ranks worse. Revisit if effectively-abstract detection lands. The hole covers a control with no
  layout channel (its only possible record source is its own missing view candidate) and, because of
  *Layout reachability* (above), a presenter with a missing view whose layout link is (correctly)
  dropped: it links no template at all, per the *Consequence for `orisai.nette.latte.templateMissing`*
  note above.
- **`{default $x = expr}` and null diverge from runtime in one case.** It is modeled as
  `$x ??= expr`, but Latte's runtime `EXTR_SKIP` checks variable *existence*, not nullness: a
  variable that already exists but is `null` keeps `null` at runtime, while the analysis sees the
  default's type. Not expressible in PHP scope semantics (both `??=` and `isset()` guards drop
  null the same way).
- **A declared property is a parameter even when nothing ever writes it.** The same class of
  declaration-versus-runtime-existence gap as the `{default}`/`EXTR_SKIP` divergence above, on the
  other declaration channel. `{templateType C}` where `C` declares `public int $x;` makes `$x`
  definitely defined (*Typing templates* explains why that is deliberate) — but the runtime walk
  this models is one predicate stricter. `Nette\Bridges\ApplicationLatte\Template::getParameters()`
  (v3.1.15) iterates the very same `getProperties(ReflectionProperty::IS_PUBLIC)` set that
  `PropertyTypeResolver::resolveAllPublic()` does, and exports each entry **only** if
  `$prop->isInitialized($this)` — so an uninitialized typed property is absent from the exported
  array. If nothing ever writes `$x`, the variable does not exist at render time and Latte renders
  it empty, with zero signal from either side. A missed detection, never an invented one — the
  analysis is optimistic here, never wrong in the reporting direction.
  Pinned by `tests/Integration/Latte/Integration/Fixtures/declared-parameters.latte` and, in its
  sharpest form, by `DeclaredParametersMultiRendererTest`: one template, two linked renderers, one
  declared property written by exactly one of them and another written by neither — both stay
  defined for both renderers. That test also shows the write information is not missing, merely
  unconsulted: `PhpRenderFacts::getAssignments()` already records it per renderer (one carries the
  assignment, the other reports none), and today only `dumpLatteRenderFacts()` reads it.

  **Viable closure.** If the template class can be constructed directly (`new ExampleTemplate` — a
  strict, checkable boundary, and one PHPStan could in principle honour unaided), the writes could
  be scanned from the PHP class alone and a never-written declared property reported at its
  declaration site rather than at every use. The per-renderer assignment facts above are a second
  route, cheaper but weaker: renderer writes are not the only writes (`setParameters()`, a parent's
  `beforeRender()`, a trait), so that route would have to stay OPEN — never false-closing a
  property just because no renderer write was found. Neither is implemented; both are paths, not
  promises.
- **An uninitialized `#[TemplateVariable]` presenter property is claimed present (ruling).**
  nette/application 3.2's `Presenter::sendTemplate()` copies only initialized `#[TemplateVariable]` properties
  (`ComponentReflection::getTemplateVariables()`); `FactoryProvidedVars` claims every public non-static attributed
  property of the renderer and its parents as present, because initialization is runtime state and the canonical
  `#[TemplateVariable] public string $title;` assigned in an `action*()`/`render*()` method would otherwise be a
  systematic false `Undefined variable`. The cost is a missed report when a presenter never assigns the property.
- **Latte 3 compile limitations** — textual pairing of unknown tags, the `getFile()` origin check of vendor
  throwables, unmodelled sandbox policies — are listed in [latte-versions.md](latte-versions.md#known-limitations).
- **Filters and functions registered as anonymous closures are untyped.** `CallableTargetResolution` resolves a
  named-method or plain-function closure to its declaration; an anonymous closure (`{closure}`, and on a Latte 2
  harvest any closure) has none PHPStan could reflect — the harvested `Closure` is a runtime value only. The tables
  register `Helpers::untypedFilter()`/`Helpers::untypedFunction()` (`mixed ...$args`, returns `mixed`) for it, a
  closure a filter loader answers included: the call is known, never `orisai.nette.latte.unknownFilter`, but neither
  its arguments nor its result are checked.
- **A purely virtual `@property` tag on a `{templateType}` class contributes no parameter.** The
  declared surface is `ReflectionClass::getProperties(IS_PUBLIC)` — native reflection — so a
  class-level `@property Foo $x` with no backing property statement is invisible and `$x` is
  reported as `Undefined variable`. A real property whose type comes from its own `/** @var Foo */`
  docblock is fine; only the backing-less virtual form is affected. Pinned by the `$virtualOnly`
  row of `declared-parameters.latte` and by `PropertyTypeResolverTest`.
- **A typed `{var T $x = expr}` / `{default T $x = expr}` anchor is not expression-type-checked.**
  Placement (*Mid-file `{varType}` placement*) still applies, but `DeclarationInjector` rewrites a
  typed one into a static-property carrier (`self::$prop_N_x = expr; $x = self::$prop_N_x;`), so the
  assignment `orisai.nette.latte.varTypeNativeType`/`orisai.nette.latte.varTypeType` would read is no longer the author's
  expression. Declaring the same variable twice (once with the tag's own type prefix, once with a
  mid-file `{varType}`) is the only shape affected; the typed form's own `expr`-against-`T` check
  still runs, so nothing goes unchecked — only the redundant second declaration does.
- **A `{capture}` anchor is not expression-type-checked either.** It is a valid placement anchor,
  but the captured value is produced by output buffering, which this pipeline models as a fixed
  runtime helper call rather than the template's real content — comparing a `{varType}` against the
  model's return type would say nothing about the template.
- **Include-site literal arguments widen to their general kind** in the declaration-derived
  pathway (`x: 'abc'` types as `string`, not `'abc'`) — a safe, never-suppressing widening; the
  narrowing store pathway carries precise literals where captures exist.
- **`(expand)`-splatted include arguments contribute `mixed`** to the target's context — they
  aren't destructured statically.
- **`{embed file}` is modeled as an include-style union, but every supported Latte line isolates it** to the
  tag's own explicit args (*Include isolation* above) — an over-approximation of the
  embed target's scope that can only miss findings, never invent them. It under-reports only for a
  project that uses the tag.
- **Dynamic include/extends targets are reported, not followed** (`orisai.nette.latte.dynamicInclude` /
  `orisai.nette.latte.dynamicExtends`); the target file is never analyzed for that edge.
- **Filter availability from the engine harvest is global, not per-context.** A filter/function
  discovered via `CustomsHarvester` (*Custom filters, functions and macros* above) is treated as
  available to every template, regardless of which presenter/control actually wires it at runtime.
  Per-template customs (`{templateType}`'s own methods, same section) and render-time filters
  (*Render-time filters and functions*, scoped by the renderers reaching a template) are the channels that ARE
  scoped.
- **Per-template customs are scoped to the declaring template only, by deliberate, strict design —
  see *Per-template customs* above for the full runtime-leak rationale and the documented
  recommendation for new code.**
- **Render-time registration is modelled for filters and functions, and only where the walk sees it.**
  `$compiler->addFilter()`/`addMacro()` stay unknown names; a template-aware render-time function is
  checked without its template argument. A registration on an engine the walk cannot tie to a template
  (a `Latte\Engine` from a factory, a template reached through a foreign object, a closure body,
  a statement nested in an expression), or by a renderer discovery does not link to the template (an
  engine's own `render($file)` links nothing), is unknown there; a dynamic name opens the set instead
  (*Render-time filters and functions* above). Closure stubs read native types only, and a callable
  whose stub cannot be printed is untyped. On Latte 2 `CaseMismatchScanner` does not compare against
  render-time names.
- **Registration paths are modelled for the renderer's own template objects only.** The render contexts
  (*Paths* above) follow `$this->` calls, lifecycle hooks, signal handlers, form-event callbacks and the callbacks
  the renderer appends to an `on<Event>` list of another object (a component its factory creates), which run as a
  maybe in the signal step; a callback
  of another kind, a dynamic call (`$this->$method()`, reported as a method no lifecycle path calls, so its
  registrations might exist), a template another object hands over and another object's template are not
  followed. `shutdown()` counts as before the render (the full-page render follows it; an AJAX snippet renders
  before it). A renderer with no render the walk sees falls back to its class-wide registrations. Discovery
  still links a view's template by the class-wide view set, so a view no path ends at any more (its action
  always changes the view) keeps its record and reads every context of the renderer. `templatePrepareFilters()`
  (Latte 2 `onCompile`) is not read.
- **The case-mismatch scanner does not see `n:attribute` expressions.** `CaseMismatchScanner` only
  tokenizes `Latte\Token::MACRO_TAG` text; a filter/function name written exclusively inside an
  `n:attribute` value (e.g. `n:if="$x|upper"`) never reaches it — accepted, documented gap.
- **`n:attr` bodies are invisible to fact-extraction depth tracking.** `TemplateFactExtractor`
  tracks nesting depth from `MACRO_TAG` tokens only; `n:if`/`n:foreach`/... n:attribute pairs never
  emit those tokens (only `HTML_ATTRIBUTE_BEGIN`/`END`), so a `{var}`/`{default}` inside an
  `<div n:if>` body is counted as top-level, same as if it were outside the div — and a `{varType}`
  inside an n:attributed element within a block body likewise counts as body-top-level, i.e.
  contract-bearing. Affects only fact extraction (what gets exported for cross-file and block
  contracts — including the macro line map that feeds provenance tips, so code generated by an
  `n:attribute` macro never gets a macro provenance tip either), not analysis inside the file
  itself.
- **A same-file, fully param-less block's body `{varType}` gets no missing-variable checking.**
  Such a block is also reachable through real Latte's universal `get_defined_vars()` +
  `extract($ʟ_args)` prolog — ambient loop/conditional locals the includer never formally declares
  — which this pipeline's static reconstruction cannot see. Mismatch-checking stays fully live
  whenever the name is passed as an explicit arg (that visibility channel is independent of
  same-file-ness); only the missing-variable dimension is exempted, and only for a block with zero
  own params (an own param never gets this fallback at all, so it's never exempted). Example: a
  param-less `{define item}` block included inside `{foreach $items as $c}` reads the ambient `$c`.

### PHP-side bridge (render facts and pairing)

SP1/SP2 are the bridge's fact-extraction and pairing stages (*`dumpLatteRenderFacts()`* and
*Template-class pairing* above); SP3 is template-file discovery (*Template-file discovery* above,
with its own limitations below). From the pairing design spec:

- **Verdicts are class-scoped; a template file rendered by multiple classes has no merged view
  until SP3 links files.**
- **Intra-channel drift detection sees what the trace runs of the class (its own methods, the
  resolved `createTemplate()`); cross-class flows stay out.**
- **Per-site pairings record only an explicit `::class` argument. A bare factory call carries
  no per-site pairing at all — the container default surfaces only through the class-level
  `factoryDefault` rung of the ladder, resolved as a VALUE (the C1 mechanism) — and a per-site
  dynamic class argument is likewise not recorded, not even as opaque.**

And the implementation-ledgered additions:

- **Assign-form vs return-form `X::create()` asymmetry.** `$template = X::create()` records a
  `factoryStatic` per-site pairing; `return X::create()` outside a convention hook is invisible
  to per-site extraction. Since per-site pairings never enter conflict judging, the asymmetry
  can never mint a wrong conflict — the cost is only a missing per-site line in the dump.
- **Runtime×runtime disagreement is not a conflict kind.** A class carrying both a convention
  hook and an own `createTemplate()` override that name different classes raises no conflict:
  the model compares declaration↔runtime and within one channel only. The primary
  deterministically prefers the convention hook in that (rare) coexistence.
- **Candidate observation sites are line numbers without files.** Conflict/opaque anchors and
  dump site lines assume the entry class's own file; a candidate observed in a cross-file
  helper (an app-root ancestor's method) may anchor its line in the wrong file's numbering.

### Template-file discovery

- **Inherited sites are anchored by line number, not by file identity** — one SP4 item with two
  halves. An opaque discovery entry carries `{reason, line}` with no file: the rule corroborates
  the line against the analysed file's *own* `setFile` lines and falls back to the class
  declaration when it does not match, which is a heuristic — two classes in an inheritance chain
  whose `setFile` calls happen to share a line number would corroborate each other. `MutationFact` has no site file at all, so an
  ineffective `setView()`/`changeAction()` inherited from an ancestor would report at the
  ancestor's line number *in the descendant's file*. The fix for both
  halves is the same: carry `site: {file, line}` on `MutationFact` and on `DiscoveryFact`'s opaque
  entries (and bump the facts `FORMAT_VERSION`), replacing the heuristic with exact identity.
- **Abstract renderers that contribute a renderable site of their own are still diagnosed, with
  low actionability.** An abstract class never runs — Nette's `PresenterFactory` rejects an
  abstract presenter outright and no control can be instantiated — so a class with neither an own
  `setFile` nor an own view site is skipped entirely (its concrete descendants report on their own
  account). One with an own site is *not* skipped, and its finding is a true positive that the
  reader can only act on in the descendants: an abstract base whose `createTemplate()` writes a
  dynamic path really is an opaque channel, but "fix it" means fixing every concrete class below
  it. No blanket `isAbstract()` skip: most abstract presenters reverse-map cleanly and stay silent
  anyway, and an abstract control base that does report is meaningful.
- **An open view set is not diagnosed anywhere.** A dynamic `setView($x)` makes every per-view
  check skip that class silently — visible only through `dumpLatteDiscovery()`'s `open view set:
  yes` line. A class that opens its view set usually also has an opaque channel which is reported;
  one that opens it *without* any other opaque channel goes completely unremarked.
- **`orisai.nette.latte.orphanTemplate` is advisory and must never be auto-fixable.** dead-code-detector may
  auto-fix because its assumptions over-approximate *usage* (a call on `mixed` marks every
  same-named method used), which makes deletion conservative. This check has the opposite bias —
  it *under*-detects usage (opaque `setFile` arguments, dynamic includes, unassigned locators,
  channels not modelled at all) — so "we failed to detect the usage" and "certainly dead" are not
  distinguishable, and a fixer acting on it would delete live files. That is not theoretical: an
  earlier revision reported templates as dead while they were rendered in production through a
  setter variant the model did not yet follow. Structurally enforced —
  the rule carries no fix payload and `LatteFixStrippingRule` drops any that appeared — but treat
  every orphan finding as a lead to verify, never as a deletion order.
- **A `{templateType}` on an *include-only* file is never compared with the template class its
  includers are rendered with.** Its *variable* contract is checked on every include edge, as for
  any declaration (*Declarations are a checked contract* above — the declared class's public
  properties are exactly the declared variable set). What is not checked is the *class* half:
  `orisai.nette.latte.templateTypeMismatch` compares a declaration against the verdicts of the renderers the
  discovery store links to that file, and a partial no renderer renders has none, so a partial
  declaring `{templateType C}` whose only includer is rendered with an unrelated `D` passes
  silently even though it reads members `D` need not have. The includer→included template-class
  contract is a backlog item; both halves of the include edge are checked today only at variable
  level.
- **`orisai.nette.latte.includeIsolation` has no detection power over undeclared include targets.** The whole
  isolation worklist is visible as `variable.undefined` inside the targets, not through the flag,
  because `orisai.nette.latte.includeMissingVariable` fires only when a *target declares* the variable
  (*Include isolation* above has the derivation). Re-run the flag after each declaration
  wave; its findings grow exactly as `{varType}`/`{parameters}` coverage on include targets grows.
- **`{embed}` is modelled as a union although every supported Latte line isolates it** — the pre-existing
  entry above; a real over-approximation for a project that uses the tag.
- **A file reached from PHP *and* via layout stays ambiguous.** A discovery edge carries no
  variables (marker-only, by design), but a layout edge carries the child's finished main scope —
  its top-level `{var}`s included. A template that is both rendered directly by a renderer and
  reached as a layout therefore analyses under the union of a variable-less context and
  variable-carrying ones, and nothing in the model distinguishes which variables really exist at
  render time. Root-context provisioning across the PHP boundary is the scope that closes this.
- **Templates outside the first-party paths (the configured `paths`) are analysed but never orphan-checked.** The
  reachability check is scoped by the first-party paths (the configured `paths`, `orisai.trace.projectPaths`), so templates
  outside it — analysed, edge-indexed and type-checked like any other — are structurally outside the
  orphan verdict. This is the same
  boundary that keeps test fixtures out; widening it means widening the first-party root, with
  everything else that follows from it.
- **Two opaque channels remain by construction**: a `setFile()` argument that is not a static
  literal or a recognized convention call (a formula, or a single static `return <path>;`), and a presenter class whose name does not reverse-map
  through the application mapping (the round-trip guard refuses a lossy inverse rather than invent
  a name). Both are reported (`orisai.nette.latte.fileDiscoveryOpaque`), never guessed, and both close the
  per-view checks for their class rather than answering from an incomplete candidate set.
- **Multi-renderer templates are checked per renderer.** A template linked to several renderer
  classes is compared against each verdict separately; there is no merged cross-renderer view, so
  a conflict *between* two renderers of the same file surfaces only as two independent findings.
- **Layout discovery models the vendor walk only.** An override of `formatLayoutTemplateFiles()`
  would need its own vocabulary entry (`vendor-layout-walk` is the only
  applicable name today) or its layout channel goes opaque.
- **A dynamic layout argument suppresses the auto-layout edges and the runtime does not.** A
  `{layout $x}`/`{extends $x}` counts as a declared layout for `TemplateEdgeIndex::autoLayoutApplies()`,
  so no auto-layout edge attaches to that template — the owner's amendment, routing a non-literal
  argument through the same OPEN handling `dynamicExtends` already gets. Vendor disagrees, and the
  parity probe pins vendor's side deliberately
  (`LayoutSuppressionParityTest::testDynamicLayoutResolvingToNullStillFallsThroughToTheFinder()`): an
  `$x` evaluating to `null` leaves `$parentName` null and `UIRuntime::initialize()` runs the layout
  walk anyway. This is the one layout rule that is a **known divergence rather than parity**, and the
  model under-approximates: a layout reachable only through such a template loses that incoming edge,
  which can add an `orisai.nette.latte.orphanTemplate` lead but never silence one. In practice the layouts
  the walk would reach are usually live roots on their own store records regardless of the edge.
- **The SP2 carries still apply**: a return-form `X::create()` outside a convention hook records no
  per-site pairing (assign-form does), and vendor suffix-magic `formatTemplateClass()` naming is
  under-detected — both documented under *PHP-side bridge* above, both able only to omit a line,
  never to invent one.

## Operational notes

- **Naming a `.latte` file directly on the command line re-enters the parser.** PHPStan builds reflection
  source locators per analysed path: a directory gets an
  `OptimizedDirectorySourceLocator`, whose class→file map comes from tokenizing raw file text — no
  raw template declares a class, so a directory-shaped run never asks the parser about a template at
  all. A *file* gets an `OptimizedSingleFileSourceLocator`, which answers **every** identifier
  lookup by fetching that one file's nodes, and which latches its symbol set only once that fetch
  returns. Parsing a template asks the `ReflectionProvider` about classes — `PairingJudge` checks
  whether a recorded renderer's paired template class exists — so the fetch re-enters
  `LatteRoutingParser::parseFile()` for the file it is already parsing, which asks again, without
  bound. PHP 7.4 has no stack-limit detection (`zend.max_allowed_stack_size` is 8.3+), so unguarded
  re-entry overflows the C stack and kills the process with `Segmentation fault (core dumped)`, exit
  139, and no output whatsoever — before the first analysed file is reported. Only a single-file run
  such as `phpstan analyse templates/@layout.latte` can trigger it, and only for a template some
  renderer records (otherwise there is nothing to reflect). `LatteRoutingParser` guards re-entry per
  file and answers the nested fetch with the compiled
  class alone — no contexts, no injected declarations, no edge constants — which is exactly the
  question asked (*which symbols does this file export*) and nothing more. Answering `[]` instead
  terminates too but is observably wrong: the locator would latch an empty symbol set and PHPStan
  would abort the file with *Class LatteTpl_… was not found while trying to analyse it*. Nothing
  leaks across runs — `LatteReflectionCacheBypass` drops every `osfsl-*` cache key holding a
  `.latte` path — and once the outer parse returns, the parser's own memo serves every later lookup
  the full AST. Pinned by `SingleFileReentrancySpawnTest`, which asserts on the child's **signal**:
  a segfaulted child produces no output to assert on.
- **Enabling Latte analysis on an existing project** changes more than the template findings. A
  dead-code detector (shipmonk's included) sees template-side usage of PHP methods only while
  `.latte` files are analysed, so switching the flag off after a baseline was generated with it on
  reports every method called only from templates as dead. Expect the first baseline to be
  dominated by `variable.undefined` from templates with no declarations at all; declaring a
  template's type removes these incrementally (*Typing templates* above). The cold run costs
  roughly twice a PHP-only run, and each parallel worker holds its own compiled templates.
- **Determinism (amended for narrowing)**: compilation is a pure function of (template content,
  macro set, harvested-customs state, edge-index content, narrowing store content) — with the
  narrowing store held fixed, cold, warm, and no-cache runs produce identical output, checked by a
  dedicated determinism test over the fixture corpus (parallelism-independence follows from the
  store's single end-of-run writer and canonical serialization, not from a parallelism-varying
  test; the harvest is per-process-memoized, proven byte-identical across two harvests of the same
  state). PHPStan's persistent reflection caches key `.latte` entries by file content hash alone,
  while compiled templates also depend on neighbor-derived contexts, so `LatteReflectionCacheBypass`
  keeps `.latte` entries out of `cacheStorage`; without it a cross-invocation stale reflection is
  possible.
  The store itself is not an input held
  constant across a *regeneration* sequence: it is a fixpoint reached by repeated plain
  analysis runs (see *Call-site narrowing* above), and re-running at the committed
  fixpoint changes nothing — the store stays byte-identical, and a run which would move it fails
  with `orisai.nette.latte.narrowingStoreChanged`. Before narrowing existed, determinism meant cold == warm unconditionally; that
  weaker claim now holds only once the store is fixed, which is exactly what the committed,
  gated store guarantees in practice.
- **All four store-consuming diagnostics are answered at the AGGREGATE stage**, from PHPStan's
  merged collected data (`LatteTemplateGraphRule`, a `Rule<CollectedDataNode>` the finalizer runs
  after the result cache has been restored *and* saved), never from a template's own parse. That is
  an invalidation requirement, not a structuring preference. Each of the four reads a fact derived
  from files other than the template it reports on, through a channel PHPStan's result cache does
  not carry: reachability and the missing-view host are whole-graph fixpoints, and the
  `{templateType}` checks compare the declaration against the renderer's *pairing verdict* — whose
  primary channel is a `return X::class;` inside a **method body** — and against the paired class's
  own hierarchy. A body-only edit leaves every signature byte-identical, so
  `ResultCacheManager::exportedNodesChanged()` returns null and the dependent-files loop is never
  reached; the paired class is not a dependency of the template at all; and neither fact moves a
  discovery record, so no tracked neighbourhood value moves either. Answered per-file (as `templateTypeMismatch`/`templateTypeRequired`
  were until this was fixed), the finding went permanently stale in **both** directions — a missing
  mismatch after the edit, a phantom one naming a class the renderer no longer pairs after the
  revert, both surviving repeated warm runs at *0 files will be reanalysed*. The aggregate placement
  needs no cache salt and no invalidation edge, so it costs the store's propagation granularity
  nothing. It must also never be replayed from a previous run: under `reuseCollectedDataRuleErrors`
  the rule tracks `RerunValueExtension`, a value no two runs share. Pinned by a cold-vs-warm matrix
  (`tests/Integration/Latte/Invalidation/`) covering file-level events, signature-level
  edits, body-only edits at every hop distance, and inverse controls that fail if invalidation is
  ever made coarse to buy the agreement.
- **Result-cache invalidation across include edges** uses three complementary mechanisms: PHPStan's
  own per-file content hash (an edited `.latte` always re-analyzes itself); an exported edge
  fingerprint constant on each compiled class, so a change to a file's outgoing sites or
  cross-file-consumed facts propagates to its dependents (the dependency itself comes from a
  `Helpers::analyzed(\LatteEdge_…::class)` call per neighbour, a class `LatteTemplateSourceLocator` declares in the
  neighbour's file without compiling it, so analysing a template never compiles its neighbours); and the `neighbourhood` value every template
  tracks (`TemplateNeighbourhood::digest()`): the edges of the template's connected component in the
  template graph (explicit include/layout/import/embed edges, discovery-derived layout edges and their
  ancestors) and every member's discovery records. A *brand-new* include of an otherwise-unchanged
  file, a removed one, or a moved record re-analyses that component and nothing else
  (`IncludeTopologyInvalidationTest`). The component is the smallest set no context, block table or
  layout walk leaves, since a template is analysed per incoming context, transitively. The global
  harvest salt and the template factory wiring are two more values every template tracks. The digest
  holds the component's edges and records, not what its members pass along them: an argument edit in
  `a.latte` moves `a`'s exported edge fingerprint, which re-analyses its direct targets only, while
  the argument reaches every template below — `a` includes `b` with `x => 1`, `b` includes `c`,
  `c` reads `$x`. So every template also tracks the file of every transitive includer
  (`TemplateNeighbourhood::ancestors()`) as a plain file dependency: an includer edit re-analyses the
  templates below it and nothing beside or above it. With narrowing on, a template also tracks the
  slice file of every transitive includer — the captures `ContextResolver` overlays — and its own
  slice, which its include contract checks read (`IncludeContractChecker`,
  `DeclarationInjector::capturedBlockArgTypes()`), as plain file dependencies, which hold wherever
  the store lives and also when the slice appears only after the run that wrote it. The template
  reporting `orisai.nette.latte.customsHarvest` (the first of the universe) tracks
  `LatteTemplateValueExtension`'s `harvestHost` value, so the next one takes the report over when it
  is deleted.
  PHPStan's own
  propagation from a changed dependency to its dependents is **single-hop**: it fires only for files
  whose OWN content hash genuinely changed, not recursively for files that merely got swept along as
  a dependent-of-a-dependent. `{templateType C}` support therefore gives EVERY `.latte` file a direct
  dependency edge to every `C` reachable ANYWHERE in its own transitive outgoing include graph
  (`LatteRoutingParser::reachableTemplateTypeClasses()` walks `{include}`/`{layout}`/`{extends}`/
  `{embed}`/`{import}` targets recursively, cycle-safe, feeding
  `DependencyEdgeEmitter::emitTemplateTypeRef()`) — not just a class the file declares itself — and
  folds the UNION of every reachable `C`'s resolved public-property shape into the file's own
  fingerprint value (`EdgeFingerprint::compute()`'s `$templateTypeVars`). A property/method/docblock
  edit to `C` reaches every file that transitively reaches it, at any include depth. Verified
  empirically both ways: `TemplateTypeCustomsInvalidationTest` (same-file case) and
  `TemplateTypeCustomsTransitiveInvalidationTest` (A includes B, B declares `{templateType C}`, A
  never touches C's file directly — proven RED against the direct-edge-only fix, GREEN once the
  transitive walk was added).
- **PHP-side render facts** are tracked per class: `LatteDiscoveryRule`, `LattePairingRule` and the
  render-facts dumps declare `LatteRenderFactsValueExtension` for the class they describe, valued by
  `PhpRenderFacts::getCanonicalHash()`. The facts are read off ancestors' method bodies, probed template
  paths, listed directories and the live container, none of which the class's own file reflects, so a
  body edit two classes up or a view template appearing re-analyses the class on the same run. The
  `PhpFactsCache` envelope serving them is validated by its read set, probes and live values, and
  by the class names the walk found missing (`AbsentClassLog`, every `RenderFactsAssembler::hasClass()`
  answering no): a paired template class created later invalidates the envelope, which no read-set
  file would. A class firing an event depends on the value of the handlers other code appends to it
  (`NetteTracing\EventHandlerValues`, recorded through `ValueDependencyLog`), so an append in a file
  the walk did not read invalidates the envelope too
  ([tracing.md](tracing.md#handlers-other-classes-append)).

## Outlook

- **Phase 2 — done.** Custom filters, functions, and macros are discovered statically: global
  registrations via a real, harvested Latte engine (the application's compiled DI container through
  `orisai.nette.dic.containerLoader`, or `orisai.nette.latte.engineLoader` for pure `latte/latte`), per-template registrations
  via Latte's own `{templateType}` + `processParams()` mechanism. See *Custom filters, functions
  and macros* above. Render-time `addFilter()`/`addFunction()` calls from presenter/control PHP code are
  read by the phase-3 render walk (*Render-time filters and functions* above); `addMacro()` is not.
- **Phase 3** — presenter/control render analysis (`$template->x` assignments, `render`/`setFile`
  resolution) to provide real root contexts across the PHP↔Latte boundary, add the convention
  edges that lift the `orisai.nette.latte.unknownBlock` suppression above, and model imperative
  filter/function/macro registration (filters and functions are modelled, see *Render-time filters and
  functions*; macros still report as unknown, see *Known limitations*).
  Three slices are shipped: per-class render-fact extraction (*`dumpLatteRenderFacts()`* above),
  template-class pairing (*Template-class pairing* above) and template-file discovery
  (*Template-file discovery* above — convention edges now exist for every linked template, which
  is what lifted the `orisai.nette.latte.unknownBlock` suppression there). The variable payload is shipped too
  (*Template variables assigned in PHP* above); what remains is the component-tree contexts that would make those
  contexts per-render-site, and writes on another object's template (`$control->template->x = …`).

## Bootstrap files and the parse-time `{templateType}` lookup

**The properties of a `{templateType}` class and of a typed template class** (owner's ruling of 2026-11-30, "Agreed")
are read through PHPStan's reflection by one service, `Declarations\TemplateClassProperties` (reached through
`TemplateEdgeIndex::getTemplateClassProperties()` by `DeclaredVarsResolver`, `DeclarationInjector`,
`DeclarationConsistencyChecker`, `LatteRoutingParser::templateTypeVars()` and `DependencyEdgeEmitter`, and by
`FactoryProvidedVars::declaredVariablesOf()`): the set is the native reflection's public properties — what
`Template::getParameters()` exports at runtime: static, inherited and trait properties included, a class-level
`@property` tag not (Latte 3's `{templateType}` compiles to nothing; Latte 2's to the same set) — and each type is the
property's readable type as PHPStan resolves it, described by `ScopeValueTyper::describe()`. Differences from the
runtime reading before: a class only the analysed paths declare is read without an autoloader; a PHPDoc type is
PHPStan's (a class-local `@phpstan-type` alias resolves instead of being qualified as a class name, `@extends`
generics bind as PHPStan binds them, a type `describe()` cannot spell back is `mixed`); the class's own methods as
`{templateType}` customs (`TemplateTypeCustoms`) and the factory's variables' runtime gates
(`FactoryProvidedVars::readTemplateClass()`: defaults, native types) still need PHP to load the class. A unit test
building these classes by hand without a container reads the class at runtime (`TemplateClassProperties::runtime()`).
Pinned by `TemplateClassVariablesSpawnTest` (a class the autoloader refuses: alias, PHPDoc-only, static, trait,
`@property`, an unknown class).

The remaining parse-time lookups (`TemplateTypeCustoms`) still use a runtime `class_exists()`: `{templateType X}` was resolved with a runtime `class_exists()` while the template is *parsed*
(`DeclarationInjector`, `DeclaredVarsResolver`, `LatteRoutingParser::templateTypeVars()`). PHPStan
2.2 defers `bootstrapFiles` to right before the analysis, but `ResultCacheManager::restore()` parses
every changed file first to diff exported nodes — for a changed `.latte` that is the whole pipeline,
before any bootstrap-registered autoloader exists. The memoised result (this process, or a worker
forked from it) then reports `orisai.nette.latte.unknownType` where a cold run does not.

`BootstrapFilesLoader` closes that gap: the routing parser runs `%bootstrapFiles%` (with PHPStan's
`$container` in scope, exactly like `CommandHelper::executeBootstrapFile()`) before the first
`.latte` parse in a process and publishes their autoloaders through
`BootstrapFilesRunner::mergeNewAutoloadFunctions()`; PHPStan's own later run of the same files is a
`require_once` no-op. Consumer-visible consequence: whenever a `.latte` is parsed in the main
process before the fork — every warm run with a changed template, and any pre-fork `LatteTpl_*`
reflection — the resources a bootstrap file opens (database connections, sockets) are inherited by
the forked workers again, which is what PHPStan's deferral was avoiding. Without the runner's
publishing hook the loader does nothing and leaves the files to PHPStan. Long-term direction:
resolve `{templateType}` class existence at analysis time (through the reflection provider) rather
than at parse time, which makes the early load unnecessary; since 2026-11-30 the properties are read through the
reflection provider (above), so the early load matters only for `TemplateTypeCustoms` and the container loaders.

The readers of the container loaders run the same loader before their first `require` of a loader
file: `TemplateFactoryDefaultResolver` (the factory default, wiring and service types), `DiscoveryResolver` (the
presenter mapping) and `EngineSource` (the harvested engine). Each creates a service, whose
dependencies are often application classes only a bootstrap autoloader loads — an application's
container loader commonly withdraws the autoloaders it registered while compiling. All three are first
asked in the coordinator, by the pre-analysis discovery build and by the value extensions
`restore()` consults, so without the early load the coordinator read "no factory" while a spawned
worker read the real one: the `templateFactory` value and the render facts of every renderer
differed on every run, every warm run re-analysed every template and renderer, and the `PhpFactsCache`
envelopes, which store the factory default, were rewritten by each side in turn, so the
coordinator re-walked every renderer. A forked worker inherits the coordinator's memoised "no factory"
and analyses the whole run with it. Every warm run with Latte on therefore runs the bootstrap files in
the main process before the fork when a loader is configured.
