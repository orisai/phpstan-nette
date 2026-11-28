# Branch notes: forms-precision

## CHANGELOG

### Changed

- A replicator's rows are keyed `int|string` (`getContainers()`, `getValues()` in both views, the dumps): Kdyby creates a
  row under any name its defaults, a read or the submitted data give (`createOne()` alone keys by integer, the
  submitted data by whatever the client sends).

### Fixed

- An add through `getForm()`, `getParent()` or `lookup(X::class)` of a control or container the trace holds
  (`$form['a']->getForm()->addText('late')`) is the form's: it was lost, and `late` was reported certainly absent.
- `setRequired($flag)`, `setNullable($flag)`, `setDisabled($flag)`, `setOmitted($flag)` and `checkDefaultValue($flag)`
  read a flag PHPStan types `true` or `false` (a local holding a literal, a constant expression).
- A nullsafe call on a control an add returned or `getComponent($name, false)` of a name the form certainly holds
  (`$form->addText('a')?->setRequired()`) changes the control on every path, not on some.

### Internal

- A builder whose reads of the form are many (`addConditionOn($form['x'], …)` per control) resolved every control again
  at every read: each distinct record is resolved once per body now (200 controls: 15.5 s → 4.5 s under load 28).

## Rulings to record (design-rulings.md)

1. **An ancestor of a held child is the container holding it** (2026-11-28). `getParent()`, `lookup(X::class)` and the
   forms `getForm()` of an object the tree holds as a child return the container holding it (the nearest of class X),
   joined with an unknown object where the child is held on some paths only or the slot may hold another object; a
   `lookup()` the trace cannot read opens every ancestor (`ESCAPED`). Only calls in first-party code: a vendor body the
   trace follows keeps the model "changes no child" (pinned by the model parity tests). Rests on "a certain finding is
   never wrong" (an add on a value the trace types unknown was dropped, closing a shape it changed) and on the
   component tree's existing identities (`ComponentTreeState::$children` held sets).
2. **A switch flag typed by PHPStan** (2026-11-28). A switch method's argument (`setRequired`, `setNullable`,
   `setDisabled`, `setOmitted`, `checkDefaultValue`) that is no literal is read by PHPStan's type of it in first-party
   code (`ExpressionTypes`, as `setDefaultValue()` already is): constant `true`/`false` switches by it, anything else
   stays unknown. Rests on the existing ruling that a message PHPStan types a string switches `setRequired()` on.
3. **A call that cannot return null** (2026-11-28). The condition `$call !== null` of a nullsafe hop (and `=== null`)
   is decided false-null when every receiver the trace holds resolves the method to a native return type without null,
   or when the call is `getComponent($name, false)` of a literal name every receiver certainly holds (presence
   HAPPENS). Never decided "is null": a replicator or a component factory creates any name on read. Rests on PHP's
   enforced native return types and the tree's presence.
4. **Replicator row keys** (2026-11-28, applying the replicator row rule of 2026-11-27 "any valid name creates a row"):
   always `int|string`. "Only integer keys where every visible row creation is integer-keyed" never holds for Kdyby:
   `attached()` runs `loadHttpData()`, which creates a row for every key of the submitted data
   (`KdybyReplicatorRowKeysTest::testTheSubmittedDataNamesRows`).

## follow-ups.md

Replace the bullets of "Forms on core → Left after it" as follows:

- done: `$probe->getForm()->addText('late')` (closed false absence); the nullsafe add chain losing `setRequired()`;
  `setNullable($flag)` with a local literal (`ClosureBodyNames` c05/c07 now read the flag).
- still open from the deletion: a local rebound by reference, by destructuring or in `catch` is untyped (`RebindForms`);
  `MTwoFactoryRebindsStayOpen` loses `local`; the unknown row class of a replicator shows `Kdyby\Replicator\Container`
  (`x05`). Not started on this branch.
- the rule side of a large builder is still superlinear: each read runs `ReadPoint::aliasOf()`/`writesOf()` (a
  `NodeFinder` walk of the whole function per read) and `EventContextLocator::innermostEnclosingHandler()` (a walk to
  the read per read); a memo per function node and variable would make them linear. After the record memo they are the
  largest items of a 200-control builder (with `positionAnswers`' per-position projection and `serialize()`, which is
  O(controls) per read by design: one shape per read position).
- **L2** (a field added in one callback and read in another on the same form; `LinkAccessForm.php:146/153`, the
  Benchmark grids ×4). `LinkAccessForm`: the read is `$container['question']` where `$container` iterates
  `$containers->getComponents(false, Container::class)` of a Kdyby replicator inside an `onAnchor` closure. The
  iteration types each element `Container` (the component-model's declared type), not the replicator's row: the
  recoverable rule is "iterating a catalog replicator's `getComponents(false, Container::class)` / `getContainers()`
  yields its row shape joined with its own container children" (`ComponentModelAccessDynamicReturnTypeExtension`, as
  `getContainers()` already does through `ReplicatorMethodReturnTypeExtension`). The "visible adds" rule
  (`VisibleAdds`, `ReadPoint::addedBefore()`) does not apply: the add is in the row factory, another closure, on
  another receiver. The Benchmark grids read a child of the grid's filter/inline form in a grid callback; those forms
  are Ublaboo's (L1's modelling question), so the class of the visible add is not available either. Not built.
- **L3** (a private helper of a handler probed without the handler's form; `UserProfileFilterEmailControl.php:334` ×2,
  `:372`; `WidgetProjectControl.php:499/506`). Why the "methods handed the form by a call" mechanism
  (`TracedFormShapes::handedByCall()`) does not apply: it traces the class's call graph from each non-private method
  with that method's own parameters unknown. `formSuccess(Form $form)` is public (registered as `[$this,
  'formSuccess']`), so the `$form` it hands `importUsersToForm($form, …)` is an unknown object, and the helper's form
  is open. The sound recovery: when the non-private method the call graph starts from is itself a handler the class's
  factories register (`FormShapes::handlerParam()` answers it), bind its form parameter to that answer (the handler's
  form) for the trace of its calls, while the parameter is unwritten before the call (as the handler read itself
  requires); a public method may also be called by other classes, so the helper's answer stays opened for names the
  handler's form does not hold (`UNRESOLVED_ORIGIN`), as a public helper's is. Not built (a change of
  `handedByCall()`'s seeding in the hot file).

## User guide (docs/README.md)

- Replicator rows: "rows are keyed by `int|string`; compare a row key with a string where rows are named (defaults,
  `$replicator['red']`)".

## Internals docs

- forms.md, "The forms domain on the tracing core", the record bullet: add "a switch argument PHPStan types `true` or
  `false` in first-party code switches by it"; the tree bullet: "`getParent()`, `lookup(X::class)` and `getForm()` of a
  held child return the container holding it (`ComponentTreeModel::ancestorCall()`, first-party calls only)"; the
  nullsafe hop: "`$call !== null` is decided where the call cannot return null (`ComponentTreeTraceHooks::
  returnsNull()`)".
- forms.md, "Closed shapes …" (the `PulledChildHandle` paragraph, line ~647): `$probe->getForm()->addText('late')` now
  adds `late` to the form.
- forms.md, the cost paragraph: `FieldValues::remembering()` around `TracedFormShapes::positionAnswers()`; each distinct
  (class, record) is resolved once per body (`FieldValuesMemoTest`); `resolved()` counts the resolutions computed.
- forms.md, Replicators: row keys `int|string`, the dump spelling `ReplicatorClass<array<int|string, Row{…}>>`.

## Fixture expectations that moved

- `PulledChildHandle::aRegisteringHopThroughTheHandleOpens` → `aRegisteringHopThroughTheHandleAddsToTheForm`: `late`
  listed (more precise, provably right: `getForm()` of a child added to the form returns that form).
- `ClosureBodyNames` c05 (`a`: `string|null` → `string`), c07 (`b`: `string|null` → `string`), c13 (values
  `ArrayHash{b: string|null}` → `ArrayHash{}`): more precise and provably right, PHPStan types the flag as the literal
  the local holds where the call runs (c06, whose by-value capture is `true` at the closure's creation, stays nullable).
- Every replicator dump and row type `array<int, …>` / `Iterator<int, …>` → `array<int|string, …>` /
  `Iterator<int|string, …>` (corrected; 21 files: MatrixAssert `BranchContainerChildren`, `ClosureBodyNames`,
  `Integration`, `Nested`; DumpType `CtReplicatorContainerResolves`, `MFormValidationScopeReplicator`,
  `MInheritedHelperReplicatorResolves`, `MSharedHelperDynamicContainerKeepsFormsSeparate`,
  `ReplicatorBareLeafResolvesToReplicatorType`, `ScopeFreeConcreteLabelsResolve`, `TreeTypedChildren`; ReplicatorRows
  Kdyby2/Kdyby3 `ReplicatorGetContainersResolves`, `ReplicatorNestedInPlainContainerResolves`; Inference Type
  `DeepNested`, `GetValuesArray`, `Offset`, `UnusableInnerShapeOffset`; `InferenceComponentShapeDumpTest`).
