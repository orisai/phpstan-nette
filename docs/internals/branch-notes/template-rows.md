Maintainer documentation; the user-facing guide is ../../README.md.

# Branch notes: template-rows (2026-11-29)

Form macros inside replicator rows and the literal parts of dynamic names, for both Latte generations. Everything
below is the exact text for the shared files this branch did not edit; `docs/internals/latte-forms.md` is updated on
the branch itself.

## CHANGELOG

Under `### Added`, Latte + Forms bridge:

- Form macros inside a replicator row are checked like those inside a static container: `{formContainer
  rows-{$id}}` … `{input name}`, `{input rows-{$id}-name}`, `{input "rows-{$id}-name"}`, `n:name="rows-{$id}-name"`,
  `{formContainer rows}{formContainer $id}`, nested replicators (`rows-{$id}-items-{$itemId}-qty`) and, on Latte 2,
  `rows-$id`. An unknown control (`orisai.nette.latteForms.unknownControl`), a container or a control in the wrong
  macro (`containerAsControl`, `controlAsContainer`) and a `{label}` on a control which renders none
  (`labellessControl`) are reported inside the row, and the literal part of a dynamic name is checked against the
  form (`{formContainer rowsX-{$id}}`: `Control 'rowsX.*' does not exist on form 'form' (…).`). A dynamic part
  of a name is a row when PHPStan proves it an int or a string with no constant value, as a key of
  `getContainers()` is.
- A literal name under a replicator follows the replicator row rule: `{input rows-add}` is the replicator's own
  child, `{formContainer rows-0}` and any other name the closed own children lack a row.
- A component handed to a form macro as a value (`{input $row['name']}`, `{formContainer $row}`, `{label
  $row['remove'] /}`) is checked by its type: `Component …\FormContainer given to a form macro is a container, not a
  control.` (`containerAsControl`), and likewise `controlAsContainer` and `labellessControl`.

Under `### Internal`:

- `ControlReference` carries name patterns (a value in a name is the segment `*`), container paths split into
  segments and the `dynamicNames` (line, pattern) of each macro whose value is in the path; the bridge's macro cache
  node is `latteforms-macros-v3`. `FormMacroNameCollector` records what each value in a form macro name is, read off
  the compiled template.

## User guide

In *Bridges features* (`docs/README.md`), after the paragraph "Inside `{form}`, `$form` is typed …", add:

```latte
{form form}
	{foreach $form['rows']->getContainers() as $id => $row}
		{formContainer rows-{$id}}
			{input name}
			{input nmae}       {* Control 'rows.*.nmae' does not exist on form 'form' (App\OrderControl). *}
			{label remove /}   {* Control 'rows.*.remove' on form 'form' is a Nette\Forms\Controls\SubmitButton, which renders no label (App\OrderControl). *}
		{/formContainer}
		{input $row}           {* Component App\RowContainer given to a form macro is a container, not a control. *}
	{/foreach}
{/form}
```

Inside a replicator row the macros are checked as inside `{formContainer}`. A dynamic part of a name — `rows-{$id}`,
`"rows-$id"`, `{formContainer $id}` — names a row when PHPStan proves it an int or a string with no constant value
(a key of `getContainers()`); a `*` stands for it in the messages. A component handed to a macro as a value is checked
by its type.

In the table, change the notes of two rows:

| What is checked or typed | Error identifier | Notes |
|---|---|---|
| Control absent from the form of every linked renderer | `orisai.nette.latteForms.unknownControl` | reported on the template line; also inside replicator rows and for the literal part of a dynamic name |
| `{input}`, `{label}`, `n:name` naming a container | `orisai.nette.latteForms.containerAsControl` | also for a component given as a value (`{input $row}`) |

In *Bridges limitations*, replace the bullets

> - The check reports only what it can prove; a template rendered by an unresolvable renderer, a dynamic name or a
>   form built outside its `createComponent*()` is silent.
> - Containers inside replicator rows are not checked for completeness — `$form['items'][0]['x']` is typed, never
>   reported.

with

- The check reports only what it can prove; a template rendered by an unresolvable renderer or a form built outside
  its `createComponent*()` is silent. A dynamic part of a name is resolved only directly under a replicator: under
  another container (`{formContainer address-{$i}}`) everything below it is silent.
- Inside a replicator row, a dynamic part is resolved only when PHPStan proves it an int or a string with no constant
  value. A constant string (`{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}`) may name one of the replicator's
  own children, and an object or a value of unknown type is not a name, so the row is not checked. A row of a
  factory the analysis cannot enumerate (a control added under a computed name) reports no unknown control, and a
  row of a class the analysis did not resolve is not checked at all.
- On Latte 3, `rows-$id` is the subtraction `'rows' - $id`, reported by PHPStan as `binaryOp.invalid` (level 2 and
  up); write `rows-{$id}`. Latte 2 accepts it with its own deprecation.
- On Latte 2, a `{label}` whose own name holds a value (`{label "rows-{$id}-remove" /}`) is not checked: Latte 2
  compiles `{label}` without a line of its own. For the same reason a macro given a component as a value is not
  checked on the line right after a `{label}` given one.

## Rulings to record (design-rulings.md)

Under a new heading "Owner's rulings of 2026-11-29" (or the current round's):

- **Form macros in replicator rows and the literal parts of dynamic names are checked** (owner, 2026-11-29: "Add the
  check. We want these checks in general for errors that we can prove"). A form macro name is split on `-` as
  `getComponent()` does; literal segments are checked against the shape as before, a non-constant segment directly
  under a replicator is a row (the replicator row rule of 2026-11-27), any other non-constant segment stays
  unresolved. A segment is non-constant when the compiled template's type of its value is an int or a string with
  no constant value (`FormMacroNameCollector`), the same set `$replicator[$key]` reads a row by in PHP ("A row is
  read by any non-constant name"); an object (a component handed in), a constant string (it may name an own child)
  and a value of unknown type are not. A literal segment under a replicator names its own child first and a row
  where `ShapePath::isCertainRowSegment()` holds, as `FormReplicatorType::pathType()` reads it.
- **A row is checked for completeness like a container** (applying the ruling above). The README excluded rows
  because the bridge had no hop into them — `ResolvedForm::lookup()` answered a replicator "unresolved" ("out of
  v1"), and the typing path reaches rows through `FormReplicatorType`, which carries no bridge gate — not because a
  row is less provable than a container: Kdyby builds every row with the one row factory, a field the factory adds
  conditionally is a known (maybe) name and never absent, a name the factory cannot enumerate opens the row shape,
  and the PHP side already reports `$form['rows'][$i]['nope']` as certain. The gate is the container one: the row
  shape complete (`ResolvedForm::isComplete()`) and every hop above it complete; a row of an unresolved class is not
  followed, as `FormShapeProjector::replicatorType()` types none. Row adds from outside the factory
  (`$form['rows'][$i]->addText()`) are the dynamic-offset residual R3 every nested container already has.
- **A component handed to a form macro as a value is judged by its type** (applying the ruling above): every forms
  bridge generation takes an object as the component itself, so `{input $row}` on a row container, `{formContainer
  $row['name']}` on a text input and `{label $row['remove'] /}` on a submit button are certain runtime failures
  (`FormMacroValueRule`, the identifiers of the named macros).
- **Latte 3's `rows-$id` gets no finding of its own** (coordinator's default, owner to confirm): it compiles to
  `'rows' - $id`, which PHPStan's `binaryOp.invalid` already reports on the template line (level 2 and up); a second
  finding on the same line would only add the fix. The name is no name pattern, so the row below it is not checked.

## follow-ups

- **Typing inside a dynamic row.** `{formContainer rows-{$id}}` keeps `$formContainer` as `Nette\Forms\Container` and
  `{input name}` inside it as `BaseControl`: the typing (`FormMacroTypeResolver`) runs per template node, while the
  row proof of a dynamic segment is the aggregate rule's join of `FormMacroNameCollector`'s data. Typing the row
  needs the segment's type at the container's own node (the helper call `Helpers::formContainer("rows-{$id}")` has
  it) and the lexical path for the nested references.
- **Constant members.** `{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}` is not resolved; each member could be
  resolved as a literal (own child or row) and the findings joined.
- **A row hint in the message.** `{input rows-addX}` (a typo of the own child `add`) reports `Component 'rows.addX'
  on form 'form' is a container, not a control`, true (Kdyby creates the row `addX`), but the message does not say
  the container is a row.
- **The profiling generator writes `{formContainer rows-$id}`**, which Latte 3 compiles as a subtraction, so the
  generated rows are not checked on Latte 3 (and the generated templates report `binaryOp.invalid` at level 2 and
  up). `rows-{$id}` checks them on both generations.
- **Latte 2 `{label}` lines.** Latte 2's `FormMacros::macroLabel()` writes no `/* line */` comment, so the compiled
  label takes the next macro's line: the typing of `{label x /}` (`controlClassAt()`) and the value checks miss it.

## internals docs

`docs/internals/latte-forms.md` is updated on the branch (*Dynamic names and replicator rows*, the known limitations
and the maintainers' list of classes and extension points).
