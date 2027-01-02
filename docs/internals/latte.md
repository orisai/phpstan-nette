Maintainer documentation; the user-facing guide (configuration, identifiers, debug dumps) is [../latte.md](../latte.md).

# Latte template analysis

`src/Latte/` makes PHPStan analyse `.latte` templates natively: each template is compiled with the real Latte
compiler, the compiled PHP is reduced to an analysable shape, and the result goes through PHPStan's normal pipeline
(result cache, baseline) with errors reported on the `.latte` lines. Vendor `@internal`-API errors are ignored on
`.latte` paths, because generated template code necessarily calls internal Latte/Nette runtime APIs;
`orisai.nette.latte.internalAccess` covers the user-written side of that gap.

## What is analysed

`fileExtensions: [php, latte]` with `orisai.nette.latte.enabled: true` makes PHPStan's file finder pick up every
`.latte` file under the analysed paths alongside `.php` files: no separate scan, so parallelism, the result cache and
the baseline apply uniformly. `config/latte.neon` ships `enabled: false`. Every parameter of this area is under
`orisai.nette.latte`.

Everything that reads Latte's own API or depends on the shape of its generated code sits behind `LatteVersionAdapter`
([latte-versions.md](latte-versions.md): shape families, adapter contract, the Latte 3 compile, method layout, line
markers, the upstream corpus). `LatteVersionAdapterFactory` is the one version switch, asked only on the first parse
and the first harvest.

Template facts take one route. `TemplateEdgeIndex::declarationsFor()` (and the nullable `findDeclarations()`, null for
an unreadable file) is the single declarations reader: contract checks, declared-vars resolution, placement checks,
the `{templateType}` collector and the debug dump all read through it, and `factsFor()` caches under a
content-addressed node id carrying the family and `LatteVersionAdapter::factsSalt()` (the harvested engine's syntax
and tags decide the parse), so a different family or engine never reads another's cached facts; `FormMacroCollector`'s
sites are keyed the same way. On Latte 3, `NodeFactsExtractor` reads the node tree of the one parse before the
compiler passes mutate it, which keeps both adapters' facts byte-identical
([latte-versions.md](latte-versions.md#facts-from-the-node-tree)).

### The compile

On Latte 2, `LatteCompiler` (`src/Latte/Version/Latte2/`) runs the real `Latte\Parser`/`Latte\Compiler` (no
`Engine::compile`, no engine cache, no application boot) with the five built-in macro sets (`CoreMacros`,
`BlockMacros`, `UIMacros`, `FormMacros`, `CacheMacro`) plus the macro sets harvested from the application's engine. On
Latte 3, `Latte3Compiler` calls the engine's own `parse()` and `generate()` with the fixed or harvested extensions and
`AnalysisExtension` ([latte-versions.md](latte-versions.md#latte-3-compile)). Macros generate code, so compiling for
real gives ground-truth semantics instead of a hand-maintained re-implementation. The compiled class name is derived
from the file path, never from content, so it is deterministic across runs.

The compiled PHP then goes through the post-compile passes of `src/Latte/Postprocess/`, in this order.

### Line remap

Every generated node is retagged with its `.latte` source line (`LineMapper`, the adapter's marker pattern).
Unmarked non-echo statements a macro emits before its marked statement take that marker's line, because Latte marks
only the last statement of an attribute macro. The rule cannot tell such a prologue from an unmarked non-echo
statement a macro emits after its marked statement (the iterator restore after `{/foreach}`), which therefore takes
the next marker's line too, as do a method's unmarked prologue lines and the continuation lines of a multi-line
statement. Findings can only relocate: the line map never changes a typing verdict.

The passes below write nodes of their own. One that stands for a tag takes the line of the tag, and the last step,
`LineMapper::complete()`, gives every node still without a line that of its statement, or for a statement of the first
node in it with one. Without a line PHPStan reports on line -1, which no ignore comment reaches.

### Typed declaration injection

`DeclarationInjector` replaces the `extract($this->params)`/`extract($ʟ_args)` prologue with explicit, typed
parameters and locals (*Typing templates* below), after folding Latte 3's `main`/`prepare` split back into the Latte 2
layout ([latte-versions.md](latte-versions.md#method-layout-and-line-markers)). A parameter whose type the template does
not write carries `INFERRED_TYPE`: its generic class without types (`missingType.generics`) is the PHP code's, where
PHPStan reports it, so the template gets no finding for it.

### Plumbing elimination

A registry of eliminators for each Latte line's finite set of emission patterns reduces generated scaffolding to the
plain expressions underneath, so strict-rule noise does not leak through. Eliminated: escaping wrappers (except
`escapeJs()`, which JSON-encodes any value and therefore stays), `$ʟ_*` temporaries, snippet try/finally shells,
`CachingIterator` wrapping, block-dispatch plumbing, forms/UI runtime calls. A shape spanning several statements is
matched in every statement list (method, closure, every `if`/`elseif`/`else` branch, `switch` case, loop body,
`try`/`catch`/`finally` block) through `EliminatorVisitor::normalizeStatementList()`, the one place listing the
containers (pinned by the `statement-containers.latte` snapshot and `StatementContainerTest`). The shapes are a
`PatternSet` per `ShapeFamily` in one table (`Eliminator/FamilyPatterns`); `FamilyCoverageTest` fails when a family
lacks a table or a consumer's Latte 3 table is its Latte 2 one; the raw and processed snapshots show every shape per
family.

The rules a pattern table does not show:

- `escapeJs()` stays: it JSON-encodes any value. 3.1's list/style/data/json/aria/bool attribute formatters accept
  arrays, so their value goes through a typed `Helpers::html*Attribute()` stand-in instead of a bare echo. 3.1.8's
  null-safe URL check (`(($ʟ_tmp = $url) === null ? null : checkUrl($ʟ_tmp))`) is the identity once `checkUrl` is
  unwrapped and goes too, while a null-safe filter the template writes (`{$s?|upper}`) keeps its guard
  (`EchoEscapingPositionsSpawnTest`).
- 3.1's `Feature::ScopedLoopVariables` shell (`try { $ʟ_fe_N = get_defined_vars(); unset(VARS); LOOP } finally {
  restore }`) is reduced to the loop by `ControlFlowEliminator`: a loop variable stays visible after the loop, an
  approximation that never reports on the shell itself.
- Shells are normalised to the Latte 2 shape where a later pass keys on it: Latte 3's dynamic `{block $name}`
  (`Helpers::stringOrNull($ʟ_tmp = $name) ?? throw …`) to `addBlock($ʟ_nm = $name, …)`, its anonymous filtered
  `{block |f}` IIFE to the inline body, so the filtered-block capture shell is the same on every line;
  `{include parent}`'s `get_defined_vars()` is flattened like an unresolvable block dispatch.
- `{extends}` and `{layout}` write the layout into an internal property of the template, its arguments too since 3.1.13:
  a literal name goes, a computed one is `Helpers::layoutName(…)`, which takes what Latte takes. PHPStan reports the
  access to the property under bleeding edge only.
- `{ifchanged $a, $b}` is `if (Helpers::isChanged([$a, $b]))`: the values are read each time, the body may be left out.
- Latte 2 keeps the component of `{control}`, `{input}` and `{label}` in a variable a block would get like any other the
  template assigns. `DeclarationInjector` leaves it out where a tag writes it; the name is the author's otherwise.
- `{cache}` compiles through `DeterministicCacheNode` (Latte 2: `DeterministicCacheMacro`), keyed by tag position
  instead of random bytes; it is analysed as `if (Helpers::startCache(args)) try …`, its arguments once, as the runtime
  the generated code calls comes from an untyped provider (Latte 3) or answers no boolean (Latte 2).
- Forms follow the forms bridge, not the Latte line ([latte-versions.md](latte-versions.md#shape-families)); all
  bridges reduce to `Helpers::form('x')`/`formObject($var)`/`formContainer('c')`/`formField('x')`. A dynamic name goes
  through `formField($name)` too, and the `$latteInput` temp it binds stands for the field in the label and input
  stand-ins, so a dynamic `{label $x}…{/label}` binds `formLabel($latteInput)` like a static one; an object argument
  keeps its class through `FormHelperObjectReturnTypeExtension`. nette/forms 3.3's `{form scope x}` ternary types as
  the form named `x`, `{form detached x}` as a plain `{form x}`.
- `BaseControl::getLabel()` returns `Html|string|null` and `getControl()`/`getControlPart()` `Html|string`, while the
  vendor macros assume `Html`: a paired `{label x}…{/label}` and a `{label x, attrs /}` become one `$latteLabel =
  Helpers::formLabel('x')` (an analysis-only `Nette\Utils\Html` stand-in) followed by plain `startTag()`/`endTag()`
  echoes, and `{input x, attrs}` becomes `Helpers::formInput('x'[, 'part'])`; a bare `{label x /}` and a plain
  `{input x}` keep their `formField('x')` reads.

### Filter-call rewrite

`FilterRewriter` turns `($this->filters->truncate)(...)` into the real callable (`\Latte\Runtime\Filters::truncate()`
on Latte 2, `\Latte\Essential\Filters::truncate()` on Latte 3, `number_format(...)`, …), so arguments check against
real vendor signatures; harvested, render-time and per-template filters and functions rewrite the same way against
their own signatures. The stock table is the adapter's `defaultCallables()`: Latte 2's `Latte\Runtime\Defaults`,
Latte 3's compile engine (`CoreExtension` plus the bridges it carries), with typed `Helpers` standing in for entries
Latte wraps in closures (`|limit`, `hasBlock()`, `hasTemplate()`, `|translate`, `|modifyDate`). A Latte 3 function
call passes the template first (`($this->global->fn->clamp)($this, $v)`); that argument is dropped before the
signature is matched, and an instance-method entry (Latte 3's locale-aware `|number`) dispatches through a typed
receiver. The stock `slice` filter goes to a typed helper whose return follows the input — an array keeps its value
type with keys widened to `int|string` (non-empty and list are dropped: a slice can be empty and preserved keys need
not be sequential), a string stays a string — instead of the vendor's `array|string` (the `filter-slice` fixture).

### Unread implicit bindings

`ImplicitBindingPruner` runs last, after the edge anchors, over every method and closure body. It removes what Latte
binds for the template's sake when nothing reads it, so PHPStan's unused-variable rules (`assign.unusedFlow`,
`postInc.unusedFlow`, `variable.unused`, `assign.overwritten`, … under bleedingEdge's `featureToggles.unusedVariable`)
report only what the template writes.

- The eliminators mark bindings with the `latte.implicitBinding` attribute: `IteratorEliminator` marks Latte 2's
  `$iterations = 0` before every `{foreach}` and the `$iterations++` closing its body and its `{else}` branch
  (*counter*) and the hoisted `$iterator = new CachingIterator(EXPR)` (*statement*); `FormsMacroEliminator` marks the
  `$form`/`$formContainer` of `{form}`, `{formContainer}` and their dynamic spellings and the `$latteInput`,
  `$latteLabel` and `$latteElem` a field is kept in (*value*). Latte forbids `$ʟ_*` in
  templates on every line, so a `$ʟ_*` assignment is a *value* binding by its name.
- Latte hands a block `get_defined_vars()` of its place. Where the analysed call does not name what the block reads (a
  variable assigned on some ways only, a block of an `{embed}`, a name known at runtime), `Helpers::handed()` reads it
  before the call, as a variable marked with `BlockDispatchEliminator::HANDED`, on which no rule reports. A block is
  given only what it may read before it assigns it (`ImplicitBindingPruner::readOnEntry()`): another one would be
  declared, or kept as read, for nothing.
- A counter is dropped unless the function reads `$iterations`; any other binding is dropped when no read is reachable
  from it — a backward liveness walk over the statement containers that unions both branches of every condition,
  iterates loops to a fixpoint, sends `break`/`continue` to their loop's exit and head, and keeps a `try` body's writes
  live for its `catch`/`finally`.
- A *statement* binding goes with its statement; a *value* binding leaves its value in place (`Helpers::form('f');`,
  `snippetId("item-{$id}")`), so the value is still analysed, and stays bound where the value alone would be a
  statement doing nothing.
- An edge anchor's manifest counts as a read of every variable the included block reads; `get_defined_vars()` does
  not (Latte passes it to the blocks, whose reads arrive as manifests). A function calling `extract()`, `compact()`,
  `parse_str()`, `eval`/`include`, using `goto` or a variable variable is left whole; the path-variable prologue's
  `extract()` does not count.
- The hoisted `$iterator` is built from `[]` (the stub types neither its keys nor its values), so `EXPR` is analysed
  once, by the loop, and a finding in a `{foreach}` expression is reported once, never again as `CachingIterator`'s
  constructor argument; the hoist carries the loop's line.
- `ImplicitBindingPrunerTest` pins the shapes, `GeneratedBindingUnusedSpawnTest` the findings of a real analysis.

### Diagnostics materialization

Recorded diagnostics (unknown macro, unresolved include, …) become synthetic calls that `LatteDiagnosticRule` turns
into ordinary identifier-tagged, ignorable PHPStan errors. Everything not eliminated is native PHP to PHPStan:
`variable.undefined`, `method.notFound`, `argument.type` fire as in a `.php` file, on the `.latte` line that produced
them.

## Typing templates

Latte erases type declarations at compile time, so the analysis reads them from the `.latte` source. A template
declaring none gets the variables its renderers assign in PHP (*Template variables assigned in PHP*) and the
factory's (*The template factory's variables*); every other variable is undefined — the intended strict default.

- **`{templateType C}`** (head only): the parameter set is `C`'s public properties — static, inherited and trait ones
  included, a class-level `@property` tag not (what `Template::getParameters()` exports). Unknown class:
  `orisai.nette.latte.unknownType`. The set and the types are read through PHPStan's reflection by
  `Declarations\TemplateClassProperties` (*Bootstrap files and the parse-time lookup*): a type is the property's
  readable type as PHPStan resolves it (native type, `@var`, the class's own and imported aliases, `@template`
  parameters bound by the `@extends` chain from `C` — `@extends UITemplate<FooControl>` makes `/** @var C */ public
  Control $control` a `FooControl` — and a parameter nothing binds its bound), described by
  `ScopeValueTyper::describe()` and qualified for the compiled template's global namespace (`PhpDocTypeQualifier` with
  `ClassNameScope::global()`); a type the description cannot spell back is `mixed`. A unit test without a container
  reads the class at runtime (`TemplateClassProperties::runtime()`, `PropertyTypeResolver`).
- `{varType SomeTemplate $this}` is a no-op for the name `this` (never a parameter or property); `{templateType}`
  types the template class itself.
- **`{varType T $v}`**: in the head it joins the parameter set; mid-file it re-types `$v` from that point on, trusted
  like an inline `@var`.
- **`{var $x = expr}` / `{var T $x = expr}`** compiles to `$x = expr;`; the typed form checks `expr` against `T` and
  narrows `$x` to `T`. A variable the head assigns unconditionally is defined in every block, as Latte hands the blocks
  the head's variables (Latte 3's `prepare()`, Latte 2's main() up to its extends guard), typed as the layout edge types
  it: the declared type, else the literal's kind (`DeclarationInjector::withHeadVariables()`, `HeadVariablesSpawnTest`).
  Latte runs no head for `{import}` and `{include block from file}`, on any line: in a block a template reaching the
  file so renders, and in those it renders in turn, the variable is possibly undefined unless that template gives it
  (`DeclarationInjector::renderedWithoutHead()`). Possibly only, as the file may be rendered itself as well.
  A variable assigned after the head is defined in a block placed later, as Latte hands `renderBlock()` the
  `get_defined_vars()` of the place: `BlockEntryScopes` walks the compiled main() and the blocks it renders, a variable
  every place of the block has is its parameter, one some places have (or assigned on some ways only) is possibly
  undefined. A snippet and a `{define}` with parameters get none, nor does any block of a template with a layout, which
  renders the blocks in place of main(); a block another template renders too has them on some ways. Such a parameter
  has the declared type, that of its literal where it is assigned once, else `mixed`.
  An include of a block hands its named arguments beside them; one of a name not known may be of any block, so what it
  hands is possible in every block and takes nothing away from what the known renders give. A name every include
  of a block passes, or some do and the template never assigns, is typed by the arguments (`extraBlockArgTypes()`),
  another one is `mixed`.
- **`{parameters T $a = default, ...}`**: the extraction becomes a typed parameter list with defaults, checked like a
  function signature. It replaces the extraction of every variable on both Latte lines (`$a = $this->params['a'] ??
  …`), so the main body of such a template sees the parameters only, from every edge and every render: `latteMain`
  takes its context restricted to them (`TemplateContext::restrictedTo()`), known completely. A
  block still extracts `$this->params`, every variable the template was given, except where the template extends a
  layout: Latte then sets `$this->params` to what the head extracted, so the blocks get the parameters only under the
  template's own static `{layout}`/`{extends}`, the other variables possibly where a presenter's layout extends it
  (`DeclarationInjector::layoutBlockParams()`), and the layout gets the parameters and the top-level locals
  (`EdgeScope::includerContext()`). An include, import, embed or sandbox inside such a template passes `$this->params`,
  so its edges keep the whole context. `{templateType}` declares types only: Latte extracts every variable, so it
  restricts nothing. Pinned at runtime by `ParametersEdgeSpawnTest`'s cases per edge kind, on both lines.
- **`{default $x = expr}`** / **`{default T $x = expr}`** becomes `$x ??= expr;`; the typed form checks like `{var}`
  (one divergence from runtime under *Known limitations*).

**A declared property is a parameter whether or not it has a default.** `{templateType C}` with `public int $x;`
(typed, never initialized) makes `$x` definitely defined in the body, as does a head `{varType T $x}`;
`PropertyTypeResolver::resolveAllPublic()` filters on visibility alone, with no `getDefaultProperties()`/
`isInitialized()` gate. Declaring and inferring answer differently on purpose: `FactoryProvidedVars::readTemplateClass()`
asks what the template factory actually writes and does apply the gate, dropping a typed property without default as
absent unless the write is proven. A `{templateType}` states a contract about what will be there; taking it at face
value is the value of the tag (the price: *A declared property is a parameter even when nothing ever writes it*).

### Declaration consistency (native vs `{varType}` override)

A `{varType}` beside a *native* declaration of the same variable — a `{templateType}` property, or a `{define}`
block's own parameter type — is checked against the native type as an override, the way PHPStan checks a `@var`
against a native property type. Only depth-0 declarations take part (the file's own head, or a block body's own top
level; a mid-file `{varType}` is a flow re-type and never matrix-checked), and only a single target's two declarations
of one name — never include edges or call sites:

| Relation (native vs override)    | Identifier                                  | Behavior                                                        |
|----------------------------------|---------------------------------------------|-----------------------------------------------------------------|
| Exact match                      | `orisai.nette.latte.duplicateDeclaration`   | Always reported — the `{varType}` adds nothing.                 |
| Override narrower (a subtype)    | `orisai.nette.latte.narrowingOverride`      | Reported unless `orisai.nette.latte.allowNarrowingOverride: true`. |
| Override wider or unrelated      | `orisai.nette.latte.impossibleOverride`     | Always reported — the override can never hold.                  |

- No conflict: an untyped native side (a block param without a type hint — the `{varType}` is its only type, the
  ordinary block input contract; a `{block}` never carries params, only `{define}` does), a `{varType}` naming a
  property the class lacks, or one resolving to `mixed` (indistinguishable from the untyped case). An unresolvable
  type string on either side reports nothing, never crashes.
- `allowNarrowingOverride` (default `false`) is the only knob, strict like PHPStan's trust-phpdoc stance: narrowing
  is the one relation that may be a legitimate choice (a consumer narrowing a native type it cannot edit).

### Mid-file `{varType}` placement

A head `{varType}` applies to the whole template; a mid-file one only from its position on, which is easy to
misplace. Requiring it to sit directly above the construct binding `$v` makes its scope evident. The model, the
identifier suffixes and the messages mirror PHPStan's `WrongVariableNameInVarTagRule`; Latte's tag is stricter about
placement because PHP's `@var` may omit the name (upstream's anchor list mostly decides which variable an unnamed tag
means), while Latte's compiler rejects a variable-less `{varType}` (`Unexpected content, expecting {varType type
$var}`, reported as `orisai.nette.latte.parseError`), so the anchor list becomes the placement contract.

Exempt, as parameter declarations rather than locals:

- a **head** `{varType}`;
- a `{varType}` at a statically named `{block}`/`{define}` body's own **nesting depth** — that block's input
  contract. A depth test, not a position one: `{define b}{$q}{varType string $x}{$x}{/define}` is exempt, while one
  nested in an `{if}`/`{foreach}` within the block is an ordinary mid-file declaration. An anonymous `{block}` or a
  dynamically named `{define $name}` is never a call site's target and gets no exemption, as
  `TemplateFactExtractor` records no `blockDeclaredVar` for one.

Accepted anchors — the first non-`{varType}`, non-filler construct after the tag (comments and blank text never break
the run; consecutive `{varType}` tags share one anchor):

| Latte construct                                 | Compiles to                                   | Binds                                                    |
|-------------------------------------------------|-----------------------------------------------|----------------------------------------------------------|
| `{var $x = e}` / `{var T $x = e}`               | `Expression`-wrapping-`Assign`                | every name the tag declares                              |
| `{default $x = e}` / `{default T $x = e}`       | `Expression`-wrapping-`AssignOp` (`??=`)      | every name the tag declares                              |
| `{capture $v}`                                  | `Expression`-wrapping-`Assign` (eliminated)   | `$v`                                                     |
| `{foreach $items as $k => $v}`, `n:foreach`, `n:inner-foreach` | `Foreach_`                     | `$items` (only a bare variable), `$k`, `$v`              |
| `{php $x = e}` / `{do $x = e}`                  | `Expression`-wrapping-`Assign`                | `$x`, or *nothing checkable*                             |

- A `{php}`/`{do}` body that is not a plain `$name = …` binds an unresolvable set: it is an anchor, but the name is
  never checked, so an unparsed expression never manufactures a mismatch. Latte has no `static`/`global`, so upstream's
  anchors for them have no counterpart.
- No anchor at all → `varTypeMisplaced`; an anchor binding exactly one other variable, or a `foreach` binding no such
  variable → `varTypeDifferentVariable` (the foreach message lists the loop's variables); several bindings, none this
  one → `varTypeVariableNotFound` (upstream's `processAssign()` wording: with several candidates it stops listing).
- The dominant real trigger is a template parameter whose `{varType}` lost its head position to a preceding
  non-head tag. `varTypeMisplaced` detects that case (nothing in the template binds the variable) and adds a tip to
  move the tag above the first non-head tag; the tip is suppressed for a variable assigned somewhere (a misplaced
  local, where the message's remedy is right) and whenever the template has an opaque `{php}`/`{do}` body.
- Declaring the foreach **item** rather than the iterable (`{varType string $item}` above `{foreach $items as
  $item}`) is silent; only the name is checked, as in PHPStan.
- A name mismatch is silent when the name is already known from earlier in the template (a head parameter, a
  `{parameters}` entry, any earlier binding, an earlier opaque `{php}`/`{do}`), mirroring `processAssign()`'s
  `!$scope->hasVariableType($key)->no()` guard; the guard applies to non-`foreach` anchors only, as
  `processForeach()` has none.
- Upstream's `varTag.noVariable` and `varTag.multipleTags` fire only for an unnamed `@var` and have no reachable Latte
  input.
- Placement is checked on Latte tokens, never on the compiled PHP: the pipeline rewrites the very shapes an AST
  matcher would key on (`{capture}` is an output-buffering shell before elimination, `{foreach}` gains a
  `CachingIterator` wrapper, a mid-file `{varType}` injects an assignment on its own line).

### `{varType}` against the assigned expression

Once a mid-file `{varType}` has a valid anchor, its type is compared with the inferred type of the expression the
anchor assigns — a port of PHPStan's `VarTagTypeRuleHelper` with both knobs:

| Identifier                              | Mirrors           | Gate                                                                                      |
|-----------------------------------------|-------------------|-------------------------------------------------------------------------------------------|
| `orisai.nette.latte.varTypeNativeType`  | `varTag.nativeType` | always runs; its strictness on a widening declaration follows `reportAnyTypeWideningInVarType` |
| `orisai.nette.latte.varTypeType`        | `varTag.type`     | `reportWrongPhpDocTypeInVarType`                                                           |

- `reportWrongPhpDocTypeInVarType` and `reportAnyTypeWideningInVarType` default to `true`, stricter than PHPStan's
  `false`: a `{varType}` has no runtime meaning, so a type disagreeing with what the anchor assigns is a mistake, with
  none of the "the PHPDoc is the intended contract" tension of PHP code.
- The PHPDoc comparison catches an incompatible `{varType}` over an expression whose precision lives in a docblock;
  the widening flag drops the constant-value and generic-variance leniency (`{varType int $n}` over `{var $n = $q}`,
  `$q` the literal `1`). Narrowing is always silent; a literal right-hand side keeps core's leniency
  (`{varType int $n}{var $n = 5}`).
- `phpstanApi.varTagAssumption` is not ported: it fires only for a PHPStan `Type` object as the assigned value.
- The declaration an assignment is compared with is found by (anchor line, anchor kind, variable name). Several
  declarations of one variable on one line: each with its own anchor pair one-to-one in source order; a run of
  declarations on one statement (`{varType int $x}{varType string $x}{var $x = 1}`, already core's
  `variable.overwrite`) compares only the first. The pairing cursor restarts per traversal, so the answer is a pure
  function of the template's bytes.
- A declaration matches only inside the compiled method it was written in (main body vs a `{block}`/`{define}`/
  `{snippet}`/`{snippetArea}` method), so a block written on the declaration's line never cross-matches the main
  body's declaration.

## Cross-file model — includes, layout, import, embed

Every included, extended or imported file is analysed once, in one context: per variable the union of the types its
include sites pass, each site's includer context plus its explicit arguments (`ContextResolver::union()`, joined by
`TypeDescriptionUnion`). Every error is on that file's own lines.

- A variable some site does not pass is possibly undefined in the file, the reason naming a site that leaves it out
  and one that passes it. An open argument set at one site opens the file.
- A `{include block from file}` site joins only the context of the block it names
  (`ContextResolver::blockContextsFor()`); the file's main body takes its whole-file edges, or every edge when it has
  none of those.
- The file's own include sites, and the contract checks of them, see the union of every way reaching it
  (`ContextResolver::outgoingContextFor()`).
- Which variables one site passes together is not kept: a file reading `$b` only where `$a` exists judges each read
  on its own. A declaration is the way to state what a file expects of every site.
- A variable no declaration covers, read without a check of its existence (`{ifset}`, `isset()` and `??` are checks),
  that some site does not pass is "might not be defined" at the read and `includeMissingVariable` at each site leaving
  it out, the tip naming the read (`IncludeSiteVariableCollector`, `IncludeSiteVariableRule`). The sites travel with
  the variable through every hop (`TemplateContext::getOmitted()`), so a layout's read reports the view's include
  site that left it out. A read with a check reports nothing.

What each construct passes to its target, pinned against the real runtime of every line by paired execute-and-compare
tests (`tests/Integration/Latte/RuntimeParity/`, `IncludeSemanticsParityTest`):

| Construct                                    | Context provided to target                                                                      |
|----------------------------------------------|-------------------------------------------------------------------------------------------------|
| `{include file}`                             | includer's template params + explicit args (not includer locals)                                |
| `{include block}` (same-file, no params)     | caller's locals                                                                                 |
| `{include block}` (imported block)           | importer's template params only, never the caller's locals                                      |
| `{include block}` (block with params)        | declared params from the call's args only                                                       |
| `{include block from file}`                  | the file's edge with `{include file}`'s context; the block's params take the args and the includer's params |
| `{extends}` / `{layout}`                     | layout analysed per extender, with the child's finished main scope                              |
| block override body                          | owning template's scope merged with the render site's scope                                     |
| `{import file}`                              | importer's params; imported blocks join the importer's block table                              |
| `{embed}`                                    | embed-site locals; body blocks override the embedded template's blocks                          |
| `{sandbox file}`                             | explicit args only                                                                              |

**Declarations are a checked contract.** A file's `{templateType}`/`{varType}`/`{parameters}` are optional, but every
edge into the file is checked against them: a value no part of which fits is a mismatch, one that may fit a possible one. A declaration is the file's boundary: inside it the declared type stands whatever the sites pass,
and only the site is reported.

- a provided type not assignable to the declared one → `includeTypeMismatch` at the include site, one that may not fit →
  `includePossibleTypeMismatch` ([contradicted declarations](#contradicted-declarations));
- a declared, defaultless variable the edge does not provide → `includeMissingVariable`;
- one the includer has only possibly (some site reaching the includer does not pass it), or provided by some values
  of the arguments, or arguments that may provide any name → `includePossiblyMissingVariable`;
- inside the file the declared types govern the body, so a fully declared partial analyses identically from every
  compatible caller (one instantiation, not one per caller).

Targets:

- Static targets resolve relative to the referring template's directory; a missing file is `unknownInclude`. A
  target only known at runtime (`{include $x->getTemplate()}`, `{extends $originalTemplate}`) is `dynamicInclude` /
  `dynamicExtends`: the site's argument expressions are analysed, and the templates the target may name are reached
  [possibly](#computed-include-targets).
- **Targets outside the analysed paths** (a shared layout elsewhere, a vendor template) are read for their header only
  (`LatteUniverse::outsideFile()`, `TemplateEdgeIndex::headerFile()`): `{parameters}`, `{varType}`, `{templateType}`,
  the blocks and their parameters, and the target's own `{import}`/`{layout}` chain, so an include, embed, import,
  layout or a block reached through one is checked against what the target declares. Nothing inside it is analysed or
  reported; it gets no edge anchor and no narrowing slice, and no store file is written for it. Only a `.latte` file
  inside the project root qualifies (a path Latte resolves above the root is clamped to it); a non-`.latte` target is
  not guessed.
- **An outside template's own static include sites are edges** (`TemplateEdgeIndex::ingestOutside()`, uncached, as the
  folded maps' key holds no outside file): an analysed template it includes, layouts, imports or embeds is reached
  through it, through any number of outside templates. Its contexts are those of the templates reaching it, so the
  target gets the variables the outside site passes on; an argument reading one of its locals provides the name
  untyped. Its blocks count as an extender's for an analysed layout it extends. An outside template no analysed
  template reaches is not read (finding one would mean reading every template of the project root), so a template
  only it includes stays unreached.
- PHPStan's `excludePaths` decide as for classes: a template excluded from scanning (`analyseAndScan`, or the plain
  list) is not read — it is left out of `LatteUniverse` and its include is `unknownInclude` ("is excluded from the
  analysis"), warning about the blind spot as an unknown class from an excluded file would — while one excluded from
  analysing only stays an include target.
- What a template reads of templates outside the analysed paths (`TemplateEdgeIndex::outsideReads()`: its own static
  targets outside the universe, present or not, and those its block tables reach through layouts and imports) is a
  value of its result cache (`LatteTemplateValueExtension::outsideKey()`: the content hash, `absent` or `excluded`), as
  PHPStan tracks no file outside the analysed paths. An edit, creation or deletion re-analyses exactly the readers
  (`OutsideHeaderInvalidationTest`); a body-only edit re-analyses them too, as a header digest would parse the file on
  every warm run. An outside includer is such a value of every template below it (`LatteDependencyRule`), never a file
  dependency.
- **`{include block from 'file'}`** (Latte 2.11, 3.0 and 3.1; also `#block` and `block block`) compiles to
  `createTemplate(file, args + $this->params, "include")->renderToContentType(…, block)`, so it is an edge of the file
  (`IncludeTarget::getBlock()` names the block) with a file include's context: the file is reached, analysed in it,
  header-read outside the analysed paths, `unknownInclude` when absent or excluded, and its declarations are the
  edge's contract. The block is looked up in the file's own block table — its blocks and those its imports and
  layouts give it (`TemplateEdgeIndex::fileBlockOrigins()`), never the includer's — and its parameters are checked as
  for a local block call (`includeTypeMismatch`, `includeMissingVariable` at `'file#block'`). A block the table lacks
  is `unknownBlock` ("is not reachable from 'file'"), `possiblyUnknownBlock` when the table takes blocks from a dynamic
  `{import}`/`{layout}`; a dynamic block name or file is `dynamicInclude`. As for `{import}`, the edge analyses the
  file's main body in its context although the runtime renders the block only; an edge back to the includer is a cycle.
- `{include #block}` against a block absent from every reachable table is `unknownBlock` (carve-outs below).
  `{ifset #block}`/`{elseifset #block}` are guards and never error, and an include of that block inside the guarded
  branch is not checked: `{ifset #name}`, `{ifset block name}`, `{elseifset #name}`, `n:ifset="#name"` and Latte 3's
  `{if hasBlock(name)}` compile to an `if` asking `$this->hasBlock('name')` (alone or as an `&&` operand), and
  `GuardedBlockScanner` reads the `$this->renderBlock('name', …)` calls in that branch off the compiled code by block
  name and line; an `{else}` branch stays checked.
- Include chains that cycle are cut with `includeCycle` at the closing edge.

### Unpacked and keyed arguments

The direction: expand what the type proves, downgrade only what it does not. The arguments of every include-family
tag compile to one PHP array literal (Latte 3.1.11 wraps it in `Helpers::checkArguments()`, which returns it
unchanged), so `ArgTyper` reads them in that array's order: a later item overrides an earlier one, a written `a: …`
after `...$args` wins and before it loses.

What an item provides is what its type proves:

- a lone variable: the includer context's type;
- a lone literal: its value (`true`, `'a'`, `1`; `TagArgument::literalType()`), its kind where a PHPDoc type does not
  spell it (a float, a string with a quote, a backslash, a line break or `*/`, an integer in another notation); the
  union of the sites joins them (`true` and `false` give `bool`);
- an expression reading nothing but literals and the context's variables: the type PHP evaluates it to
  (`ArgTyper::evaluated()`) — an array literal with constant string keys a sealed shape (values typed as written
  arguments are, a repeated key taking the last value), a string literal that string, an assignment its value, a
  ternary the union of its results;
- a method call: its declared return (`ArgTyper::callReturn()`, `TemplateClassProperties::methodReturn()`) — a public
  method of a variable whose context type is one class (`...$control->args()`) or a static method of a named class
  (`...Helpers::args()`), with one signature whose return does not depend on its arguments (no template or
  conditional type). Only the return is read, never what the call does;
- a PHP function call or an array union `+` whose arguments read only literals, array literals, context variables and
  such calls (`...array_merge($a, $b)`, `...array_filter([…])`, `...['a' => 1] + $rest`, `(strtolower('A')) => …`):
  typed as PHPStan types it in a scope holding the context's variables (`TemplateClassProperties::builtinCallType()`,
  a scope of the container's `ScopeFactory`, so PHPStan's dynamic return type extensions answer);
- nothing: a project function (its declaration would be a dependency of the template), one reading the calling scope
  (`compact()`, `extract()`, `get_defined_vars()`, `func_get_args()`: the includer's locals are no context variables),
  a variable no context defines, a call on a union or a nullable receiver, a constant, a property, an integer key, a
  key with a quote or a backslash, Latte syntax PHP does not parse.

| Item | Provides |
| --- | --- |
| `name: expr`, `name => expr`, `'name' => expr` | `name`, the expression's type |
| `...$args` / `(expand) $args` of a sealed `array{…}` shape, `...['a' => …]`, `...($x = ['a' => …])`, a call declared or typed to return one | each string key; an optional one possibly |
| the same of a union of such shapes | a key in every member certainly, in some possibly, with the union of its types |
| `$k => expr` with `$k` of a constant string type, `($k = 'a') => expr` | that name; of a union of constant strings (`($c ? 'a' : 'b') => …`) each possibly |
| a spread of any other type (a general array, `mixed`, an unsealed or list shape, an expression proving nothing), a key of any other type | the set opens: any name possibly, the names provided so far and the target's inherited variables with an unknown type |

- A possibly provided name the target declares without default is `includePossiblyMissingVariable`, the tip naming the
  item; an undeclared one is possibly undefined in the target, and an open set makes every undefined variable of the
  target possibly undefined, naming the site.
- A block's own parameters take a key by name (Latte binds `$ʟ_args[N] ?? $ʟ_args['name']`), so a shape provides them
  as well; an integer key would bind one by position, so a shape with one opens the set.
- The rows are pinned at runtime per Latte line by `UnpackedArgumentsParityTest`. Below PHP 8.1 unpacking string keys
  throws, which PHPStan itself reports on the compiled array (`arrayUnpacking.stringOffset`); the contract still
  takes the keys as provided on every PHP version.
- The classes whose declared returns typed an argument on an edge reaching a template, at any hop above it, are
  referenced from the template's compiled code (`ContextResolver::argumentCallClasses()`,
  `DependencyEdgeEmitter::emitArgumentCallRefs()`): the includer calls the method itself, but the included template's
  contexts depend on the declaration too, and PHPStan's result cache propagates one hop only
  (`CalledArgumentInvalidationTest`).
- A same-file block include becomes a direct call of the block method (`BlockDispatchEliminator`). Unpacked or
  expression-keyed arguments have no position or name the syntax tells, so they are evaluated once into
  `$ʟ_blockArgs` and each own parameter is passed as `Helpers::blockArgument($ʟ_blockArgs, <position>, '<name>')`,
  which `BlockArgumentReturnTypeExtension` types as Latte binds it: the value's type where every array the type proves
  certainly has the position or the name, otherwise open (a missing key may leave the parameter's default; the contract
  reports what is missing). PHPStan then checks the call on the include's line (`argument.type`).

### Computed include targets

A file target only known at runtime keeps what its expression says of the path (`PathPattern`, per template in
`IncludeTarget::getPatterns()`); a computed block name says nothing of files. The rule of what it may name:

- **Alternatives**: literals, concatenation and interpolation give one path; both branches of `?:` and `??` and every arm
  of `match` one each. Any other expression is a value. Too many alternatives make the expression one value.
- **Constants**: a variable only literals give a value is replaced by each of them (`ConstantVariable`): a `{varType}`
  union (Latte 2, Latte 3 parses no literal there) or a `{templateType}` property's, never assigned in the template; or
  every `{var}` and `{foreach}` of it takes literals, the first of them stands before any other use, and the template has
  no block, which another template may render without the tags above it.
- **PHP constants**: a class or global constant is read through PHPStan, one built of `__DIR__`, which PHPStan types as any
  string, from its declaration (`ConstantStrings`). A target constants give whole is a static one
  (`TemplateEdgeIndex::resolveConstantTargets()`); the facts of a template keep it as written, their key being the
  content of the template alone.
- **Matching**: the literal text before and after each value, a value being any text, directories included. The path
  counts from the directory of the template; one starting with a value also from any directory, where the text after it
  is more than the extension. A path with no literal text names no template: counted as any, it would open the
  variables of every template and leave no orphan.
- **Edges**: a target is reached by a possible edge (`TemplateEdgeIndex::possibleEdges()`), which `incomingEdges()` gives
  only where no known edge does: a constant include decides alone. The edges are not in the cached index, as a template
  class may give the constants.
- **What a possible edge gives**: liveness; the includer's variables with the set open, below the target too
  (`ContextResolver::openReason()`); its renderers as possible ones (`TemplateNeighbourhood::possibleAncestors()`). Links,
  components and forms are judged on the certain renderers first, and what only possible ones give is a possible finding
  with `TemplateEdgeIndex::POSSIBLE_TIP`.

### Include isolation (`orisai.nette.latte.includeIsolation`)

Latte 2.11.7 compiles a file include to `$this->createTemplate($file, %node.array? + $this->params, $mode)`: the
target sees the includer's whole parameter set plus the explicit arguments (explicit wins). Latte 3 does the same: a
runtime probe (render param `a`, top-level `{var $b}`, then `{include file 'inc'}` and `{embed file 'emb'}{/embed}`
reading both) gives one result on 2.11.7, 3.0.26 and 3.1.6 — the include sees `a` but not `b`, the embed neither
(`IncludeSemanticsParityTest`, every line). `{layout}`/`{extends}` inheritance (`$this->params = $this->main()`) and
block dispatch (the surrounding scope) are separate mechanisms.

- `includeIsolation` (default `false`, a stricter scope than any supported Latte runs) switches
  `EdgeScope::resolve()`'s file-form include/embed branch to the isolated shape — the one seam every consumer routes
  through. It is a measurement tool, not a gate: run it from a throwaway config including the project's, read the
  findings, never baseline them.
- It reports only through `includeMissingVariable`, so only targets that declare a variable arriving by inheritance
  surface; a project whose targets declare nothing gets zero findings, which is no evidence isolation is free. The
  undeclared remainder is visible as `variable.undefined`/`isset.variable` inside the targets: intersecting the
  file-form include edges with those findings enumerates the whole migration surface. `$presenter` is not exempt:
  `TemplateFactory` sets it as a top-level template parameter, not a provider, so it stops crossing an isolated edge
  (a partial takes `presenter: $presenter` or uses `isLinkCurrent()`).
- Latte 2 accepts a bare path as a file target (`{include parts/x.latte}`):
  `TemplateFactExtractor::extractIncludeTarget()` classifies an unmodified target `KIND_STATIC_FILE` whenever it fails
  `~^[\w-]+$~D` (a bare word is a block name), so counting quoted literals understates the surface.
- `{embed file}` is isolated on every line (Latte 2's `BlockMacros::macroEmbed` emits no `+ $this->params`, like
  `{sandbox}`), but is modelled as an include-like union by default: an over-approximation that can only miss
  findings; with the flag on the embed edge matches the runtime.

### Unknown and possibly unknown blocks

Explicit Latte-tag edges do not see Nette's convention wiring (auto-layout, `setFile()`, component render callbacks),
so `unknownBlock` against a file nothing proves reachable-or-not would be a false positive. Three categories report
`possiblyUnknownBlock` instead:

1. **Files with zero incoming edges** — an `{include #block}` inside could be satisfied by an extender the model does
   not see. Template-file discovery gives a store-linked template a real incoming edge, so only files no renderer
   links and no tag targets stay in this category.
2. **Files whose basename starts with `@`** — Nette's auto-layout attaches extenders to `@`-named templates by
   convention even when they have other incoming edges, and discovery links only part of a real project's files, so a
   layout's extender set is provably incomplete.
3. **Files with a layout that is not known** (`TemplateEdgeIndex::openLayout()`): a `{layout}` computed at runtime, one
   whose file is missing or not analysed, a `setLayout()` of the renderer that is dynamic or names no file (a store
   record of kind `openLayout` on each template the class renders), also of a layout of the layout and of a template
   importing the file. Such a layout may render any block but one of an `{embed}` with variables of its own, so an
   undefined variable in a block is possibly undefined; outside the blocks it is certain.

`{include parent}` and `{include this}` name the block they are in: Latte 3 gives the tag its name, Latte 2's is found
from the tokens (`EnclosingBlocks`). `this` is an include of that block. `parent` is a kind of its own, as the block of
the same file is not the one rendered: it exists when a layout (the automatic one too), an import, an importing or an
embedded template has the block (`TemplateEdgeIndex::parentBlockOrigins()`). A layout needs no exception for its
unknown extenders, whose blocks come before its own. What the parent takes is not checked.

### Checked exceptions

`Rule\CheckedExceptionRule` replaces PHPStan's finding of a missing `@throws` in a template, whose advice has no place
there (`TemplateWording::isOfCompiledCode()` drops it). `Throws\TemplateThrows` builds every such finding: PHPStan's
switch `exceptions.check.missingCheckedExceptionInThrows` turns it on, its `ExceptionTypeResolver` says what is checked.

- **The line of the template is the place.** Nothing is reported at the PHP render, and a render catching the exception
  silences nothing: a template is not meant to throw.
- **A `{try}` around the tag rendering the place counts** (`Throws\RenderWays`): from the method of the compiled
  template back over the tags rendering it, through the blocks and templates holding them, read from the processed code
  (`Throws\RenderCalls`). Silent only where at least one way is in a `{try}` and none is known outside one. A way PHP
  starts (a discovery edge, a view by its file included), an include tag not found in the code, a template nothing
  includes and a block nothing renders are outside.
- A layout is rendered by the template extending it, an import by the importing one, a block by any template sharing its
  block table; the main content of a template with a layout renders nothing. A block in an `{embed}` is rendered by the
  tag, in a `{try}` also where the embedded template renders the block in one (`BlockDispatchEliminator::EMBED_LAYER`
  ties the block to its tag).
- **A snippet is always outside**: an AJAX request renders it without the code around it. The tip says so.
- **The links' `InvalidLinkException` is no finding**: a valid link never throws it. `link()` of a component and the tags
  never report it, `isLinkCurrent()` and `LinkGenerator::link()` while the analysis of links, which checks them, is on.
- Each template read is a value dependency on its content: a `{try}` changes no member a file dependency compares.
- PHPStan's `catch.neverThrown` of a `{try}` is dropped: the tag says nothing about what its content throws.
- The exceptions of components are the [component bridge's](component.md#reads-in-templates).

### Possibly-undefined names

A name a template uses is reported when nothing provably defines it: certainly undefined with the established
identifier, possibly undefined (some path or some unseen code may define it) with an identifier of its own, so a
project can accept the weaker class wholesale ([principles.md](principles.md#findings)).

| Place | Reported as |
| --- | --- |
| Filter name, render-time set open (dynamic name, `addFilter(null, …)`, `addFilterLoader()`) | `possiblyUnknownFilter`, naming the opener |
| Filter or function a render-time registration defines on some paths reaching the template only | `possiblyUnknownFilter` / `possiblyUnknownFunction`, naming a path lacking it; still typed |
| Filter registered only after the template's render on every path registering it | `unknownFilter`, naming the render |
| Function name, render-time set open (`addFunction($name, …)`) | `possiblyUnknownFunction`, naming the opener; PHP functions untouched |
| Engine-harvested callable with no referenceable declaration (Latte 2 instance-bound, invokable object, unreflectable), a loader-answered callable that cannot be referenced | known, untyped |
| Filter loaders not asked because the template scan failed | `possiblyUnknownFilter`, naming the reason (`HarvestedCustoms::getUnaskedFilterLoaders()`, a harvested fact in the salt) |
| Block of an unreached template or an `@` layout | `possiblyUnknownBlock` |
| Include target variable the includer has only possibly (a site reaching the includer does not pass it) | `includePossiblyMissingVariable`, naming why |
| Include target variable of a param-less same-file block, maybe provided by the includer's loop locals | silent: ambient block-local scope is not modelled, so a report would be blind |
| Include target variable provided by none | `includeMissingVariable` |
| Include argument type overlapping the declaration only partly | silent: a type question, not an undefined name |
| Provider (`uiControl`, `uiPresenter`, `snippetDriver`) when only some renderers prove no control, or no renderer of the template is known | `providerPossiblyUnavailable`, naming the renderer or saying none is known |
| Provider when every renderer proves no control | `providerUnavailable` |
| Provider when renderers prove `self`, `other` or nothing, or only includes reach the template | silent: nothing proves a path without it |
| Template variable no context defines / some branch defines | PHPStan's `variable.undefined` / "might not be defined" |
| Undeclared template variable some include site does not pass | "might not be defined" at a read without a check, naming the site; `includeMissingVariable` at the site |
| Template variable a renderer assigns in PHP on some paths reaching the template only (a branch, a signal handler, another action, another renderer, a method no path calls) | `variable.undefined` "might not be defined", naming a path lacking it; still typed |
| Template variable a renderer assigns only after the render | `variable.undefined`, naming the render |
| Template variable no renderer assigns while one assigns names the trace cannot read (`$template->$name = …`, `setParameters($array)`, `render($file, $array)`) | `variable.undefined` "might not be defined", naming the assignment; an `isset()`/`??`/`{ifset}` of it is not reported |
| Factory variable whose dependency may be unwired | as the factory section says (nullable or possibly undefined) |
| Open include edge (an argument whose type proves no names) | declared variables `mixed`; a declared one not written `includePossiblyMissingVariable`; the target's other undefined variables "might not be defined" |
| Include target variable an unpacked shape or a key's constant string type provides on some values only | `includePossiblyMissingVariable` (declared) or possibly undefined in the target, naming the argument |
| Unknown tag or `n:` attribute | `unknownMacro` when no way registers it; known when every way registers it on its engine before the render; `possiblyUnknownMacro` when only some do or a way registers tags the trace cannot read; the message names a registration made only after the render |
| Tag, provider, filter or function of the configured engine on a way rendering through a `Latte\Engine` of its own that lacks it | the possibly identifier when another way has it, the certain one when none does |
| Dynamic include/extends target | `dynamicInclude` / `dynamicExtends` |

## Call-site narrowing

The cross-file model types an edge from the target's declarations: an undeclared variable falls back to the
includer's declared-wide type, a compound argument to `mixed`. Call-site narrowing feeds the type PHPStan proved at
the call site into the target's body, for exactly the variables the target leaves undeclared:

```latte
{if $user !== null}
	{include '_card.latte', user: $user, total: $order->getTotal()}
{/if}
```

If `_card.latte` declares no `$user`, its body analyses with `$user: User` (narrowed by the `{if}`) and `total` with
`getTotal()`'s inferred return instead of `mixed`. A target-declared variable (its `{templateType}`, `{varType}`,
`{parameters}`, a typed block parameter) never takes a captured type; `{parameters}` stays a closed signature —
narrowing only sharpens the type of a parameter already in it.

### Opt-in flag

`orisai.nette.latte.narrowing.enabled` requires `orisai.nette.latte.enabled` (`LatteConfigurationCheck` rejects it
alone) and ships off: off emits no anchors, takes no captures and reads or writes no store, because narrowing depends
on a committed store a consumer that only turns on `.latte` analysis has not generated. The store directory is
`narrowing.storePath`.

### The committed store

Captured types live in a committed, generated slice directory, one PHP file per includer, versioned like a baseline:
regenerated by normal runs, committed with the change that moved it, conflicts resolved by regeneration. The
consumer-side lifecycle is in the user guide. There is no wrapper and no init command: `LatteSiteScopeWriterRule`
creates the directory with its first write.

- `LatteSiteScopeWriterRule` reports every run that rewrote or removed at least one slice as one non-ignorable
  `orisai.nette.latte.narrowingStoreChanged` error on the first changed slice. It is the only complete staleness check:
  a slice moves with PHP-side types too (a presenter property, a `{templateType}` class, an upstream capture) while
  every includer hash still matches, so only "the analysis of this tree would rewrite the store" decides it.
  Non-ignorable, because a baseline entry would silence a stale store for good. Only the main process writes
  (`Rule<CollectedDataNode>` rules never run in workers).
- It must run on every run. Under `reuseCollectedDataRuleErrors` (bleeding edge) PHPStan reuses a `CollectedDataNode`
  rule's errors while its collected data and tracked values stay the same, without running it — so without its
  writes. The rule tracks the slice directory (`trackDirectoryDependency`) as the run found it and, after a write, one
  written or removed slice file as the run left it; no store state matches both, so a writing run is never reused, and
  a store reverted by hand after a writing run does not get the old error back forever (`NarrowingStoreRunsTest`, the
  toggle on and off).
- Each slice records its includer in an `INCLUDER` constant (ignored for shipmonk like `CAPTURES_HASH`). After
  writing, the rule removes every slice whose recorded includer is not a file under `%currentWorkingDirectory%`
  (`SiteScopeStore::pruneDeletedIncluders()`) — a fact on disk, never "not analysed in this run", so a partial or
  cache-restored run cannot remove a slice it merely did not see. The recorded path counts only when the slice's file
  name is the one `SliceClassName` gives that path, so a copied or hand-edited file is never attributed to another
  template. A slice without the header is attributed through its first entry key; one without entries is removed only
  by a run whose normalised `%analysedPaths%` equal `%analysedPathsFromConfig%`, where there are any, and which analysed at least one
  template without rewriting that file (such a run rewrites every live template's slice with the header). A template
  still on disk but moved out of `%paths%` keeps its slice, never read by an edge.

### Where captures are taken

An edge anchor is a statement `EdgeAnchorInjector` splices right before the include's statement in `latteMain`, keyed
by the includer, the line and the target (`SiteScopeStore::key()`). A file include inside a `{block}`/`{define}`/
`{snippet}` body is in the block's own method, so the anchor goes there. `CompiledEdges` finds the statement by the call
Latte compiled the tag to, not by the line alone: a template on one line has many statements there. The arguments are
those of that call, as a filter, a function of the engine or a short ternary is not PHP in the template. They are an
attribute of the anchor, which the collector types: as its arguments PHPStan would report their errors twice. Sites of one line and target share a key, so of them only
what all pass with one type is kept. A type the include sites join is declared
through `@phpstan-param` (PHPStan's union of the parsed types, `TypeDescriptionUnion`, so a member another holds — `0`
beside `int` — is not repeated), as it is the analysis's union, not the author's, and PHPDoc style rules such as
shipmonk's `nonNormalizedType` read only `@param`.

### One-run capture lag and convergence

A capture is born during analysis (a collector records the type proven at the edge) and can feed only the next run's
parse. The writer writes from captures of a run that parsed every template with the store as it found it, so an
includer whose own narrowing the run changed captured its includes with its old types; its new captures come one run
later, theirs another. A chain A → B → C → D handing on `$e->getMessage()`, `strlen($m)` changes the store on runs 1,
2 and 3 (3, 2 and 1 slices) and writes nothing on run 4
(`NarrowingConvergenceTest::testAnArgumentChainSettlesOneIncludePerRun`). A fixpoint inside one run would need the
main process to analyse changed includers again after the workers, which PHPStan's finalizer cannot do. So the tip of
`narrowingStoreChanged` names at most `h + 1` more runs, `h` the longest chain of file includes below a changed
template (`TemplateEdgeIndex::outgoingSites()`, computed only on a writing run), and says the number is unknown where
that chain passes a block include (its steps stay inside one file) or a cycle. It is an upper bound: narrowing that
depends only on a hop's declarations travels several hops at once. Runs stay incremental: every template depends on
its own slice and those of its transitive includers as plain file dependencies.

### Degradation direction

A missing store, slice, or an entry whose `includerContentSha` does not match the includer is dropped for that
variable, falling back to the declaration-derived type, never an error. Degradation is not one-directional: a
narrower-but-typed fallback can add errors, while widening to `mixed` hides them below level 9. A lost capture costs
both ways, which is why the store is load-bearing, not an optimisation.

## Access to runtime internals (`orisai.nette.latte.internalAccess`)

A compiled template's `$this` is Latte's generated `LatteTpl_*` class, not the presenter or control.
`internalAccess` flags every `$this->member` (method call or property fetch) the template's own source literally
writes (`{$this->global->foo}`). It does not fire for what the compiler generates (`{block}`, `{define}`, `{include
#x}`, `{snippet}`, the `UIRuntime::initialize()` prologue): a node counts only when its mapped line contains
`$this->member` literally in the raw source, never by an allowlist of names. It is an ordinary finding: a deliberate
use gets a conscious ignore entry, a new one warns.

- The scaffolding itself is ignored by `config/latte.neon`, every entry `reportUnmatched: false`, so a project on
  either line runs with PHPStan's default `reportUnmatchedIgnoredErrors` without an unmatched-ignore error.
- Latte 2's `prepare()` prologue `UIRuntime::initialize($this, $this->parentName, $this->blocks)` (reading the private
  `Template::$blocks`, writing `$parentName` by reference) is dropped by `PrologEliminator`: at level max its `mixed`
  argument and the write were reported on every template.
- Latte 3 needs no entry: its `Blocks`/`Source`/`ContentType` class constants override the vendor `Template`'s, which
  shipmonk's vendor usage provider counts as used, and 3.1's `$parentArgs` is declared on `Template`.
  `RuntimeInternalsIgnoreSpawnTest` spawns each line's corpus with unmatched reporting on, with and without the
  entries.
- A spawned PHPStan runs from the library's own vendor directory and reflects vendor classes through the composer file
  `COMPOSER` names; `ScratchProject` sets `COMPOSER=composer.<profile>.json` (`VendorDirectory::composerFile()`),
  otherwise a Latte 3 spawn reflects the default `vendor/` (Latte 2.11) — `ScratchProjectVendorTest`.

## Custom filters, functions and macros

Beyond the built-ins an application registers its own. The channels:

- **Engine harvest** — construction-time registrations, read by building the application's real Latte engine.
- **Per-template customs** — `{templateType C}` plus Latte's `processParams()`: `C`'s tagged or attributed methods.
- **Render-time filters and functions** — `addFilter()`/`addFunction()` the renderer's PHP code makes on the template
  or its engine before rendering, read by the render walk that records the template's variables and file.
- **Render-time tags** — the same walk reads what a path installs on the engine it renders with
  (`TemplateEffects::tagRegistrations()`): Latte 2's `$latte->onCompile[] = function … { X::install(…); $set->addMacro(
  'name', …); }` (the closure body is read; any other handler opens the tag set), `X::install($engine->getCompiler())`
  (its literal `addMacro()` names and those of a `parent::install()` it calls), `addMacro('name', …)` on the engine or
  its compiler, and Latte 3's `addExtension(new X)` with the keys of `X::getTags()`, `getFilters()`, `getFunctions()`
  and `getProviders()` when each returns an array literal (an extension not overriding one declares none; anything
  else, or `addExtension($variable)`, opens those sets with `CallableFact::OPEN_UNREADABLE`). `addProvider('name', …)`
  registers a provider the same way (kept with the tags under `TemplateEffects::PROVIDER_PREFIX`).
  - Registrations join per path like filters (`TemplateRegistry::TAG`), so a tag is known, maybe or late per way
    (`RenderTimeCustoms::availability()`), and `TagAvailabilityChecker` turns the compiler's `unknownMacro` into
    nothing, `possiblyUnknownMacro` or a late `unknownMacro`. The template still compiles with every
    engine-configured tag; a render-time tag the compile does not know compiles as a passthrough, its arguments
    unchecked.
  - A way through a `Latte\Engine` of its own (`RenderContextFact::isEngine()`) has only Latte's core tags, filters
    and functions (the adapter's `bareEngineCallables()`) and what the way registers: the compile records the other
    tags it expanded (`CompileResult::getTagUses()`, by bare name), and those, the configured engine's filters and
    functions (`FilterRewriter::engineWayDiagnostic()`) and the `uiControl`/`uiPresenter` providers
    (`ProviderAvailabilityChecker::engineWayDiagnostics()`) are possibly missing where another way has them and
    missing where no way does.

### Engine harvest (global customs)

`CustomsHarvester` resolves a source in this order, degrading to an empty harvest (built-ins only) whenever a step
is unavailable, never erroring:

1. `orisai.nette.dic.containerLoader` — load the compiled container, `getByType(ILatteFactory::class)`, `create()`.
   `EngineSource` reads the same option, so one loader serves both areas.
2. `orisai.nette.latte.engineLoader` (default `null`) — a PHP file returning a bare `Latte\Engine`, for consumers
   without nette/application (the shape of PHPStan's `symfony.consoleApplicationLoader`).
3. Neither configured, or every step throws or returns the wrong shape → `HarvestedCustoms::empty()`.

Enumeration reads vendor state, never re-implements it (Latte 2): filter names from `Engine::getFilters()` with
callables resolved through `FilterExecutor`; functions by reflection over the engine's private function table; macros
by running the engine's `onCompile` hooks against a throwaway `Compiler` and reading `Compiler::getMacros()`. Filter
loaders cannot be enumerated; they are asked per name (*Loader-provided filters*). The harvest runs once per process
and is memoised; two harvests of the same state are byte-identical (a determinism test), which makes the salt
meaningful. On Latte 2 the engine's content type (private `Engine::$contentType`) and the parser's default syntax
(`Parser::$defaultSyntax`) are harvested and applied to every Latte 2 parser and compiler (`ConfiguredParser`: the
compile, the declaration, fact and form-site scanners).

### Latte 3 extension harvest

`Latte3EngineReader` reads `Engine::getExtensions()` in registration order: tag names from each extension's
`getTags()` keys (a later extension wins a name, as in `TemplateParser::addTags()`), the static
`getFilters()`/`getFunctions()`/`getProviders()` entries, and the engine's feature flags (private `$features` as
stored: 3.0 keys by the `Feature` constant's value, 3.1 by the enum case name).

- `HarvestedCustoms::fromExtensions()` carries them: the tag map reuses the macro-name slot (`getMacroNames()`), and
  every generator tag parser contributes the `n:name`, `n:inner-name` and `n:tag-name` attributes Latte derives from
  it, recorded explicitly; `getExtensions()`, `getFeatures()` and `getProviderTypes()` are empty for a Latte 2
  harvest, whose salt is therefore unaffected. Latte 3 has no function loaders, so functions come from
  `getFunctions()` only.
- The engine's content type and syntax (private `Engine::$contentType`, `$syntax`) are harvested and applied to the
  compile engine, so a template's own `{contentType}`/`{syntax}` still switch them; both are in the salt
  (`HarvestedEngineSettingsSpawnTest`).
- nette/application adds two extensions only at render time: up to 3.2 `TemplateFactory` adds `UIExtension($control)`
  to an engine without one (3.3 leaves it to the DI extension's `LatteFactory` setup, so an engine built without it
  has no `{link}` at runtime either), and `Template::setTranslator()` adds `TranslatorExtension`. The reader appends
  `TranslatorExtension(null)` and, up to nette/application 3.2, `UIExtension(null)` after the project's extensions when
  the engine lacks them (`PresenterTemplateCallablesParityTest` pins the factory on the installed release).
- The compile runs over the harvest ([latte-versions.md](latte-versions.md#latte-3-compile)); functions the project
  added directly with `addFunction()` join the compile engine so `CoreExtension`'s `customFunctions` pass compiles
  their calls to `$this->global->fn->name(...)` as the project engine does. The filter/function tables keep the fixed
  set's callables as stock entries; harvested ones join as `HarvestedCustoms`.
- From an extension harvest an instance-bound `[$object, 'method']` or a named-method closure (`$this->method(...)`)
  resolves to the method with an instance dispatch, a plain-function closure (`trim(...)`) to the function; Latte 2
  harvests keep static-only resolution. `FunctionExecutor` hands the template only to a function whose first
  parameter's type prints exactly `Latte\Runtime\Template` (not `?Template`); such a function keeps the compiled call's
  leading `$this` (`FunctionTable::receivesTemplate()`), every other has it dropped.
- `isLinkCurrent()`/`isModuleCurrent()` are registered only with a presenter (by `UIExtension` on Latte 3, by
  `TemplateFactory` on Latte 2), which no harvest has; both lines' function tables always carry them as typed
  stand-ins (`Helpers::presenterIsLinkCurrent()`/`presenterIsModuleCurrent()`). nette/application 3.2's `UIExtension`
  registers `|absoluteUrl` the same way; the Latte 3 filter table carries `Helpers::absoluteUrl()` from 3.2 on.
- Harvested names join the filter-rewrite table with their real, reflected signatures; `unknownFilter` and PHPStan's
  `function.notFound` stop firing for them.

### Loader-provided filters

A filter name neither the stock table, the harvest nor `{templateType}` knows goes to the harvested engine's filter
loaders, as the runtime asks them on the name's first call. The reader hands `HarvestedCustoms` a `FilterLoaderProbe`
(none without loaders); `FilterTable::resolveForTemplate()` asks it on a miss and reflects the answered callable like
a harvested one (`resolveDefaultTarget()`: static, instance-bound or named-method; an anonymous closure is known but
untyped, `Helpers::untypedFilter()`); a decline stays `unknownFilter`.

- Latte 3 asks `FilterExecutor::__get()`, which consults the loaders newest first and throws `LogicException` on a
  decline; the callable is read back from the executor's `_static`, because `__get()` wraps a FilterInfo-aware one.
  Latte 2's `__get()` returns a lazy closure that would call the filter itself, so the Latte 2 reader calls the loaders
  `Engine::addFilterLoader()` wrapped (each wrapper closure's `callback` in `_dynamic`, same order); a bare
  `addFilter(null, ...)` computes the filtered value itself, is no loader and is ignored.
- Case: both lines ask with the name as written (a Latte 3 filter name must start lowercase or it parses as a
  constant). Latte 2 files a loaded filter under its lowercase name, so a spelling the loaders decline is asked once
  more in lowercase (`FilterLoaderProbe`'s `$lowercaseFallback`): at runtime that spelling works only once another
  spelling loaded the filter, an order the analysis cannot know, so it types it. The fallback is one-way: when the
  loaders answer only `formatDyn`, `{$s|formatdyn}` stays `unknownFilter`. Answers are memoised per written name.
- The answers are in the harvest salt: `CustomsHarvester` scans the analysed templates (`LatteUniverse`) for every
  identifier after a `|` (`FilterNameScan`, a superset of the filter names), asks the probe for those the static
  filters lack, and `HarvestedCustoms::withLoaderFilters()` adds a line per answered name with the callable's
  descriptor and its declaring file's `sha1_file()` (a closure's file and lines). A loader starting or stopping to
  answer a used name changes both the result-cache meta and the compile-cache key, and the same memoised probe serves
  the analysis, so salt and findings agree. When the scan fails (a template outside the project root makes
  `LatteUniverse::files()` throw) the loaders are dropped and their filters report possibly unknown rather than risk a
  stale cache; `dumpLatteCustoms()` shows a `harvest note:`.

### Render-time filters and functions

`$template->addFilter()` delegates to the template's engine, so a filter registered on the template, on
`$template->getLatte()` or on a local holding either is an engine filter for that render: known in the rendered
template and everything the engine renders for it (its `{include}`, `{import}`, `{embed}`, `{layout}`/`{extends}`
targets, the auto-layout). `addFunction()` follows every rule below as `addFilter()` does (facts:
`PhpRenderFacts::getFunctions()`). A render-time function is compiled by no analysis engine, so its call stays a
literal function call that `FilterRewriter` rewrites when `FunctionTable::resolveForTemplate()` knows the name; a
registered name shadows a PHP function of that name, as at runtime. A function taking the template first is checked
without it. Every supported line has `Engine::addFunction()`.

**Class-wide registrations.** The class-wide `filters`, `functions`, their open sites, the `assignments` and the
render sites come from the path trace ([tracing.md](tracing.md)), not a walk of their own: every effect a path applies
to a template object of the renderer — its own template, the one a `createTemplate()` override builds, a local
holding one, a fresh one, the engine of any of them, but not an engine of its own — is also applied to the path's
`anywhere` registry (`TemplateTraceState::ANYWHERE`, seeded with what the `createTemplate()` override registers).

- The registries of the paths returning from one way into the class (an action, a render method, a method called from
  outside, a method no lifecycle path calls) join as every path does (a registration one path lacks is `maybe`); a way
  leaving by a throw, an exit or an abort renders nothing and does not count. Across the ways a registration is
  `happens` when one way always makes it: a renderer whose render the trace does not see is rendered after one of them.
- Every statement the trace reads counts: a registration in a conditionally called helper is `maybe`; one in a
  followed vendor body, a foreign body or a closure handed to a call counts like the others; a template handed to code
  the trace does not read opens the set (`CallableFact::OPEN_UNREAD_CALL`, `OPEN_STORED`, …). Within one path a later
  registration of a name replaces the earlier one, as Latte's `addFilter()` does. A statement in a `try`, `catch` or
  `finally` block is read where its paths run (a registration in a `try` body with a `catch` is `maybe`).
- A check of the class of a template object (`$this->template instanceof Template`) holds for the bridge's template and
  what it extends, as no other one renders a Latte file, and for a class its type or the renderer's own `$template`
  property names (`TemplateEffects::condition()`). Any other class leaves both branches.
- The result is `PhpRenderFacts`' `filters` (one `CallableFact` per name) and `hasOpenFilterSet`, persisted with the
  facts.

**Callables** (`TemplateRecognizer::classifyFilterCallable()`), resolved through PHPStan reflection, never runtime
autoloading:

| shape | recorded as |
| --- | --- |
| `[Foo::class, 'm']`, `['Foo', 'm']`, `'Foo::m'`, `Foo::m(...)` | `static Foo::m` — a public static method |
| `[$this, 'm']`, `[$this->prop, 'm']`, `$obj->m(...)`, `[new Foo, 'm']` | `instance Foo::m` — a public method, dispatched as `Helpers::templateTypeInstance(Foo::class)->m()` |
| `'trim'`, `trim(...)` | `function trim` |
| an object with `__invoke()` | `instance Foo::__invoke` |
| a closure, an arrow function, a non-public method | `stub` |
| anything else (a variable, a call result, a missing method, an instance method in static form) | `untyped` |

- `self`/`static`/`parent` resolve against the class whose code holds the call, `$this` against the entry class. A
  public method is called directly, so PHPStan checks the real method, PHPDoc included, and records the template's
  dependency on its declaring file. A first parameter typed `Latte\Runtime\FilterInfo` makes the filter
  content-aware. The declaring file of every resolved method or function joins the facts' read set.
- **Stubs** (`FilterClosureStub`): a callable no template can call (an anonymous function, a private or protected
  method) is replaced by a closure printed from the declaration's native signature, its body returning the declared
  type through a `@var` over `Helpers::untypedFilter()` (`void` returns nothing, `never` throws, no return type
  returns `mixed`): arguments are checked and the result typed, nothing of the real body is analysed in the template.
  `self`/`static`/`parent` in a type resolve to the declaring class; a parameter default is kept when it is a literal,
  an array of literals or a public class constant, and any other default, or a type the printer cannot qualify, leaves
  the filter untyped. PHPDoc types of a closure are not read. The stub source is part of the facts and their hash;
  `AnalysisPipeline` parses each source once and `FilterRewriter` gives every call site its own copy on its line.
- **Merge.** A name registered twice with one callable keeps it; with two different callables (two branches, two
  methods, two renderers of one template) it keeps both as variants (`CallableFact::mergedWith()`, `getVariants()`),
  since no order between those registrations is provable, each variant with the renderers registering it
  (`RenderTimeCustoms` tags a fact with its context's label, `renderedBy()`). A method two classes reach through one
  trait is one callable: facts carry the declaration they run (`file:line`), and the merge keeps the target first by
  name, so the class an error names does not depend on renderer order. `FilterRewriter` turns a call of a name with
  variants into one call per variant, the arguments evaluated once into `$ʟ_fv*` temporaries, joined by
  `Helpers::oneOf()` (the union of their results); each call carries its variant's renderers, which
  `LatteProvenanceTipRule` names in the tip. The error is PHPStan's own: certain for the renderers the tip names. Latte
  2 files filters under their lowercase name (`RenderTimeCallableSet`), so two spellings merge there; Latte 3 keeps
  them apart and reports a case-only difference as `filterCaseMismatch`.
- **Paths.** Which registrations reach a template depends on the path rendering it, so the facts also carry the
  renders of the class path by path (`getRenderContexts()`, `RenderContextFact`, built by `RenderContextTracer` on the
  tracing core): each observed render of a template object — a presenter's own template sent at the end of an
  action's path, or an explicit `render()`/`renderToString()` — with a label naming the path (`action 'b' of
  App\FooPresenter (view 'a')`, `App\FooControl::render()`), the view and file it renders when known, every filter
  and function registered on the object at that moment (`always`, or `maybe` with the reason a joined way lacks it),
  the openings, and the names registered on it only after the render. A registration on some paths only is a
  possibly-undefined name, never silenced. Contexts carry no lines, so a line shift leaves the facts a template
  tracks unchanged.
- **Open sets.** A dynamic name (`addFilter($name, …)`, `addFunction($name, …)`, Latte 2's `addFilter(null, …)`) or an
  `addFilterLoader()` can register any name, so the facts record the site opening the set
  (`getOpenFilterSites()`/`getOpenFunctionSites()`, with the reason). An otherwise unknown name in a template the
  renderer reaches is then `possiblyUnknownFilter`/`possiblyUnknownFunction` instead of `unknownFilter`/
  `function.notFound`, naming the first opener (sorted by renderer, method and reason), typed through
  `Helpers::unknownFilter()`. A function call is claimed only when PHPStan knows no function of that name
  (`RenderTimeCustoms::functionExists()`), so `strlen()` stays PHP's. A name no template can write (not `[a-z_]\w*`)
  is ignored.

**Per template** (`RenderTimeCustoms`). The renderers reaching a template are its own discovery records plus those of
every template above it, transitively along the non-discovery incoming edges
(`TemplateNeighbourhood::renderingRecordsReaching()`, the upward walk of `ancestors()`, keeping each record's kind,
view and carrying template): a partial or a layout knows the registrations of every renderer of every includer. Per
record, the contexts that may render the carrying template are selected (`RenderContextSelection`):

- contexts of the record's view (an unknown view qualifies) rendering the carrying file, a file the walk cannot name,
  or — for a formula record — the view's convention template; a layout record takes every context of the view;
- when none qualifies, the template objects other than its own that the renderer hands on at the end of a path
  (`getEndContexts()`): a template an action builds, sets the file of and hands to code the trace does not read (a
  response whose `send()` is not read, a property) counts in that file with what the paths registered, the set open
  for the hand-over;
- a presenter no path of which sends a template (every one redirects) renders no view and no layout and does not count
  (`RenderContextSelection::rendersNoView()`); a record of a presenter no path of which renders its template (a view
  whose action ends the request in `beforeRender()`, while another action renders the same file as a string) counts
  only when no rendered way reaches the template;
- when none of those qualifies, no path renders the template: it exists by convention (a view whose action changes the
  view, a `setFile()` after a redirect) and only a caller outside the lifecycle may render it, so the renderer counts
  with its class-wide registrations, each `maybe` with the reason `elsewhere, as no lifecycle path of X renders this
  template` — possibly unknown, never certainly;
- a renderer whose methods no path calls change the view or the own template's file (`getRenderTargetOpeners()`) may
  make any path render what they set, so there every context counts; a renderer without any context (a control
  rendering only in a vendor base class) counts with the class-wide registrations.

Over the selected contexts a name is known when every context registers it `always`; registered by some only, or
`maybe` in one, it is known for typing (the callables merged) with a witness (`it is registered when A renders this
template, but not when B does`, `A registers it only <reason>`) that `FilterRewriter` reports as possibly unknown,
unless the name resolves without the render-time set (`{templateType}` customs, the engine, a loader, a PHP
function). A name no context registers before the render but one does after it is `unknownFilter` naming that render.
Witnesses are picked from contexts sorted by renderer and label, never by walk order.
`FilterTable::resolveForTemplate()` consults the render-time set after the `{templateType}` customs (which
`processParams()` registers later, at render) and before the harvested engine and stock filters (a later
`addFilter()` replaces an earlier one) and the loaders. The links come from the discovery store, so the channel needs
`discovery.enabled`.

**Invalidation.** A message never names a line of the renderer: the template tracks the facts without sites, so a
line shift re-analyses only the renderer, and a line in the message would stay stale warm while a cold run moved it
(`RenderTimeFilterInvalidationTest::testLineShiftAboveADynamicRegistrationKeepsTheMessage`). A template tracks the
siteless render facts of every renderer in its include component (`LatteDependencyRule`,
`LatteRenderFactsValueExtension::sitelessKey()`), a superset of the renderers reaching it, so a changed registration,
closure signature or declaration behind a stub re-analyses the component's templates; the read set holds the
registering file and the callable's declaring file, and a directly referenced public method or function is a PHPStan
dependency of the template too. `RenderTimeFilterInvalidationTest` pins each edit (cold == warm, the exact re-analysed
set), `RenderTimePathInvalidationTest` the path-dependent ones, `RenderTimeCustomsWorkerAgreementTest` a single
process against spawned workers.

### Case mismatch (`filterCaseMismatch`, `functionCaseMismatch`)

Latte 2.11 resolves filter and function names case-insensitively; Latte 3 case-sensitively, throwing at render time
for another spelling.

- Latte 2: a token scan (`CaseMismatchScanner`, in `LatteCompiler`) compares every called spelling with the
  registered one (built-ins and harvested names) and reports that Latte 3 will break. Latte's `Defaults`
  double-registers some names under two valid spellings (`dataStream`/`datastream`, `stripTags`/`striptags`,
  `breakLines`/`breaklines`, `replaceRe`/`replaceRE`); the scanner drops any lowercase key with more than one
  registered spelling rather than guess. It reads only `Latte\Token::MACRO_TAG` text (a name written only in an n:attribute expression, `n:if="$x|upper"`,
  is not scanned) and no render-time names.
- Latte 3: the filter and function tables are case-sensitive (`FilterTable`/`FunctionTable` built with
  `$caseSensitive`), keeping every registered spelling beside each entry (stock, bridge, harvested); a `{templateType}`
  entry matches its method name only, a loader is asked as written. A spelling differing in case alone is reported by
  `FilterRewriter` with the same identifiers, naming the registered spelling, typed through `Helpers::unknownFilter()`.
- Latte 3.0 still resolves a mis-cased function in its `customFunctionsPass` with a compile warning carrying no line
  and compiles the registered spelling: `Latte3Compiler` turns the warning into `functionCaseMismatch` on the call's
  line (read from the node tree before the pass), the call keeping the registered signature. Probed on 3.0.26 and
  3.1.6: a mis-cased filter throws at render time on both, a mis-cased function is an undefined PHP function on 3.1.
- A mis-cased tag (`{IF}…{/IF}`) is `unknownMacro`; a name after `|` starting uppercase is no filter call on Latte 3.

### Native macros

Harvested macro sets install into the compiler beside the five built-ins, deduplicated by class; the built-in classes
are protected, so a harvested set never reinstalls or shadows them. Everything else (e.g. `h4kuna\Gettext\Macros\
Gettext`) compiles through its real macro code instead of the unknown-macro passthrough (`{_'Hello'}` compiles to a
real `gettext('Hello')` call). This matches runtime: an application registering `Gettext` after `CoreMacros` from an
`onCompile` hook has Latte's own collision handling shadow `CoreMacros`' `_` — the harvest reproduces that through
Latte's mechanism, not a special case. The real compiled calls are analysed, so a project forbidding `gettext()` sees
one finding per translated string: true positives, to baseline as a backlog rather than ignore by identifier.

### Vendor error containment and `orisai.nette.latte.deprecated`

Vendor Latte calls `trigger_error()` at 30 sites, 22 reachable from a compile-only invocation (deprecations, its own
dormant case checks, …). Left alone they leak as raw warnings on stdout during cold or invalidated runs, because
PHPStan's result-cache machinery (`ResultCacheManager`/`ExportedNodeFetcher`) invokes the routing parser outside its
error-collecting handler. A scoped `set_error_handler`, installed and restored per call and never chained to an
ambient handler, wraps every vendor invocation: compilation, engine construction and enumeration, harvested macro-set
installation. `E_USER_DEPRECATED` captured during compilation becomes `orisai.nette.latte.deprecated` at the
compiler's current line (fallback line 1); every other severity is dropped. The one deprecation plausible in ordinary
templates is `n:ifcontent` on a void element.

### Provenance tips

One decorator, `LatteProvenanceTipRule`, wraps every PHPStan rule (`registry!` in `config/latte.neon`).

- It drops the fix payload (`fixNode()`) of an error on a template file and of an error whose fix would write into
  one: a template is analysed as compiled PHP, which has no token stream to print a fix into (PHPStan's
  format-preserving printer crashes on it) and is not the `.latte` source a fix would change.
- It appends to an error on a template a tip naming the filter, function or macro whose
  generated code the error is about, with the renderers registering a filter variant where they differ. Filters are
  node-precise (`Generated by the |webalize filter.`: the rewrite tags the node it builds). Macros are line-precise
  with column, from the fact extractor's tokenization; emissions carry only a line marker, so every macro on the line
  is listed (`Generated by a macro on this line: {_} at column 3, {ng_} at column 20.`). Functions and
  `orisai.nette.latte.debugDump` findings are never tipped: the developer wrote them.
- It returns the rule's result untouched when empty, nearly every call (about 10 million per analysis of the
  profiling application, [performance.md](performance.md)); `LatteRuleDecoratorsCostTest` pins that it then asks
  nothing of the scope.
- A tip combines with a tip the rule set. Tips are invisible to the baseline (matching is message and path), so
  wording a tip never ripples it.

### Per-template customs (`{templateType}`'s own filters and functions)

Latte's `processParams()` registers, for a `render()` given an object, its public methods tagged `@filter`/`@function`
in the docblock or attributed `#[Latte\Attributes\TemplateFilter]`/`#[TemplateFunction]` as filters and functions. A
template declaring `{templateType C}` gets `C`'s qualifying methods (`TemplateTypeCustoms`), typed with their real
signatures.

- Qualification mirrors the vendor exactly: `getMethods(ReflectionMethod::IS_PUBLIC)` (a public static method
  qualifies), the tag check a bare substring search (`@filterish` counts, as vendor's `strpos`). Attributes count only
  when PHPStan's `phpVersion` is `80000` or above. Latte 3.0 keeps `Engine::processParams()` (docblock tags raise a
  deprecation but still register, attributes always read); 3.1 moves it to `Helpers::resolveParams()`/
  `inspectParamsClass()`, attributes only. `ProcessParamsQualificationParityTest` pins the model against the real
  registration on every line.
- **Scoping diverges from runtime on purpose.** `processParams()` mutates the shared engine, so after a template first
  renders its customs leak into every template rendered afterwards, in render order. The analysis never models that
  leak: a per-template custom is visible only to templates whose own `{templateType}` is the exact declaring class;
  an unrelated template calling the name reports `unknownFilter`/function not found.
- **Invalidation.** Every `.latte` file gets a direct dependency edge to every `{templateType}` class reachable
  anywhere in its transitive include graph (`{include}`/`{layout}`/`{extends}`/`{embed}`/`{import}`, cycle-safe), not
  only its own: PHPStan's propagation is single-hop from a file whose content changed, so without the direct edge an
  includer three hops away would stay stale after a docblock-tag edit.

### Invalidation (harvest salt)

The global harvest feeds analysis facts, so it takes part in both caches reading compiled results back.
`HarvestedCustoms::getSaltHash()` folds:

- filters and functions: name plus a callable identity descriptor (`Class::method`, or a closure's
  `file:startLine-endLine`);
- macros: name, providing class and the `sha1_file()` of its declaring file — not the tag name alone, which would miss
  a same-name macro-set code change. `LatteCodeVersion` tracks only first-party, `latte` and `nette` packages, never a
  third-party provider (`h4kuna/gettext`); hashing the file covers any provider without a list and reacts to the
  generated code changing, not to a version bump;
- on Latte 3, one line per extension, per feature flag and per provider. An extension's generated code lives in its
  node classes as much as in the extension, so its line identifies the code: an extension of an installed Composer
  package (`ProjectInstalledVersions::packageContaining()`, the root package excluded) by the package name, version
  and reference; a first-party extension by the relative path and `sha1_file()` of every `*.php` file under its
  class's directory, recursively (`ExtensionSourceSalt`, applied through `HarvestedCustoms::withExtensionSources()`).
  The walk leaves out PHPStan's `%tmpDir%`, the discovery and narrowing stores (rewritten by every run), installed
  package roots, Composer vendor directories (a `composer/installed.json` inside) and a `composer` directory,
  dot-directories, symlinked directories and nested projects (a `composer.json` of their own). When the directory is
  the project root or holds the `%tmpDir%`, or the walk passes `ExtensionSourceSalt::MAX_FILES` (5000) `*.php` files
  (other files are not counted), the extension is salted shallowly with a `harvest note:` in `dumpLatteCustoms()` —
  node classes in subdirectories then do not invalidate (declare extensions in a directory of their own). An
  unreadable directory is salted as `<path> unreadable` (a permission flip changes the salt), skipped, and reported
  once as `orisai.nette.latte.customsHarvest` on line 1 of the universe's first template (sorted: the same file on
  every worker and run; `HarvestProblemReporter`), its path relative to `%currentWorkingDirectory%` when inside it so a
  baseline stays stable, and as a `harvest problem:` dump line. A partial run not analysing that template carries the
  dump line only; that template tracks the `harvestHost` value, so the next one takes the report over when it is
  deleted.

Consumers of the salt:

- **PHPStan's result cache**: every template tracks the `harvest` value of `LatteTemplateValueExtension` (declared by
  `LatteDependencyRule`), so any harvest change re-analyses every `.latte` file and no PHP file.
- **The compile cache** (`LatteAnalysisCache`, under `LatteCodeVersion`): a cached `CompileResult` bakes in
  harvest-dependent shapes (native macros vs passthrough, `unknownMacro`, case-mismatch diagnostics), so the key holds
  the source hash, the class name, the harvest salt (Latte 3: the relative path and `engineSalt()`, which for the
  fixed set is a constant plus whether nette/caching is installed), the template's discovery-record salt and the
  family and adapter class. Without the salt a harvest change would re-analyse but read the stale compiled PHP back.
- A harvester with nothing configured and no harvester wired produce byte-identical salts (both
  `HarvestedCustoms::empty()`). Per-template customs use the direct dependency edge, not this salt.

`LatteCodeVersion` digests every `.php` file under `LatteCodeVersion::SALTED_PACKAGES` (the `src/` areas the Latte
code can load, among them `Latte`, the component shape vocabulary and model tables, `NetteTracing`, `DicTracing`,
`Configuration`, `Support`) and the tracing core's sources (`SourceTreeDigest::traceSources()`), plus the installed
`phpstan/phpstan`, `latte/latte`, `nette/application`, `nette/forms` and `nette/caching` (`absent` when not installed;
its bridge prints the Latte 3 `{cache}` code) versions and the family id. Every area the Latte code can load must be
listed, or its fixes never invalidate those entries: `CodeVersionSaltReachTest` derives the set from the class
references in `src/` (code and PHPDoc, transitively) and fails on a missing area. A consumer outside Latte salts its
own keys: `FormMacroCollector` appends `LatteFormsCodeVersion`, so Latte names no bridge directory. A listed directory
that does not exist throws (`SourceTreeDigest`), so a rename cannot silently drop it.

## Debug dumps

`src/Latte/Testing/` holds no-op functions whose bare `{do …()}` call a rule turns into a non-ignorable
`orisai.nette.latte.debugDump` finding (a developer-invoked print, never baselined): `dumpLatteIncluders()`,
`dumpLatteVarOrigin()`, `dumpLatteCustoms()`, and the class-describing `dumpLatteRenderFacts()`, `dumpLattePairing()`
and `dumpLatteDiscovery()`, which take a `::class` constant and fire from any analysed context, a `.php` file included.
Outputs are in the user guide. An unknown class, a class without a source file and a non-qualifying class each report
their own text, never an empty dump; facts with no discovery fact report `facts carry no discovery fact`.
`dumpLatteRenderFacts()` reads through `PhpFactsCache` (repeated dumps cost one extraction); `dumpLattePairing()` dumps
the judge's verdict, not the raw facts, so a convention-only class shows its convention-resolved primary where the
facts ladder (no convention rung) floor-resolves it, and a convention hook whose return is no resolvable `::class`
shows the literal `*dynamic*` marker, never a class name. A file-derived view appears under `dumpLatteDiscovery()`'s
candidates while `views:` stays `(none)` (the method-less presenter).

The facts extraction is bounded by the first-party paths (`orisai.trace.projectPaths`);
`orisai.nette.latte.templateFactoryContainerLoader` (may be the file of `orisai.nette.dic.containerLoader`) supplies
the `factoryDefault` rung.

## Template-class pairing

The render facts record every observed template-class candidate per class; `PairingJudge` turns them into a verdict
per run — the primary pairing plus conflict and opaque findings. Verdicts are never persisted: subtype judgements
reflect over candidate class hierarchies, files outside the walk's read set, so a per-run judgement can never go
stale.

### Channels

- **Runtime-authoritative** (class level, creation decides): `convention` — the `::class` return of the class's own
  resolved `getTemplateClass()`/`formatTemplateClass()` hook, or for a control (not a presenter) inheriting
  `formatTemplateClass()`, `checkTemplateClass()` and `createTemplate()` from `Control`, the `<Name>Template` Nette's
  hook gives (`Control` suffix dropped) where that class exists and implements `Nette\Application\UI\Template`; it is
  the same in nette/application 3.1, 3.2 and 3.3, pinned by `TemplateClassCandidatesTest`; `new` — the class's own `createTemplate()` override's
  creation (a direct `return new X` or its trusted factory call).
- **Declaration side** (class level): `phpdoc` — the `@property`/`@property-read` override on `$template`;
  `genericBinding` — the reflection-resolved template surface (a generic `@extends Base<X>` argument included). A
  surface nette/application's own classes declare (`NetteModel::MODELLED_CLASSES`) is the `templateFloor`, not a
  binding; one any other class declares, a library's base control too, is a binding. A `createTemplate()` inherited
  from outside the first-party paths and not claimed by the Nette model is followed for its `new` and trusted factory
  calls (`parent::createTemplate(X::class)` included), its file joining the read set.
- **Per site** (never the class): `createTemplate` (a manual `templateFactory->createTemplate($this, X::class)` outside
  the override) and `factoryStatic`. A per-site class differing from the primary is a legitimate secondary template,
  never a conflict. Only an explicit `::class` argument is recorded; a bare factory call carries none (the container
  default surfaces only through the `factoryDefault` rung, resolved as a value), and a dynamic class argument is not
  recorded, not even as opaque.

The primary is the runtime-authoritative winner (the convention hook where it and an own override coexist), else the
declaration side, else the ladder's `factoryDefault`/`templateFloor` rung.

### Agreement rule (subtype-tolerated)

The declaration may widen; creation decides:

- runtime class equal to the declared class or a subtype of it: silent;
- declared class a strict subtype of what creation produces (declared properties may not exist on the real object):
  conflict;
- no ancestry either way: conflict;
- two different classes in one class-level channel (two reachable `getTemplateClass()` returns): conflict;
- a class-level channel fed by a dynamic class expression: opaque.

Runtime × runtime disagreement (a convention hook and an own override naming different classes) is no conflict kind:
the model compares declaration with runtime and within one channel only.

### Pairing diagnostics

`LattePairingRule` reports on the PHP class (`.php` lines, ordinary and baselinable):
`orisai.nette.latte.pairingConflict` (one message per kind/declared/runtime triple, naming every observing channel per
side) and `orisai.nette.latte.pairingOpaque` (a class-level channel whose expression is not resolvable; the message
names no class). Default-fallback classes (pairing to the factory default or the `Template` floor) are silent. The
rule is dormant with `orisai.nette.latte.enabled` off: no findings, no walk or cache cost.

## Template-file discovery

Discovery answers which `.latte` file a renderer renders. Every walked class resolves a view set, per view a list of
candidate paths, and its layout candidates (the default layout and every literal `setLayout()` a traced path runs,
each walked on its own; `setLayout(false)` adds none, a dynamic argument or a layout without a file is an opaque hole); the class→file links
publish through a derived store and become real incoming edges of the cross-file model. A discovery edge is a marker
only — a `{renderer class, view, kind}` triple, no variable payload: what a renderer assigns is read off its render
facts by the consumer.

A path the analysed code writes may hold a null byte, on which PHP's file functions throw. It names no file: the file
system is asked through `NamedPath`, a literal one is a missing template, a pattern holding one is not resolvable.

### Discovery formulas (`orisai.nette.latte.discovery.formulas`)

A template path is a pure function of (class file, presenter/short class name or a resolved property default, view
name). Nette's two formulas are recognised without configuration; every override of
`formatTemplateFiles()`/`formatLayoutTemplateFiles()` and every convention `setFile()` helper is app code the
extension will not interpret — beyond a single static `return` — so it must be assigned a vocabulary name:

| Formula | Derives |
|---|---|
| `vendor-two-candidate` | `<dir>/templates/<Presenter>/<view>.latte`, then `<dir>/templates/<Presenter>.<view>.latte` (the vendor `formatTemplateFiles()`, `<dir>` ascending once when the class's own directory has no `templates/`; from nette/application 3.2.3, `<dir>/<view>.latte` when its parent has none either) |
| `vendor-layout-walk` | the vendor `formatLayoutTemplateFiles()` ascent: `<dir>/templates/<Presenter>/@layout.latte`, `<dir>/templates/<Presenter>.@layout.latte`, then `templates/@layout.latte` at each level upwards, one per module part; from 3.2.3 with no `templates/` in reach, `<dir>/@layout.latte` and `@layout.latte` upwards |
| `samedir-single` | `<dir>/<Presenter>.<view>.latte` |
| `dirname-lcfirst` | `<dir>/<lcfirst class name>.latte`; with a `nameProperty` holding a non-empty string, `<dir>/<lcfirst of it>.latte` |
| `dirname-templates-lcfirst` | `<dir>/templates/<lcfirst class name>.latte` |
| `dirname-templates-lcfirst-fallback` | the above, plus one fixed `is_file`-gated shared fallback (`sharedFallback`: the derived path when it exists, else the shared file, else the derived path) |
| `dirname-property-lcfirst` | `<dir>/<nameProperty default>.latte`; when the default is `null`, `<dir>/<lcfirst directory basename>.latte` — the derived half names the directory, not the class |

- Assignment keys are resolved declaring identities: native reflection reports a trait-declared method with the
  using class as declaring class, so the resolver re-attributes it by file — the key of a trait-declared locator is
  the trait's FQCN. Recognition looks only at the resolved method; a dead overridden ancestor body never contributes.
- `sharedFallback` (DI-escaped `'@@grid.latte'` for a leading `@`) belongs only to the fallback formula,
  `nameProperty` only to `dirname-property-lcfirst` (required) and `dirname-lcfirst` (optional), read off the entry
  class as its default or the string literal its constructor assigns in its own statements (another value there is
  opaque); a key on another formula, an unknown formula or a
  formula on the wrong axis is an opaque entry, never guessed. An unassigned override is opaque; the diagnostic names
  the declaring class to put in the config.
- **A convention method whose body is a single static `return <path>;` needs no formula**: the string-literal/
  `__DIR__`/concatenation evaluation of a literal `setFile()` argument, `__DIR__` from the implementing method's file
  (`RenderFactsAssembler::conventionReturnPath()`), looked up on the class `$this` of the `setFile()` site is
  (`conventionHolder()`: the entry class for its own body, an ancestor's or a trait's, the ancestor for its private
  method, another class only where no subclass may override the method, none otherwise), resolved per entry class
  against the implementation it has (an
  abstract `getFormTemplateFile()` implemented per subclass links each subclass to its template). An assigned formula
  wins; any other body is opaque. The implementing file joins the read set (it may be a trait or an ancestor the walk
  does not iterate). On the abstract class itself the resolver records `DiscoveryResolver::ABSTRACT_CONVENTION_REASON`
  and `LatteDiscoveryRule` does not report it: the class never runs, each concrete subclass reports its own hole, and
  the decision needs no knowledge of subclasses, so it is safe for the result cache.
- `nameProperty`'s default is read off the **entry class**, not the declaring class: a subclass inheriting the
  locator but overriding the default names its own template. Three shapes yield an opaque, never a fabricated path:
  the property not declared on the entry class; declared without a default (a typed property, whose read throws — not
  detectable by key presence, as BetterReflection's `getDefaultProperties()` maps every property, reading a missing
  default back as `null`, the value that derives a name); a default neither a string nor `null`. An
  `is_file($this->layout)` early return before the derivation is not modelled (the existence gate is invisible per
  class), as with the `$this->file` override gate of the convention formulas.
- Presenter names come from the presenter factory of the container `templateFactoryContainerLoader` returns, by the
  same `Support\Presenter\PresenterNames` links use ([links.md](links.md#model)): a class no name maps back to is
  opaque, never wrongly named. Without a presenter factory every presenter's discovery is opaque too, under a reason
  of its own (`DiscoveryResolver::UNKNOWN_FACTORY_REASON`, controls need no name): the cached fact keeps it for
  `templateMissing`, `LatteDiscoveryRule` never reports it, as `ContainerContentsRule` says it once for a configured
  loader. The facts' envelope holds the name of the facts' class and whether there is a factory, so a mapping or a
  naming change recomputes only the presenters whose answer moved.
- `FormulaParityTest` byte-compares the mirrored path algebra against the real vendor
  `formatTemplateFiles()`/`formatLayoutTemplateFiles()` on fixture presenters, so a vendor upgrade moving a formula
  fails a test.

### Proven lifecycle windows

The windows in which a `setView()`/`changeAction()`/`setFile()` call affects the rendered file are pinned by runtime
probes against nette/application (`tests/Integration/Latte/Parity/Lifecycle/`, `LifecycleStepsParityTest`):

- **Order**: constructor and inject methods; `run()` sets the action and view of the request; `checkRequirements()`
  for the class, `startup()`, per-method `checkRequirements()` via `tryCall()`, `action<Action>`, component signal
  processing (form `onSuccess` callbacks included), `beforeRender()`, `render<View>`, `afterRender()`, the
  `sendTemplate()`-time `formatTemplateFiles()`, `shutdown()` last.
- **`setView()`/`changeAction()` are effective from `checkRequirements()` until that resolution**: a write in the
  constructor or an inject method is overwritten by `run()`, one in `shutdown()` is too late, one in `afterRender()`
  is not.
- **`setFile()` has no too-late window in full-render flows**: the file is read lazily when the response sends, after
  `shutdown()` (AJAX snippet responses send earlier, inside `run()`). A `setFile()` in a presenter's constructor fails:
  the template factory is injected later.
- **A closure created of `setFile()` sets an unknown file**: where it is called is not followed, so the discovery is
  opaque instead of reporting the formula's file as missing.
- **`changeAction()` rewrites action and view, last write wins.** A presenter has no `setAction()`
  (`Nette\Application\UI\Form::setAction()` is unrelated).
- **`switch()` (nette/application 3.2) is a view write**: `run()` turns its `SwitchException` into `changeAction()`
  from an action method and `setView()` from a render method and fails the request elsewhere; the trace re-dispatches
  the path (`NetteModel::ABORT_SWITCH`), so nothing after it runs.
- **A path renders the file it set last, or the formula's.** A path rendering the own template carries the `setFile()`
  site that set its file (`LatteTraceHooks::VAR_FILE_SITE`, `TemplateObservation::getFileSite()`), so a `setFile()` is
  chosen where a path running it renders it, and not where every such path renders a file set later; the formula's
  files are candidates of a view some path renders with no file set, or no path renders
  (`LifecycleSiteFacts::getFormulaViews()`). A file set on another template object, or rendered with a file argument,
  is chosen wherever it runs. A file `createTemplate()` sets is chosen where a path through it ends with that file and
  a render renders the file the template was created with, or no path renders the template. A file a method called
  from outside sets is a candidate of every view never chosen.
- **A control links every template its render methods render**: `render()` and `renderX()` are separate entry points
  (`{control x}` vs `{control x:y}`), each with the files its renders render.
- **A render with a file argument links like `setFile()`**: `$template->render($file, $params)` and
  `renderToString($file, $params)` add the discovery entry a `setFile($file)` would, with the same classification
  (literal, convention, opaque), but are no `SetFileFact` and no mutation (the template's own file is unchanged). A
  literal-keyed `$params` array is recorded as the template's variables. A render on an engine links the files it names
  and is no channel of the class's own template.

### Lifecycle sites

The trace observes each call on the paths that run it ([tracing.md](tracing.md)); `LifecycleSiteFacts` reads where
the paths ended:

- a mutation (`MutationFact`) has the earliest step a path ran it in (`createTemplate`, `construct` for constructor and
  inject methods, `startup` for `checkRequirements()` and `startup()`, `action`, `signal`, `beforeRender`, `render`,
  `afterRender`, `shutdown`, `outside`) and is effective `yes` inside the window, `no` outside, `maybe` from outside or
  where its steps disagree; a provably ineffective call is `ineffectiveTemplateMutation`;
- a `setFile()` or a render with a file argument is a candidate of the view each path running it sends (of the action,
  for a path ending with a response), chosen where such a path renders it, certain where every path sending that view
  ran it; a path ending with a redirect, or a response it did not run the site on, lowers nothing; one every rendering
  path of every action runs, one in `createTemplate()` and one in a presenter hook run from outside are candidates of
  every view; a control's is a candidate of each render method running it;
- one in a running method past the point every path left it (after a redirect or a throw) is a chosen candidate of
  the view of the paths that left, which none of them renders; a body no path enters (an overridden method nothing
  calls) gives no site.

A site is one finding however many paths run it: discovery opaques are distinct by reason and line. Every action is
traced on its own, also when one shared method (`startup()`, `beforeRender()`, any point up to `afterRender()`: the
file can change until the render) sets one file for all of them; each path is checked on its own. The default path is
`action<A>` then `render<A>`; the template file existing is the only requirement. A value only ever assigned one
literal keeps its literal type (a flag every path sets to `true` is `true`), so a false "always true" finding in a
shared template means a write the trace does not see, fixed in the trace. The trace ignores children the renderer does
not hold: a call handed such a child does not open the template sets, as an unknown call is no evidence.

### Views: method-derived, write-derived, file-derived

A view enters the set from an `action<View>`/`render<View>` method; from a literal `setView()`/`changeAction()`/
`switch()` write a path sends (certain where every path of an action sends it, so a view written and overwritten on
every path is no view, and one written in a signal handler only possible); and, since both dispatch methods are
optional in Nette, from the formula's inverse: listing the directory the formula's fixed part names and recovering the
view from the rest. Recovered names are held to the vendor action-name grammar (the `initGlobalParameters()` guard),
which keeps `@layout.latte`, partials and dotted leftovers out. The trace runs every action a method or such a file
gives; which written views are sent is read after it.

A path sending a view no literal names (a dynamic `setView($x)` not overwritten later), or a dynamic write from
outside, opens the view set: the real set is unknown, not empty, so every per-view check skips the class.

### Which paths render a candidate

The render contexts say which lifecycle path renders which file; the discovery fact is reconciled with them after the
trace:

- a `setFile()` or render-file candidate some path renders is **chosen** for the view it renders with, however
  conditional the write (`DiscoveryFact::withRenderedCandidates()`): `if ($x) $this->template->setFile(A)` links A to
  the action's view, and the taking and skipping paths stay apart (the own template's file is a path variable), so A
  renders with what the taking path registered and the convention template with what the skipping one did;
- a chosen record no path renders keeps its link (the template is still includable and renderable from outside) with
  certainty `never` (`DiscoveryRecords`): the view of an action that changes the view, a file set after a redirect or a
  `throw` in a running method (`TraceHooks::unreachable()`: code a running body holds past the point every path left
  it). Render-time consumers treat such a renderer as rendering the template only elsewhere;
- a file argument that is not one literal is read for the files it may name (`TemplatePathResolver`): every
  alternative of `??`, `?:` or a local assigned more than once; the returns of a method of the traced object
  (late-bound, so a followed vendor body reaches the override); a class name (`static::class`, `$this::class`,
  `get_class($this)`, `get_called_class()` the traced class, `self::class` the class whose source holds it), its last
  `explode()` segment (`array_pop()`, `end()`) and `lcfirst()`/`ucfirst()`/`Strings::firstLower()`/`firstUpper()` of
  it, so a base class's `createTemplate()` naming the file after `static::class` names each subclass's file; and a
  pattern with unknown parts (`__DIR__ . '/pdf/agreement-' . $type . '.latte'`, `sprintf('%s/pdf/%s.latte', __DIR__,
  $name)`: `*` per unknown part of a `.latte` name in a literal directory; an unknown directory part, or a name
  unknown but for its suffix, leaves the file unknown);
- every existing file a render names so is a chosen candidate of the view rendering it
  (`RenderFactsAssembler::withRenderTargets()`); a pattern links the files its directory lists that match, up to
  `RenderFactsAssembler::MAX_PATTERN_FILES` (64), beyond which it links nothing and its render is one
  of an unknown file, naming the pattern. The probes (`is_file` of a literal,
  the listing digest of a pattern's directory) join the facts' existence set, so creating or deleting a matching
  template recomputes the facts (`RendererVariablesInvalidationTest::testTemplateMatchingAPathPatternCreatedAndDeleted`).
  A render with an unknown alternative reaches every template of its renderer;
- paths setting different files on one template object stay apart until it renders (up to `Flow::MAX_PARTITIONS`,
  past which they join with the file unknown); the paths returning from a `createTemplate()` override join as the
  alternatives of their files, a path setting none as an unknown one (`TemplateFiles::either()`);
- a first-party method no lifecycle path calls that sets the view or the own template's file opens the answer
  (`PhpRenderFacts::getRenderTargetOpeners()`): its files are chosen, and no record of the class is `never`.

### The derived discovery store

Class→file links live at `orisai.nette.latte.discovery.storePath` (default `%tmpDir%/orisai-nette/latte-discovery`),
one PHP file per template plus a class index. It is not committed and not an input: every run rebuilds it from the
configured universe before its first parse, so no run depends on an artifact a previous one left; deleting it costs a
rebuild. No setup, no init target, no freshness gate.

- **Writer**: `PreAnalysisIndexBuilder`, once, main-process-side, triggered by `LatteResultCacheMeta::getHash()` — the
  one seam running before any file is analysed (a deprecated `ResultCacheMetaExtension` with a constant hash; PHPStan
  2.3 has no other pre-analysis hook). It needs only a `ReflectionProvider` and its own parser: the scope-free
  `RenderFactsAssembler` consumes no analysis results. The build contributes no term to the meta hash, because a
  moving meta hash would wipe the whole result cache. The store directory is created if absent.
- **Universe**: the project's paths (`orisai.trace.givenPaths`) minus `%excludePaths%`, for both the classes it indexes and the
  templates it writes a (possibly empty) file for, so a path-narrowed spawn derives the same index as a full run. An
  excluded template gains no store file even when an analysed template includes it; a template whose findings are all
  ignored is analysed normally and gets one.
- **Classes are told from interfaces and traits by their declaration** (`Tracing\Support\ClassLikeDeclarations` over
  the tokens `Tracing\Support\TokenFactsStore` keeps; `FileClassScanner` asks it), not by reflection, which would parse
  every analysed file in the main process on every run. A name declared more than once is left to reflection. On a warm
  run the facts come from the `PhpFactsCache` envelopes, so the build reflects only what changed.
- **A read-ahead pass over the files runs before the walks** (`readAhead()`, [tracing.md](tracing.md)): the facts of
  every class and script rendering nothing are found there, and the areas reading every first-party file (the Forms
  registration facts) read it from the same parse; renderers are walked afterwards in class-name order.
- **Parallel build**: a first run computes the pending facts in workers (`PreAnalysisIndexBuilder::computeAhead()`,
  before the read-ahead and before the walks), forked (`Trace\Support\ForkedRunner`)
  or, where PHP cannot fork, spawned (`Trace\Support\SpawnedRunner`, `PreAnalysisFactsJob`); below the per-worker
  thresholds nothing forks or spawns, so a run with kept stores walks nothing. Only the main process writes the store
  (`replaceWith()`), and a unit's facts are a function of the files they read, so workers change no result
  (`PreAnalysisParallelBuildTest`, `PreAnalysisSpawnTest`). The mechanics and measurements are in
  [performance.md](performance.md).
- **Tracking**: a template's `neighbourhood` value folds the records, discovery edges and auto-layout ancestors of
  every template it is connected to, so a record change re-analyses exactly those templates on the same run, wherever
  the store lives. Each store file exports a `RECORDS_HASH` constant the compiled template fetches. Every template of
  the universe gets a file; an empty one records that nothing links it.
- **Gate**: `orisai.nette.latte.discovery.enabled` (default on: it needs no setup and is what links presenter
  templates), inert while `orisai.nette.latte.enabled` is off — `ConfigurationGuard` has no "discovery requires latte"
  row, since the defaults would violate it (`testDiscoveryWithoutLatteIsInert`). Off means no store read or write
  anywhere (every consumer short-circuits, the directory load is lazy, the build never runs) and no
  `fileDiscoveryOpaque`.
- **Until the store has links, the three store-consuming diagnostics** (`orphanTemplate`, `templateTypeMismatch`,
  `templateTypeRequired`) **stay silent**: a run finding no link (no renderers, or files
  without records) reports nothing rather than declare every template unreachable. The precondition is phrased on the
  link set, never on the directory.

### Auto-layout edges

Ingested records become incoming edges, with a layout-side carve-out pinned against the runtime by
`LayoutSuppressionParityTest`. `{layout auto}` requests the walk: it attaches the auto-layout edge unconditionally.
Any other template gets an auto-layout edge only when it declares no `{layout}`/`{extends}` of its own (an explicit
one wins, `{layout none}` means none) and registers a block — `{block}` or `{define}`, which enter the same block set
— because a template registering neither never consults the layout (`UIRuntime::initialize()` bails on an empty block
set). A dynamic `{layout $x}` also suppresses the auto edges, a deliberate divergence (*Known limitations*).

### Templates bound to a component library

A template handed by its path to a library whose own templates include it (ublaboo/datagrid) is reached through those
include sites, not rendered by a renderer.

- The model is data the Latte area reads, so it lives in `src/Latte/Packages/Datagrid/` (`models/` holds PHP bodies
  the trace reads). `DatagridModel::installed()` picks it by the installed major; `DatagridModelParityTest` pins the
  methods, the site arguments and the include sites of the installed templates.
- `TemplateEffects` records each call of a modelled method (resolved to its declaring class) with the receiver's
  classes, which decide the site kinds (an action, a concrete column, either for `Column`), the path's constant strings
  and the variables handed with it, `setTemplateParameters()` on the returned object included.
- `RenderFactsAssembler::withBindings()` keeps first-party calls: a path that is not a constant string is opaque, as is
  a relative one (Latte resolves it against the including vendor template), a missing file `templateMissing`, an existing one a store record of kind `binding` whose payload lists, per include
  site, the vendor template, the site's raw target and the variables it provides, typed when written.
- `DiscoveryStore::recordsForTemplate()` leaves binding records out — the class is no renderer of the template for
  pairing, factory variables or forms; `bindingsForTemplate()` gives them to the edge index, the neighbourhood digest
  and the reference classes.
- A literal a site passes is typed by its value, as a written argument is (`sites()` lists them per site). The two
  filter sites pass `$outer` as `true` and `false`, so a template handed to a filter gets `bool`.
- `TemplateEdgeIndex` reads each vendor template as an outside template and adds an incoming edge per dynamic include
  whose raw target matches, carrying the provided variables (`IncludeTarget::getProvided()`, which `ArgTyper` returns
  as is). Such an edge keeps the template live for the orphan check. A vendor template outside the project root gives
  no edge: the bound template stays an orphan.
- Each edge has an opener: the grid's own template variables reach the include and are not modelled, so a variable the
  site does not provide is possibly undefined, never certain.

### Layout reachability

`getLayoutCandidates()` is view-independent, so a directory walk producing a layout candidate proves nothing about
the layout being loaded. `DiscoveryRecords::forClass()` appends a layout record only when `mayReachALayout()` holds:
every live call of `Presenter::findLayoutTemplateFile()` (`UIRuntime::initialize()`, the `{extends auto}`/`{layout
auto}` code `UIMacros` compiles, the Latte 3 `UIExtension` sites) sits inside a compiled template's initialization, so
a layout is resolved only while a template renders, and `sendTemplate()` fails on a missing view
(`findTemplateFile()`'s `$this->error(...)`) before looking for a layout. A layout candidate is an edge only when:

- the class renders a view — a chosen, existing view candidate (`rendersAView()`, read off the candidates, so one that
  escaped the project root still counts);
- its discovery is opaque — an unresolvable channel is no proof of viewlessness; or
- its view set is open (`PhpRenderFacts::hasOpenViewSet()`).

The last two keep it from false-closing on a presenter picking its template dynamically (a computed
`setView($finalView)`, a non-literal `setFile()`). The dropped classes are genuine non-renderers (base presenters
never instantiated, API presenters responding with JSON or redirects). `orphanTemplate` needs one surviving edge; the
zero-incoming-edges block exemption applies only to a layout that dropped to zero. The gate is a false-positive-safety
property, not only a detection one: `FactoryProvidedVars::intersect()` folds `$presenter`'s type over exactly the
renderers a template links, so a wrongly dropped link moves that type and could invent findings.

### Store location

The default store sits outside the analysed `%paths%` at no cost: a template's dependency on the store is a value
(`LatteTemplateValueExtension`'s `neighbourhood`), compared wherever the store lives. A store inside `%paths%` sweeps
its generated files into the analysed set, where PHPStan re-analyses each rewritten one and the templates referencing
it on the following run (PHPStan 2.3.6+ saves a file written after its `stat()` as changed during the analysis, and
the build rewrites the store after that, [phpstan-workarounds.md](phpstan-workarounds.md)); the error sets stay equal,
and the files contribute no finding of their own apart from dead-constant reports a dead-code detector may raise on
`RECORDS_HASH`. The invalidation tests keep the store outside the scratch `%paths%`. `LatteTemplateSourceLocator`
reflects the store's classes straight from the store directory, wherever it is.

### Discovery diagnostics

All need `orisai.nette.latte.enabled`; the Latte-side ones also `discovery.enabled`. Messages and tips are in the user
guide; the rules:

- **`fileDiscoveryOpaque`** (PHP side, on the class): a channel discovery could not resolve, the channel in the tip;
  at the render statement, a Latte engine's render of a file the analysis does not know.
- **`ineffectiveTemplateMutation`** (PHP side, at the call): only provably out-of-window writes; `maybe` is silent by
  construction.
- **`unsentTemplateSetup`** / **`possiblyUnsentTemplateSetup`** (PHP side, at the write): an assignment to a variable
  of the presenter's own template, or a `setFile()` on it, that only paths sending no template run — every path
  redirects, forwards, terminates or sends JSON or a payload (certain), or sends a response that may be the template
  (`sendResponse()` of a response the trace does not see render it: possibly). A path sending or rendering the
  template (`(string) $this->template`, a `TextResponse` of it), one run from outside, a hook run on its own, or the
  template `createTemplate()` created keeps it silent; a write past the point every path left its method is no write
  a path runs (`LifecycleSiteFacts::unsentSetup()`, over the `LatteTraceHooks::SITE_ASSIGN`/`SITE_OWN_FILE` sites).
  Reported in the file of the write only, so an inherited write is reported once on the declaring class; one in a
  trait is not reported.
- **`viewMissing`** / **`actionMissing`** (PHP side, at the call): a literal `setView('x')` whose view has no existing
  candidate, a literal `changeAction('x')` whose action has neither `action<X>()` nor `render<X>()` nor an existing
  candidate (an action with a method needs no template). The framework fails both with a 404 at the render
  (`LifecycleStepsParityTest`). An ineffective write, an abstract class, an opaque discovery and an open view set
  report nothing; a write in an ancestor's file anchors on the class.
- **`templateTypeMismatch`** (template side): checked against every linked renderer separately; a declaration may
  widen (the agreement rule); an opaque or `*dynamic*` verdict skips. A conflict between two renderers of one file is
  two independent findings.
- **`templateMissing`** (PHP side, on the view's `render<View>()` or `action<View>()` method declared in the file,
  else on the class): every candidate missing for a view reaching file resolution — a `setFile` no certain
  `unsentTemplateSetup` covers, or a traced path sending the view's template with no file set; an action or render
  method redirecting or sending another response on every path sends none. Views sharing one tried list (a file set
  for every view) are one finding on the class; a presenter with no action, render or signal method and no template has
  the view `default` (`RenderFactsAssembler::answersByItsTemplateOnly()`), which every request of it ends in; a view `viewMissing` or `actionMissing` names is not repeated. A render
  entered only by a protected or private method of an ancestor is no path: nothing outside calls it and the class does
  not. Opaque discovery, an open view set and abstract renderers skip (`LatteDiscoveryRule::missingViews()`).
- **`templateTypeRequired`** (template side, opt-in, default off): a linked template without `{templateType}` whose
  renderer pairs the default class — a migration nudge, not a defect.
- **`orphanTemplate`** (template side, advisory, never auto-fixable): a reachability fixpoint over the template graph —
  roots are templates a renderer renders, liveness propagates through include/import/extends/layout edges, those a
  [computed target](#computed-include-targets) may take included — with a
  tip naming the uncalled methods rendering it (`RenderContextTracer::uncalledRenders()`, stored per renderer in
  `DiscoveryFact`) and its unreachable includers. A template certainly an orphan (`OrphanTemplates::isCertain()`)
  keeps only what holds however it is rendered: its includers give it no context (`ContextResolver`), and
  `OrphanTemplateIgnoreExtension` drops the findings an unknown renderer decides (undefined and possibly undefined
  variables, filters, functions, tags, blocks, providers; variables only where no `{templateType}`/`{parameters}`
  declares the set). The verdict is per file, from an over-approximation of the aggregate's roots the main
  process writes to the store (`rendered-roots.php`: every candidate file of a renderer, every template of a
  directory holding a convention candidate named after its class); a template certain by it is an orphan for the
  aggregate too. A template tracks its verdict (`LatteTemplateValueExtension::orphanKey()`). The check is scoped by
  the first-party paths, like test fixtures.

## Error surface

**Wording.** A finding names what the author wrote, never the compiled class, its members or the compiler's variables.
`LatteProvenanceTipRule` wraps every rule and passes each message and tip on a template through `TemplateWording`:

- `LatteTpl_*::latteMain()` is `File`, a block's or a define's method `Block <name>`, a snippet's `Snippet <name>`, a
  declared variable's stand-in property `Variable $x`; within a sentence `the file`, `block <name>`, `variable $x`. The
  position of a parameter is left out, as it counts the variables injected before the author's own. Any other member
  or the class itself is `Latte\Runtime\Template` or `the template`.
- The names come from the class's `Blocks` (Latte 3) or `BLOCKS` (Latte 2) constant. A block of a dynamic name is not
  in it: `WrittenBlockTags` keeps its tag from Latte's comment in the method's doc comment, and it is named as written.
- Dropped as never about the template: a finding of another rule naming a compiler variable (`$ʟ_*`, which Latte refuses
  in a template), and `property.onlyRead`, `property.tooWideBool` and `property.unusedType` on a stand-in property, which
  gets the declaration's value only while the variable is assigned elsewhere.
- A call of a runtime helper, of this library or of Latte, is named by what it is compiled from (`HelperWording`), read
  from the node the finding is on: a filter `|name` and a function `function name` as called, from the rewriter's
  provenance attributes; a control reference by the tag `FormTagMarker` reads from what is called on it (`attributes()`
  is `n:name`); any other tag by the tags of the line, the attribute where the line has none of them (`{link}`,
  `n:href`). `{include}`, `{sandbox}` and `{ifset}` stand for the template's methods only where the line has the tag, a
  helper of Latte the author calls keeps its name. A new helper taking a written value gets a title there;
  `HelperWordingTest` lists those that have none.
- Numbers of parameters and arguments in the finding of a filter or a function count as the template does: the filtered
  value is the first, the arguments after `:` follow. The content type the compiled call passes first is left out
  (`HelperWording::addedArguments()`); `FilterPositionsSpawnTest` checks every stock filter and function. A finding naming
  the author's own callable keeps the numbers of its PHP signature.
- Dropped as never about the template: the arguments of `{cache}`'s macro class, and `*.internalClass` of the class of
  a filter, of the iterator and of a node `LineMapper::complete()` gave its line.
- Messages hold no hash and no path, so they are the same on every machine and after a move of the template.
- `ignoreErrors` entries match the reworded text; findings of rules on `CollectedDataNode` are not reworded, as they are
  reported outside the template's scope.

`TemplateWordingSpawnTest` checks each kind and that no finding of any template of the test suite has a compiled name
or the name of a helper.

A message is the claim alone, naming what it is about (`Variable $x might not be defined.`, `Latte filter 'foo' might
not exist.`); why — which way assigns or registers it, a registration only after the render, the opening of a set, the
channel discovery could not read — is the tip. Baselines match the message, so they stay stable when the explanation
changes. A provenance tip is appended on a line of its own after the explanation; `PathVariableIgnoreExtension` tells
PHPStan's own `variable.undefined` (no tip, or only a provenance one) from `PathVariableRule`'s by the tip.

The identifiers are listed in the user guide. Template-side ones report on `.latte` lines; `pairingConflict`,
`pairingOpaque`, `fileDiscoveryOpaque`, `ineffectiveTemplateMutation`, `unsentTemplateSetup`, `viewMissing`,
`actionMissing` and the template-properties ones on `.php` lines; `debugDump` is the one non-ignorable exception.
`orisai.nette.latte.internalError` marks a violated diagnostic-materialization invariant. The
`orisai.nette.latteForms.*` identifiers come from the Latte–Forms bridge ([latte-forms.md](latte-forms.md)).

## The template factory's variables

`Nette\Bridges\ApplicationLatte\TemplateFactory` writes a fixed set of variables into every template it creates under
two conditions the analysis mirrors (`if ($value !== null && property_exists($template, $key))`; 3.2/3.3 in
`injectDefaultVariables()`, which also skips a value the property's native type rejects — the TypeError catch from
nette/application 3.2.7). `FactoryProvidedVars` answers per template.

**The class.** The property must be declared by the resolved template class (the full ladder). Where the ladder
answers with a fallback rung (factory default, `Template` floor: no first-party channel names a class), the class is
the one Nette creates (`FactoryProvidedVars::createdClassOf()`): Nette's `formatTemplateClass()` `<Name>Template`
(`Control`/`Presenter` suffix dropped) where that template class exists, else the factory's class, Nette's
`DefaultTemplate` where no factory is read (no `templateFactoryContainerLoader`; a `latte: templateClass:` the analysis
does not read is a limitation the user guide names). A presenter's `<Name><Action>Template` and a hook overridden
outside the project resolve to the factory's class. A dynamic or opaque pairing gets no factory variables. A
`<Name>Template` is a typed template class, so the contract (*Template properties*) holds for it.

**`user`, `baseUrl`, `basePath`, `flashes`.** `flashes` falls back to `[]` and is unconditional. `user` and the
`httpRequest`-derived `baseUrl`/`basePath` are nullable constructor dependencies, read from the compiled container
(the seam supplying the factory's template class): a wired dependency makes the variable definitely available, an
unwired one leaves it possible (null on 3.1, undefined on 3.2+, where the property is typed). Without a container read
neither is known: null on 3.1, possibly undefined on 3.2+ with the reason, typed as declared, never null where
defined. Reading the container matters because PHPStan reports a merely possible variable too; only a definite answer
removes the finding. The wired object's class refines the type where the template class's `@var` admits it and never
contradicts it.

**`control` and `presenter`** follow `createTemplate()`'s first argument (`$presenter = $control ?
$control->getPresenterIfExists() : null`), which `RenderFactsAssembler` records per renderer
(`PhpRenderFacts::getCreateTemplateControl()`):

| answer | how it is reached |
| --- | --- |
| `self` | the renderer's own instance reaches the factory — the vendor `Control::createTemplate()`/`Presenter::createTemplate()` a component inherits (both pass `$this`), or an explicit `$factory->createTemplate($this, …)` |
| `none` | a standalone `$factory->createTemplate()` with no control argument, or `createTemplate(null, X::class)` |
| `other` | an argument resolving to neither — a call on another component's instance, and two call sites of the class disagreeing |
| absent | no `createTemplate()` path observed |

A call delegating to an app-level `createTemplate()` override records nothing: the override's body is walked in the
same pass, so a `parent::createTemplate()` chain resolves to what it ends in. The disagreement rule keeps this off
"the renderer is a component, therefore it has a control".

- `control`: `self` → definitely present and it is the renderer, whose class refines the declared `@var` where it
  admits it (the template class declares only `Control`; every control-specific member a template calls resolves
  through the refinement). `none` → present and null (a natively typed property without default: absent, the
  `isInitialized()` rule).
- `presenter`: `self` on a `Presenter` → definitely present, the renderer (`getPresenterIfExists()` is a final
  override returning `$this`); `self` on a plain control → attachment is runtime state: nullable on 3.1 (untyped
  property), possibly undefined on 3.2+ (`the template factory sets it only while X is attached to a presenter`);
  `none` → present and null (untyped, exported by `getParameters()`; typed without default: absent).
- `other`/absent → for both keys as `self` on a plain control (`the control X creates its template for is not known`).
- A key the factory is not known to write is never certainly undefined; certainly undefined stays where proved: no
  control passed (3.2+), a container wiring no such dependency (3.2+), a template class not declaring the property.

| variable | control 3.1 / 3.2+ | presenter 3.1 / 3.2+ |
| --- | --- | --- |
| `$control` | defined / defined | defined / defined |
| `$presenter` | null / possibly | defined / defined |
| `$user`, `$baseUrl`, `$basePath`, no container read | null / possibly | null / possibly |
| the same, a container wiring none | null / certain | null / certain |
| `$flashes` | defined / defined | defined / defined |

`FactoryVariablesRendererShapeSpawnTest` pins it per shape, project type and container; `TemplateFactoryInjectionParityTest`
runs the real factory per line.

**Across includes.** Latte hands an include, a layout and an import the variables the template was rendered with, so
`control` and `presenter` cross those edges as `$user` does; `{sandbox}` hands on its arguments only (an `{embed}` is
read as handing on more than it does, as for every variable). A template gets one type of them over every way reaching
it, the renderers' deepest common class (`ContextResolver::commonClass()`), its own renderers and its includers'
alike: a union would grow with every includer of a shared partial. The exact classes are carried beside the type
(`TemplateContext::getRenderers()`), null where a way gives the name another value: an argument other than the
variable itself (`control: $control`), a local a layout inherits. A declaration of the target sets the type, not the
classes.

The provider is not the variable: `$this->global->uiControl`, which `{link}` and `{control}` use, is an engine-wide
provider every tag reaching another template hands on, `{embed}` and `{sandbox}` included.
`RendererAcrossIncludesParityTest` pins both on every Latte line.

**`{templateType}` wins.** `overlayFactoryVars()` is the weakest layer: it only fills keys nothing else declared, so a
`{templateType X}` declaring `$control` pins it to `X`'s declaration. A declaration is often wider than the factory's
answer (`{templateType DefaultTemplate}` on a grid template shared by a base control and its subclasses drops
`$control` to `Control` and reports one `templateTypeMismatch` per renderer); narrowing is an ordinary `{if $control
instanceof FooControl}`.

**What typing `control` surfaces**: vendor docblock imprecision (`BaseControl::getControl()` is `@return
Html|string`), redundancy checks on code `FormMacros` generates (`ternary.alwaysTrue`, `function.alreadyNarrowedType`
on the `is_object($tmp = …) ? $tmp : end(…)[$tmp]` shells, which no developer can act on), and real findings on
loose truthiness or wrong arity. `Kdyby\Replicator\Container::getContainers()->count()` reported as undefined is
correct (a `CallbackFilterIterator`, SPL forwards `count()` to the unfiltered iterator): never silence it with a
`Countable` stub.

**Cache warmth.** A narrowing `control` feeds into a `.php` file (`Instanceof between <FormContainer subclass> and
Nette\Forms\Container`) holds only once the shared `FormShapeCache` is warmed by a template's analysis; on a cold
cache with only that file analysed the un-narrowed variant is reported, and PHPStan's scheduler does not guarantee
order even on a whole-project run. A baseline needs both variants (unmatched costs nothing with
`reportUnmatchedIgnoredErrors: false`).

**The `IComponent` floor.** When `ContainerModel::walk()` cannot prove a child the existence axis answers open, but the
type axis falls back to phpstan-nette's `ArrayAccess<string, IComponent>` stub, so every member access reports.
Typing `control` routes more sites into that floor without creating it; closing it means yielding the replicator's
inner `FormShape` as element type.

**Several renderers, one template.** A template linked to several renderers is rendered by each in turn: a variable
every renderer's template class declares joins their answers, one some template classes lack (or a renderer of
unknown template class may lack) is possibly undefined naming that way (`FactoryProvidedVars::joinedRenderers()`); a
template no renderer with a known template class reaches gets none. A static `X::create()` pairs a template class
only when `X` is a template class. Types fold pairwise (`FactoryProvidedVars::intersect()`, `CommonClassAncestor::of()`):

- equal type strings are returned verbatim;
- types sharing a class ancestor widen to the deepest one (`CommonClassAncestor::chain()` walks `get_parent_class()`
  outward; the result is symmetric, `testArgumentOrderDoesNotMatter`);
- otherwise `mixed` — including types sharing only an interface (`class_exists()` is false for one) and non-class
  disagreements.

Each side is a sound bound on its own renderer (a refinement only replaces a declared `@var` by something it admits),
and any common supertype of sound bounds is sound; the deepest common class is the tightest. Common ancestors form a
total order along one parent chain, so the fold is associative (`testFoldIsAssociative`), and `intersect()` folds in
`SORT_STRING` class order, so the type and the `EdgeFingerprint` derived from it never depend on processing order. A
union would be tighter but a layout shared by dozens of presenters would carry a dozens-member union in its `@var` and
every message. `control` rides the same fold, so a multi-renderer template gets one `$control` type, never one context
per renderer (`resolveContextsTracked()` drops discovery edges before context bookkeeping; `overlayFactoryVars()` maps
1:1 over the context list, adds absent keys and folds `control` and `presenter` an includer handed on with its own).

- A read of the renderers' children (`$control['form']`, `$presenter['grid']`) is typed and judged per renderer class
  by the component–Latte bridge (`src/LatteComponent/`, [component.md](component.md)); Latte offers it the renderers'
  classes (`TemplateContext::getRenderers()`). `ContainerModel::classComponentShape()` resolves a
  `createComponent*()` off the exact class given, so a shape derived through the widened common ancestor is the
  ancestor's even where a subclass overrides the factory — sound object type, optimistic shape.
- An uninitialized `#[TemplateVariable]` presenter property is claimed present: nette/application 3.2's
  `sendTemplate()` copies only initialized ones (`ComponentReflection::getTemplateVariables()`), but initialization is
  runtime state, and `#[TemplateVariable] public string $title;` assigned in an action would otherwise be a systematic
  false `Undefined variable`. The cost is a missed report when a presenter never assigns it.

## Template variables assigned in PHP

What a presenter or control assigns to its template before rendering it types the template — on whenever discovery is
on (the links come from the store). It is the trace of the render-time filters: the render contexts carry, besides
filters and functions, every template variable assigned on the object at the moment of the render.

**Harvest.** `TemplateEffects` reads, on the same template receivers as the filters (never the engine): `$template->x
= …`, `??=` and compound assignments, an element write (`$template->x[] = …`, keeping what `x` held),
`setParameters(['x' => …])`, `add('x', …)` and `render($file, ['x' => …])`/`renderToString($file, ['x' => …])` —
whose parameters stay on the object for later renders, as `Template::render()` copies them there.

- The parameters may be an array literal, a `+` of them, a local the method builds an array in (one literal, then
  element writes `$data['x'] = …`, each maybe unless written by a statement of the method body itself), an array a
  method of the traced object returns (a key some return lacks is maybe), or an object, whose public properties are
  the parameters.
- A parameter of the method takes what each call passes (`Frame::boundParameter()`): the composer enters a
  first-party method once per call site with the caller's frame, so each call site is a way and the join decides. A
  body entered from outside (a public entry, a method no path calls) has no call, so its parameter opens the set; a
  public method also called inside keeps the keys its inner callers pass, possibly undefined. A method outside code
  cannot call (not public, named by no callable string or first-class callable in its file) is not entered on its own
  when only traced calls reach it (`RenderContextTracer::runsOnlyThroughItsCalls()`).
- A dynamic name (`$template->$name = …`, `add($name, …)`) or an array with non-literal keys
  (`setParameters($values)`, `render($file, $values)`) opens the variable set of that object
  (`CallableFact::OPEN_DYNAMIC_NAME`, `OPEN_PARAMETERS`). An assignment after the render is `late`.

**Component factories.** A `createComponent<Name>()` runs where a path reads its child (`$this['grid']`,
`getComponent('grid')`), once per path, so what it sets on the renderer's own template is defined on paths reading the
child before the render and possibly defined where the read is conditional; every factory also runs in the signal step
(which creates the child a signal goes to), so what a factory sets is possibly defined on every path.

**Writes from outside the render paths.** A renderer's contexts come from its own lifecycle; what code of another class
or a script writes on an object's template (`$child->template->x = …` in a parent's factory, a service filling a control
it is given) is no step of them. `OutsideTemplateWriteIndex` reads every first-party file (not test code) mentioning
`template` or `getTemplate` at the end of the discovery build, through `FileUses`: a write's `owners` are the classes of
the object whose `template` property or `getTemplate()` gives the template (a local keeps what it was assigned from;
`$this['name']` and `$this->getComponent('name')` the return type `createComponentName()` of the same class or its
ancestor declares, a method or a property of `$this` its declared type), none for `$this`'s own and a created template
(`createTemplate()`), which the trace follows, `?` for a value of no known class. A template kept in a property of
`$this`, returned by a method of `$this` or put into an array keeps its owners within the class (`FileUses::STORED`). A
write is a property or an element of one assigned, `add()` and `setParameters()`; one of a name the code does not spell
(`FileUses::ANY_NAME`) leaves the owner's variable set open, and does nothing on a value of no known class, as it would
open every template. A template of another object handed to a call (`$filler->fill($child->template)`) gives its owner
what the functions and methods of that name, and those they pass a parameter on to, write on a parameter that may be a
template. Each write goes to every render-side class of the build that is the owner class or a subclass of it (a
first-party or a framework base class included) and is stored per renderer class (`OutsideTemplateWrites`,
`outside-template-writes.ser` beside the discovery store, keyed by the token digests, the test-code exclusion of each
file and the renderer classes). `RendererVariables` adds a variable such a write names and no render of the template
assigns as possibly defined (`mixed`), with the tip `It is assigned on a template of X in path/File.php:N, outside the
render paths the analysis follows.` A variable a render assigns keeps its answer: the write may run after the render or
never. A write through a value of no known class (`?`) may be on any template, so the variable it names, and no other,
is possibly defined in every one (`writesAnywhere()`), with the tip `It is assigned on a template of an object of no
known class in path/File.php:N, …`. Pinned by `VariablesOutsideTheRenderSpawnTest` (a parent's factory, a sibling, a
base class, a factory writing another variable, the parent's own template, a member of `$this`, a template handed on)
and `OutsideTemplateWritesInvalidationTest`.

**A render of an unknown file.** A render whose file no path names, alone or as one of its alternatives
(`RenderContextSelection::rendersAnyFile()`), may be of any template. Counting it as a possible render of every template
would make every template's variables possibly undefined in a project holding one, so it links nothing, saves no orphan
and takes nothing away from what the known renders give; it only gives what it names:

- it is reported as `fileDiscoveryOpaque`: a `setFile()` and a render of a template object as a channel of the class's
  discovery, a render through an engine as an open render (`DiscoveryFact::getOpenRenders()`), which says nothing of the
  class's own views and so leaves its per-view checks (`templateMissing`, layout reachability) on;
- a pattern matching too many files is reported at the render the same way, by the pattern;
- a variable it passes, or assigned on its template object, is possibly defined in every template no known render
  assigns it in, with the tip `It is assigned when X::show() renders a template whose path is not known.`
  (`RendererVariables::withWritesAnywhere()`, a possibly defined variable's type being `mixed`), unless its own renders
  leave its set open already; every other variable keeps its answer, also where the render passes an array it does not
  spell out;
- a filter, function or tag it registers may exist in every template no known render registers it for: the finding is
  `possiblyUnknownFilter`, `possiblyUnknownFunction` or `possiblyUnknownMacro` with the tip `It is registered when
  X::show() renders a template whose path is not known.` (`OutsideTemplateWrites::customsAnywhere()`,
  `RenderTimeCustoms::anywhere()`); one it registers under a dynamic name opens nothing;
- a template no renderer has a record for, itself or through a template above it, has an open variable set: nothing else
  tells what it gets. An orphan loses its variable findings anyway;
- a template object's render counts only where the discovery has an opaque: without one the class's convention or the
  files its paths set name the file, and a render with neither fails;
- not counted are a render whose callers are all known (the callers' contexts name the file) and an abstract class
  whose subclasses qualify by what they inherit (a template property, a `createTemplate()`, a template parameter): each
  has the inherited render in its own facts, with the file its overrides name.

The variables are kept beside the outside writes (`OutsideTemplateWrites::writesAnywhere()`), and a template tracks only
those it or a template it includes mentions (`OutsideTemplateWritesValueExtension::templateKey()`). Pinned by
`OpenRenderSpawnTest` and `OutsideTemplateWritesInvalidationTest`.

**The renderer's template property.** The tracing core keeps `$this`'s fields, except a field whose read the Latte
domain answers (the core's `Values::isNamed()`): the own template (`$this->template`, `TemplateTraceState::OWN`) and
an engine property (`engine:property:<name>`), each one object in every method of the class, so what one way in
registers on it the others see (`withExternal()`). Keeping both answers would make a read answer two objects: a
constructor storing a created template and assigning every variable would make each possibly undefined, an engine
created in the constructor would lose its filters. A template stored into any other field of the renderer is open
from the store on (`CallableFact::OPEN_STORED`).

- A renderer redeclaring `$template` and storing a template into it renders its own template: every variable assigned
  on each path reaching the render is defined, one some constructor paths assign possibly, one only a method no
  lifecycle path calls assigns possibly. Every way in runs the constructor first (`Lifecycle::constructed()`); a path
  leaving it by a throw reaches no render.
- A template stored into the property is adopted (`LatteTraceHooks::adopted()`, `TemplateRegistry::orWith()`,
  `withObjectOf()`): what was registered on it (`$t->a = …; $this->template = $t;`), its file with the `setFile()`
  site that set it, and where it was created (`getCreations()`); a stored object with no file leaves the convention
  one. A later `setFile()` on the own template replaces the file; a store on some paths only brings it on those paths
  (the file is a path variable); a local holding the stored object holds the own template from there on (`$t->a = …`
  after the store defines `$a`) and one holding the replaced template does not; the stored object's own
  `OPEN_STORED` openings are dropped. What was registered on the replaced template stays.
- An object the trace does not follow stored into the property (a setter's parameter) replaces the template with one
  it knows nothing of: what was registered before is possible only and the variables are open
  (`CallableFact::OPEN_REPLACED`). A method run from outside storing into the property (a setter, a `reset()`) may run
  before any render, so nothing registered elsewhere is certain at a render (`LatteTraceHooks::getReplacements()`) —
  the replacing method's own render after the store too: sound, not precise. `RendererTemplatePropertySpawnTest` pins
  the rows.

**Entries outside presenters and controls.** A class rendering through a Latte engine of its own — one it creates
(`new Latte\Engine()`, a local the typer types as one) or holds in a property — qualifies like one creating a template
(`RenderFactsAssembler::usesAnEngine()`), and every public method of a class that is neither presenter nor control is
an entry (`Lifecycle::external()`).

- Such a class has no lifecycle: an outside caller may run its public methods in any order and number after the
  constructor, so what each registers on the own template (a parent's or trait's method, a private method it calls
  included) is joined as possible at every render (`RenderContextTracer::contextsFor()`, joined as `withExternal()`
  joins a control's uncalled methods) — the rendering method's own too, as it may run again. A variable only another
  method assigns is possibly undefined (`… assigns it only in X::fill(), which a caller may run before`); the
  constructor's on every path stays defined; one nothing assigns stays undefined. The cost is one join per path
  returning from a way in.
- A public static method creating an object of the class (`new self`, `new static`, its name) is a way in, and the
  created object's template is the renderer's own (`TemplateEffects::isCreatedRenderer()`), so `$created->template->x
  = …` is possible at a render; in a control or a presenter such a method is one no lifecycle path calls.
- The engine is a template object of its own (`engine:` identities): its `addFilter()`/`addFunction()` register on it,
  its `render($file, $params)`/`renderToString($file, $params)` render with them and the parameters. No template
  factory sets such an engine up: a render through it is marked (`RenderContextFact::isEngine()`) and the factory's
  variables are claimed only on the other ways; a factory variable an engine way does not pass is possibly undefined,
  one it passes joins its type with the factory's, one it may pass in an array it does not spell out is `mixed`
  (`FactoryProvidedVars::joinedWithEngineWays()`); a template only engines render gets none. A renderer whose template
  class declares its variables keeps its engine renders traced.

**Functions and scripts.** A first-party function a traced body calls is entered with its arguments bound, so what it
assigns on a template parameter lands on the caller's object ([tracing.md](tracing.md)). A PHP file declaring no
class-like is a candidate script (`PreAnalysisIndexBuilder::scriptFiles()`), named by its project-relative path
(`RenderFactsAssembler::scriptName()`; `ScriptUnit::is()` tells it from a class name). It qualifies when its top level
or a function calls a method a locator lists, `createTemplate()`, or creates a Latte engine
(`RenderFactsAssembler::scriptQualifies()`); its facts (`factsForScript()`) carry only render contexts and the
discovery the render targets and located calls give (no views, no class-wide assignments, the template class floor or
factory default). The value extension, the facts cache and the read set (the script and the bodies it enters) key it
by its name, so editing the script or a function it calls, or deleting it, recomputes the facts
(`ScriptUnitInvalidationTest`). Consumers never ask reflection or the autoloader for a script name. An inline `/** @var
T $local */` types the local (PHPStan's `FileTypeMapper`, the declaration winning over the assignments), which turns a
script's untyped service lookup into a receiver a locator can match. `echo $latte->renderToString(…)` is a render.
Which script directories are analysed is the application's choice of `paths`: the scripts read are those of the
project's paths minus `excludePaths`.

**Only patterns.** A template every known way reaches only through a pattern or an unknown file alternative may have
renderers the trace does not know (a procedural script, a name from the database): its variable set is open
(`RenderContextSelection::reachesOnlyByPattern()`), so a variable none of those ways assigns is possibly undefined,
never undefined.

**Template locators.** A call a registered `TemplateLocator` lists (`TemplateLocators::forMethod()`, matched on the
declaring class of the method the call reaches — on `$this` as the trace resolves it, on another receiver by its type)
is a render of a template object of its own (`TemplateEffects::locatedRenders()`): `fresh:located:…` when the locator
says the factory sets it up, `engine:located:…` otherwise. Its files are the render's file alternatives (literals and
patterns, linked by `withRenderTargets()`), the argument it names the parameters. A class qualifies when it calls such
a method, or a method of that name on a receiver the walk cannot type. `LocatorQuestions` asks the locator once per combination of
the constant strings the arguments may be (a choice of literals, a constant; at most 16 combinations) and joins the
answers' files into the render's alternatives; answers differing in anything but their files, or too many
combinations, ask once with those arguments unknown, and one combination not located leaves the call not located.
A constant string is a literal, `__DIR__`, a concatenation or interpolation of constant strings, a choice of them, or
what the typer reads as a constant string type; PHPStan types a class constant initialized from `__DIR__` as a
non-constant string, so it is not one. The added variables replace the call's parameters of their names and are
defined also where the call's parameters are open. The calls
an answer names on the returned object (`ReturnedObjectCalls`) add their parameters to the same render, as the library
renders the file after the method set it up: on the object chained to the call (one such call; a second chained one
opens the set), and on a local the call's statement assigns, where every other occurrence of the local is the receiver
of a method call whose result the statement discards; anything else (the object returned, passed, stored,
captured, reassigned, a `compact()` or `extract()` or a variable variable in the body) leaves the render's variables
open. A local's call is certain when it is a statement of the list holding the assignment, after it, with no
`return`, `throw`, `exit`, `goto`, `break` or `continue` between; otherwise its parameters are maybe.
`RenderFactsAssembler::withLocated()` records a
call the locator could not locate (or a locator throwing, the exception's message in the reason for every throwing
locator, whatever the exception, as it is what tells the user why; `LocatedTemplates`
rejects added variables that are not `array<string, Type>`) as an opaque and as a [render of an unknown
file](#template-variables-assigned-in-php) giving the names its array arguments pass, a named file that does not exist as
`DiscoveryFact::getMissing()` (`templateMissing` at the call), and the declared listings as existence probes. The
locator's source and the files it declared are content probes (`DiscoveryFact::PROBE_CONTENT`), never read-set files:
a template's discovery references name the classes of the first-party files of its renderers' read sets
(`DiscoveryRefResolver`; a followed vendor file is no dependency of a generated template and its class is never loaded
to check it), and a locator is tooling no template code depends on. The facts cache envelope carries the registered
locator classes.

**Where a template is created.** A `createTemplate()` creates a template object wherever the receiver is a factory
the trace can type: the recognizer's own typing (`$this->templateFactory`, a getter, `$this`), or the frame's
(`AssignedValueTyper`: a constructor or method parameter, a local, a static locator's declared return, an array item,
a nullsafe call; `ITemplateFactory` as `TemplateFactory`); the creation is the factory's, so the factory variables are
claimed as for a property-held factory (`TemplateEffects::createdBy()`). A receiver typed as a class whose
`createTemplate()` has a body is left to the core, which follows the body; one declaring a return type that is no
template creates none. A creation the trace cannot attribute (a `createTemplate()` on a receiver nothing types, or on
an interface whose method declares no template) and a local typed as a template the trace holds no object in (a
parameter, an unread call's result) are open template objects (`CallableFact::OPEN_UNATTRIBUTED`): what is assigned
on them is defined, every other variable possibly undefined, never certainly — never an orphan with every variable
undefined. A class qualifies as a renderer when it calls `createTemplate()` on a receiver the scope-free recognizer
cannot type (`RenderFactsAssembler::onAnUntypedReceiver()`); a write into a property of a local does not make the
local untypeable (`AssignedValueTyper::boundBy()`).

**Types from the scope.** A value is typed by PHPStan's own scope at the expression (`ScopeValueTyper`): a scope pass
over the method, function or script top level holding it, entered for the class declaring the method (a trait method
for the using class, under the name and visibility its aliases give), with every extension of the configuration. One
pass types every assigned value, array item and argument of the body, with PHPStan's precise description (exact
literals: `$x = true` is `true`, `['a' => 1]` is `array{a: 1}`; narrowing, generics, dynamic return types,
assertions).

- The description changes only what a template's PHPDoc cannot declare: `static`/`$this` become their class, a
  template type its bound, a conditional return its resolution; an error, never, a signature-less callable or a
  `Closure` object is `mixed`, an array of unknown items `array<mixed>`, a description the PHPDoc cannot parse back
  `mixed`. A description is turned back into a type (`TypeStringResolver`), so a trace reading a kept entry and one
  computing it join the same types. The round trip keeps the type: a sealed shape stays sealed (the never bleeding
  edge seals a shape with is not taken for a never value, so `[$service, 'method']` stays callable); lists, optional
  and nested keys, class strings, integer ranges, literals and `non-empty-*` types come back equal
  (`ScopeValueTyperTest`); what cannot be spelled is wider, never wrong. A form keeps its fields in a spelling of its
  own ([latte-forms.md](latte-forms.md#forms-handed-to-a-template)).
- Types joined from several renders, an engine render, include sites and block calls (`RendererVariables`,
  `FactoryProvidedVars`, `DeclarationInjector`) are PHPStan's union of the parsed types (`TypeDescriptionUnion`), in an
  order the renders do not decide; an unreadable description is joined as written.
- **Kept per body**: in the Latte analysis cache under a key of the body's source, its file, the class it is entered
  for and `PhpstanConfigSalt` (what PHPStan's own result-cache metadata holds about types: PHPStan and PHP versions,
  the analysed PHP version, the extension versions selecting PHPStan's stubs and the internal symbols missing from them
  that the paths mention, the parameters minus `parametersNotInvalidatingCache` at any depth, the installed packages,
  bootstrap, stub and scanned files and the files of registered type extensions). An entry is valid while its file
  (without the bodies of its other methods and functions, a constructor's aside), every file PHPStan records the pass
  depends on and every value an extension declared through `DependencyTracker` stay the same. The facts envelope
  carries the salt and those values, and the first-party files join the read set, so such an edit recomputes the
  facts and re-analyses the templates tracking them (`ScopeTypedValueInvalidationTest`).
- **Where it runs**: wherever the facts are computed — in the main process before the analysis (the discovery build,
  the value extensions PHPStan asks while restoring its cache, after the bootstrap files ran), or in a worker inside a
  file's analysis when the facts are not kept (discovery off, a class computed there first). Nested in a file's
  analysis, the pass resets no per-file state and records the extensions' values into a record of its own, the file's
  restored after it. The types are the same in every case ([phpstan-workarounds.md](phpstan-workarounds.md)).
- **The scope-free typer** (`AssignedValueTyper`) still types what the trace needs a class or a constant of rather than
  a template value: the receiver a call goes to, whether a value is a Latte engine, the constant strings naming a
  template a locator renders. A parameter the body reassigns holds what it is assigned too; an inline `@var` applies
  to a read its statement certainly ran before with the local unchanged since; locals are a flow-insensitive union of
  every binding, so the union can only make a receiver unknown or wrong where PHPStan narrows. A binding it does not
  read (a `catch`, `++`, `unset()`, `use (&$x)`, a by-reference write it is not handed, a reference) and a write of
  every variable (`extract()`, `$$`, `eval`, an include) make the local unknown only where they may be the last write
  before the read (the core's reaching writes; anywhere in the body for a read the body's flow does not hold); an
  include whose files the core's include answers show not writing the local (`IncludeReach::writes()`) leaves it.
- **A template path held by a local** (`TemplatePathResolver`) is the union of the values of the writes reaching the
  read, when each is a plain `=`; any other write reaching it (`.=`, a `foreach`, `extract()`, an element written)
  leaves the path unknown. A call taking the local by value by its callee's declaration (`file_exists($path)`) is no
  write of it (`Support\PassedArguments`), for the paths and for the inline `@var` above; a parameter taken by
  reference or a callee not known (a method of a receiver other than `$this`) may write it.

**Joins.** A variable assigned on every joined path keeps `always` and the union of the assigned types; on some only,
`maybe` with the first reason (`conditionally in Class::method()`, `in the signal handler …`, `in …, which no
lifecycle path of Class calls`). Joins compare types by identity and `equals()` before `TypeCombinator::union()`, so a
join of equal facts is free and a fact never grows by joining itself
(`RenderContextTracerTest::testManyActionsAndSequentialBranchesStaySmall`: forty actions under a twenty-four-branch
`beforeRender()`).

**Per template** (`RendererVariables`). A variable is certain only when every way the template is rendered assigns it,
so the renderers are those of every way reaching it: its own records and, walking up every include, embed, import and
layout edge, the records of every template above it (the template the engine renders it for passes it its variables).

- A way handing the template none of the includer's variables (a `{sandbox}`, an include under `includeIsolation`)
  counts as a render assigning nothing. A template above that no known renderer renders adds nothing; one no path of
  its renderer renders counts only when no other way reaches this one. Two renders under one label differing is said
  once (`X::render() assigns it on some of its renders reaching this template only`).
- Per record the render contexts are selected as for the filters (`RenderContextSelection`); a view no path renders
  counts with the class-wide assignments, each `maybe`.
- A renderer whose resolved template class is neither `DefaultTemplate`, the bridge's `Template` nor the bare
  `Template` floor (nor unresolvable) declares the variables in that class: nothing it assigns is traced, and its way
  is the interface context, which defines every public property of the class, the factory's
  (`FactoryProvidedVars::VARIABLES`) included, with the type `{templateType}` would read
  (`FactoryProvidedVars::declaredVariablesOf()`, the class the factory really creates); whether a render assigns it is
  the template properties' question, never an undefined variable (`TemplateClassVariablesSpawnTest`). A template shared
  with a `DefaultTemplate` renderer reports a variable one side lacks as possibly undefined, naming the other renderer
  `(whose template class declares its variables)`. Only a class the analysis does not know at all opens the variables
  (`CallableFact::OPEN_UNLOADABLE_TEMPLATE_CLASS`).
- Over the selected contexts a variable assigned `always` by every one is defined with the union of the types;
  assigned by some only, or `maybe` in one, possibly undefined with a witness (`it is assigned when A renders this
  template, but not when B does` / `A assigns it only <reason>`, shortened to `conditionally` when the branch is in the
  method the render is named by); assigned only after the render by some context and before by none, late; the first
  opening (sorted by renderer and label) is the reason the set is not complete.

**Into the contexts** (`ContextResolver::overlayRendererVars()`). The weakest layer, after the factory's: an include
argument, a declaration, an includer's variable and a factory variable win (a declared form has the fields of the
one assigned, [latte-forms.md](latte-forms.md#forms-handed-to-a-template)). A template declaring `{templateType}` states its
whole variable set and gets nothing; one declaring `{parameters}` gets them for its blocks and the templates it
includes, its main body takes the parameters only. Only names the template can read are added
(`MentionedVariables`: every `$name` its source and the sources it includes, embeds, imports or extends spell,
transitively; a variable variable, `${…}`, `get_defined_vars()`, `extract()` or `compact()` means any name). An include
edge drops what the includer's renderers assign (`renderer:php` provenance) unless the site passes it: the target
joins those over every way reaching it instead, so the include sites carry the same layer — without this, a layout
every view extends carried every presenter's variables once per view, and on a real application PHPStan ran out of
2 GB on it
(`RendererVariablesSpawnTest::testASharedLayoutOfManyPresentersAssigningManyVariables`: sixty presenters assigning
forty variables each, within 512 MB). `TemplateContext` carries the possibly undefined names with their reasons, the
late names and the open reason. An
include edge hands the target the includer's possibly undefined names other than the renderers' (not those the site
passes or the target declares); `IncludeContractChecker` reports a declared, defaultless target variable the includer
has only possibly as `includePossiblyMissingVariable`.

**In the compiled template** (`DeclarationInjector::prependPathPrologue()`). A defined variable is a typed parameter.
A possibly undefined one is not: the method (`latteMain`, and every block method for the names possibly undefined in
its context) starts with

```php
$ʟ_pathMaybe_x = 'reason';
$ʟ_pathLate_y = 'reason';
$ʟ_pathOpen = 'reason';
\OriPhpstan\Nette\Latte\Runtime\PathVariables::mark($ʟ_pathMaybe_x, $ʟ_pathLate_y, $ʟ_pathOpen);
/** @phpstan-var array{x?: T} $ʟ_pathValues */
$ʟ_pathValues = \OriPhpstan\Nette\Latte\Runtime\PathVariables::values();
\extract($ʟ_pathValues);
```

so PHPStan sees `$x` maybe defined and typed `T`: `isset($x)`, `$x ?? …` and `{ifset $x}` narrow it as any local.
Only the variables the method names are written (none when it names one dynamically). One statement per reason and
one `extract()` of an optional-key shape make each variable maybe without merging branches, so the cost grows with the
variables read, not their square (a branch per variable kept every earlier scope alive); the reasons are constant
strings of their own locals (a constant array of more than 256 entries would be generalised and lose them).
`PathVariableRule` reports a read of a maybe-defined variable a marker names
as "might not be defined" (the reason as tip), a never-defined late one as "Undefined variable" naming the render,
and a never-defined name in a method whose marker carries an opening as "might not be defined" with the opening,
all three under PHPStan's `variable.undefined`, once per template line, message and reason however many reads the line
has (PHPStan's own message, of a variable without a marker, stays one per read);
`PathVariableIgnoreExtension` drops PHPStan's own `variable.undefined` for exactly those reads, and for an open set
PHPStan's `isset.variable`, `empty.variable` and `nullCoalesce.variable` "is never defined". Template-side guards are
unrelated to the paths: `{if $presenter->getAction() === 'add'}{$forcedUser}{/if}` still reports `$forcedUser` when
another action renders the template without it; the fix is an existence check.

**Invalidation.** Messages name classes and methods, never lines, and the template tracks the facts without sites, so
a line shift re-analyses only the renderer; types and reasons are part of the siteless facts, so a changed assignment,
path or type source re-analyses the template (`RendererVariablesInvalidationTest`;
`RendererVariablesWorkerAgreementTest` a single process against spawned workers). The writes from outside the render
paths name their site: a template tracks `OutsideTemplateWritesValueExtension` per renderer class of its component, the
variables and sites given to that class, so a write added, removed or renamed, and a line shift above it, re-analyse
the writing file and the templates of the classes it writes to (`OutsideTemplateWritesInvalidationTest`).

**Creating a template.** A new analysed file makes PHPStan re-analyse every file with an error (an ignored one and a
collected-data rule's included), since it may declare a symbol one of them misses. The generated classes — a compiled
template's `LatteTpl_*`, a discovery store file's `LatteDiscovery_*`, a narrowing slice's `LatteSlice_*` — are `@api`
(`LatteRoutingParser::markedAsApi()`, the store writers), which dead-code-detector reads as used, so they carry no such
error and a created template does not re-analyse every template and store file. The template-side value of a
renderer's facts (`sitelessKey()`) leaves out the discovery candidates and probes (which renderers reach a template
comes from its store file), so a template matched by a pattern appearing re-analyses the renderer, the new template
and the templates whose records change. A template with an error of its own is still re-analysed when any file
appears (PHPStan's rule). The `ignoreErrors` entries for the generated members stay for a consumer turning the `@api`
provider off.

### Contradicted declarations

A value that contradicts a declaration is always reported, and the declaration stays the bound: the template is typed by
it whatever is passed, so nothing else is reported for the same cause (`ContextResolver::overlayRendererVars()`).

- **Facts.** Each render context keeps, beside the joined type of a variable, the writes still live at the render
  (`RenderContextFact::getWritesOf()`): the construct, the method, the file and the type, no line. A write replaces the
  earlier ones, a conditional one and a join of paths add to them; an element written into an array leaves its type
  open.
- **Which values are known.** `ScopeValueTyper::describeStated()` marks a description in which `mixed` stands for a type
  nothing states (an implicit `mixed`, an error) or one a PHPDoc cannot spell (a closure's signature); a stated `mixed`
  is a value like any other. An unstated type is reported only where the rest of it excludes the declared one.
- **The comparison** (`DeclaredTypeJudge`) is `RuleLevelHelper::accepts()`, so the rule level decides on null, unions
  and `mixed` as for an argument. A refused value contradicts where the declared type and it share no value
  (`isSuperTypeOf()` is no), else it may fit.
- **Certain** (`renderTypeMismatch`) only where every value the variable may get contradicts: the trace knows the render
  to be of this template (no path pattern, no unread file), the variable set is not open, no outside code writes the
  name, and no includer hands on a value that may fit. Else a refused value is `renderPossibleTypeMismatch`; a render
  not known to be of the template adds no value, only the doubt.
- **Whose values.** `RendererVariables::waysTo()` gives the template's own renderers only: a value an includer hands on
  is compared at the include site with the includer's declared type, so one cause has one finding. A renderer whose
  template class declares the variable gives the declared type of the property; for `{templateType}` such renderers are
  the pairing's (`templateTypeMismatch`).
- **What the factory gives** (`$control`, `$presenter`, `$user`, `$flashes`) is compared too, but its type names an
  ancestor of the object, so only a contradiction is reported.
- **Includes.** `IncludeTypeMismatchRule` types the arguments and the inherited variables by the scope at the compiled
  `createTemplate()` call, so a check around the include counts. An inherited variable the template reassigns is judged
  by the type it was given, as `$this->params` keeps that. `IncludeContractChecker` reports what is known without a
  scope; `reportsMismatch()` keeps the two apart. A type holding `mixed` is not judged, as a template's variable is
  `mixed` where its type is not known.
- **Template classes.** `TemplateWriteTypeRule` reports at the write, where PHPStan reports it for a `$template` typed
  by the class.
- **Forms.** The fields of a contradicted form are not known: `formOpaque` is not added, and reads of its fields are
  errors PHPStan does not report on (`ContradictedDeclarations::contradictsForm()`). Of several forms, those the
  declaration accepts keep their fields.
- **A `{varType}` at the top of a `{block}`** types the variable in the block's method, not in the file's.

`ContradictedDeclarationSpawnTest`, `ContradictedDeclarationInvalidationTest`.

### A template parameter

A method taking the template in a parameter (`function show(Template $template)`) is entered from outside — a plain
class's public method as an entry, a control's as a method no lifecycle path calls. The principle:
[principles.md](principles.md#template-parameters). A class with a first-party method taking a template parameter
qualifies (`RenderFactsAssembler::takesATemplate()`, `TemplateParameters::takesTemplate()`), static methods are
entries too, and the parameter of an entry is a held template (`TemplateEffects::heldTemplate()`,
`OPEN_UNATTRIBUTED`): open.

A render context carries where its outermost call entered the method chain (`RenderContextFact::getPassedAt()`, from
`TemplateObservation::getThrough()`) and, for the method's own entry, the call sites of its name (`getCallers()`,
`MethodCallIndex::sitesOf()`). `TemplateParameterJoin::joined()` drops an entry's context when every call site is the
outermost entry of a context reaching the same template, so the template is the join over its callers
(`RendererVariables`, `RenderTimeCustoms`): a variable every caller assigns is defined, one some assign possibly
undefined (the tip names a caller that does not), one none assigns undefined. The entry is kept open unless all hold:

- the project is closed (`Finality::isClosedProject()`) or the method is private;
- the method is no magic method, carries no PHP 8 attribute, is no lifecycle method or component factory, and no
  vendor ancestor or interface declares its name (`RenderContextTracer::callers()`);
- every call that may enter it (`PossibleCallers::sitesOf()`) is a direct call inside a named method or function, and
  no string, first-class callable, template, DI configuration (`ConfiguredCalls`) or call by a built name may reach it;
- it has a call site (one with none renders nothing);
- each call site passes a template the trace follows (not another method's parameter, a held object, an unread call's
  result — `TemplateEffects::getUnattributedEntries()`), and the template rendered is that one: a parameter written in
  the body (reassigned, by reference, variadic, `extract()`) stays the held parameter.

The bound is one hop: a call site counts only as the outermost entry, so a chain of two methods passing the template
keeps both open, as an unattributed caller of the relay could not be told from an attributed one — unless the relay is
[generic](#generic-renders). A constructor storing its template parameter into the template property, promoted ones
too, replaces the template (`LatteTraceHooks::replaced()`). The call index is a pre-analysis reader
(`MethodCallsReader`) cached per file content; a context's callers are a value dependency
(`MethodCallsValueExtension`, keyed by the method name), so a caller added, edited or deleted re-analyses the method's
class and the template, and a line shift re-analyses the caller only, a call being known by its ordinal among the
calls of the name in its method (`TemplateParameterInvalidationTest`). `TemplateParameterSpawnTest` pins the shapes;
the cost is one index pass over the project's files and one set lookup per context.

### Generic renders

`@orisai-nette-latte-generic-render $t` on a method says it renders, or passes on, what its callers pass in `$t`
([principles.md](principles.md#generic-renders)). `GenericRenders` reads the tags with PHPStan's PHPDoc parser (a
`GenericTagValueNode` per tag, several per docblock); `GenericRenderAnnotationRule` reports a tag naming no parameter,
a parameter not of a `Template` type, or one the body neither renders (`render()`, `renderToString()` on it) nor passes
as an argument — a promoted constructor parameter included, as the property holding it is no parameter of the
rendering method.

- **Through relays** (`RenderContextTracer::throughRelays()`): a call site inside a tagged method stands for the call
  sites of that method, recursively. For `getCallers()` each relay must itself be private or in a closed project and
  called only as written, so a chain of tagged methods joins into its outermost callers; an untagged relay ends the
  expansion, leaving the site.
- **At the caller** (`RenderContextFact::getGeneric()`, any project): a tagged method, or one whose calls expand
  through a tagged relay, records its visible call sites. Where the join keeps the method's own context (a public
  method of an open project), `TemplateParameterJoin::genericCallers()` pairs it with each context whose outermost call
  is one of those sites, and `RendererVariables::callerChecksFor()` keeps what each assigns. The template's own
  findings are unchanged; `GenericCallerVariableCollector` collects, per template read not certainly defined, the
  callers lacking the variable, and `GenericCallerVariableRule`, a collected-data rule, reports at the call site
  (`MethodCallIndex::locationOf()`), so the line is the caller's current one on a warm run too. A caller with a
  variable it cannot name is not checked.
- **Invalidation** (`GenericRenderInvalidationTest`): the tag added or removed re-analyses the method's file, its
  caller (PHPStan's own dependency) and the template; a caller changing what it assigns re-analyses the caller and the
  template; a line shift in the caller re-analyses the caller only. The sites are in the facts the parameter join keeps.

### A method no call reaches

In a closed project, and for a private method in any, a method the Latte domain enters on its own renders only where
a call may enter it ([principles.md](principles.md#uncalled-methods)).

- `RenderContextTracer::mayRun()` skips such a method in `publicMethods()` and `unreachedMethods()`.
- `PossibleCallers::isCalledOnlyAsWritten()` excludes the methods the framework calls and `@api` ones
  (`PossibleCallers::isApi()`: the method's or its class's doc comment containing `@api`, or those of a first-party
  ancestor or interface declaring the method, as dead-code-detector's `ApiPhpDocUsageProvider` reads them — raw doc
  comments, no PHPDoc inheritance); the files read join the read set.
- `MethodCallIndex` stores per file each call's site, lowercase name (`*` for a built name) and the classes its
  receiver may be. A receiver is known from the code for `$this` in a method of a named class, an unwritten parameter,
  a natively typed own property, `new X`, `X::m()`, `self::`, `static::`, `parent::`. Any other receiver in a method or
  function is typed when its name is asked (`ReceiverTypes`): a variable as PHPStan's scope types it
  (`ScopeValueTyper`, so `@var` and `@param` count), a call's result and a property by the reflection of the classes
  their object may be. An object of classes gives them; a type with no object member no call; `mixed`, `object`, an
  unbound template type or a union with such a member stays null (any object); a bound template type counts as its
  bound. The entry is cached per file with the hashes of the first-party files the pass and the reflection read (which
  join the read set) and is not stored with a question cut beneath it; the value of the method name hashes the typed
  receivers, so changing only a PHPDoc type re-analyses the renderer and the template.
- A closure reads only its own parameters, as it may be rebound. The index also records names written without a call
  (strings, code inside strings, first-class callables). A template's source is scanned for `->name(`, `::name(` and
  quoted names inside tags and n:attributes, as it spells every first-party call its compiled code makes.
- `PossibleCallers::sitesOf()` resolves receivers against the method's class with PHPStan's reflection;
  `bodyMayRun()` searches back over the callers to a way in, memoised per body, so the answer does not depend on trace
  order. The facts record the method name's `MethodCallsValueExtension` dependency, every name the search read, the
  first-party files of the receivers' classes and ancestors, and `Finality::dependency()` for an interface receiver. A
  warm run reads the index's cached facts through the value extension and reflects nothing.
- `UncalledEntryInvalidationTest` pins the re-analysed files: 3 for a call added, 1 for a line shift in the caller, 3
  for a receiver changed to an unrelated final class, 3 for one changed to `object`, 2 for the caller deleted, 3 for a
  `@param` type changed, 1 for a line shift under it. `UncalledEntrySpawnTest` pins each kind of call in both project
  types.
- Not read: receivers outside a method or function (a script's top level), templates outside the analysed paths,
  vendor code building a first-party name.

## Template properties

A typed template class is a contract, like a method header: the template trusts it, the caller fulfils it. Latte
stops at it as at an interface ([principles.md](principles.md#stop-at-an-interface)); what the renderer set of an open
project leaves out is listed in [principles.md](principles.md#where-an-open-project-is-read-as-written). The user
guide describes the findings.

- **The consumer.** A template whose class is known (`{templateType}` or the paired typed template class) has every
  declared public property as a defined variable with its declared type, the factory's (`$control`, `$presenter`,
  `$user`, `$flashes`, `$baseUrl`, `$basePath`) included, whether or not a render assigns it; what the factory
  certainly writes keeps its narrower type (the renderer's class for `$control`, the wired user class)
  (`FactoryProvidedVars::contractOf()`: a renderer whose template class is the project's own — `declaresVariables()`,
  the test `RendererVariables::tracesVariables()` uses — gives the template every factory variable its class declares
  as certain, unless the factory's own rules give it certainly). `{templateType}` declares them already (the declared
  layer wins over the factory overlay in `ContextResolver`). A variable neither a property nor assigned stays
  undefined; a template file without a class contract keeps the variable rules above.
- **The caller.** Every declared property without a default must be assigned before the render, by the render path or
  by the factory where it provably assigns it for that creation. A property is initialised when every render of a
  template object of its class assigns it; the renders are the render contexts of every renderer that may create an
  object of the class or a subclass (its template class at any channel, a template it creates at a site, the factory
  default, Nette's `<Name>Template` convention). The answer is the same for the class declaring the property, so an
  inherited property is judged over the renderers of every subclass.
- **One finding replaces PHPStan's**: a property the library answers is initialised for PHPStan
  (`TemplatePropertiesExtension::isInitialized()`), so the user sees the precise finding only; where the judge cannot
  follow, PHPStan's `property.uninitialized` stays.
- **Certain** means no render path of that renderer assigns it and no first-party file outside the render paths may
  write the property onto the template; otherwise possibly.

**Where it runs.** `Bridge\TemplateProperties\TemplatePropertyJudge` runs at the end of the discovery build
(`PreAnalysisIndexBuilder::build()`, main-process-side) over the facts of every render-side class the build read, and
stores its answers beside the discovery store (`TemplatePropertyStore`, `template-properties.ser`) under a key of the
facts' canonical hashes, the token digests of the universe's PHP files, `LatteCodeVersion`, the factory default and
wiring, each file's test-code exclusion, the containers' service types and code hashes and the installed
nette/application version. With the key unchanged nothing is computed (`OpenQuestions::computing('template
properties')` counts a computation; `WarmRunCostSpawnTest`). Gated on `orisai.nette.latte.enabled`,
`discovery.enabled` and `checkUninitializedProperties`.

**Reading outside files.** This build and `OutsideTemplateWriteIndex` read a file's `FileUses` through `FileUsesStore`,
an entry of PHPStan's cache per file under its content hash. The read-ahead workers store the entries of the files whose
source holds `template` or `createComponent` (`FileUsesReader`); one the builds ask for beyond these is read in the main
process. What a file does is its own syntax only: a class it names is resolved by the build. The judge looks up the files
mentioning a name once per name and build, never per template class.

**Renderers.** Non-abstract classes; per renderer the classes it may create its own template of (class-level
channels, the factory default when none names one, `<Name>Template` for a control, `<Base>Template` with the
per-action classes for a presenter) and those it creates at a site (`createTemplate`, `factoryStatic`, its contexts'
creations). Its own render contexts (`RenderContextFact::isOwn()`, the trace's `own` identity) count for the first;
another non-engine context counts for the classes its creations name (`getCreations()`, `createdClasses()`), or for
every class of the renderer where a creation names no class the trace knows or the trace did not see the object
created. A renderer is not followed when its class is dynamic, it hands templates on (end contexts), it renders no
template, it is a presenter with per-action template classes whose action is not provable, or it has no traced
lifecycle; a template class with such a renderer gets no answer.

**Creations.** `TemplateEffects::creation()` reads where a template object other than the renderer's own is created:
`TemplateFactory::createTemplate($control, $class)` (kind `factory`: the class constant or null for the factory's
class, the control `self`/`none`/`other`), a control's `createTemplate($class)` on itself (kind `control`, null for the
control's own template classes), `new X($latte)` of a non-abstract template class (kind `new`; in a `createTemplate()`
override the `created` identity); anything else (a non-constant class, a spread argument, another object's
`createTemplate()`) is `unknown`. A local's registry keeps it from its `init` effect (`TemplateRegistry::
getCreations()`, joined over paths), an object created in place from `TemplateEffects::creationOf()`; the observation
carries it into the context. The factory's writes follow the creation: as for the own template for kind `control`, by
the creation's control for kind `factory` (`other`: `$control`/`$presenter` unknown), none for `new` — every property
of a `new` template must be assigned between `new` and the render. Creations disagreeing leave the property unknown.
A presenter's non-own context keeps its render statement (`site`), so its finding stands at the call; a render inside a
call ending the request (`sendJson(['html' => $template->renderToString()])`) has its statement too. The tip of such a
finding ends with `The template is created in File.php:N.`

**A presenter's template class is chosen by the action, never the view** (identical in nette/application 3.1.15,
3.2.13 and 3.3.1): `Presenter::formatTemplateClass()` returns `checkTemplateClass($base . ucfirst($this->action) .
'Template') ?? checkTemplateClass($base . 'Template')` (`$base` = `static::class` without `Presenter`);
`checkTemplateClass()` accepts a class that exists and implements `Nette\Application\UI\Template` (else null, with an
`E_USER_NOTICE` when it exists but does not implement it), `TemplateFactory::createTemplate()` throws for one not
extending the bridge's `Template`, and null makes the factory use its own `templateClass`. `createTemplate()` runs
once, at the first `getTemplate()` (also `$this->template`, `flashMessage()`, `sendTemplate()` at the end of `run()`),
so the class is fixed by the action in effect then. `run()` sets the action from the request
(`initGlobalParameters()` → `changeAction()`) before `startup()`, so `startup()`, the action, signal and render
methods see the request's action unless `changeAction()` (or `switch()` from an action method) ran before;
`setView()` and `switch()` from a render method change the view only; `forward()` ends the request; before `run()` (a
constructor, an inject method) the action is `''` (null on 3.1), so a template created there is `<Base>Template`.
`TemplatePropertyJudge::actionClasses()`: where no `changeAction()`/`switch()` is on the presenter's paths
(`MutationFact::KIND_SET_ACTION`/`KIND_SWITCH`), no first-party file calls one on another object than `$this`
(`FileUses::changesAction()`), no first-party constructor or inject method touches the template,
`formatTemplateClass()` and `checkTemplateClass()` are Nette's and every own context has an entry action, each own
context renders exactly its entry action's class (`<Base><Action>Template` where it is a template class, else
`<Base>Template`, else the factory's), judged over the contexts of the actions it is the class of; a per-action class
of a view or action no own context enters by is left to PHPStan. Otherwise the per-action classes are left to PHPStan
with a note.

**Outside files.** A first-party file outside the render paths mentioning the template class's short name is scanned
(`FileUses`: the classes it creates and exposes, each use of a value with its declared classes, a method result as
`class::method` resolved by reflection). It blocks the class when it may create it (`new`, `::class`, a static call),
expose it (a non-private return type), call a method on or hand on a value of it, or names it where the scan cannot
place it; reading its properties (a test asserting `$template->title` after `render()`) does not. It makes a finding
possible only where it may write onto the template: assigning `->property` on a value declared (native type or
PHPDoc) as the template class or a supertype, on a template whose call the trace knows (`->template`, `getTemplate()`,
`createTemplate()`, a variable assigned from one), or on a value of unknown class in a file naming such a type or
`onCreate`; a read, a comment or another object's property is no reason. Test code is skipped unless
`component.adds.fromTests` counts it (`orisai.nette.component.testCode`).

**Per concrete template class.** Every first-party template class a renderer creates is judged on its own
(`firstPartyClass()`: the exact class, never its ancestors) with the properties of its first-party lineage
(`judgedProperties()`: property => declaring class; a constructor of the declaring class or the one the class runs
that writes it excludes it), over the renderers creating exactly that class; `allowedFiles()` scans the files naming
the class or any first-party ancestor, since a value typed as the ancestor may be an object of the class. PHPStan asks
about the declaring class (`declaredState()`): the library answers there only when every concrete first-party class
extending it (`concreteSubclasses()`, found through the files naming each parent's short name; the declaring class too
where concrete) is judged, or no renderer creates it and no file may (`allowedFiles($class, [])`); one class the
analysis cannot follow keeps PHPStan's report on the base. Findings name the judged class.

**Per property**: assigned (`always` in the context's variables, or written by the factory per `factoryAssigns()`),
maybe (on some ways, or a variable opening), missing, unknown (factory state the analysis cannot see). Unknown, or a
failing non-own context, leaves the property to PHPStan; all assigned is initialised; otherwise reported. The factory's
value is checked against the property's native type (`fits()`): accepted is assigned; rejected is, before
nette/application 3.2.7 (3.1.x, 3.2.0–3.2.6, which assign every non-null value under strict types), a certain runtime
error (`orisai.nette.latte.templatePropertyFactoryTypeError` at the renderer), and from 3.2.7 not assigned (`public
UserEntity $user;` assigned in `beforeRender()` is initialised); maybe is unknown.

**Where a finding stands** (`locate()`): one per place the contract is called — the render statement of the context
(`RenderContextFact::getSite()`, recorded by `LatteTraceHooks`: file, line, the class whose code holds it) where that
class is first-party and the line in its own file (`->render()`, `->renderToString()`, `->renderToFile()`); for a
presenter, whose template Nette sends, the `render<View>()` method of the context's view, else its `action<View>()`,
declared in the presenter's own file or an ancestor's (the view locates the finding though the action chose the class:
`actionEdit()` calling `setView('preview')` is located by `renderPreview()`/`actionPreview()`), else the entry
action's `action<Action>()` (`RenderContextFact::getAction()`), the tip saying the view has no method of its own;
otherwise the renderer's class line, with a tip naming the site (a trait, vendor code, a function) or the missing
method. Failing contexts of one renderer at one location make one finding (`path` the first label, `others` the count
of the rest); findings at one line, property and kind from several renderers (a base class's `render()`) merge into
the first renderer's, the tip naming the rest. Certainty stays per renderer. Findings are stored keyed by the class
whose code holds their line (`line` null for the class's own line).

**A control's `$presenter`** is assigned only where attachment is proved (`TemplateFactory` skips a null
`getPresenterIfExists()`/`getPresenter(throw: false)` on every line): `attachment()` reads every use of the control
(and of the classes whose non-component-factory methods return it, one hop per factory) in first-party non-test
files. A return in `createComponent*()` names a creator; creators must be presenters or attached controls (recursive,
a cycle is unknown); a pass to a call, a return elsewhere, `::class` or a static call is unknown. A `::class`
argument of `getComponents()`, `lookup()`, `lookupPath()`, `monitor()` or `unmonitor()` selects existing components
and is no creation (`FileUses::CLASS_FILTERS`); a PHPDoc `X::CONST*` names no class.

- `render*()` called on it is an outside render (the site), unless the variable holds an object `addComponent()`
  attached on every path to the render (`FileUses` kind `attach`, the receiver a creator; a receiver of unknown class
  is no claim). After a reassignment the render is the render of the newly assigned value.
- A render of a `new` object of the control no path attached (`$c = new X; $c->render()`, `(new X)->render()`) is a
  fresh render, unless code of the control's first-party lineage or traits hands `$this` on
  (`FileUses::passesItself()`: an argument, an assigned or stored value; a receiver, `return $this`, `instanceof` and
  `===` do not).
- **The class claim** ("not assigned on any render path of X", certain at the control, the site in the tip) holds
  where every outside render is fresh, no object of the control is attached or handed on anywhere (no creator, any
  attach counts, also one whose local was reassigned since; nothing unknown) and the container gives none
  (`registered()`, over the containers `TemplateFactoryDefaultResolver` loads: their class's code names the control
  — a service, a generated factory, an object a setup creates inline (`resolveContainerSources()`) — or a service type
  (`resolveServiceTypes()`, the public `createService<Name>()` return types) is a subclass, a supertype or no class,
  or has a `create()`/`get()` returning one; no containers, or one without a readable file: any). Otherwise one outside
  render makes the class's finding possible.
- **The render's own claim**: each fresh render is judged again with no `$presenter` from the factory
  (`judgeRenderer()` with `$unattached`); if every render path then misses the property certainly, the render gets its
  own certain finding at its site (kind `unattachedRender`, at the class holding the line, else the control;
  `unattachedRenders()`). A `new` object in the body is never the container's, so this needs only the render itself to
  be fresh.
- `AttachmentFlow` is a forward pass over each method, function and the file's script statements (closures inside):
  a fact per local — attached, fresh (the class) — killed by any other mention (a call argument, an alias,
  `setParent()`, a dynamic method name); a branch keeps what every way agrees on (a way ending in `return`/`throw`/
  `exit`/`break`/`continue` is none); a loop, `switch`, `try`, `declare` or `match` opens the variables it mentions
  inside and after it; a closure starts with the attached facts of its by-value captures and opens a fresh capture
  outside; a local bound by reference or passed to any call but `addComponent()`'s first argument is open in the whole
  body, and every local of a body with a variable variable, `$GLOBALS`, `compact()`, `extract()`,
  `get_defined_vars()`, `parse_str()`, `eval`, `include` or `goto`.

`TemplatePropertiesReassignmentSpawnTest` pins the rows (one control each; a container registers the Registered,
Factory and SetupAttached services):

| case | class (at the control) | the render (at the site) |
| --- | --- | --- |
| `$c = new X; $c->render();`, never attached | certain | — (the class claim) |
| `(new X)->render();` | certain | — |
| `foreach { $c = new X; $c->render(); }` | certain | — |
| attach, `$c = new X;`, render | possibly | certain |
| attach, `if/else` both `$c = new X;`, render | possibly | certain |
| `$c = new X; $c->render(); attach;` (attached later) | possibly | certain |
| `(new X)->render();`, X a registered service | possibly | certain |
| `(new X)->render();`, a generated factory of X registered | possibly | certain |
| `(new X)->render();`, a service's setup attaching `new X` | possibly | certain |
| `$this->factory->create()->render();` (a generated factory's object) | possibly | — |
| attach, `if` alone `$c = new X;`, render | possibly | — |
| attach, `$c = $this->make();` (a call result), render | possibly | — |
| attach, `$c = $param;` (may already be attached), render | possibly | — |
| attach, `$c = new X;`, attach on every path (`if/else`), render | none (attached) | — |
| attach, `$c = new X;`, attach on some paths only, render | possibly | — |
| `$c = new X; if (…) attach;` render | possibly | — |
| attach, `$r = &$c; $r = new X;` (a by-reference write), render | possibly | — |
| attach, `foreach { $c = new X; }`, render | possibly | — |
| closure rendering the capture defined before the attach, run after it | possibly | — |
| attach, closure defined after the attach rendering the capture | none (attached) | — |
| `new X($presenter)` whose constructor attaches `$this` | possibly (the class hands `$this` on) | — |

**Notes** (`notFollowed()`): silence keeps a visible reason. Where a template class keeps PHPStan's
`property.uninitialized` because of a construct of the user's code, `orisai.nette.latte.templatePropertiesNotFollowed`
stands at that construct, once per site and reason (`TemplatePropertyStore::KIND_NOT_FOLLOWED`, `template` the
subject, `property` the reason, `TemplatePropertyJudge::NOTE_*`): a creation of kind `unknown` in any context (at the
creation's site in the renderer's or an ancestor's file, else the class with the site in the tip); where the renderer
creates a first-party template class with judged properties and has discovery, each end context (at the method the
first `stored`/`unread call`/`include` opening names, else its label's method); a presenter's per-action template
classes whose action at creation is not provable (at the class). The message says what is not checked, the tip what
would make it followable. None for a template handed in as a typed parameter (the parameter type is the contract the
callers answer for, so the class keeps `property.uninitialized`), a dynamic template class (`pairingOpaque` already),
a lifecycle the trace has no path for, or factory state.

**Reporting.** `TemplatePropertyRule` (InClassNode) reports the findings stored at the class at their line and tracks
`TemplatePropertiesValueExtension` (keyed by the class) on every class, so an answer changing in another file
re-analyses the template class (PHPStan's `property.uninitialized` there) and the class whose code holds a new or gone
render-call finding. A line shift changes the file's token digest, so the build recomputes and stored lines never go
stale.

## Provider-availability guard (`orisai.nette.latte.providerUnavailable`)

`TemplateFactory` adds three Latte providers inside the same `if ($control)` the `presenter` variable comes from:
`uiControl`, `uiPresenter` (the possibly null `$presenter`) and `snippetBridge`. `{control}`, `{link}`/`n:href` and
`{form}` compile to `$this->global->uiControl->…`; `{plink}` and `{ifCurrent}` to `uiPresenter`; `{snippet}`/
`{snippetArea}` to `snippetDriver`, which `Template::doRender()` builds from `snippetBridge` lazily, under the same
condition. A template rendered only through a standalone `$factory->createTemplate()` gets none of them, and the
macro dereferences null at runtime.

- `ProviderAvailabilityChecker` reports a macro when every renderer the store links to the template or to a template it
  is reached from (the providers cross every tag) proves
  `PhpRenderFacts::getCreateTemplateControl() === CONTROL_NONE` — the axis the factory variables read, with the same
  all-renderers discipline: one renderer owning a control makes the claim wrong. Only some renderers proving it →
  `providerPossiblyUnavailable` naming the first. A template no include, layout or renderer reaches
  (`TemplateEdgeIndex::incomingEdges()` empty, the `possiblyUnknownBlock` predicate), or whose linked renderers all fail
  qualification → `providerPossiblyUnavailable` with that reason. Renderers proving `CONTROL_SELF`, `CONTROL_OTHER` or
  nothing, and a template reached only from templates without a known renderer, mean silence.
- Macro sites come from the pipeline's eliminators, not a second parse (`ProviderMacroScanner`): `{form x}` needs
  `uiControl` unconditionally while `{form $var}` may hand in an object; `FormsMacroEliminator` rewrites them to
  `Helpers::form()`/`formObject()`, so the scanner reads the post-elimination output and counts only the first
  (reading the raw `uiControl[…]` would flag `{form $var}` too). `UiMacroEliminator` collapses `{control name}` and
  `{control $var}` into one `Helpers::component()`, so every `uiControl->getComponent()` call counts, static or
  dynamic. `{control}`/`{link}`/`n:href`/`{plink}`/`{ifCurrent}`/`{snippet}`/`{snippetArea}` are read off the raw
  pre-elimination AST — necessary for `{snippet}`, whose `snippetDriver->enter()`/`leave()` shell
  `BlockDispatchEliminator` drops entirely.
- `{plink}`/`{ifCurrent}` are not treated more finely: a detached plain control (`CONTROL_SELF`) has `uiPresenter`
  present but null, the same attachment question the factory variables decline for a plain control, so they use the
  same `CONTROL_NONE`-everywhere condition.
- The domain is small by construction (any `CONTROL_SELF`/`CONTROL_OTHER` renderer silences a template); zero findings
  is a checked answer, and a consuming application can pin its own domain in its tests.

## Dead-code usages

`config/dead-code.neon` (opt-in, like `dic-dead-code.neon`: it names shipmonk/dead-code-detector's classes) registers
`Latte\DeadCode\TemplateUsageProvider` as a `shipmonk.deadCode.memberUsageProvider`, beside
`DeadCode\FrameworkUsageProvider` (an event call reads the event property; the persistent and inject properties the
framework writes are written). It uses only API every supported
detector line shares (0.15 and 1.x: `MemberUsageProvider::getUsages()`, the positional `ClassPropertyUsage` and
`ClassPropertyRef` constructors, `AccessType::READ`/`WRITE` — interface constants on 0.15, enum cases on 1.x, spelled
alike —, `UsageOrigin::createVirtual()`/`createRegular()`, `VirtualUsageData::withNote()`), so the floor is 0.15.0 and
nothing is gated. The detector 1.5's own `LatteUsageProvider` (on by default with latte/latte installed) reads every
public property of a typed template, leaving these reads nothing to decide: the user guide asks to switch it off
(`shipmonkDeadCode.usageProviders.latte.enabled: false`), the tests pinning template property findings do
(`Toolkit\DetectorLatteProvider`), and `TemplateUsageProviderSpawnTest` pins what it hides (a user-guide notice only,
no runtime notice or rule; finding S1 of [supported-versions.md](supported-versions.md)).

- **Template reads.** On the `InClassNode` of a compiled template, the variables the compiled class reads by name
  (`TemplateVariableReads`: write targets, parameters, `$this` and `$ʟ_*` excluded; a variable variable,
  `get_defined_vars()` and `extract()` read no name) are reads of the public non-static property of that name on every
  template class the template may be rendered with: the `{templateType}` of the template and of every template above
  it (`TemplateNeighbourhood::ancestors()`), and the template classes of their renderers
  (`FactoryProvidedVars::templateClassesFor()`, the pairing verdict per renderer); an interface (the `Template` floor)
  or a class without the property gives none. One usage per declaring class and name, with a virtual origin noting the
  template ("Read by template x.latte"): a regular origin would name the compiled class's method, which the detector
  would need to see as alive. The read is attributed to the template's file, so the result cache invalidates it with
  the template; the provider declares the files of every first-party class it read properties from and their parents
  (`trackFileDependency()`), so a property added to an includer's template class re-analyses the template.
  `TemplateUsageProviderSpawnTest` pins both channels, an include, an orphan, a dynamic read, and a warm run after a
  template edit against a cold one.
- **Template writes.** On the `InClassNode` of a first-party subclass of `Nette\Bridges\ApplicationLatte\Template`,
  the properties of `FactoryProvidedVars::VARIABLES` it declares are written ("Set by the Nette template factory";
  `TemplateFactoryInjectionParityTest`). A call of `setParameters()` (DefaultTemplate on nette/application 3.2+, or a
  method of that name a project template class declares: DefaultTemplate is final on every line), `render()` or
  `renderToString()` on a receiver typed as `Nette\Application\UI\Template` writes each literal key of its parameter
  array on the receiver's classes, as the detector records `$template->x = …` (a possible descendant unless final).
  `add()` throws for a declared property and writes none.
- The soundness direction: a wrong usage only hides a dead property; a missing one is a false "dead". Where the
  template's class is unknown (the floor, a dynamic pairing, discovery off) nothing is emitted. A read of a variable the
  template assigned first, or one an include passes explicitly while the includer's template class declares it, still
  counts.
- Consuming the detector's verdicts in turn (a template rendered only by dead PHP reported as orphaned) would yield
  little: the detector's `NetteUsageProvider` marks presenters' and controls' convention methods used by name, by
  design.

## Recursive types (phpstan-src#7257)

PHPStan 2.4.0 ships recursive types and self-referring type aliases. The library adopts no recursive type of its own
and stays correct with them:

- **Read-back guard.** A type printed for a template (`ScopeValueTyper::describe()` with the analysis's
  `TypeStringResolver`: the scope pass's value types, the render facts' variable types, `TemplateClassProperties`;
  `TypeDescriptionUnion::of()` for a joined union) is kept only when the description reads back in the template's
  global namespace as a supertype of the described type (`ScopeValueTyper::readsBack()`), else it is `mixed` (a union:
  the descriptions joined as written). A recursive alias prints by its name, which reads back as a class of that name;
  the type's PHPDoc node writes it as `__recursive<…>`, tried behind the same check where the description fails.
  `LatteEdgeScopeCollector::describeCapped()` writes a type the same way and drops one reading back neither way
  (`LatteEdgeScopeCollectorTest::testARecursiveAliasIsCapturedAsATypeTheTemplateReads`). Pinned by
  `ScopeValueTyperTest::testADescriptionReadingBackAsAnotherTypeIsMixed` and `RecursiveTypesSpawnTest`.
- **Keywords.** `ClassNameScope::KEYWORDS` holds `__recursive` and `__recursion` (PHPStan reads both
  case-insensitively, `__recursion<N>` too), so qualifying a type leaves a recursive type's binder and references as
  they are (`ClassNameScopeTest`).
- **Depth cap.** `VarTypeExpressionChecker::isValidSuperType()` (only without `reportAnyTypeWideningInVarType`)
  descends into iterable value types and compares whole past depth 8 (`VarTypeExpressionCheckerDepthTest`: two array
  types each other's value type ran 8 million levels deep uncapped).
- **Other hand-written descents** over value or offset types are single steps or capped: `ComponentAdds::resolve()`
  (the 'dims' fixpoint, 8 rounds), `ContainerModel::walk()` (`RecursionCtx::DEPTH_CAP` 8),
  `FormShapeProjection::container()` (depth 8), `TemplateEffects::carriers()` (depth 8, over expressions); one step
  each: `DynamicChildRead::type()`, `GetParametersReturnTypeExtension`,
  `ComponentAccessTypeResolver::lookupChild()`, `ComponentModelAccessDynamicReturnTypeExtension::replicatorComponents()`,
  `FormAccessExpressionTypeResolver::offsetType()`, `ChoicePartKeyRule::itemKeys()`,
  `FormWriteAccessRule::writeErrors()`, `FieldValues::enum()`, `FormValuesObjectShapeType`'s offset and iterable
  methods, `AssignedValueTyper::resolve()`/`assignedType()`/`withElements()`, `FormMacroTypeResolver::offsetType()`,
  `Lifecycle::requiredActions()`; every `TypeTraverser::map` stops at a reference. A new descent must be one of these.
- **Identities.** `FormShapeType` (`sameShape()`, `equals()`, the cache description's hash), `FormReplicatorType`
  (`equals()`, the cache description) and `FormMappedValuesType::equals()` compare and hash by `VerbosityLevel::cache()`
  descriptions, as `ContainerValueExtension::type()` keys a value: two differently bound recursive types printing alike
  at the precise level stay apart.
- **Classes of a parameter.** `ClassProfiles::atoms()` answers "no class" for a member that is no object
  (`isObject()->no()`) before giving up on a compound type, so an accessory array or a recursive array alias is no
  possible container (`ClassProfilesAtomsTest`).
- **Smoke.** `RecursiveTypesSpawnTest::testARecursiveAliasThroughEveryEntryPointEnds` passes a global recursive alias
  through a form's defaults (`setDefaults()`, `setDefaultValue()`), a `{varType}` and an `@orisai-nette-form-read-type`
  tag; on 2.4.0 it resolves everywhere, no recursion marker, no internal error, warm equal to cold.

## Bootstrap files and the parse-time lookup

**Template class properties** (of a `{templateType}` class and of a typed template class) are read through PHPStan's
reflection by one service, `Declarations\TemplateClassProperties` (reached through
`TemplateEdgeIndex::getTemplateClassProperties()` by `DeclaredVarsResolver`, `DeclarationInjector`,
`DeclarationConsistencyChecker`, `LatteRoutingParser::templateTypeVars()`, `DependencyEdgeEmitter` and
`FactoryProvidedVars::declaredVariablesOf()`). So a class only the analysed paths declare is read without an
autoloader, a class-local `@phpstan-type` alias resolves instead of being qualified as a class name, and `@extends`
generics bind as PHPStan binds them. Pinned by `TemplateClassVariablesSpawnTest` (a class the autoloader refuses:
alias, PHPDoc-only, static, trait, `@property`, an unknown class).

**What still needs PHP to load the class**: the class's methods as `{templateType}` customs (`TemplateTypeCustoms`,
a runtime `class_exists()` at parse time) and the factory variables' runtime gates
(`FactoryProvidedVars::readTemplateClass()`: defaults, native types). PHPStan 2.2 defers `bootstrapFiles` to right
before the analysis, but `ResultCacheManager::restore()` parses every changed file first to diff exported nodes — for
a changed `.latte` the whole pipeline — before any bootstrap autoloader exists; the memoised answer would then report
`unknownType` where a cold run does not. `BootstrapFilesLoader` runs `%bootstrapFiles%` (with PHPStan's `$container`
in scope, as `CommandHelper::executeBootstrapFile()` does) before the first `.latte` parse in a process and publishes
their autoloaders through `BootstrapFilesRunner::mergeNewAutoloadFunctions()`; PHPStan's later run of the same files
is a `require_once` no-op, and without the runner's hook the loader does nothing. Consequence: whenever a `.latte` is
parsed in the main process before the fork (every warm run with a changed template, any pre-fork `LatteTpl_*`
reflection), resources a bootstrap file opens are inherited by forked workers, which PHPStan's deferral avoided.

**Container loaders.** `TemplateFactoryDefaultResolver` (factory default, wiring, service types), `DiscoveryResolver`
(presenter mapping) and `EngineSource` (harvested engine) read a loader file through `Support\ContainerLoader`, which
runs the same loader before it. Each creates a service whose dependencies are often application classes only a bootstrap autoloader
loads (an application's container loader commonly withdraws the autoloaders it registered while compiling). All three
are first asked in the main process (the pre-analysis build, the value extensions `restore()` consults); without the
early load the main process reads "no factory" while a spawned worker reads the real one — the `templateFactory` value
and every renderer's facts differ on every run, every warm run re-analyses everything, and the `PhpFactsCache`
envelopes storing the factory default are rewritten by each side in turn (a forked worker inherits the memoised "no
factory" and analyses the whole run with it). So every warm run with Latte on runs the bootstrap files in the main
process before the fork when a loader is configured. Resolving `{templateType}` customs at analysis time through the
reflection provider would leave the early load to the container loaders only.

## Operational notes

- **Naming a `.latte` file on the command line re-enters the parser.** PHPStan builds a source locator per analysed
  path: a directory's `OptimizedDirectorySourceLocator` maps classes by tokenizing raw text (no raw template declares a
  class), but a file's `OptimizedSingleFileSourceLocator` answers every identifier lookup by fetching that file's nodes
  and latches its symbol set only once the fetch returns. Parsing a template asks reflection about classes
  (`PairingJudge` checks a paired class exists), so the fetch re-enters `LatteRoutingParser::parseFile()` for the
  file being parsed, without bound; PHP 7.4 has no stack-limit detection (`zend.max_allowed_stack_size` is 8.3+), so
  the process segfaults (exit 139, no output). `LatteRoutingParser` guards re-entry per file and answers the nested
  fetch with the compiled class alone (no contexts, injected declarations or edge constants) — exactly the symbols
  question. Answering `[]` would latch an empty symbol set and abort the file with *Class LatteTpl_… was not found*.
  `LatteReflectionCacheBypass` drops every `osfsl-*` cache key holding a `.latte` path but answers the symbols of a
  template from its path, so looking up any other class compiles no template: the pre-analysis build asks for classes
  before it writes the store, and a template compiled then is analysed without its renderers, in the forked workers
  too. Once the outer parse returns, the parser's memo serves the full AST. `SingleFileReentrancySpawnTest` asserts on
  the child's signal.
- **Enabling Latte analysis on an existing project** changes more than template findings: a dead-code detector sees
  template-side usage of PHP methods only while `.latte` files are analysed, so switching the flag off after a baseline
  generated with it on reports every method called only from templates as dead. The first baseline is dominated by
  `variable.undefined` from undeclared templates. The cold run costs roughly twice a PHP-only run, and each parallel
  worker holds its own compiled templates.
- **Determinism.** Compilation is a pure function of (template content, macro set, harvested customs, edge-index
  content, narrowing store content): with the store fixed, cold, warm and no-cache runs produce identical output (a
  determinism test over the fixture corpus; parallelism-independence follows from the store's single end-of-run writer
  and canonical serialization; the harvest is memoised and byte-identical across harvests). PHPStan's persistent
  reflection caches key `.latte` entries by content hash alone while compiled templates also depend on neighbours'
  contexts, so `LatteReflectionCacheBypass` keeps `.latte` entries out of `cacheStorage`. The narrowing store is a
  fixpoint reached by repeated plain runs; re-running at it changes nothing, and a run that would move it fails with
  `narrowingStoreChanged`.
- **The four store-consuming diagnostics are answered at the aggregate stage**, from PHPStan's merged collected data
  (`LatteTemplateGraphRule`, a `Rule<CollectedDataNode>` the finalizer runs after the result cache is restored and
  saved), never from a template's own parse. Each reads facts from other files through channels the result cache does
  not carry: reachability and the missing-view host are whole-graph fixpoints, and the `{templateType}` checks compare
  with the renderer's pairing verdict — whose primary channel is a `return X::class;` inside a method body — and the
  paired class's hierarchy. A body-only edit leaves every signature identical (`ResultCacheManager::
  exportedNodesChanged()` returns null), the paired class is no dependency of the template, and no record moves, so a
  per-file answer would go stale both ways (a missing mismatch after the edit, a phantom one after the revert,
  surviving warm runs at *0 files will be reanalysed*). The aggregate placement needs no salt and no edge. It must
  never be replayed: under `reuseCollectedDataRuleErrors` the rule tracks `RerunValueExtension`, a value no two runs
  share. Pinned by the cold-vs-warm matrix (`tests/Integration/Latte/Invalidation/`): file-level events,
  signature-level edits, body-only edits at every hop distance, and inverse controls that fail if invalidation is made
  coarse to buy the agreement.
- **Result-cache invalidation across include edges** — complementary mechanisms:
  - PHPStan's per-file content hash: an edited `.latte` always re-analyses itself.
  - An exported edge fingerprint constant on each compiled class, so a change to a file's outgoing sites or
    cross-file-consumed facts propagates to its dependents; the dependency comes from a
    `Helpers::analyzed(\LatteEdge_…::class)` call per neighbour, a class `LatteTemplateSourceLocator` declares in the
    neighbour's file without compiling it, so analysing a template never compiles its neighbours.
  - The `neighbourhood` value (`TemplateNeighbourhood::digest()`): the edges of the template's connected component
    (explicit include/layout/import/embed edges, discovery-derived layout edges and their ancestors) and every member's
    records. A new or removed include, or a moved record, re-analyses that component and nothing else
    (`IncludeTopologyInvalidationTest`); the component is the smallest set no context, block table or layout walk
    leaves. The harvest salt and the template factory wiring are two more values every template tracks.
  - The digest holds edges and records, not what members pass along them: an argument edit in `a.latte` moves `a`'s
    fingerprint, re-analysing its direct targets only, while the argument reaches every template below. So every
    template also tracks the file of every transitive includer (`TemplateNeighbourhood::ancestors()`) as a plain file
    dependency. With narrowing on, a template also tracks the slice of every transitive includer (the captures
    `ContextResolver` overlays) and its own slice (read by `IncludeContractChecker`,
    `DeclarationInjector::capturedBlockArgTypes()`), as plain file dependencies, which hold wherever the store lives and
    when a slice appears only after the run writing it.
  - PHPStan's propagation is single-hop (only files whose own content changed), so every `.latte` file gets a direct
    dependency on every `{templateType}` class reachable anywhere in its outgoing include graph
    (`LatteRoutingParser::reachableTemplateTypeClasses()`, cycle-safe, feeding
    `DependencyEdgeEmitter::emitTemplateTypeRef()`), and the union of every reachable class's public-property shape is
    folded into its fingerprint (`EdgeFingerprint::compute()`'s `$templateTypeVars`). Pinned by
    `TemplateTypeCustomsInvalidationTest` and `TemplateTypeCustomsTransitiveInvalidationTest` (A includes B, B declares
    `{templateType C}`, A never touches C's file; red with the direct edge alone).
- **PHP-side render facts** are tracked per class: `LatteDiscoveryRule`, `LattePairingRule` and the render-facts dumps
  declare `LatteRenderFactsValueExtension` for the class, valued by `PhpRenderFacts::getCanonicalHash()`. The facts
  read ancestors' bodies, probed paths, listed directories and the live container, none of which the class's file
  reflects, so a body edit two classes up or a view template appearing re-analyses the class on the same run. The
  `PhpFactsCache` envelope is validated by its read set, probes, live values, the symbols the read files name that do
  not exist and every class the walk asked for and did not find (`TemplateRecognizer::hasClass()`), so a paired template
  class created later invalidates it. The read set holds the files of the template classes the class's surface names
  (`$template`, the return of `createTemplate()`) with their ancestors, also where a PHPDoc names one the native type does
  not allow yet: whether one is a template is read from there (`TemplateClassCandidates::judgedFiles()`). A test of
  kept facts compares with `InvalidationScenario::pristine()`; `cold()` deletes the result cache alone and reads them. A class firing an event depends on the handlers other code appends (`NetteTracing\
  EventHandlerValues`, recorded through `ValueDependencyLog`, [tracing.md](tracing.md)).

## Known limitations

Each misses findings or degrades to possibly; none invents a certain finding, unless the entry says so. Latte 3 compile limitations (textual
pairing of unknown tags, the `getFile()` origin check, unmodelled sandbox policies) are in
[latte-versions.md](latte-versions.md#known-limitations).

### Typing and declarations

- **`{default $x = expr}` and null.** Modelled as `$x ??= expr`, but Latte's `EXTR_SKIP` checks existence, not
  nullness: an existing `null` variable keeps `null` at runtime while the analysis sees the default's type. PHP scope
  semantics cannot express it (`??=` and `isset()` both drop null).
- **A purely virtual `@property` tag on a `{templateType}` class contributes no parameter**, as at runtime
  (`getParameters()` exports native public properties): `$x` of a backing-less `@property Foo $x` is undefined; a real
  property typed by its own `@var` is fine (the `$virtualOnly` row of `declared-parameters.latte`,
  `PropertyTypeResolverTest`).
- **A typed `{var T $x = expr}` / `{default T $x = expr}` anchor is not expression-type-checked** against a further
  mid-file `{varType}`: `DeclarationInjector` rewrites a typed one into a static-property carrier
  (`self::$prop_N_x = expr; $x = self::$prop_N_x;`), so the assignment the check would read is not the author's. The
  tag's own `expr`-against-`T` check runs; only a redundant second declaration goes unchecked.
- **A `{capture}` anchor is not expression-type-checked**: the captured value is modelled as a fixed runtime helper
  call, not the template's content.
- **`{varType}` against the assigned expression, method boundary**: it distinguishes the main body from a block, not
  one block from another, so two different blocks on one line each declaring and assigning one name can cross-match;
  a `{varType}` inside an `n:block`/`n:define`/`n:snippet` element or a dynamically named `{snippet}` is attributed to
  the wrong side and not checked at all.
- **`n:attr` bodies are invisible to fact-extraction depth tracking.** `TemplateFactExtractor` tracks nesting from
  `MACRO_TAG` tokens only; n:attribute pairs emit `HTML_ATTRIBUTE_BEGIN`/`END`, so a `{var}`/`{default}` inside `<div
  n:if>` counts as top level, and a `{varType}` inside an n:attributed element of a block body as contract-bearing.
  This affects only exported facts (cross-file and block contracts, the macro line map feeding provenance tips, so
  code an n:attribute macro generates gets no macro tip), not the analysis inside the file.

### A declared property is a parameter even when nothing ever writes it

`{templateType C}` with `public int $x;` makes `$x` definitely defined (*Typing templates*), but
`Nette\Bridges\ApplicationLatte\Template::getParameters()` iterates the same public-property set and exports an entry
only if `$prop->isInitialized($this)`: if nothing writes `$x`, the variable does not exist at render time and Latte
renders it empty, with no signal. A missed detection, never an invented one. Pinned by
`tests/Integration/Latte/Integration/Fixtures/declared-parameters.latte` and `DeclaredParametersMultiRendererTest`
(two renderers, a declared property written by one and another by neither: both stay defined for both renderers,
while `PhpRenderFacts::getAssignments()` records the writes per renderer). Where the class is a first-party template
class a judged renderer creates, the template properties report the unassigned property at the renderer (*Template
properties*); otherwise the gap stays.

### Cross-file model

- **A same-file, param-less block's body `{varType}` gets no missing-variable checking.** Such a block is reachable
  through Latte's universal `get_defined_vars()` + `extract($ʟ_args)` prolog — ambient loop or conditional locals the
  includer never declares (a `{define item}` included inside `{foreach $items as $c}` reads `$c`), which the static
  reconstruction cannot see. Mismatch checking stays live for a name passed explicitly; only the missing dimension of
  a block with zero own params is exempt.
- **A file reached from PHP and via layout stays ambiguous.** A discovery edge carries no variables while a layout edge
  carries the child's finished main scope, so in a template both rendered directly and reached as a layout the
  child's variables are possibly undefined.
- **A layout above a template declaring `{parameters}` still joins its renderers' variables.** The edge from the
  template gives the layout the parameters and the top-level locals only, but the variables the renderers assign reach
  the layout through its own join (`RendererVariables`), so a layout reading one misses the finding.
- **A `{templateType}` on an include-only file is never compared with its includers' template class.** Its variable
  contract is checked on every edge, but `templateTypeMismatch` compares with the verdicts of the renderers the store
  links to the file, and a partial no renderer renders has none.
- **A dynamic layout argument suppresses the auto-layout edges; the runtime does not.** A `{layout $x}`/`{extends $x}`
  counts as a declared layout for `TemplateEdgeIndex::autoLayoutApplies()`, routing a non-literal argument through the
  open handling `dynamicExtends` gets. `LayoutSuppressionParityTest::testDynamicLayoutResolvingToNullStillFallsThroughToTheFinder()`
  pins the vendor side: an `$x` evaluating to `null` leaves `$parentName` null and `UIRuntime::initialize()` walks
  anyway. The one layout rule that is a divergence: a layout reachable only through such a template loses that edge,
  which can add an `orphanTemplate` lead, never silence one.

### Customs

- **Engine-harvested filters and functions are global**, available to every template whatever wires them at runtime;
  per-template customs and render-time registrations are the scoped channels.
- **Filters and functions registered as anonymous closures are untyped.** `CallableTargetResolution` resolves a
  named-method or plain-function closure to its declaration; an anonymous closure (and on a Latte 2 harvest any
  closure) is a runtime value PHPStan cannot reflect: the tables register `Helpers::untypedFilter()`/
  `untypedFunction()` (`mixed ...$args`, returns `mixed`), a loader-answered closure included — known, unchecked.
- **Loader filters as block filters (Latte 2)**: `{block|name}` goes through `filterContent()`, which never asks the
  loaders, so it works at runtime only after an earlier `{$x|name}` loaded the filter; the analysis types it either way.
- **Render-time registration is modelled for filters, functions, tags and providers, where the walk sees it.**
  `$compiler->addFilter()` stays an unknown name; a template-aware render-time function is checked without its
  template argument; a registration on an engine the walk cannot tie to a template (a `Latte\Engine` from a factory, a
  template reached through a foreign object, a closure body, a statement nested in an expression), or by a renderer
  discovery does not link (an engine's own `render($file)` links nothing), is unknown there. Closure stubs read native
  types only, and an unprintable stub leaves the callable untyped. `templatePrepareFilters()` (Latte 2 `onCompile`) is
  not read.
- **Registration paths are modelled for the renderer's own template objects only.** The render contexts follow
  `$this->` calls, lifecycle hooks, signal handlers, form-event callbacks and the callbacks the renderer appends to an
  `on<Event>` list of another object (a component its factory creates), which run as a maybe in the signal step; other
  callbacks, a dynamic call (`$this->$method()`, a method no lifecycle path calls, so its registrations might exist), a
  template another object hands over and another object's template are not followed. `shutdown()` counts as before
  the render (the full-page render follows it; an AJAX snippet renders before). Discovery links a view's template by
  the class-wide view set, so a view no path ends at keeps its record and reads every context of the renderer.
- **Tags are matched by bare name.** A Latte 3 extension declaring only `n:name` also counts for `{name}`, which Latte
  rejects. A renderer the walk describes no render of registers no tags.
- **A provider an extension declares counts whatever its value**: `UIExtension(null)` declares `uiControl`, so a bare
  engine adding it is not reported though the provider is `null` there. The configured engine's providers and filters
  are kept for every template even on a bare-engine way, missing an error there rather than inventing one.

### Generated code

- **Latte 2's `$iterations` counters are kept function-wide.** An increment reads the counter, so liveness cannot
  tell a counter feeding only itself from one the template reads; `ImplicitBindingPruner` keeps every counter of a
  method or closure reading `$iterations` anywhere and drops them all otherwise (Latte 2 deprecates reading it).
- **The hoisted `$iterator` is not restored after a nested loop**: a read of `$iterator` after an inner loop types as
  the inner iterator (the same class), and the pruner drops an outer `$iterator` only such reads use.

### Template variables assigned in PHP

- Only statement-level writes are read: an assignment inside an expression (`$a = $template->x = …`, a condition) is
  not, and `unset($template->x)` is not modelled.
- A template of another object (`$control->template->x = …` in a `createComponent*()` factory) is not traced. A
  template handed to code the trace does not read (an untypeable service, a dynamic method call, a callable) is open
  from there on.
- Scripts: a file declaring a class-like and top-level statements is no script; a closure a script stores is not run;
  a `global` is `mixed` without an inline `@var`; an include is not followed — the included file is a way of its own
  when it qualifies, and a template object a local of the includer holds is open after it (in a method the renderer's
  own template too, as the included file runs with its `$this`). A local array passed to an unresolvable call is taken
  as unchanged. A missing template a script's located call names, a call the locator cannot locate and an engine's
  render of an unknown file are not reported (`LatteDiscoveryRule` reads class nodes only).
- **A render of an unknown file passing an array it does not spell out may pass any variable to any template**; only the
  variables such renders name are possibly defined, so an undefined one it passes this way stays certain. The render is
  reported as `fileDiscoveryOpaque`; the fix is a file the analysis can read.
- Scope typing: an inherited body is typed for the class declaring it, not the traced subclass (`static::label()` in a
  parent method is the parent's, `SoundnessTest::testAnInheritedBodyIsTypedForTheClassDeclaringIt`; PHPStan has no
  scope typing a parent's body for a subclass with the parent's visibility); a local handed to a method PHPStan cannot
  find keeps its type (`SoundnessTest::testAssignedValuesAreTypedByTheScope`); exact literal types reach the template,
  so PHPStan reports conditions on a variable assigned `true` as always true (`RendererVariablesSpawnTest`).
- The scope-free typer reads no flow: a local's type is the union of everything assigned to it in the method (a
  captured one: in the enclosing body), a local bound by reference, a list or a closure parameter is `mixed`, a literal
  array `array<mixed>` without its shape, a closure `mixed`. Vendor declarations are not in the read set.
- Callables (`Closure`, `callable` without a signature) assigned to a template are `mixed`.
- Joining over every way loses per-way precision: a variable one extending view's presenter always assigns is
  possibly undefined in the shared layout once another extender's presenter does not
  (`RendererVariablesSpawnTest::testEveryWayReachingATemplateDecidesItsDefinedness`).
- The renderer's template property: only the storing body's locals are rebound to an adopted object (not a local of a
  calling body), and a store of one of several objects (`$this->template = $c ? $t : $u`) rebinds no local.
- The template class argument of a creation the frame types (`$f->createTemplate(null, MyTemplate::class)`) reaches
  the render context's creation, but `TemplateClassCandidates` reads the AST only and does not pair it.
- **A view built from parts (`setView($view . '-' . $lang)`) opens the view set**, not a pattern: patterns cover file
  arguments only, so such a presenter's templates keep their `Undefined variable` findings.
- **Templates rendered by name through a library are not traced**: a mail library resolving `<configured
  directory>/<name>.latte` behind `is_file()` and rendering a template object it keeps crosses a vendor boundary at a
  configured directory and a cross-object receiver. Declare their variables in the template.
- **Callback renders are not entries**: callables writing the template other than the handlers of an event Nette fires
  in the lifecycle (`onStartup`, `onRender`, `onShutdown`, a control's `onAnchor`) are not followed, and what such a
  handler assigns is possibly defined.
- **A template of another object kept by one class and written by another is not followed**: returned by a method of
  another object, held in a property an ancestor or a trait assigns, it gives its owner no variable, so a variable only
  such a write assigns is reported undefined, a certain finding that may be wrong (follow-ups). So is one written under
  a name the code does not spell on the template of an object of no known class.

### The template factory's variables

- **A template property declared as a supertype of the factory's configured class gets no factory variables.** A
  control declaring `/** @var Template */` (declaring none of the variables) while the factory creates
  `DefaultTemplate` receives `$user` at runtime, absent from the analysis — under-claiming, the safe direction, and the
  dominant shape of the remaining factory-variable `Undefined variable` findings.
- Interfaces are not considered by the multi-renderer merge: two renderers sharing only an interface widen to `mixed`;
  no common class at all answers `mixed`.
- A control's `$presenter` stays possibly undefined (3.2+) or null (3.1) even where the template properties prove every
  object of the control attached.

### Pairing and discovery

- Verdicts are class-scoped; drift detection sees what the trace runs of the class (its methods, the resolved
  `createTemplate()`), never cross-class flows.
- `$template = X::create()` records a `factoryStatic` per-site pairing, `return X::create()` outside a convention hook
  none; per-site pairings never enter conflict judging, so the cost is a missing dump line. Vendor suffix-magic
  `formatTemplateClass()` naming is under-detected.
- **Inherited sites are anchored by line number, not file.** A discovery opaque carries `{reason, line}`: the rule
  corroborates the line against the analysed file's own `setFile` lines and falls back to the class declaration — two
  classes of one chain whose `setFile` calls share a line number corroborate each other. `MutationFact` has no site
  file, so an ineffective `setView()`/`changeAction()` inherited from an ancestor reports at the ancestor's line number
  in the descendant's file. Candidate observation sites of pairing are lines without files too.
- **Abstract renderers with a renderable site of their own are diagnosed**: a class with neither an own `setFile` nor
  an own view site is skipped (its concrete descendants report), but an abstract base whose `createTemplate()` writes
  a dynamic path is a true opaque channel, fixed only in the descendants. No blanket `isAbstract()` skip: most abstract
  presenters reverse-map cleanly and an abstract control base that reports is meaningful.
- **An open view set is not diagnosed**; it is visible only through `dumpLatteDiscovery()`'s `open view set: yes`. A
  class opening it usually also has a reported opaque channel.
- **`orphanTemplate` is advisory and must never be auto-fixable.** dead-code-detector may auto-fix because it
  over-approximates usage; this check under-detects usage (opaque `setFile` arguments, dynamic includes, unassigned
  locators, unmodelled channels), so "usage not detected" and "certainly dead" are indistinguishable and a fixer would
  delete live files. The rule carries no fix payload and `LatteProvenanceTipRule` drops any.
- **Templates outside the first-party paths are analysed but never orphan-checked**, the boundary that keeps test
  fixtures out.
- **Two opaque channels remain by construction**: a `setFile()` argument that is neither a static literal nor a
  recognised convention call, and a presenter whose name does not reverse-map through the mapping. Both are reported
  (`fileDiscoveryOpaque`) and close the per-view checks of their class.
- **Layout discovery models the vendor walk only**: an override of `formatLayoutTemplateFiles()` needs
  `vendor-layout-walk` assigned or its layout channel is opaque.
- **`templateMissing` fires for a concrete renderer nothing creates or renders.** A concrete base control deriving
  a template that does not exist, and a container control with an inherited public `render()` nothing calls, are
  reported: telling them from a used class needs effectively-abstract detection, dead-code territory left to
  shipmonk/dead-code-detector. A base class is to be declared `abstract`.
