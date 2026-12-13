Maintainer documentation; the user-facing guide is ../README.md.

# Latte + Forms bridge (control names in templates)

`src/LatteForms/` is the one area spanning both the Forms and the Latte extension. It answers two
questions about every control a template names: **does it exist on the form that template renders**,
and — once it does — **is the macro naming it one that component can answer?**

```latte
{form userForm}
	<input n:name="email">      {* fine - the builder adds it *}
	<input n:name="e-mail">     {* Control 'e-mail' does not exist on form 'userForm' (UserControl). *}
	{input address}             {* Component 'address' on form 'userForm' is a container, not a control (UserControl). *}
	{label save}                {* Control 'save' on form 'userForm' is a ...\SubmitButton, which renders no label (UserControl). *}
{/form}
```

Nothing about it is new machinery: the template side reads the Latte extension's discovery store
(*Template-file discovery* in [latte.md](latte.md#template-file-discovery)) for the renderer classes linked
to a `.latte` file, and the form side reads the Forms extension's shape resolver
([forms.md](forms.md)) for what those classes build. The bridge is
the join, and it is a separate area: it depends on both extensions, neither depends on it, and
both stay independently extractable. The form-macro token scan itself lives with the Latte version
adapters (`Latte\Version\Latte2\FormSiteScanner`, value objects `Latte\Forms\FormSite` and
`ControlReference`), because it is written against a Latte version's own tokens; the bridge's
`FormMacroCollector` reads it as `ExtractedFacts::getFormSites()`.

The check has **two levels**, like PHPStan's own offset checks. It reports a name as absent only when it can prove it
absent on every form that may render the template; where some form is open, or lacks the name while another holds it,
it reports the name as possibly absent, the tip naming why (owner's ruling of 2026-12-13, design-rulings.md). Only a
template no form resolves for is silent. Read *Silence, and what it does not mean* below before you draw any
conclusion from a clean run.

## Enabling it

The bridge has no flag of its own. `ConfigurationGuard::isBridgeEnabled()` answers
`orisai.nette.forms.enabled && orisai.nette.latte.enabled`, and both `LatteFormsRule` and
`FormMacroTypeResolver` additionally require `isLatteDiscoveryEnabled()`:

| Parameter | Library default | Why the bridge needs it |
|---|---|---|
| `orisai.nette.forms.enabled` | `true` | the shapes the join reads come from the Forms index |
| `orisai.nette.latte.enabled` | `false` | without it no `.latte` file is analysed, so there is no reportable template set |
| `orisai.nette.latte.discovery.enabled` | `true` | the store holds the template → renderer links the join starts from |

```neon
parameters:
	fileExtensions: [php, latte]
	orisai:
		nette:
			latte:
				enabled: true
```

Both services are registered either way — the aggregate-rule discipline the Latte extension keeps —
but return before they read the store, scan a template or resolve a shape, so analysis output with
any of the three off is byte-identical to the bridge being absent.

## The diagnostics

| Identifier | Meaning | Reported at | Example message |
|---|---|---|---|
| `orisai.nette.latteForms.unknownControl` | the referenced control is absent from **every** linked renderer's form | the reference's own `.latte` line | `Control 'nope' does not exist on form 'simpleForm' (X).` |
| `orisai.nette.latteForms.unknownForm` | `{form X}` names a component every linked renderer resolved, and none of them resolved to a form | the `{form}` opener's line | `Component 'grid' is not a form (X).` |
| `orisai.nette.latteForms.containerAsControl` | `{input}` / `{label}` / `{inputError}` / `n:name` names a **container** (or a replicator) | the reference's line | `Component 'address' on form 'userForm' is a container, not a control (X).` |
| `orisai.nette.latteForms.controlAsContainer` | `{formContainer}` / `n:formContainer` names a **control** | the reference's line | `Component 'email' on form 'userForm' is a control, not a container (X).` |
| `orisai.nette.latteForms.labellessControl` | `{label}` / `n:label` names a control whose `getLabel()` is vendor's label-bypassing one | the reference's line | `Control 'save' on form 'userForm' is a Nette\Forms\Controls\SubmitButton, which renders no label (X).` |
| `orisai.nette.latteForms.possiblyUnknownControl` | no resolved form is known to hold the name, and some form is open or not resolved, or holds it while another lacks it | the reference's line | `Control 'nope' may not exist on form 'simpleForm' (X, Y).` |
| `orisai.nette.latteForms.possiblyContainerAsControl` | `containerAsControl` on some resolved form, not proven on all | the reference's line | `Component 'address' on form 'userForm' may be a container, not a control (X, Y).` |
| `orisai.nette.latteForms.possiblyControlAsContainer` | `controlAsContainer` on some resolved form, not proven on all | the reference's line | `Component 'email' on form 'userForm' may be a control, not a container (X, Y).` |
| `orisai.nette.latteForms.possiblyLabellessControl` | `labellessControl` on some resolved form, not proven on all | the reference's line | `Control 'save' on form 'userForm' may be a Nette\Forms\Controls\SubmitButton, which renders no label (X, Y).` |

A possibly finding carries a tip naming the evidence, form by form, in the sentences of the forms findings: `It exists
on the form of Y.` / `It fits the macro on the form of Y.` / `Its kind on the form of Y is not known.`, `It is missing on
the form of X.`, `It does not fit the macro on the form of Y either.`, `The form of Y opened by: subclass,
unfollowed_call.` (the `UnknownReason` codes the Forms extension prints, outside reasons and the subclass of an open
project included) and `The form of Y is not resolved.` A name is never certain and possibly at once: a reference gets
at most one finding, the type one when some form contradicts the macro, its tip then also naming the forms lacking the
name. A possibly type finding needs real evidence: a form on which the name IS of the other kind. A name no form
identifies, or one only open forms may hold, is at most possibly absent.

All nine are ordinary, ignorable and baselinable, and all are reported on the `.latte` file and line —
never on the PHP builder. The macro a `containerAsControl` or `controlAsContainer` finding names is typed as PHPStan's error type
(`FormMacroTypeResolver::isUnfitAt()`), from the rule's own per-reference verdict (`MacroVerdict::of()`: a guarded or
nameless reference and a pending absence have none), so PHPStan adds nothing on it and an error type never stands
without the finding (`LatteFormsRuleTest::testAnUnfitMacrosErrorTypeAgreesWithTheRulesFinding`, Latte 2 and 3). `X` is the linked renderer class list, sorted and comma-separated; a
template rendered by three classes names all three.

The last three are the **type-aware** half, and they check a different property under a different
gate: see *Is the macro right for the component* below.

A nested reference prints its full path with dots, a value in it (a replicator row) as `*`:
`Control 'address.street' does not exist on form 'userForm' (UserControl).`,
`Control 'rows.*.nmae' does not exist on form 'orderForm' (OrderControl).`

The three type-aware identifiers are reported for a component handed to a macro as a value too (`{input $row}`):
`Component App\RowContainer given to a form macro is a container, not a control.` — see *Dynamic names and
replicator rows*.

`unknownForm` says *is not a form*, never *does not exist*. A component the analyser could not
resolve is a question it could not answer, not a missing component — see *One unresolvable renderer
silences the whole site* below. A `{form X}` naming a component no renderer holds is reported by neither this
bridge nor the component–Latte one ([component.md](component.md#reads-in-templates)): the nested `{form scope X}` of
nette/forms 3.3 compiles to the same read and reads a container of the outer form.

## What counts as a form scope, and what counts as a reference

**Openers** — `{form X}`, `{formContext X}` and `<form n:name="X">` all open a form scope. `n:name`
on any other element is a control *reference*, not an opener; the two are told apart by tag.

**References** — `{input X}`, `{label X}` / `n:label="X"`, `{inputError X}`, `<el n:name="X">` and
`{formContainer X}` / `n:formContainer="X"`. All of them are the same runtime read
(`Container::getComponent()`), so all of them are checked the same way.

**Nesting composes, and it composes the way vendor does.** A reference's full path is the lexical
`{formContainer}` chain it sits inside, followed by the `-` segments Nette's own
`Container::getComponent()` explodes out of the macro argument. `{formContainer address}{input
address-street}` therefore resolves `address` → `address` → `street`, exactly as at runtime — there
is no de-duplication between the two sources.

nette/forms 3.3's `{form scope X}` inside a `{form}` is the enclosing form's container `X`
(`forms->isNested()`), so it is a container reference and a container scope like `{formContainer X}`; at the top
level it is the form component `X`, as `{form X}` is.

**Skip, never guess**, at the granularity where the uncertainty lives:

- `{form $var}` — that scope is skipped; its siblings are still checked.
- `{formContainer $var}`, `{input $var}`, `{input rows-{$id}}` — a value in a name is resolved only as a replicator row
  (*Dynamic names and replicator rows* below); anywhere else that reference, and every reference below such a
  container, is skipped.
- A template linked to no renderer is skipped.
- A template no renderer resolves a form for is skipped.

## Dynamic names and replicator rows

A macro argument is a **name pattern**: the literal name, or a name with values in it. A value — an interpolation
(`rows-{$id}`, `"rows-$id"`, Latte 2's bare `rows-$id`) or a whole argument that is a value (`{formContainer $id}`,
`{input $row['name']}`) — is the segment `*` (`ComponentNameSyntax::DYNAMIC_SEGMENT`), and the reference records the
line and pattern of every macro whose value is in its full path (`ControlReference::getDynamicNames()`), its own and
those of the `{formContainer}` frames around it. Container paths are split into segments, so `{formContainer
a-rows-{$id}-inner}{input x}` is the path `a`, `rows`, `*`, `inner`. An argument that is no name pattern — a call, a
single-quoted `'rows-$id'`, Latte 3's subtraction — is a null name as before, and the frame it opens drops every
reference below it.

What a value is, only the compiled template knows: the eliminator leaves every reference as a `Helpers` call whose
argument is the name, so `{formContainer rows-{$id}}` is `Helpers::formContainer("rows-{$id}")`.
`FormMacroNameCollector` records, per template line and name pattern, whether every value is a **row key** — an int,
or a string with no constant value, what `$replicator[$key]` reads a row by in PHP. An object is a component handed
in, a constant string may name an own child of the replicator, and a value of unknown type is neither proven, so
none of them is a row key. `LatteFormsRule` joins the two: a reference's dynamic segments are proven rows when every
call with each of its (line, pattern) pairs proves its values row keys. The pattern is part of the key because Latte 2
compiles `{label}` without a line comment, so its call carries the next macro's line.

`ResolvedForm::lookup()` and `identify()` walk a replicator like a container, with one decision after it
(`rowAfter()`): a proven `*`, a decimal name or a valid name the closed own children lack is a **row** (the
replicator row rule of 2026-11-27), and the walk continues in the row shape; a name the own children hold is that own
child. A `*` anywhere else, or one not proven, is unresolved. A row of a class the analysis did not resolve is not
followed (`FormShapeProjector::replicatorType()` types none). Completeness inside a row is the container gate: the
row shape complete and every hop above it complete, so a factory adding a control under a computed name opens the
row, and a conditionally added row field is present. A literal leaf that is a row carries the own child of a similar name
(`ComponentIdentity::getSimilarOwnChild()`, Levenshtein at most 2 and below the child's length), and
`containerAsControl` then says the name is a row of the replicator and names that child, when every linked
renderer's form names the same one (coordinator's default, [design-rulings.md](design-rulings.md)).

```latte
{form form}
	{foreach $form['rows']->getContainers() as $id => $row}
		{formContainer rows-{$id}}
			{input nmae}             {* Control 'rows.*.nmae' does not exist on form 'form' (X). *}
			{label remove /}         {* Control 'rows.*.remove' on form 'form' is a ...\SubmitButton, which renders no label (X). *}
		{/formContainer}
		{formContainer rowsX-{$id}}  {* Control 'rowsX.*' does not exist on form 'form' (X). *}
		{/formContainer}
		{formContainer meta-{$id}}   {* silent: meta is a container, not a replicator *}
		{/formContainer}
	{/foreach}
	{foreach ['a', 'b'] as $key}
		{formContainer rows-{$key}}  {* silent: a constant may name an own child *}
		{/formContainer}
	{/foreach}
{/form}
```

The literal prefix of a dynamic name needs no proof: `getComponent()` fails on `rowsX` before it reads the value.

A component handed in as a value is judged by its type instead (`FormMacroValueRule`, per template node): every
generation of the forms bridge takes an object as the component itself (Latte 2's `is_object($ʟ_tmp = …) ? $ʟ_tmp :`,
`Runtime::item()` and the 3.3 runtime's `get()`), so a value PHPStan proves a `Nette\Forms\Container` or a
`BaseControl` is asked of `MacroSuitability` like a named reference. The macro is read off the lexical references
with a whole value on the call's line; a line holding references of several macros, or following a whole-value
`{label}` (the Latte 2 line), is skipped.

## Silence, and what it does not mean

This is the section to read before treating a clean run as a clean codebase. **Three properties of
the design are honest limits, not bugs:**

**1. One unresolvable renderer makes the WHOLE site possible, not merely its own share.** The certain identifiers
require that *every* linked renderer resolved the named component. If a template is linked to three
renderer classes and one of them does not resolve `userForm` — the builder is a `createComponent*`
the walk cannot follow, the component is added by a parent, the class does not exist any more — then
what the two resolved forms prove is reported as possibly, the tip naming the third as not resolved. This is
deliberate: that renderer may render this template with a form of its own, so the forms that did resolve are a subset,
and a name absent from a subset is not proven absent. A template on which NO renderer resolves the form is skipped.

**2. Silence is indistinguishable from clean.** There is no "this site was skipped" signal, no
counter, no advisory identifier. A template with no findings may be fully checked and correct, or it
may be a template no linked renderer resolves a form for. Nothing in the output tells the two apart.
If you need to know which one you are looking at, the answer has to come from
`dumpLatteDiscovery()` (are the links there?) and the Forms extension's own shape dumps (is the form
closed?), not from the absence of an error.

**3. A wrong discovery-store entry costs detection, silently.** The derived store
(`orisai.nette.latte.discovery.storePath`) links templates to renderer classes. An entry naming a class that
no longer exists, or a link that should never have been written, makes that class unresolvable —
which by rule 1 turns the site's findings possible, or silences it when it was the only renderer, rather than
mis-reporting it. That is the right direction to
fail in, but it means a bad link shows up as *lost checking*, never as a wrong finding, and never as
a message. Store DRIFT is no longer among the ways to get one: the store is rebuilt from the
configured universe before every run's first parse, so it can never be older than the sources it
describes.

### The multi-renderer rule

A name is reported as absent only when it is absent from **every** linked renderer's form. A name valid in at
least one linked form and missing on another is the shared-partial pattern the analysis cannot distinguish from a bug,
so it is possibly absent, the tip naming the forms that hold it and those that lack it. The same holds for the kind: a
mismatch on some form, the macro fitting another, is a possibly type finding.

Rename `email` to `mail` in one of five forms that render the same partial, and `{input email}` is possibly absent,
missing on the form of the renamed one. A partial guarding the reference (`n:ifset`) stays silent.

### The certainty gate

The bridge reports "absent" only against a form whose shape is **CLOSED** — one where the Forms
analyser enumerated *every* component the builders add. A form is not closed, and a name it does not list is only
possibly absent, the tip naming the reasons that opened it, when any of these hold:

- **Any build step could not be enumerated.** A component added under a computed name, a builder
  call the walk could not follow, an extension `add*` method, a container handed off by reference, a
  rebind it could not prove — each is recorded as an unknown reason, and any one of them means the
  set of names is not known to be complete.
- **The component may be mutated from outside its builder** — see *The mutation surface* below.

An **empty** shape with no reason is a proof, not a gap (OWNER-CONFIRMED 2026-12-13, design-rulings.md): the trace read
every statement creating the form, its constructor included, saw no add and no unread call receiving it before the
render, so `{input x}` on `return new AppForm();`, on a constructor that only configures the form, on a builder helper
that adds nothing and on a generated factory's `create()` is `unknownControl`. An empty interior the trace did not see
into is never reasonless: `addComponent($factory->create(), 'box')` of a factory it does not read records the container
with `unresolved_origin`, a form handed to an unread call or built by a constructor calling what the trace does not read
with `unfollowed_call`, and a name inside it is `possiblyUnknownControl` with that reason (`FormMacroEmptyFormSpawnTest`
pins both).

The gate is re-applied at **every hop** of a nested path, and completeness accumulates downwards: an
open root can hide components of any child below it, so a reference inside a closed container under
an open root is possibly absent, the root's reasons in the tip. Membership works the other way — a name an
*incomplete* shape does list really is there, so such a reference is never reported absent.

**A conditionally-built form is not checked. A conditionally-added field is not a finding.** These
are two different things and the distinction matters in practice:

```php
// conditionally ADDED field - the name IS in the shape, the reference is silent
if ($this->user->isAdmin()) {
	$form->addCheckbox('promote');
}

// conditionally BUILT form - the walk cannot enumerate the names, a name it lacks is possibly absent
foreach ($this->fieldNames as $name) {
	$form->addText($name);
}
```

Presence and name-knowledge are independent axes. The first form is fully checked and `{input
promote}` resolves as present; on the second a name the walk did not read is `possiblyUnknownControl`
(`dynamic_name`).

The same conditionality applied to a **container** costs nothing either. A nested name follows PHPStan's nested offset
on an array shape (owner's ruling of 2026-12-13, probed on PHPStan 2.4.0): a container the analyser only knows *may* be
there holds what its shape says where it is there, as an optional key does (`$a['known']['missing']` on
`array{known?: array{name: string}}` is a certain "does not exist" for `missing`), so `{formContainer address}{input
nope}` on a conditionally added closed `address` is `unknownControl`, and a control it holds named by
`{formContainer}` is `controlAsContainer`. The container's own possible absence is not reported. A name inside a
`{formContainer}` the form lacks is the container reference's finding alone, as PHPStan reports the outer offset of
`$a['missing']['name']` and nothing nested: `{formContainer missing}{input name}` reports `missing` once. On a form of
several renderers each form is judged where the chain stays in it: a form the chain provably leaves is not asked
about the name below, a form it possibly leaves (an open shape lacking the container) makes the finding below
possible and adds its reasons, and with no form left to ask nothing is reported.

A bare `new Nette\Application\UI\Form()` is checked like a form subclass: the traced shapes read
vendor's constructor as adding nothing.

**An abstract renderer.** A template an abstract control renders is linked to the abstract class and
to each concrete subclass inheriting the render, and every one of them must resolve the form. The
abstract class's form follows the Forms extension's abstract owner rules ([forms.md](forms.md),
design-rulings.md of 2026-12-08 and 2026-12-13):

- **Open project:** the abstract class's form is open for a subclass the analysis does not scan
  (`UnknownReason::SUBCLASS`), so no name is ever certainly absent: a name none of the forms holds is
  `possiblyUnknownControl`, the tip naming `subclass`. A builder of its own still identifies its
  components, so the type checks fire; an abstract factory (declared, required by an interface or a
  trait) is only what it declares, an empty shape opened by `subclass` and `unfollowed_call`, so a mismatch a
  subclass's form proves is possibly.
- **Closed project:** the form is the join of the concrete subclasses' forms, closed where every one
  of them gives a closed form, so a name absent from all of them is reported, whatever the abstract
  factory declares (`AppForm` or `IComponent`); a subclass proven to build an empty form is one such closed form. A
  subclass giving no form (`new TextInput()`) is not resolved, so what the others prove is possibly (follow-ups.md).
  A name one subclass holds and another lacks is possibly absent, the tip naming both.

`FormMacroVerdictMatrixSpawnTest` pins every macro in both scopes on each of these renderers, a
concrete control, a presenter and a form a factory class builds included, in both project types, with the tip of
every possibly finding.

## Is the macro right for the component

Three diagnostics, one question: the name resolves, but can the component it names answer the macro
that named it? Every verdict is read off **vendor's own compiled output**, which is what makes each
of them definite rather than stylistic. The three generations of the bridge — Latte 2 `FormMacros`,
Latte 3 `FormsExtension` with nette/forms 3.1.7–3.2 and nette/forms 3.3's `FormsExtension` — differ
only in how they reach the control: `<X>` below is `end($formsStack)[X]`,
`Runtime::item(X, $this->global)` or `$this->global->forms->get(X)` respectively, and the pipeline
reduces all three to the same `Helpers::formField(X)`:

| Macro | compiles to | so it needs |
|---|---|---|
| `{input X}` | `<X>->getControl()` (`->getControlPart(…)` with a `:`-part; with attributes `->addAttributes([…])` follows, on nette/forms 3.3.2 onto `forms->getControlElement(X)`, and the control read reduces to `Helpers::formInput(X[, part])`) | a control |
| `{label X}` / `n:label` | `if ($l = <X>->getLabel()) echo $l` (Latte 3: `($ʟ_label = <X>->getLabel())?->startTag()`, nette/forms 3.3.2 `forms->getLabelElement(X)` for a paired label or one with attributes; a paired label reduces to `$latteLabel = Helpers::formLabel(X)`) | a control **that renders a label** |
| `{inputError X}` | `<X>->getError()` | a control |
| `<el n:name="X">` | `<X>->getControlPart()->attributes()` | a control |
| `{formContainer X}` / `n:formContainer` | pushes X on `$formsStack` (3.3: `forms->begin(forms->get(X, Container::class))`); every reference under it offsets it | a container |

`Nette\Forms\Container` declares none of those four control methods, and its `__call()` falls through
to `Nette\SmartObject`'s strict one — so a control macro on a container is a runtime error, not a
no-op. In the other direction `Nette\Forms\Controls\BaseControl` is no `ArrayAccess`, so the first
reference inside a `{formContainer}` that names a control fatals; a `{formContainer}` body with no
reference in it is inert markup, and is reported anyway, because scoping inner references is the only
thing the macro does.

**The labelless set is exactly two vendor hierarchies**, and it is a `getLabel()` question rather than
an ancestry one. `Nette\Forms\Controls\Button::getLabel()` and
`Nette\Forms\Controls\HiddenField::getLabel()` are overrides whose whole body is `return null`,
commented *"Bypasses label generation"* — so `{label send}` on a submit button renders **nothing at
all** (`<label n:name="send">` is worse: it calls `->attributes()` on that null and fatals, but the
collector does not record the host tag, so that spelling is not checked — see *Known limitations*).
Their subclasses inherit it, `SubmitButton`, `ImageButton` and `CsrfProtection` included, and an
application's own `CustomSendButton extends SubmitButton` with them. A subclass that **overrides `getLabel()`
again** has its label back and is never reported: the check asks which class *declares* the method,
not which classes it descends from. `Checkbox`, `RadioList` and `CheckboxList` declare their own and
are never in the set.

### The identity gate — a different gate from the certainty one

The absence check needs a **complete name set**: one unenumerated build step and a missing name proves
nothing. The type checks need something weaker and different — that a name the shape *does* list still
means what it says. No amount of unenumerated **adding** can change that, because
`Container::addComponent()` throws on a duplicate name, so a build step the walk could not read cannot
rebind a name the walk did read. What *can* is a step that **lost** one, and the Forms extension
already names that set: `UnknownReason::LOST_FIELD_UNKNOWN_REASONS` (a container pulled out of the
form, an aliased form, a first-class callable, a dynamic method, an
unattributable removal, an unproven rebind), plus the unresolved-origin reason its own does-not-exist
rule adds inline — together with the **external mutation** the same index answers, because a
`removeComponent()` reaching in from outside the builder is a rebind like any other.

Everything else is unchanged and shared with the absence check: a hop through a container that is not
definitely attached is followed, as for absence, a name two branches attached *differently* (a control
on one path, a container on the other) has no knowable kind, an UNRESOLVED identity on **any** linked
renderer makes the reference's finding possible, a certain mismatch must be the **same** mismatch on every linked
renderer (otherwise each kind found on some renderer is its own possibly finding), and a class the analyser did not
record — or recorded only as an interface, or as something
that could still be a container — proves nothing. Guarded references (`n:ifset`) are exempt here too.

Two consequences worth stating:

- **A form too open to prove absence in still answers what its known components are.** A builder with
  a `$form->addText($dynamic)` in it can never report `{input nope}`, and still reports
  `{input someContainer}`. That is where most of the extra reach comes from.
- **Presence is not part of it.** A container the builder only *sometimes* attaches is still a
  container on every path that has it, and `{input}` can address it on none of them.

### Guarded references (`n:ifset`)

A reference wrapped in an existence check is never reported:

```latte
{form uploadForm}
	<input n:name="files_submit" n:ifset="$form['files_submit']">
{/form}
```

`offsetExists()` throws for nobody, so this is deliberate defensive markup, and reporting it would
be noise. `n:ifset="$form['x']"` and `{ifset $form['x']}` both count. Three rules:

- A guard covers a reference when its literal offset chain is a **suffix** of the reference's full
  path — `{ifset $form['x']}` covers `{input x}`, and inside `{formContainer c}` a check on
  `$x['street']` covers `c-street`. A guard naming a *different* component covers nothing.
- An expression that is not a variable-with-offset (`{ifset $var}`, `n:ifset="$item->x"`) is not a
  component check and guards nothing.
- A component check whose path cannot be read (`$form[$dyn]`, a compound condition) suppresses
  **everything it encloses** — the conservative fallback.

`n:ifset` marks the references of its own element retroactively as well as prospectively, because
Latte streams `n:name` and `n:ifset` in source order and either may come first.

## The mutation surface

The closed/absent verdict rests on one contract: a component whose interior can be changed from
outside its builder is **not** closed. The recording layer that decides this lives in the Forms
extension's registration index, and this is the positive statement of what it detects.

**A component is treated as mutated from outside its builder when:**

1. **A literal-named access is mutated.** `$this['form']->addText('x')`,
   `$ctrl['form']->addHidden('y')`, `$this['ctrl']['form']->addText('z')`, `getComponent('form')` in
   place of any offset — any tree-mutating call (`add*`, `addComponent`, `removeComponent`, offset
   assignment) on such an access.
2. **Through any number of direct local copies of such an access.** `$f = $ctrl['form']; $g = $f;
   $g->addHidden('late')` — the copy chain is closed transitively.
3. **Through a getter hop off such an access.** `$this['ctrl']->getForm()->addHidden('late')` names
   no component, so it is recorded as a **wildcard** mutation *owned by* the accessed control's
   class: every component of that class is a candidate, no other class is.
4. **By handing a `$this`-rooted access to a callee that provably registers on it.**
   `$this->decorate($this['ctrl']['form'])` counts when some `decorate()` in the analysed universe
   registers on its parameter 0, directly or by handing it on further (the closure resolves two-step
   helper chains and terminates on read-only self-recursion). The callee may be a class method or a
   project-declared **free function** — the key is a bare `name \0 paramIdx`, so both are looked up
   the same way. The callee's own side follows its parameter through **local copies**
   (`function d(Form $f) { $c = $f; $c->addHidden('late'); }` counts) exactly as the access side does.
5. **Inside a literal array argument.** `$this->registerAll([$this['ctrl']['form']])` is unwrapped
   element by element, still conditional on the same callee position — so a callee that registers on
   the array's elements (`$forms[0]->add*()`, `foreach ($forms as $f) $f->add*()`) counts, while an
   `addProvider('formsStack', [$this['form']])` call does not, because `Latte\Engine` is
   vendor and no body of it is ever read.
6. **By handing it to a PROPERTY invoked as a method.** `$this->onReload($this['dataGrid'])` where
   the class declares `$onReload` dispatches to whatever a caller subscribed, so it is recorded
   **unconditionally** — there is no callee body that could clear it.
7. **Keyed to a class, matching that class's whole ancestry line.** A fact keyed to a class opens the
   same component on its subclasses *and* on the ancestors that declare it — never on siblings.

An access the recording layer sees is what makes a shape **open**: `{input nope}` on it answers
"unresolved" rather than "does not exist". Everything below reads as *non-mutating*, which means a
name the builder does not list is reported **absent**. What a precisely readable site adds is also folded into the
shape itself ([forms.md](forms.md#fields-added-from-outside-the-builder)), so `{input user_supplier_id}` on a form its
instantiator extends answers "present" while the form as a whole stays open.

**An offset write of a value that can never be a component is not a mutation.** `Container::offsetSet()`
hands its value to `addComponent(IComponent …)`, so `$renderer->wrappers['form']['container'] = null`
— a scalar, `null`/`true`/`false`, an array literal, a concatenation or a non-object cast — is an array
write whatever the receiver is. The recognizer is receiver-blind, and before this rule a renderer's
`$wrappers` configuration recorded an owner-less mutation of the components `form`, `label`, `control`,
`pair`, … — one such line opened every form named `form` in a project. A value that *may* be an object
(a variable, a call) still counts, so `$renderer->wrappers['form']['container'] = $tag` remains an
owner-less mutation (R3 below).

### The residuals

All reachable, none theoretical. Each is a way to make a component's interior change without the
recording layer seeing it, which is the shape a false `does not exist` would take. Two earlier
entries are gone because they are now detected: a callee's local copy of its parameter, and an
event-property dispatch.

| # | Residual | Why | Avoid it by |
|---|---|---|---|
| R1 | A hand-over to a callee whose **body the fold never reads** — a `vendor/` method, a magic `__call` target, a method reached only through an inheritance chain the syntactic fold cannot resolve | The callee key is `name \0 paramIdx` and is decided against the bodies the analysed universe actually contains. No body ⇒ no `paramMutation` fact ⇒ the hand-over is dropped. This is the one place where "no fact" means "assumed clean", and it is deliberate: flipping it would make every hand-over into vendor code a mutation, which costs a large share of the closed pairs and closed templates on a real project. `Unit\LatteForms\FormPairingTest::testFormHandedToAnUnscannedCalleeKeepsItsGate` pins the decision | Register the component in a callee the analysis can read, or add the field in the builder |
| R2 | The **wildcard's owner** depends on `createComponent<Name>` having a declared return type that is provably a single `IComponent` | A missing type, a non-`IComponent` type or a union resolves to no owner, and a null owner matches **every** class — one such site can take an owner-scoped mechanism's precision to zero over whatever the analysis actually folds. This one costs REACH, not correctness: the failure is over-flagging, and an over-open shape answers "unresolved", which reports nothing | Declare a concrete component return type on every `createComponent*` |
| R3 | **Dynamic offsets** — `$form[$key]->addText('x')` — and an access **rooted in a local** passed as an argument (`$ctrl = $f->create(); $this->decorate($ctrl['form'])`) or hopped through a getter (`$ctrl->getForm()->addText()`) | Nothing at the site names a component or an owner; recording them would mean treating every ordinary array read as a component mutation, or a universal wildcard, i.e. zero reach | Use a literal name and root the access at `$this` |
| R4 | A **two-step array chain** — `registerAll(array $forms) { $this->doAll($forms); }`, where the registering call is one hop past the array parameter | The parameter side follows an array parameter's ELEMENTS (by offset, by `foreach`, through copies) but does not record the whole array being handed on: that would emit a fact for every `foo($arrayParam)` call in the project, a fold-volume cost with no known instance to justify it | Register on the elements in the callee that receives the array |

Vendor code mutating a component *directly* — not through a hand-over from project code — is the
pre-existing blind spot behind R1: nothing in `vendor/` is in the folded universe at all.

Closing the four residuals this list no longer carries was measured to cost **nothing**: closed
templates, closed pairs and present references were byte-identical before and after, down to the
sha1 of the closed-pair name set.

## Invalidation

The rule runs at PHPStan's **aggregate stage** (a `Rule<CollectedDataNode>`, the placement
`LatteTemplateGraphRule` uses and for the same reason): PHPStan runs those rules in
`AnalyserResultFinalizer` after the result cache is restored *and* saved, so the join against the
discovery store and the Forms index re-runs in full on every analysis, while the per-template macro
scan stays content-addressed on the template source.

**The guarantee, and it holds:** removing a control from a form builder's method body — no signature
change anywhere — makes the finding appear on the next warm run, identical to a cold one, on a
template file whose own bytes never moved. That is the cross-extension body-level edit that once went
silently stale in all three extensions, and it is pinned rather than assumed
(`tests/Integration/LatteForms/LatteFormsBridgeInvalidationTest.php`).

**Two channels deliver it.** The template's form-macro typing (`FormMacroTypeResolver`) runs inside
`FormPairing::trackDependencies()`, so the template depends on every file the paired shape was read
from; the builder edit re-analyses exactly the builder and that template (scenario 31 pins the set). And
the rule itself re-runs at the aggregate stage over cached-plus-fresh collected data on every analysis,
also under `reuseCollectedDataRuleErrors` (it tracks `RerunValueExtension`). `FormPairing` memoises a
(template, form) answer per process and replays what the first answer read on every later hit, so a
second template answered from the memo depends on the same files.

**What the rerun costs.** The rule joins stored facts: the macro sites come from the content-addressed
Latte analysis cache, the shapes from the shape store, the links from the discovery store. It judges no
adds. A literal name absent from a form open only to first-party adds (`ResolvedForm::unresolvedOnlyOutside()`)
depends on the adds of every file, so `AbsenceJoin` hands it on: the template's own analysis
(`PendingFormMacroRule`, its pairing reads tracked as dependencies of the template, as for the macro typing)
emits the reference with the question for each such form (`PendingFormMacroCollector`: the renderer, the
path of the name on it, the form's class) and the profiles of those classes, and
`ComponentAddsJudgementRule` judges it at the end of the run with the other reads pending on the adds
(`FormMacroPendingJudgement`): `unknownControl` where nothing may add the name to any of the forms,
`possiblyUnknownControl` naming the first-party adds that may (`Code outside the method building the form may add
it: …`) otherwise. That
rule's errors are replayed by PHPStan while the collected data it reads (the pending entries, the typed adds
of every file) and the values it recorded are unchanged, so a warm run judges nothing, and an add appearing
in another file changes the typed adds and so the judgement on the next run without analysing the template
again (`LatteFormsBridgeInvalidationTest`, scenario 32). A value in the name (`{input $row['name']}`, the
segment `*`) is never absent and asks nothing. `WarmRunCostSpawnTest` pins it in the main process: on a warm
run no template is compiled or scanned for its macros, no add is judged, and the classes the rule reflects —
and PHPStan parses for the values it keeps of a rerun rule — are the paired form classes and their ancestors.

A **discovery-link change** — a `setFile()`/formula edit that re-points a renderer — moves the records
of both templates, so both are re-analysed on the same warm run through their tracked neighbourhood
value (scenario 30); the cache stays restored.

The bridge adds **no** whole-cache salt: a comment-only edit to a form file re-analyses that file and
nothing else. Both halves are asserted in the same suite — the freshness rows and an inverse control
that bounds the reanalysed-file count — because a fix that bought freshness by invalidating coarsely
would pass the first half alone.

## Error surface

All nine identifiers are ordinary PHPStan errors: ignorable, baselinable, reported on `.latte` lines.

| Identifier | Reported at |
|---|---|
| `orisai.nette.latteForms.unknownControl` | the reference's line (`{input}`, `{label}` / `n:label`, `{inputError}`, `n:name`, `{formContainer}` / `n:formContainer`) |
| `orisai.nette.latteForms.unknownForm` | the `{form}` / `{formContext}` / `<form n:name>` opener's line |
| `orisai.nette.latteForms.containerAsControl` | the reference's line |
| `orisai.nette.latteForms.controlAsContainer` | the reference's line |
| `orisai.nette.latteForms.labellessControl` | the reference's line |
| `orisai.nette.latteForms.possiblyUnknownControl` | the reference's line |
| `orisai.nette.latteForms.possiblyContainerAsControl` | the reference's line |
| `orisai.nette.latteForms.possiblyControlAsContainer` | the reference's line |
| `orisai.nette.latteForms.possiblyLabellessControl` | the reference's line |

There is deliberately no auto-fix: the check under-detects by construction, so an automated edit
would delete markup that is correct.

## Reach

Reach is a property of the analysed project, not of the library. The type checks reach strictly
further than the absence check: every reference the absence check protects is identifiable, plus
those blocked only by `valueUnknown`-style reasons, which block absence and not identity. What
blocks identity is external mutation, an unproven rebind, a container pulled out of the form, an
untraversable container hop, an aliased form and a name no shape lists.

A site the join gave up on looks exactly like a clean one, so a resolution regression, a store that
stopped being regenerated or a refactor that hides a `createComponent*` behind a factory would cost
all of this reach without a single gate turning red. A consuming application should therefore pin
its own reach floor in a test — closed templates, closed pairs, unguarded references proved
PRESENT, references whose component the join can identify — measured over its own corpus with
`FormPairing`. The last number decays **independently** of the other three: a builder that starts
losing a component costs identity without costing closure. If such a floor trips, find the cause
before moving the floor.

On a healthy project the bridge usually reports nothing, and that is **not** evidence that the check
works: its value is *regression protection* — a rename or a typo in a builder turns a present
reference into an absent one, and turning an `addText('x')` into an `addContainer('x')` turns every
`{input x}` into a mismatch. The invalidation suite and the rule's own mutation-tested fixtures are
the evidence.

## Typing inside a form scope

The diagnostics above ask whether a name exists. The same join also answers what it *is*, and
that answer types the compiled template:

- `{form x}` / `<form n:name="x">` binds `$form` to the paired form's own class carrying its shape,
  so `$form['years']->getItems()` resolves to the checkbox list's method instead of an undefined
  method on `Nette\ComponentModel\IComponent`.
- `{input x}`, `{label x}`, `{inputError x}`, `<el n:name="x">` and `<el n:name="x:part">` type the
  control as the class the builder attached (`CheckboxList`, `TextInput`, …) instead of the generic
  `BaseControl`, so `getControlPart($key)` on a checkbox list stops being "invoked with 1 parameter".
- A part reference (`{input x:$key}`, `{label x:$key /}`, `n:name="x:$key"`) calls the part getter
  with the key, and the eliminator writes its control read as `Helpers::formFieldPart(X)` instead of
  `formField(X)`. It narrows exactly like `formField()`; unresolved it is
  `BaseControl&PartAddressableControl`, whose getters take the key, because the reference states
  that the author expects a choice control and the analysis has no class to contradict it. A
  RESOLVED class still answers for itself: a text input addressed by part keeps its "invoked with 1
  parameter".
- `{formContainer c}` types the container the same way.

Every rule is one-sided, like the diagnostics: a renderer the pairing cannot resolve, a template with
two resolved forms for the same name, a dynamic name, or two renderers that attached different
classes under one name all keep the wide type. Absence claims (the Forms extension's own "does not
exist" / "never exists") are only ever made for a container the bridge can prove complete, at every
level: a form or nested container it cannot prove complete is handed out open, so a read of a
component the builder never mentions stays silent. A form mutated outside its builder, at the root
or at any nested container, is handed out as its bare class, so `$form['x']` reads on it are not
typed from the shape. That bare-object gate is external mutation alone; the diagnostics' identity
gate also refuses on the Forms extension's lost-field reasons, so on such a form a control macro
stays `BaseControl` while `$form['x']` is still typed from the shape. Body-only edits to a builder
reach the template at most one warm run later (the discovery store's own lag); signature-level edits
reach it on the same run.

Typing trades findings. The `IComponent`/`BaseControl` floor on manually rendered controls
disappears (undefined `getItems()`, `hasErrors()`, `getError()`, and
`getControlPart($key)`/`getLabelPart($key)` "invoked with 1 parameter"), and in exchange vendor
docblock imprecision surfaces (`getText()` on the `Html|string|null` `getLabel()`, echoes of the
`object|string` `getCaption()`), provably redundant checks appear (mostly the `is_object(…) ? … : …`
shell Nette's `FormMacros` generates for `{input $var}`, and `n:ifset` guards the shape can now
decide), and strict rules start reporting values that only now have a type. Genuine template defects
show up too — e.g. a guard around a control the builder no longer adds, so the block never renders.

## Known limitations

From the design spec:

- **A control rendered manually** (`$form['x']` in PHP, or a template the discovery store cannot
  link) is invisible to the join; such templates are skipped, not reported.
- **Shared partials rendered by many forms are only possibly wrong** where a rename breaks one path — the
  multi-renderer rule cannot tell such a partial from a bug, so the finding is the possibly one.
- **The bridge inherits both extensions' resolution limits**: whatever Forms cannot shape, and
  whatever discovery cannot link, the bridge cannot check.

And from the implementation:

- **A form subclass declaring its own `createComponent*` methods would produce false positives.** A
  class hop (`$form['sub']` resolving through a `createComponentSub()` on the *form's* own class) is
  not implemented, and it would need a reflection dependency the bridge
  otherwise does not have.
- **Two store records spelling the same class with and without a leading backslash** would both
  resolve and list the renderer twice in the message. The derived store is not known to produce such
  records.

And from the type checks in particular:

- **`<label n:name="X">` is not label-checked.** It compiles to `getLabelPart()`, which on a button or
  a hidden field returns null and then fatals on `->attributes()` — a *worse* failure than `{label X}`'s
  silent nothing — but the collector records `n:name` without its host tag, so the check cannot tell
  that spelling from `<input n:name>`. Under-detection only. Recording the tag would mean a new
  collector field and a cache-version bump.
- **The recorded class is the builder's, not necessarily the runtime object's.** `add*` return types
  are equal to or wider than what is really attached, so a subclass that adds the method a container
  lacks, or takes a label back that its parent bypassed, would be reported wrongly. Both are one
  ignorable error, not broken analysis; the label direction is the reachable one and is the reason the
  check asks for `getLabel()`'s *declaring* class rather than for ancestry.
- **`{formContainer X}` on a control with an EMPTY body is inert markup, and is still reported.** The
  macro's only purpose is to scope inner references; nothing legitimate spells it this way.
- **The typing path gives replicator rows no bridge gate.** A template typing `$form['items'][0]['x']` reaches the row
  through `FormReplicatorType`, which carries no shape of its own to gate, so neither the completeness gate nor the
  external-mutation gate applies there. The diagnostics walk rows with the container gate (*Dynamic names and
  replicator rows*).
- **A dynamic row is not typed.** `{formContainer rows-{$id}}` keeps `$formContainer` a `Nette\Forms\Container` and the
  controls inside it `BaseControl`: the row proof is the aggregate rule's join of `FormMacroNameCollector`'s data, which
  the per-node typing does not have.
- **A constant value is not resolved as a row.** `{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}` may name an own
  child of the replicator; its members are not resolved one by one.
- **Latte 2 compiles `{label}` without a line comment**, so its call carries the next macro's line: a `{label}` with a
  value in its own name is not checked, nor a value given to a macro on the line after a whole-value `{label}`.
- **Latte 3's `rows-$id` is a subtraction** (`'rows' - $id`), reported by PHPStan's `binaryOp.invalid`; it is no name, so
  the row below it is not checked.
- **A `{define}` block inside `{form a}` that is `{include}`d from `{form b}` is attributed
  lexically to form a.** This was already true of the diagnostics; the typing path now reads the same
  attribution.
- **A paired label with a non-literal part (`{label x:$part}…{/label}`) drops the part expression.** The
  `Helpers::formLabel()` stand-in takes the control name only, so the `$part` expression is not analysed.
- **nette/forms 3.3 deprecates `CsrfProtection`.** A typed read of the `addProtection()` control
  (`$form['_token_']`) is reported by a deprecation rule such as phpstan-deprecation-rules; that is vendor truth, not
  a bridge finding.

## Not shipped (recorded, not dropped)

- **Unrendered controls** — the reverse direction ("this control is built but no template renders
  it"). Open-world, and needs the orphan-style care the Latte extension's `orisai.nette.latte.orphanTemplate`
  took.
- **`{formPrint}`** — not modelled; it renders no user-written control names.

## For maintainers

- **The package's classes are the whole surface.** `FormMacroCollector` (per-template,
  content-addressed shell over the adapter's `FormSite` facts — no PHP class is consulted), `FormPairing` (the join:
  discovery store → renderer classes → Forms shapes), `ResolvedForm` (`lookup()` for existence,
  `identify()` for kind), `MacroSuitability` (vendor's macro semantics, and the only place PHPStan
  reflection is used), `LatteFormsRule` (the diagnostics), `FormMacroNameCollector` (what the values in a dynamic
  name are, read off the compiled template) and `FormMacroValueRule` (a component handed to a macro as a value). The type checks added **no**
  cross-extension method: they read the same `FormShape` accessors the absence check already read,
  plus the public `UnknownReason::LOST_FIELD_UNKNOWN_REASONS` constant.
  Its cross-extension reach is eight methods on four services and one collector's collected data —
  `DiscoveryStore::recordsForTemplate()`; `FormShapes::shapeOf()` and `FormShapeCache::recorder()`; `LatteUniverse`'s `files()`,
  `relativePath()` and `projectRoot()`; `LatteAnalysisCache::rememberContentAddressed()`; and
  `LatteAnalyzedFileMarkerCollector`'s per-file markers for the reportable template set — and nothing
  else of either extension. Keep it that way: it is what keeps both extensions independently
  extractable. The classes it names are the extension points the two areas offer it, and the
  `LayeringTest` phpat rules allow exactly these. Latte: `DiscoveryStore`, `ScriptUnit`,
  `LatteAnalysisCache`, `LatteUniverse`, `LatteAnalyzedFileMarkerCollector`, `LatteVersionAdapterAccessor` (the
  adapter's `ExtractedFacts::getFormSites()`), the site values `FormSite` and `ControlReference` with their name syntax
  `ComponentNameSyntax`, the eliminator's
  call target `Runtime\Helpers` and `TemplatePath`. Forms: `FormShapes`, `FormShapeCache`, `FormShape`, `UnknownReason`,
  `FormShapeType`, `FormReplicatorType`, `FormShapeProjector`, `ReturnShapeSupport`, and for the walk into rows
  `ReplicatorShape` and `ShapePath`. Components: `Certainty` and
  `ComponentPath`. A new reach is a new extension point: add it to the rule deliberately. The bridge salts its own
  `LatteAnalysisCache` entries (`LatteFormsCodeVersion`, the digest of every area the bridge can load, in
  `FormMacroCollector`'s node id), so Latte's salt names no bridge directory.
- **The form-macro sites stay in Latte** (`src/Latte/Forms/`, extracted by `Latte2\FormSiteScanner` and
  `Latte3\NodeFormSiteCollector`). They are written against each Latte line's own tokens and node tree, run in the
  version adapter's one traversal next to the declaration and include facts, are cached with the Latte 3 compile
  result and pinned by the Latte facts snapshots (`tests/Unit/Latte/Fixtures/__facts__/`). They read nothing of
  Forms — the component name syntax comes from `Component\Shape\ComponentPath` — and no Latte class outside
  `Latte\Version` reads them (a phpat rule). Moving them into the bridge needs a per-line fact extension point in
  both adapters; see [follow-ups](follow-ups.md).
- **`ResolvedForm::isClosed()` is a ROOT-level answer, not a whole-tree one.** Use `lookup()` as the
  absence oracle; `isClosed()` alone is wrong for a nested reference, and the rule never calls it.
- **`identify()` is NOT `lookup()` with a different return type.** They answer different questions
  under deliberately different gates, and merging them costs either soundness or every reference only
  identity can reach. If a
  new consumer needs "does it exist" it wants `lookup()`; if it needs "what is it" it wants
  `identify()`, and it must treat null the way every other unresolved answer here is treated.
- **`LOOKUP_UNRESOLVED` blocks, it does not mean "not present".** Every place the join accumulates
  evidence, unresolved has to stop the accumulation, not be skipped over; skipping it is
  exactly the false-positive shape.
- **Acceptance for any change here must be mutation-based.** A real project's finding delta is
  typically 0, so a green analysis says nothing. Rename a control in a builder and the finding must
  appear; turn one into a container, or point a `{label}` at a button, and the type checks must fire.
  The one gate that says something about reach without a mutation is a consuming application's own
  reach-floor test (see *Reach*) — treat a drop in its numbers as the finding it is, not as a floor
  to re-baseline.
