Maintainer documentation; the user-facing guides are [../forms.md](../forms.md) and [../latte.md](../latte.md).

# Latte–Forms bridge (control names in templates)

`src/LatteForms/` answers two questions about every control a template names: does it exist on the form the template
renders, and can the component it names answer the macro naming it.

```latte
{form userForm}
	<input n:name="email">      {* fine - the builder adds it *}
	<input n:name="e-mail">     {* Control 'e-mail' does not exist on form 'userForm' (UserControl). *}
	{input address}             {* Component 'address' on form 'userForm' is a container, not a control (UserControl). *}
	{label save}                {* Control 'save' on form 'userForm' is a ...\SubmitButton, which renders no label (UserControl). *}
{/form}
```

It is a join of existing machinery: the Latte discovery store ([latte.md](latte.md)) for the renderer classes linked to
a `.latte` file, and the Forms shapes ([forms.md](forms.md)) for what those classes build. It depends on both areas,
neither depends on it, so both stay independently extractable. The form-macro token scan lives with the Latte version
adapters (`Latte\Version\Latte2\FormSiteScanner`, `Latte\Version\Latte3\NodeFormSiteCollector`, values
`Latte\Forms\FormSite` and `ControlReference`) because it is written against a Latte line's own tokens;
`FormMacroCollector` reads it as `ExtractedFacts::getFormSites()` and `getFormRegions()`.

## Enabling it

The bridge has no flag of its own: `ConfigurationGuard::isBridgeEnabled()` is `orisai.nette.forms.enabled &&
orisai.nette.latte.enabled`, and `LatteFormsRule` and `FormMacroTypeResolver` also require
`isLatteDiscoveryEnabled()` (`orisai.nette.latte.discovery.enabled`, the template → renderer links). Both services are
registered either way (the aggregate-rule discipline of the Latte area) but return before reading the store, scanning
a template or resolving a shape, so output with any of the three off is byte-identical to the bridge being absent.

## The diagnostics

A name no form holds is `orisai.nette.component.noSuchComponent` or `possiblyNoSuchComponent`, as a read of the form in
PHP is, with a text of the form macro. A component of the wrong kind is `orisai.nette.latteForms.` `unknownForm`,
`containerAsControl`, `controlAsContainer`, `labellessControl` or their possible one, `possiblyUnknownForm`,
`possiblyContainerAsControl`, `possiblyControlAsContainer`, `possiblyLabellessControl`; names not judged are
`orisai.nette.latteForms.formOpaque` (messages and examples in the user guide). All are ordinary, ignorable and
baselinable, reported on the `.latte`
line of the reference (`unknownForm` and `possiblyUnknownForm` on the `{form}` / `{formContext}` / `<form n:name>`
opener's), never on the PHP builder. There is no auto-fix: the check under-detects by construction, so an automated edit
would delete correct markup.

- **Two levels**, as PHPStan's own offset checks: a name is reported absent only where it is provably absent on every
  form that may render the template; where some form is open, not resolved, or lacks the name while another holds it,
  the finding is the possibly one; no certain finding is downgraded.
- **`formOpaque`** stands beside them for what is not judged, once per form scope, dynamic container or region with a
  literal unguarded name: no form is known, or one more than the known ones may be open there. It never weakens a
  finding of the known forms: they are judged as if they were all.
  The bridge builds no type of its own: it reads the Forms traced shapes (`FormShapes::shapeOf()` per linked renderer),
  and `ResolvedForm::lookup()`, `AbsenceJoin` and `LatteFormsRule` carry the open shapes to the possibly level.
- The renderer list in the message is the linked renderer classes, sorted and comma-separated; a template rendered by
  three classes names all three.
- A possibly finding's tip names the evidence form by form, in the sentences of the forms findings: `It exists on the
  form of Y.` / `It fits the macro on the form of Y.` / `Its kind on the form of Y is not known.`, `It is missing on
  the form of X.`, `It does not fit the macro on the form of Y either.`, `The form of Y opened by: subclass,
  unfollowed_call.` (the `UnknownReason` codes the Forms area prints, outside reasons and the subclass of an open
  project included), `The form of Y is not resolved.`; at most three forms per sentence.
- A reference gets at most one finding: a name is never certain and possibly at once; the type finding wins when some
  form contradicts the macro, its tip also naming the forms lacking the name; a name of a different wrong kind on each
  of two forms is one finding per kind, the other form named as `It does not fit the macro on … either.` A possibly
  type finding needs a form on
  which the name is of the other kind; a name no form identifies, or one only open forms may hold, is at most possibly
  absent.
- The macro a `containerAsControl` or `controlAsContainer` finding names is typed as PHPStan's error type
  (`FormMacroTypeResolver::isUnfitAt()`) from the rule's own per-reference verdict (`MacroVerdict::of()`; a nameless
  reference and a pending absence have none, a guarded one of the wrong kind only, as the check proves it to exist), so
  PHPStan adds nothing on it and an error type never stands without the finding
  (`LatteFormsRuleTest::testAnUnfitMacrosErrorTypeAgreesWithTheRulesFinding`, both Latte lines).
- **An override of `offsetGet()`**: Nette reads the form of `{form x}` from the renderer, and a control or a
  `{formContainer}` from the form or container above it, by an offset. Where the renderer, the form or a container on the
  path overrides `offsetGet()`, a reference that would be a finding is one `orisai.nette.component.childReadOpaque`
  instead (`MacroVerdict::overrideOf()`), `unknownForm` too, and no error type is given. A name the form holds and that
  fits the macro stays typed and silent. An override on one of several forms open at the tag makes the reference's one
  finding `childReadOpaque` (`ReferenceJudge::withOverride()`). Where only a renderer extending another concrete one of
  the template has the override, the finding is the macro's possible one: `possiblyNoSuchComponent` for a missing name,
  `possiblyUnknownForm` for a component that is no form, `possiblyContainerAsControl` and the like for one of the wrong
  kind; the tip ends with the subclass (`The form may be another one: …`, of `{form x}` `The component may be another
  one: …`).
- A nested reference prints its path with dots, a value in it (a replicator row) as `*`: `'address.street'`,
  `'rows.*.nmae'`. A component handed to a macro as a value (`{input $row}`) gets the type-aware findings too:
  `Component App\RowContainer given to a form macro is a container, not a control.`
- `unknownForm` says "is not a form", never "does not exist": a component the analysis could not resolve is an
  unanswered question. It needs every linked renderer to prove no form. Where some prove it and another gives a form or
  is not resolved, `{form X}` fails only when the former render the template: `possiblyUnknownForm`, the tip naming the
  renderers of each kind, and the references below are judged on the forms there are. Where none proves it nothing is
  reported.
- **A `{form X}` naming a child the renderers may not hold** is the component–Latte bridge's `noSuchComponent` or
  `possiblyNoSuchComponent` ([component.md](component.md#reads-in-templates)). The renderers it is reported on
  (`Latte\Forms\MissingFormCollector`) count as known for `formOpaque`; a read it does not report (guarded, in a `{try}`)
  stays `formOpaque`. nette/forms 3.3's `{form scope X}` may read a container of an outer form: the eliminator marks its
  call (`Helpers::FORM_SCOPE_ATTRIBUTE`), and it stays `formOpaque`.
- **A check that the component is a form** (`$control['x'] instanceof Form`, of `$presenter` or `getComponent()` too)
  silences `unknownForm` and `possiblyUnknownForm` of the `{form x}` it stands around: `FormOpeningCollector` reads it
  from the scope of the compiled call. The check may be on a variable given the component before (`{var $g =
  $control['x']}{if $g instanceof Form}`) by its only assignment in the template, which
  `FormCheckMarker::HOLDERS_ATTRIBUTE` names on the call. `{ifset}` proves the component, not that it is a form, and
  silences neither. The collected data are per line: of two `{form x}` on one line both count as unchecked unless both
  are checked.

## Scopes and references

- **Openers**: `{form X}`, `{formContext X}`, `<form n:name="X">`. `n:name` on any other element is a reference; the two
  are told apart by tag. nette/forms 3.3's `{form scope X}` inside a `{form}` (`forms->isNested()`) is a container
  reference and scope like `{formContainer X}`; at the top level it is the form component `X`.
- **References**: `{input X}`, `{label X}` / `n:label="X"`, `{inputError X}`, `<el n:name="X">`, `{formContainer X}` /
  `n:formContainer="X"`; all are the same runtime read (`Container::getComponent()`) and are checked the same way.
- **Nesting composes as vendor does**: a reference's path is the lexical `{formContainer}` chain followed by the `-`
  segments `Container::getComponent()` explodes out of the argument, so `{formContainer address}{input address-street}`
  resolves `address` → `address` → `street`, as at runtime, with no de-duplication.
- **Skip, never guess**, at the granularity of the uncertainty: `{form $var}` of a type without a shape skips that scope (its siblings are
  checked); a value in a name is resolved only as a replicator row, elsewhere that reference and every reference below
  such a container are skipped; so is a template no renderer resolves a form for. A skipped literal name is `formOpaque`;
  a name that is a value itself is not reported, as `$form[$name]` in PHP is not.

## The form open at a tag

Latte keeps the open forms (and the control `{form x}` reads) in providers of the engine, which every construct
rendering another template or a block hands on, `{sandbox}` and `{embed}` included. So the form of a tag is the one open
where its template or block is *rendered*, not where it is written; `FormAcrossIncludesParityTest` pins it per construct
on every Latte line.

- **Facts per template**: a *site* is a form scope, a *region* what stands outside every one (per block, `{define}` or the
  main body), an *outlet* a place of either from which a template or a block is rendered, with the containers open there
  and the existence guards around it (`FormOutlet`).
- **`OpenForms`** joins them over the include edges: the tags of a region read the forms of every place rendering it, the
  containers open there put before their own. A template with a layout renders only the blocks the layout places; a
  `{define}` nothing calls is read where it is written.
- **A form belongs to the template opening it**: its renderers are those of that template, and the renderers of the
  templates including it (`ReachingRenderers::includingRenderers()`).
- **Several forms** are judged as several renderers of one form are: certain where every one lacks the name, possible
  otherwise, the tip naming the form as the message names one. A place guarded by an existence check counts for no reference
  another place reads unguarded. A block only a computed `{include $name}` can render
  makes every finding a possible one.
- **A way with no form known** (a root no renderer is known for, a render with no form open, a form named by a value, a
  component library's template) adds `formOpaque`. A template nothing reaches at all is `orphanTemplate`'s.
- **A form given by a value** is the shape its type carries at the `{form}` (`FormShapeType`, collected by
  `FormOpeningCollector` and joined by `ReferenceJudge::withValues()`), in the templates and blocks rendered inside too.
  Findings name the value as written and the form's class. Every form the value may be needs a shape and is judged
  on its own, a name only some of them have being possibly missing, and a line opening two values is not told apart: otherwise `formOpaque`. The name of
  the component is not known, so a name only code outside the building method may add is possibly missing at once, not
  judged at the end of the run. `Helpers::formObject()` has the type of the value; `Helpers::formField()` in it stays wide.
- **A form PHP code hands to a template** (`$template->form = $this['edit']`) keeps its shape in the variable's type
  ([below](#forms-handed-to-a-template)); it knows its renderer, so findings and tips name renderers as those of
  `{form name}` do. Different forms of one renderer are judged each.
- **A control a template adds** (`{do $form->addText('x')}`, `$form['x'] = …`, `TemplateAddCollector`) is possibly missing
  only: the names are those of every template, as an includer may add before the include; an add by a name that is no
  constant counts for the names in its template and in the forms it opens. A form handed to a function in a template
  is not followed.
- **A form where only a computed include renders the template** (`OpenedForm::isPossible()`) is asked after the others:
  where the certain ones decide, they decide alone, else its findings are the possible ones. A template opening a form
  itself pairs it with such renderers apart from the certain ones (`FormPairing`, `$possible`).

## Dynamic names and replicator rows

A macro argument is a name pattern: the literal name, or a name with values in it. A value (an interpolation
`rows-{$id}`, `"rows-$id"`, Latte 2's bare `rows-$id`, or a whole argument `{formContainer $id}`,
`{input $row['name']}`) is the segment `*` (`ComponentNameSyntax::DYNAMIC_SEGMENT`); the reference records the line and
pattern of every macro whose value is in its path (`ControlReference::getDynamicNames()`), its own and those of the
`{formContainer}` frames around it. Container paths are split into segments (`{formContainer a-rows-{$id}-inner}` is
`a`, `rows`, `*`, `inner`). An argument that is no name pattern (a call, a single-quoted `'rows-$id'`, Latte 3's
subtraction) is a null name and drops every reference below its frame.

- **Row keys** are known only to the compiled template: the eliminator leaves every reference as a `Helpers` call whose
  argument is the name (`Helpers::formContainer("rows-{$id}")`). `FormMacroNameCollector` records per line and pattern
  whether every value is a row key: an int, or a string with no constant value (what `$replicator[$key]` reads a row
  by). An object is a component handed in, a constant string may name an own child of the replicator, a value of unknown
  type proves neither. `LatteFormsRule` joins the two: a reference's dynamic segments are proven rows when every call
  with each of its (line, pattern) pairs proves its values row keys. The pattern is part of the key because Latte 2
  compiles `{label}` without a line comment, so its call carries the next macro's line.
- **The walk** (`ResolvedForm::lookup()`, `identify()`) treats a replicator as a container with one decision after it
  (`rowAfter()`): a proven `*`, a decimal name or a valid name the closed own children lack is a row and the walk
  continues in the row shape; a name the own children hold is that child (a literal segment names an own child first,
  a row where `ShapePath::isCertainRowSegment()` holds, as `FormReplicatorType::pathType()` reads it in PHP). A `*` elsewhere, or unproven, is unresolved. A
  row of a class the analysis did not resolve is not followed (`FormShapeProjector::replicatorType()` types none).
  Completeness inside a row is the container gate (`ResolvedForm`): the row shape and every hop above it complete.
  Kdyby builds every row with the one row factory, so a field it adds conditionally is a known (maybe) name, never
  absent, and a name it cannot enumerate opens the row shape; the PHP side reports `$form['rows'][$i]['nope']` as
  certain too. Row adds from outside the factory (`$form['rows'][$i]->addText()`) are the dynamic-offset residual (R3)
  every nested container has. The literal prefix of
  a dynamic name needs no proof: `getComponent()` fails on `rowsX` before it reads the value.
- A row a tag names by a literal (`{input rows-0-name}`, `{formContainer rows-0}`) may be missing where no read creates it,
  as in PHP: the replicator's class does not override `createComponent()` (`MacroSuitability::createsRows()`). It is a
  component held on some paths only, so the same checks and reads prove it. A dynamic name is not asked.
- A literal leaf that is a row carries the own child of a similar name (`ComponentIdentity::getSimilarOwnChild()`,
  Levenshtein at most 2, case-insensitive, below the child's length, the nearest first). `{input rows-addX}` beside the
  own child `add` is a true `containerAsControl` (Kdyby creates the row `addX`), worded `Component 'rows.addX' on form
  'form' is a row of the replicator 'rows', not a control; the replicator's own child 'add' has a similar name (…).`,
  when every linked renderer's form names the same child; otherwise the plain message.
- **A component handed in as a value** is judged by its type (`FormMacroValueRule`, per template node): every generation
  of the forms bridge takes an object as the component itself (Latte 2's `is_object($ʟ_tmp = …) ? $ʟ_tmp :`,
  `Runtime::item()`, the 3.3 runtime's `get()`), so a value PHPStan proves a `Nette\Forms\Container` or a `BaseControl`
  is asked of `MacroSuitability` like a named reference: `{input $row}` on a row container, `{formContainer
  $row['name']}` on a text input and `{label $row['remove'] /}` on a submit button are certain runtime failures,
  reported under the named macros' identifiers. The macro is read off the lexical references with a whole value
  on the call's line; a line holding references of several macros, or following a whole-value `{label}` (Latte 2), is
  skipped.

So inside `{foreach $form['rows']->getContainers() as $id => $row}`, `{formContainer rows-{$id}}{input nmae}` is
`'rows.*.nmae'` absent, `{formContainer rowsX-{$id}}` is `'rowsX.*'` absent, `{formContainer meta-{$id}}` on a plain
container is silent, and `rows-{$key}` over `['a', 'b']` is silent (a constant may name an own child).

## The certainty gate (absence)

Absence is reported only against a form whose shape is closed: one where the Forms analysis enumerated every component
the builders add. A form is open, and a name it does not list only possibly absent with the opening reasons in the tip,
when a build step could not be enumerated (a computed name, an unfollowed builder call, an extension `add*` method, a
container handed off by reference, an unproven rebind) or the component may be mutated from outside its builder
([the mutation surface](#the-mutation-surface)).

- **An empty shape with no reason is a proof**: the trace read every statement creating the form, its constructor
  included, and saw no add and no unread call receiving it before the render, so `{input x}` on `return new AppForm();`,
  on a constructor that only configures the form, on a helper adding nothing and on a generated factory's `create()` is
  `noSuchComponent`. An empty interior the trace did not see into always has a reason: `addComponent($factory->create(),
  'box')` of an unread factory records `unresolved_origin`, a form handed to an unread call or built by a constructor
  calling unread code `unfollowed_call`, a bail-out `trace_budget` (`FormMacroEmptyFormSpawnTest` both ways, the
  `Empty` and `AbstractEmpty` rows of `FormMacroVerdictMatrixSpawnTest`). Reporting on an empty form also shows where
  the analysis wrongly believes a shape empty. A bare `new Nette\Application\UI\Form()` is
  checked like a subclass: the traced shapes read vendor's constructor as adding nothing.
- **The gate applies at every hop** and completeness accumulates downwards: an open root may hide components of any
  child, so a reference inside a closed container under an open root is possibly absent with the root's reasons.
  Membership works the other way: a name an incomplete shape lists is there, never reported absent.
- **Presence and name-knowledge are independent.** A conditionally added field (`if (…) $form->addCheckbox('promote')`)
  is in the shape and its reference is silent; a conditionally built form (`foreach ($names as $n) $form->addText($n)`)
  cannot be enumerated and a name it lacks is `possiblyNoSuchComponent` (`dynamic_name`).
- **A conditionally added container follows PHPStan's nested offset on an array shape** (`$a['known']['missing']` on
  `array{known?: array{name: string}}` is a certain "does not exist", probed on PHPStan 2.4.0): `{formContainer
  address}{input nope}` on a conditionally added closed `address` is `noSuchComponent`, a control it holds named by
  `{formContainer}` is `controlAsContainer`, the container's own possible absence is not reported. A name inside a
  `{formContainer}` the form lacks is the container reference's finding alone (`{formContainer missing}{input name}`
  reports `missing` once). With several renderers each form is judged where the chain stays in it: a form the chain
  provably leaves is not asked below, a form it possibly leaves (an open shape lacking the container) makes the finding
  below possible with its reasons, and with no form left nothing is reported. A hop through a container or replicator
  only some paths attach is followed for the verdicts (the typing keeps the bare container there). The PHPStan
  behaviour matched: a missing outer key of a sealed shape is one `offsetAccess.notFound` with nothing nested; an
  unsealed outer reports an unknown key as "might not exist" and nothing nested, a known key's missing inner key
  certainly; an unsealed inner reports "might not exist" for the inner key and nothing deeper.
- **The multi-renderer rule**: a name is absent only when absent from every linked renderer's form. A name one form
  holds and another lacks is the shared-partial pattern, indistinguishable from a bug, so it is possibly absent, the tip
  naming both sides; renaming `email` in one of five forms rendering a partial makes `{input email}` possibly absent. One
  unresolvable renderer (a builder the walk cannot follow, a component a parent adds, a class that does not exist)
  makes the whole site possible, not merely its share: it may render the template with a form of its own, so the
  resolved forms are a subset.
- **An abstract renderer**: a template an abstract control renders is linked to the abstract class and each concrete
  subclass inheriting the render, and every one must resolve the form; the abstract class's form follows the Forms
  area's abstract owner rules ([forms.md](forms.md)). Open project: the form is open for an unscanned subclass
  (`UnknownReason::SUBCLASS`), so no name is certainly absent; a builder of its own still identifies its components, so
  the type checks fire; an abstract factory (declared, required by an interface or a trait) is only what it declares,
  an empty shape opened by `subclass` and `unfollowed_call`. Closed project: the form is the join of the concrete
  subclasses' forms, closed where every one is, whatever the abstract factory declares; a subclass proven to build an
  empty form is a closed form; a subclass giving no form (`new TextInput()`) is not resolved, so what the others prove
  is possible. `FormMacroVerdictMatrixSpawnTest` pins every macro in both scopes on each of these renderers (a concrete
  control, a presenter, a form a factory class builds included), both project types, with every possibly tip.

## The identity gate (kind)

Three diagnostics ask whether the component a resolved name names can answer the macro. Every verdict is read off
vendor's compiled output, which makes it definite rather than stylistic. The three generations (Latte 2 `FormMacros`,
Latte 3 `FormsExtension` with nette/forms 3.1.7–3.2, nette/forms 3.3's `FormsExtension`) differ only in how they reach
the control (`<X>` = `end($formsStack)[X]`, `Runtime::item(X, $this->global)`, `$this->global->forms->get(X)`), which
the pipeline reduces to `Helpers::formField(X)`:

| Macro | compiles to | needs |
|---|---|---|
| `{input X}` | `<X>->getControl()` (`->getControlPart(…)` with a part; with attributes `->addAttributes([…])` follows, on nette/forms 3.3.2 onto `forms->getControlElement(X)`, the read reduced to `Helpers::formInput(X[, part])`) | a control |
| `{label X}` / `n:label` | `if ($l = <X>->getLabel()) echo $l` (Latte 3: `($ʟ_label = <X>->getLabel())?->startTag()`; nette/forms 3.3.2 `forms->getLabelElement(X)` for a paired label or one with attributes, a paired label reduced to `$latteLabel = Helpers::formLabel(X)`) | a control that renders a label |
| `{inputError X}` | `<X>->getError()` | a control |
| `<el n:name="X">` | `<X>->getControlPart()->attributes()` | a control |
| `{formContainer X}` / `n:formContainer` | pushes X on `$formsStack` (3.3: `forms->begin(forms->get(X, Container::class))`); references under it offset it | a container |

- `Nette\Forms\Container` declares none of the four control methods and its `__call()` falls to `Nette\SmartObject`'s
  strict one, so a control macro on a container is a runtime error. `BaseControl` is no `ArrayAccess`, so the first
  reference inside a `{formContainer}` naming a control fatals; an empty `{formContainer}` body on a control is inert
  but reported, as scoping inner references is the macro's only purpose.
- **The labelless set is a `getLabel()` question, not an ancestry one**: `Button::getLabel()` and
  `HiddenField::getLabel()` are overrides returning `null` ("Bypasses label generation"), so `{label send}` on a submit
  button renders nothing. Their subclasses inherit it (`SubmitButton`, `ImageButton`, `CsrfProtection`, a first-party
  `CustomSendButton extends SubmitButton`); a subclass overriding `getLabel()` again has its label back and is never
  reported: the check asks which class declares the method. `Checkbox`, `RadioList`, `CheckboxList` declare their own.
- **The gate differs from absence**: kind needs no complete name set, only that a listed name still means what it says.
  No unenumerated add can change that (`Container::addComponent()` throws on a duplicate name); a step that lost a name
  can: `UnknownReason::LOST_FIELD_UNKNOWN_REASONS` (a container pulled out of the form, an aliased form, a first-class
  callable, a dynamic method, an unattributable removal, an unproven rebind), the unresolved-origin reason the Forms
  does-not-exist rule adds inline, and external mutation (a `removeComponent()` from outside the builder is a rebind).
- Shared with absence: a hop through a container not definitely attached is followed; a name two branches attached
  differently (a control and a container) has no knowable kind; an unresolved identity on any linked renderer makes the
  finding possible; a certain mismatch must be the same mismatch on every renderer (otherwise each kind found is its own
  possibly finding); a class recorded only as an interface, or as something that could still be a container, proves
  nothing; a reference inside a check that may name it (below) is exempt.
- Consequences: a form too open to prove absence still answers what its known components are (`$form->addText($dynamic)`
  never reports `{input nope}` but reports `{input someContainer}`), which is where most of the reach comes from; and
  presence is not part of it (a container attached on some paths is a container on every path having it).

## A control held on some paths only

A form tag judges a name as the plain read does: a name every path adds is silent, a name some paths add is
`possiblyNoSuchComponent`, a name no path adds `noSuchComponent`, and a form that is not traced stays not judged. The
table of `ConditionalFormPartsSpawnTest` runs the same factories through every tag, a read in the template and a read
in PHP and compares the certainty. A joined name (`{input box-first}`) is judged at each of its segments.

### What proves the control

A proof is an existence check of the control itself, or of a component under it, enclosing the tag. Two sources:

- **The type of the variable in scope at the tag** (`FormTagCheckCollector` asks the compiled call's scope, so
  `{ifset}`, `n:ifset`, `isset()`, `instanceof`, a checked `getComponent('x', false)`, `&&`, an early branch and the
  `{else}` of a negation are PHPStan's own reading, the one a plain read gets).
- **The enclosing checks as written** (`Latte\Forms\ExistenceProof`), for a tag whose scope the check does not reach:
  a `{block}` or an included template inside `{ifset}`, `{if isset(…)}` or `{if … instanceof X}` is compiled to a method
  of its own. A condition is read only where it is that one check (`ExistenceGuard::checkedBy()`).

A check proves a control only where its expression denotes the same object:

- `$form['x']`, and `$formContainer['x']` in a `{formContainer}`: the form and container open at the tag;
- `$control['form']['x']`, and `$presenter['form']['x']` in a presenter's own template, as a presenter is its own
  `$presenter`: the renderer's child the `{form form}` opened. Another component of the control proves
  nothing, and neither does it for a form given by a value;
- any other variable proves nothing, nor does `$form`, `$formContainer` or `$control` in a template that writes it.

A tag or a read before the tag [proves the component as well](component.md#a-read-already-passed):

- `Postprocess\Eliminator\FormScopes` follows which form and containers are open at each compiled call and whether
  `$form` is that form; `Postprocess\TagReadMarker` marks the call with the expressions that are its container: `$form`,
  `$control['form']` for a form opened by a constant name, each followed by the containers open in it. The call passes the
  component on each of them, so tags and plain reads prove for one another. `$form` is left out where the template writes
  it in a loop or opens a form in another one, `$control` where the template writes it. A tag opening a form forgets what
  was passed on `$form`.
- PHPStan forgets a removed component of the expression it is removed by only. In a body that may remove one
  (`unset()`, `removeComponent()`, a call given `$form` or `$formContainer`) a tag passes the component on the first of
  its expressions alone.
- `FormTagCheckCollector` sends how much of its name each tag finds passed. `TagOrder` and `PassedTags` match it to the
  reference of the same kind, name and line by their order, over every context the template is compiled for; where the
  order does not tell them (the tags of two forms on one line) nothing is passed.
- A tag outside any form (a block, an included template) reads of the form the body is rendered in, whichever it is:
  such tags prove for one another within the body, but nothing for or from a plain read. No proof crosses into a
  `{block}` or an `{include}`: their bodies are methods of their own.
- Tags that name a row prove that row by the expression of its key; `rows` itself is passed by any read of it.

Weaker than a proof is a check that may name the component (`Latte\Forms\ExistenceGuard`): the literal offsets of any
variable end the reference's path, or its path cannot be read (`$form[$dyn]`). It is deliberate defensive markup, so it
hides a component no form holds and one of the wrong kind, never one held on some paths.

**A condition equal to the one a part was added under proves nothing.** `{if $inlineEdit}` in a template of
ublaboo/datagrid repeats the condition of `createComponentFilter()`, evaluated when the form is created, while the
template's variable is read when the grid renders. The grid's `addInlineEdit()`, `setPagination()` and
`setAutoSubmit()` are public and may run between the two, in a handler, `onRender`, a subclass, a package or by a
computed name, which no scan of the analysed code excludes (`DatagridFilterFormSpawnTest`). One evaluation both the
add and the variable derive from would prove it, but the form is created lazily, by a call of its own: proving that
the call and the assignment share the value needs the order of the reads of the component, so no such proof is taken.

### A check of a container

A container checked for existence is one of the containers any path may put under the name, so its children are judged
over those: a child all of them hold is silent, a child some hold is possible, a child none holds is certain where
their contents are known. A branch join keeps the children of a container only one side has as they are there
(`FormShape::joinBranch()`), so a container added together with its children proves them. A container added always and
filled on some paths proves nothing of the filling.

### The tip

`Forms\Shape\ShapeOrigin` travels with a shape: the methods creating the container, and for each name held on some
paths the methods adding it with the condition around the add. It is recorded in the trace as the calls alone
(`ComponentAdds`); `Forms\Tracing\AddConditions` reads the conditions off the syntax when a shape is projected, for the
names held on some paths only. It is no part of a shape's equality, and a stored one is versioned with the shapes.

- `VariantTip` names the methods whose container has the child and those whose has not, or the method adding it to one
  container on some paths.
- `LatteForms\LookAlikeConditions` compares the terms around the tag with those around the add. A term is one operand of
  `&&`, or of a negated `||`; an `{else}`, `{elseif}` and a statement after `if (…) { return …; }` have the negated
  terms of what precedes them. An object checked by its class reads as the object. The template's terms are first
  written as in the renderer (`RendererExpressions`): `$control` is `$this`, a variable the expression every assignment
  of it has. Every term of the add must be among those around the tag.
- The add's condition counts only where it reads no variable but `$this`: a local may be the value the template was
  given, and "evaluated again" would be wrong. A loop, a `switch`, an operator or a closure around the add gives no
  condition. A term on a variable the template writes is dropped.
- The check the tip suggests is the expression the proof above takes, `n:ifset` on an element's `n:name`.

## The mutation surface

The closed verdict rests on one contract: a component whose interior can change from outside its builder is not closed.
The recording layer lives in the Forms registration index. A component counts as mutated from outside when:

1. **A literal-named access is mutated**: any tree-mutating call (`add*`, `addComponent`, `removeComponent`, an offset
   assignment) on `$this['form']`, `$ctrl['form']`, `$this['ctrl']['form']`, `getComponent('form')`.
2. **Through any number of direct local copies** of such an access (`$f = $ctrl['form']; $g = $f; $g->addHidden(…)`),
   closed transitively.
3. **Through a getter hop**: `$this['ctrl']->getForm()->addHidden('late')` names no component, so it is a wildcard
   mutation owned by the accessed control's class: every component of that class is a candidate, no other class.
   An add below a component is one to every component on its path ([forms.md](forms.md#fields-added-from-outside-the-builder)).
4. **By handing a `$this`-rooted access to a callee that provably registers on it**: `$this->decorate($this['ctrl']['form'])`
   counts when some `decorate()` in the analysed universe registers on its parameter 0, directly or by handing it on
   (two-step helper chains resolve, read-only self-recursion terminates). The callee may be a method or a first-party
   function (key `name \0 paramIdx`); its side follows the parameter through local copies.
5. **Inside a literal array argument**: `$this->registerAll([$this['ctrl']['form']])` is unwrapped per element, still
   conditional on the callee position, so a callee registering on the elements (`$forms[0]->add*()`, a `foreach`) counts;
   `addProvider('formsStack', [$this['form']])` does not, `Latte\Engine` being vendor.
6. **By handing it to a property invoked as a method**: `$this->onReload($this['dataGrid'])` where the class declares
   `$onReload` dispatches to whatever a caller subscribed, so it is recorded unconditionally.
7. **Keyed to a class, matching its whole ancestry line**: a fact opens the same component on the subclasses and on the
   ancestors declaring it, never on siblings.

What a precisely readable site adds is also folded into the shape ([forms.md](forms.md)), so `{input user_supplier_id}`
on a form its instantiator extends is present while the form stays open. An offset write of a value that can never be a
component (a scalar, `null`/`true`/`false`, an array literal, a concatenation, a non-object cast) is no mutation:
`Container::offsetSet()` hands its value to `addComponent(IComponent …)`, and the receiver-blind recognizer would
otherwise read a renderer's `$wrappers['form']['container'] = null` as an owner-less mutation of every form named
`form`. A value that may be an object (`= $tag`) stays an owner-less mutation (R3).

**The residuals**, each a way to change a component's interior unseen, the shape a false "does not exist" takes:

| # | Residual | Why | Avoid it by |
|---|---|---|---|
| R1 | A hand-over to a callee whose body the fold never reads: a `vendor/` method, a magic `__call` target, a method reached only through an inheritance chain the syntactic fold cannot resolve | No body means no `paramMutation` fact, and the hand-over is dropped: the one place where "no fact" means "assumed clean". Counting every hand-over into vendor code would cost a large share of the closed pairs and templates on a real project. `Unit\LatteForms\FormPairingTest::testFormHandedToAnUnscannedCalleeKeepsItsGate` pins it | Register the component in a callee the analysis can read, or add the field in the builder |
| R2 | The wildcard's owner needs `createComponent<Name>` to declare a single `IComponent` return type | A missing type, a non-`IComponent` type or a union gives no owner, and a null owner matches every class. It costs reach, not correctness: an over-open shape answers "unresolved" | Declare a concrete component return type on every factory |
| R3 | Dynamic offsets (`$form[$key]->addText('x')`), an access rooted in a local passed as an argument (`$ctrl = $f->create(); $this->decorate($ctrl['form'])`) or hopped through a getter (`$ctrl->getForm()->addText()`) | Nothing at the site names a component or an owner; recording them would treat every array read as a mutation or as a universal wildcard, zero reach | Use a literal name and root the access at `$this` |
| R4 | A two-step array chain: `registerAll(array $forms) { $this->doAll($forms); }` | The parameter side follows an array parameter's elements (by offset, `foreach`, copies) but not the whole array handed on: that would emit a fact for every `foo($arrayParam)` call | Register on the elements in the callee receiving the array |

Vendor code mutating a component directly, not through a first-party hand-over, is the blind spot behind R1: nothing in
`vendor/` is in the folded universe. Detecting a callee's local copy of its parameter and an event-property dispatch
cost nothing measurable: closed templates, closed pairs and present references were byte-identical, down to the sha1 of
the closed-pair name set.

## Invalidation

`LatteFormsRule` is a `Rule<CollectedDataNode>` (as `LatteTemplateGraphRule`): PHPStan runs those in
`AnalyserResultFinalizer` after the result cache is restored and saved, so the join against the discovery store and the
Forms index re-runs on every analysis while the per-template macro scan stays content-addressed on the template source.

- **The guarantee**: removing a control from a builder's method body (no signature change) makes the finding appear on
  the next warm run, identical to a cold one, on a template whose bytes never moved
  (`tests/Integration/LatteForms/LatteFormsBridgeInvalidationTest.php`).
- **Two channels**: the form-macro typing (`FormMacroTypeResolver`) runs inside `FormPairing::trackDependencies()`, so
  the template depends on every file the paired shape was read from and the builder edit re-analyses exactly the builder
  and that template (scenario 31 pins the set); and the rule re-runs at the aggregate stage, also under
  `reuseCollectedDataRuleErrors` (it tracks `RerunValueExtension`). `FormPairing` memoises a (template, form) answer per
  process and replays what the first answer read on every hit, so a template answered from the memo depends on the
  same files. `OpenForms` records every template on the way to the form the same way.
- **Absences the outside adds decide**: a literal name absent from a form open only to first-party adds
  (`ResolvedForm::unresolvedOnlyOutside()`) depends on every file, so `AbsenceJoin` hands it on: the template's own
  analysis (`PendingFormMacroRule`, its pairing reads tracked as dependencies) emits the reference with the question for
  each such form (`PendingFormMacroCollector`: renderer, path, form class, and the classes' profiles), and
  `ComponentAddsJudgementRule` judges it at the end of the run (`FormMacroPendingJudgement`,
  [component.md](component.md#judged-at-the-end-of-the-run)): `noSuchComponent` where nothing may add the name to any of
  the forms, otherwise `possiblyNoSuchComponent` naming the adds (`Code outside the method building the form may add it:
  …`). PHPStan replays that rule's errors while its collected data and recorded values are unchanged, so a warm run
  judges nothing and an add appearing in another file changes the judgement without analysing the template again
  (scenario 32). A value in the name is never absent and asks nothing.
- `WarmRunCostSpawnTest` pins the main process of a warm run: no template compiled or scanned for its macros, no add
  judged, and the classes the rule reflects (and PHPStan parses for the values of a rerun rule) are the paired form
  classes and their ancestors.
- A discovery-link change (a `setFile()`/formula edit re-pointing a renderer) moves the records of both templates, so
  both are re-analysed on the same warm run through their tracked neighbourhood value (scenario 30).
- The bridge adds no whole-cache salt: a comment-only edit to a form file re-analyses that file alone. The suite asserts
  both the freshness rows and an inverse control bounding the re-analysed file count, since a fix buying freshness by
  coarse invalidation would pass the first half alone.

## Typing inside a form scope

The same join types the compiled template:

- `{form x}` / `<form n:name="x">` binds `$form` to the paired form's class carrying its shape, so
  `$form['years']->getItems()` is the checkbox list's method.
- `{input x}`, `{label x}`, `{inputError x}`, `<el n:name="x">`, `<el n:name="x:part">` type the control as the class the
  builder attached instead of `BaseControl`; `{formContainer c}` types the container the same way.
- A part reference (`{input x:$key}`, `{label x:$key /}`, `n:name="x:$key"`) calls the part getter with the key, its
  read written as `Helpers::formFieldPart(X)`; it narrows like `formField()`, and unresolved it is
  `BaseControl&PartAddressableControl`, as the reference states the author expects a choice control. A resolved class
  answers for itself: a text input addressed by part keeps its "invoked with 1 parameter".
- Every rule is one-sided: an unresolvable renderer, two resolved forms for one name, a dynamic name, or two renderers
  attaching different classes under one name keep the wide type. Absence claims are made only for a container proven
  complete at every level; a form or nested container not proven complete is handed out open. A form mutated outside its
  builder, at the root or any nested container, is handed out as its bare class. That bare-object gate is external
  mutation alone; the diagnostics' identity gate also refuses on lost-field reasons, so on such a form a control macro
  stays `BaseControl` while `$form['x']` is still typed from the shape.
- Body-only builder edits reach the template at most one warm run later (the discovery store's lag); signature edits on
  the same run.
- Typing trades findings: the `IComponent`/`BaseControl` floor on manually rendered controls disappears (undefined
  `getItems()`, `getError()`, part getters "invoked with 1 parameter"); vendor docblock imprecision (`getText()` on the
  `Html|string|null` `getLabel()`), provably redundant checks (the `is_object(…) ? … : …` shell of `FormMacros`,
  `n:ifset` guards the shape decides) and genuine defects (a guard around a control the builder does not add) surface instead.

## Forms handed to a template

- **The spelling.** The types of renderer variables are PHPDoc descriptions ([latte.md](latte.md)), and the shape of a
  form has none. A type knowing more than its class (`Support\HandedType`, implemented by `FormShapeType`) is spelled
  `HandedType<Its\Class, '…'>`, the text holding the whole form (`Forms\Type\HandedForm`), and read back by a
  `TypeNodeResolverExtension`. The form travels in the description, not a reference to where it is built: a reader of a
  kept entry needs no question asked and no dependency replayed, and what changes the form changes the description, so
  the templates tracking it are analysed again. The text has no node ids and each different type once; a new field of a
  shape must be written (`HandedFormTest` fails for one that is not).
- **What the value holds.** `$this['edit']` has its shape in the scope. The shape of a local is the one at its read,
  while the template reads the form when it renders, so `Support\HandedValues` (`HandedFormValues`) asks the trace:
  for a local the form there joined with the same form where the body is left (a later `$form->addText()` is possible,
  never certainly missing), for a call its result where the body is left, on the paths that ran it, for `$this->form`
  the property's form. Only a form the body creates is taken; another `Form` is an open one holding nothing
  (`UNRESOLVED_ORIGIN`): `{form $form}` is `formOpaque`, a name read from it possibly missing.
- **Different forms on different paths stay apart.** An assignment on some paths, a ternary, `??`, `?:` and `match`
  (`ChosenValues`), a local or a property holding one of several objects and a call returning one of them give a union
  with a member per form, each with the code it is written as (`HandedType::writtenAs()`). `{input}` judges each member:
  a name in none is missing, one in some is possibly missing, the tip naming the code of both, or that it is there on
  some paths only where the code is the same. A member the trace does not know makes the whole `{form}` `formOpaque`.
  A field added in a condition to one form is present, as in `{form name}`; so is one of a factory returning one of
  several forms.
- **A form known by its class alone is no member beside a shaped one**: the shape answers it is a supertype of its class
  (the union of all dynamic return types must keep it), so a union drops one of the two by their order. `HandedUnion`
  joins the types handed over, giving the plain one an open shape first; for a local joining a component with such a
  form the trace tells (`HandedFormValues::besideUnknown()`).
- **The template is an object of the trace** (`TemplateObject`): what is written to `$this->template`, by a property,
  `add()` or `setParameters()` with literal names, is kept in it, so `$this->template->form->addText()` is followed,
  and rendering the template opens nothing. A form written by a name that is no literal is out of sight. The trace runs
  the handing method alone: where another method of the class or of a subclass takes a value out of the template to change
  it, or hands the template on (`TemplateFormAccess`), the form is open.
- **Renderers.** `RendererVariables` stamps each form with the class handing it over; forms of two renderers stay two
  members of the union, and a form one hands over open makes a name the other has possibly missing. A name outside code may write, or a set of variables that is not known completely, makes the
  form possibly another one (`UNRESOLVED_ORIGIN`): a missing name is only possible. A renderer handing over a form
  the trace does not know makes it `formOpaque`.
- **Declarations.** `{varType Form $form}`, `{parameters Form $form}`, `{templateType}` and a property of a template
  class bound the class and say nothing of the fields, so a form of that class or a subclass does not contradict them:
  the variable keeps the declared class and has the fields of the form handed over
  (`HandedTypeDescriptions::declared()`). A value the declaration does not accept is reported
  ([contradicted declarations](latte.md#contradicted-declarations)) and adds nothing; a member of a declared
  union no value matches stays, without a shape. An include argument decides alone, the renderers' values do not mix
  into it.

## Silence and reach

What is skipped is said by `formOpaque`, except names that are values; `dumpLatteDiscovery()` (are the links there?) and
the Forms shape dumps (is the form closed?) tell why. A wrong discovery-store entry makes its renderer unresolvable,
which turns the site's findings possible or into `formOpaque`: lost checking, never a wrong finding. The store is rebuilt from the configured
universe before every run's first parse, so it is never older than its sources.

The type checks reach further than absence: every reference absence protects is identifiable, plus those blocked only
by reasons that block absence and not identity (identity is blocked by external mutation, an unproven rebind, a
container pulled out of the form, an untraversable hop, an aliased form, a name no shape lists). A site the join gave
up on looks clean, so a consuming application should pin its own reach floor (closed templates, closed pairs, unguarded
references proved present, references the join identifies) over its corpus with `FormPairing`; the last number decays
independently, as a builder losing a component costs identity, not closure. The bridge's value is regression
protection: a renamed field turns a present reference absent, an `addText('x')` turned `addContainer('x')` makes every
`{input x}` a mismatch.

## Known limitations

- A control rendered manually (`$form['x']` in PHP, or a template the discovery store cannot link) is invisible to the
  join; the bridge inherits both areas' resolution limits.
- A form subclass declaring its own `createComponent*` methods would give false positives: the class hop (`$form['sub']`
  through the form's own `createComponentSub()`) is not implemented and would need a reflection dependency.
- Two store records spelling one class with and without a leading backslash would list the renderer twice; the derived
  store is not known to produce such records.
- `<label n:name="X">` is not label-checked: it compiles to `getLabelPart()`, which on a button or hidden field returns
  null and fatals on `->attributes()`, but the collector records `n:name` without its host tag. Recording it needs a
  new collector field and a cache-version bump.
- The recorded class is the builder's, not necessarily the runtime object's: `add*` return types are equal to or wider
  than what is attached, so a subclass adding a method a container lacks, or taking back a label its parent bypassed,
  is reported wrongly (one ignorable error); the label direction is the reachable one and is why the check asks for
  `getLabel()`'s declaring class.
- The typing path gives replicator rows no bridge gate: `$form['items'][0]['x']` reaches the row through
  `FormReplicatorType`, which carries no shape to gate. A dynamic row is not typed: `{formContainer rows-{$id}}` keeps
  `$formContainer` a `Nette\Forms\Container` and its controls `BaseControl`, as the row proof is the aggregate rule's
  join of `FormMacroNameCollector`'s data, which the per-node typing lacks.
- A constant value is not resolved as a row (`{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}` may name an own
  child); its members are not resolved one by one.
- Latte 2 compiles `{label}` without a line comment: a `{label}` with a value in its own name is not checked, nor a
  value given to a macro on the line after a whole-value `{label}`. Latte 3's `rows-$id` is a subtraction (PHPStan's
  `binaryOp.invalid` on the template line, level 2 and up), no name, so the row below it is not checked; it gets no
  bridge finding of its own, which would only add the fix to the same line.
- A block of an `{embed}` is read in the form around the `{embed}`: a form the embedded template opens around the block's
  place is not seen.
- A paired label with a non-literal part (`{label x:$part}…{/label}`) drops the part expression: the
  `Helpers::formLabel()` stand-in takes the control name only.
- nette/forms 3.3 deprecates `CsrfProtection`: a typed read of the `addProtection()` control (`$form['_token_']`) is
  reported by a deprecation rule; that is vendor truth, not a bridge finding.
- Not modelled: unrendered controls (the reverse direction, open-world, would need the care of
  `orisai.nette.latte.orphanTemplate`) and `{formPrint}` (it renders no user-written names).

## For maintainers

- **The classes**: `FormMacroCollector` (per template, content-addressed over the adapter's `FormSite` facts, no PHP
  class consulted), `FormPairing` (the join: discovery store → renderer classes → Forms shapes), `ResolvedForm`
  (`lookup()` for existence, `identify()` for kind), `OpenForms` (the forms open at each site and region, as `OpenedForms`
  of `OpenedForm`s), `ReferenceJudge` (the outcome of one reference over them), `MacroSuitability` (vendor's macro semantics, the only place PHPStan
  reflection is used), `LatteFormsRule`, `FormMacroNameCollector`, `FormMacroValueRule`.
- **The extension points**: the bridge's cross-area reach is a few methods of these services and one collector's data:
  `DiscoveryStore::recordsForTemplate()`; `FormShapes::shapeOf()` and `FormShapeCache::recorder()`; `LatteUniverse`'s
  `files()`, `relativePath()` and `projectRoot()`; `LatteAnalysisCache::rememberContentAddressed()`; `TemplateEdgeIndex`'s
  edges, sites and block origins, `TemplateNeighbourhood::members()` and `ReachingRenderers`; and
  `LatteAnalyzedFileMarkerCollector`'s per-file markers for the reportable template set. The classes it may name, which
  the `LayeringTest` phpat rules allow exactly: Latte `DiscoveryStore`, `ScriptUnit`, `LatteAnalysisCache`,
  `LatteUniverse`, `LatteAnalyzedFileMarkerCollector`, `LatteVersionAdapterAccessor` (the adapter's
  `ExtractedFacts`), `TemplateEdgeIndex`, `TemplateNeighbourhood`, `ReachingRenderers`, `IncludeTarget`, `FormSite`,
  `FormRegion`, `FormOutlet`, `MissingFormCollector`, `ExistenceGuard`, `ControlReference`, `ComponentNameSyntax`, the eliminator's call target
  `Runtime\Helpers`, `TemplatePath`; Forms `FormShapes`, `FormShapeCache`, `FormShape`, `UnknownReason`
  (`LOST_FIELD_UNKNOWN_REASONS`), `FormShapeType`, `FormReplicatorType`, `FormShapeProjector`, `ReturnShapeSupport`,
  `RegisteringMethodName`, and
  for rows `ReplicatorShape` and `ShapePath`; Components `Certainty`, `ComponentPath`. Keep it that way: it keeps both
  areas independently extractable. A new reach is a new extension point, added to the rule deliberately.
- **Cache salt**: the bridge salts its own `LatteAnalysisCache` entries (`LatteFormsCodeVersion`, the digest of every
  area it can load, in `FormMacroCollector`'s node id), so Latte's salt names no bridge directory.
- **The form-macro sites stay in Latte** (`src/Latte/Forms/`): written against each Latte line's tokens and node tree,
  run in the adapter's one traversal beside the declaration and include facts, cached with the Latte 3 compile result,
  pinned by the Latte facts snapshots (`tests/Unit/Latte/Fixtures/__facts__/`). They read nothing of Forms (the name
  syntax is `Component\Shape\ComponentPath`) and no Latte class outside `Latte\Version` reads them (a phpat rule).
- **`ResolvedForm::isClosed()` is a root-level answer**: use `lookup()` as the absence oracle; the rule never calls
  `isClosed()`.
- **`identify()` is not `lookup()` with another return type**: they answer different questions under different gates,
  and merging them costs either soundness or every reference only identity reaches. A consumer needing "does it exist"
  wants `lookup()`, one needing "what is it" `identify()`, treating null as every unresolved answer here.
- **`LOOKUP_UNRESOLVED` blocks, it does not mean absent**: wherever the join accumulates evidence, unresolved stops the
  accumulation; skipping it is exactly the false-positive shape.
- **Acceptance must be mutation-based**: a real project's finding delta is typically 0. Rename a control in a builder
  and the finding must appear; turn one into a container, or point a `{label}` at a button, and the type checks must
  fire. A consuming application's reach floor is the one reach signal without a mutation; treat a drop as a finding,
  not a floor to re-baseline.
