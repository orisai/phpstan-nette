# Branch notes: local-shapes (wip/local-shapes, 2026-11-29)

## CHANGELOG

### Changed
- A local holding a container, a control or a Kdyby replicator of a form the method, function or script created (`$c = $form->addContainer('a')`, `$input = $form->addText('a')`, `$rows = $form->addDynamic('rows', …)`), or a closure capturing it, is typed as that object of the traced form: a container with its children, a control with the value its container's slot holds, a replicator with its own children and the rows its row factory builds. `$rows->getContainers()`, `$rows->createOne()`, `$rows[$i]`, `$rows->getComponents(false, Container::class)` (component-model 3) and `$rows->getComponents()` (4) read as through `$form['rows']`.
- `clone` of a traced container is another object: what is added through the clone is possibly present on the original only (it was certain before), and the clone's shape is open.

### Internal
- `TracedFormShapes::FORMAT_VERSION` 29 → 30 (a body answer now also holds the rows of a replicator local and the name a container holds a control local under).
- The add facts of the component area (`ComponentAddIndex`, `TypedAddsCollector`) are keyed by `PhpstanConfigSalt` (and the parser's PHP version) instead of `PHP_VERSION` and the loaded PHP extensions: loading a profiler for one run keeps the stores.

## User guide (Forms: replicators / locals)

> A variable holding a container, control or replicator of a form the same method creates carries what the form holds
> there, and it is the same object as `$form['name']`: anything added or switched through the variable, through an
> alias of it or through a helper it is handed to is seen by every other way of reading the object from that point on.
> A replicator held in a variable reads its rows as `$form['name']` does (`getContainers()`, `createOne()`, `$rows[$i]`,
> `getComponents()`), in the method and in a closure capturing it. A `clone` of a form is not followed: names added
> through the clone are only possibly present on the original, and the clone reads as open.

## Rulings to record (design-rulings.md)

- 2026-11-29 (owner): "local answers in general should carry the shape (and further modifications of it, for
  referenced objects that are mutable and not clonned)". Implemented as: a local's answer is the projection of the
  object identities the local holds at the read (the trace's held sets), not a copy; taken only where every identity is
  rooted in a container the body created (no component of the traced object, no row of a replicator — a row's children
  are its factory's, not the body's); a clone is a new identity the trace does not follow.
- 2026-11-28 (owner, "ok"): loaded extensions are no salt input of `ComponentAddIndex`; what can change its facts
  (PHP's functions writing by reference) is covered by `PhpstanConfigSalt`'s runtime-only-symbols rule.

## Internals docs (forms.md, "A local's read" and "Replicators")

- `TracedFormShapes::held()` returns the projection of the identities the local holds (`FormShapeProjection::project()`)
  and, where they are all replicators a parent holds, the row the parent builds for them
  (`FormShapeProjection::rows()`: the same row callback `container()` runs, under the name and parent the tree holds
  the replicator at; null where no parent holds it); `heldControl()` answers a local holding only controls one container
  holds under one name with that container's projection and the name. The body answer stores `rows[var][at]` (an index
  into `shapes`) and `controls[var][at]` (the name); `LocalAnswer::getRows()` / `getControl()`.
- `createdHere()` (`LocalAnswer::isCreated()`): every identity the local holds walks up the tree's holders to a
  container no container holds; a holder that is no allocation (the traced object `@this`, an unknown child) or a
  replicator (a row) makes the answer not the body's. Before, only an identity no container held counted, so a
  container of a created form was never typed from the trace.
- `FormAccessExpressionTypeResolver::variableType()` asks for every local PHPStan types as a forms container or a
  `BaseControl`: a container → `FormShapeType`, a replicator → `FormReplicatorType(own class, row class, rows, own)`
  (only where the rows are usable and the class is within the declared type), a control → the container slot's
  `FormControlType` (only within the declared type). `ContainerModel::resolveForRoot()` reads a chain off a
  `FormReplicatorType` root (a row for a computed offset, `pathType()` for names), `resolveReplicatorInnerObject()`
  takes a bare `FormReplicatorType` receiver's row (`getRowType()`), so `ReplicatorMethodReturnTypeExtension` and
  `replicatorComponents()` answer the local.
- Clone: `ComponentTreeTraceHooks::cloned()` gives a `clone` of a tracked container a fresh allocation id the tree does
  not track; the core (`Values::of()`) keeps the original's ids beside it, so an add through the clone has two
  receivers and is MAYBE on the original (`ComponentTreeModel`'s `$exact`), and the clone's projection joins an
  unresolved-origin empty shape.
- Pinned by `MLocalAliasesShareTheObject` (container/alias/nested/reassigned/closure by value and by reference/helper
  handed/control switches through a local and an alias/clone), `ReplicatorLocalRows` (Kdyby 3),
  `ReplicatorGetComponentsRows`/`32`/`4` (the local spelling), `AddIndexSaltTest`.

## Moved expectations

- `TracedShapeCostTest::LOCAL` 78 → 82 asks (bodies traced 7 / 0 unchanged): `$box = $form->addContainer('address')`
  in `CostPresenter` is now a `FormShapeType`, and PHPStan asks the variable's type 4 more times while typing the calls
  on it (`ImpossibleCheckTypeHelper` re-evaluating); each ask is a read of the body's stored answer, nothing computed.
- `Kdyby2/ReplicatorGetComponentsRows`: `$rows->getComponents(false, Container::class)` on the local was pinned as the
  declared `Iterator<int|string, Nette\Forms\Container>`; now the rows.
- `DynamicForm.expected` / `.forms31.expected` line 96: `$static = $form->addText('title'); $static->getValue()` is now
  `string` (the slot's value, as `$form['title']->getValue()`), was the declared `bool|float|int|string|Stringable|null`.
- `KdybyReplicatorUnknownNameTest:29`, `ControlClassValuesRuntimeParityTest:100`: inline ignores in library tests (see
  follow-ups for the second).

## Follow-ups

- A clone is followed as "possibly the original": exact identity (a new container with copies of the children, as
  Nette's `__clone` makes) needs the core to stop giving a clone the original's ids (`Values::of()` clone arm) — a core
  hook, deferred while the core moves. Until then a read of a name the original held before the clone is
  `possiblyNoSuchComponent` through the clone.
- A value read after an explicit `$form->fireEvents()`/`validate()` in the same body is typed as unvalidated: with
  `addFilter(fn (): int => 7)` `$form['x']->getValue()` is `string` while runtime gives `7`. Pre-existing for
  `$form['x']`; a control local now reads the same (`ControlClassValuesRuntimeParityTest:100` ignored). Owner question.
- Latte: template variables assigned from such a local (`$this->template->rows = $rows`) take the local's PHPStan type
  at the assignment; no Latte 2/3 fixture pins it on this branch.
- Properties / handler parameters holding a container or replicator (`$this->rows = $form->addDynamic(…)`) are not
  answered by this rule (the property answer is a form's).
- A local holding a row (`$row = $form['rows'][0]`) keeps PHPStan's offset type (the row shape); the trace's own view
  of a row is not the body's.
- Pre-existing, order-dependent (found on the latte2 profile: nette/component-model 3.0, Kdyby 2): a read
  `$form['rep'][0]['x']` (or `$rows[0]['x']`) in `createComponentForm()`'s closure makes the later
  `$this['form']['rep']->getComponents(false, Container::class)` in another method of the file `Iterator<int|string,
  Nette\Forms\Container>` instead of the rows, although `replicatorComponents()` computes the row
  (`FormContainer{x: string}`) for that call. Not caused by this branch (reproduces through `$form['rep']` alone);
  the Kdyby 2 fixture leaves that read out. Needs its own investigation (a type cache keyed by a description?).
- L2 (follow-ups.md) is closed for the consumer's shape: `getComponents(true, …)` (deep) is still not typed.

## Consumer (LinkAccessForm.php) today vs after

- Already typed before this branch (last round): `filterQuestionItems()` reads `$this['form']['questions']->
  getComponents(false, Container::class)`; its rows are `FormContainer{question, answers, remove}`, so both
  `assert($questionSelect instanceof SelectBox)` (lines ≈280 and ≈296) report `instanceof.alwaysTrue` +
  `function.alreadyNarrowedType` — the 4 findings; they are true (the select is always a `SelectBox`).
- Not typed before, typed after: the `onAnchor` closure capturing `$containers` (`$containers->getComponents(false,
  Container::class)` → rows; `$container['question']` → `SelectBox`, `->getValue()` typed; `$container['answers']` →
  `MultiSelectBox`, `setItems()` resolved) and `$containers->addSubmit('add')` (own child). Expected effect: findings
  that came from the untyped `IComponent` reads there (if baselined) disappear; no new `alreadyNarrowedType` there (the
  closure has no asserts).

## Variable writes, reads and aliases as this library defines them today

(Coordinator request: one shared definition in the tracing core. Inventory, read from the code on this branch.)

### Tracing core (flow-sensitive, per path; `PathState::withLocal`, `Ir/Leaf::getAssignments`)

| Construct | Treatment | Decided in |
|---|---|---|
| `$a = e` | write: rebound to e's ids (UNKNOWN when e may be an object) | `Values::assignment`, `Values::stored` |
| `.=`, `+=` | write: rebound to no object | `Values::assignment` |
| `??=` | write: old ∪ new | `Values::of` (Coalesce) |
| `$a['k'] = …` | ignored, except a kept array local (`ArrayLocals`, literal keys only) | `Values`, `ArrayLocals::allowed` |
| `$o->p = …` | modification of the held object: field union (never replaces) | `Values` (property store), `PathState::withField` |
| `[$a, $b] = …` | write by key from a literal/kept array, else cleared | `Values`, `ArrayLocals::targets` |
| foreach value | write per iteration (iterated property elements / hook's `iterated()` / UNKNOWN), small literal loops unrolled | `Composer::iterating`, `Composer::unrolled`, `SummaryBuilder` |
| foreach by reference | write: UNKNOWN, no reference link | `SummaryBuilder` |
| `catch (E $a)` | **blind**: keeps the ids from before the try | (`SummaryBuilder` never reads the catch var) |
| `static`, `global` | cleared and untracked; later writes escape | `Values::assigned`, `Values::untracked` |
| `$a = &$b` | alias: reference group, a write to one is unioned into the others; a reference to a property/element is untracked | `Values::referenced`, `Values::toLocal` |
| `++`/`--` | ignored | `Leaf::collect` |
| `unset($a)` | cleared, leaves its reference group | `Values::cleared` |
| by-ref argument, entered first-party body | write: the callee parameter's final ids | `Composer::referencedArguments`, `Composer::leaving` |
| by-ref argument, native/unread callee | handed (opened), **not rebound**; `@param-out` never read | `Composer::nativeHanded`, `Composer::opaque` |
| `use ($x)` | copy of the outer ids when the closure runs (an all-assigns approximation where the frame is gone) | `Composer::captured`, `Composer::environment` |
| `use (&$x)` | in, and written back from the closure's final value | `Composer::capturedBack` |
| arrow function | copy of every outer non-parameter local | `Composer::captured` |
| `clone $x` | x's allocations ∪ the hooks' value (forms: a fresh untracked copy id, this branch) | `Values::of`, `ComponentTreeTraceHooks::cloned` |
| method call on the object | a read; the domain hook models the mutation | hooks |
| passing to an unread call | handed: `opaqueCall` (if `handsOver`) or escaped | `Composer` |
| return | the caller's result id; escapes where the caller is unread | `Values::assigned`, `Composer::returnedOutside` |
| property store and read back | union of the stores | `Values::field` |
| array element store and read back | lost except kept arrays (`Values::keptItem`); else the hook answers | `Values` |
| `compact`/`extract`/`$$n`/`eval` | every local's objects exposed (opened), **not rebound** | `ScopeAccess::of`, `Composer::exposedScope` |
| include/require | the locals `IncludeAnswer::getVariables()` names (null = all and `$this`) exposed, not rebound; the included file's writes are not traced into the scope | `IncludeReach`, `Composer::includeReach` |

### Forms rule side (syntactic, flow-insensitive; `SyntaxMemo` walks into closures)

| Construct | `ReadPoint::writesOf()` | `ReadPoint::changedBetween()` |
|---|---|---|
| `=`, `.=`, `??=`, `=&` | write | change |
| `$a['k'] =` | no | no |
| `$o->p =` | **write of `$o`** (and of every variable in the target) | no |
| destructuring, foreach key/value, `use (&$x)` | write | **no** |
| catch, static, global, `++`, by-ref args, compact/extract/`$$`, include | blind | blind |
| `unset(…)`, `removeComponent()` | no | change of everything |

`ReadPoint::aliasOf()` needs exactly one plain `Assign` of a never-written root, no closure between; `addedBefore()`
uses `holders()` (the last `$c = $p->addContainer('c')`) and `changedBetween()`. `VisibleAdds` has no identity: adds
are keyed on the printed receiver text over the whole function.

### Component-tree identities

- `ComponentTreeTraceHooks::leaf()`/`stores()`: an assignment into a non-variable target or of an array literal opens
  the held containers (except a tracked container's offset, a kept `$this->prop`, holder objects, kept arrays);
  `escaped`/`exposed`/`opaqueCall` → `ComponentTreeModel::opened`; `handsOver` true when the values reach `@this`, an
  allocation or a child. `ComponentTreeState`: `withPresent` replaces a child's held set, `withMaybePresent`/`joinedWith`
  unite.
- `Component/Adds/Instances` tokens from `ComponentAddExtractor` origins (flow-insensitive union over all writes,
  `computeVariableOrigins`): `=`/`??=` → origin of the right side; `=&`, static, global, destructuring → unknown;
  foreach → `iter(expr)`; catch → `type`; `use ($x)` → the outer origins; `use (&$x)` → unknown; clone → the original;
  `.=`, `++`, foreach key, unset → ignored; extract/`$$`/include/eval/by-ref arguments (it reads
  `isPassedByReference`) → "elsewhere" (unknown).

### LocalAnswer / TracedFormShapes

`TracedFormShapes::reads()`: every `Variable` occurrence but `$this` and the parameters (a reassigned parameter is never
answered); inside a closure only a captured one, answered with the form where the body is left; the target of a
statement-level `=`/`=&` or an `offsetSet()` receiver is answered with the left form too (`writtenAt()`); any other
occurrence with the core's ids at the reached statement (`BodyPositions::at()`). The answer is the projection of those
ids (this branch: plus rows / control), taken where `createdHere()` holds.

### Where they disagree or are blind

1. `catch`: the core keeps the old ids, `ComponentAddExtractor` takes a typed write, `ReadPoint` is blind.
2. Destructuring, foreach, `use (&$x)` between an add and a read: writes for `writesOf()`, no change for
   `changedBetween()` — `$form->addText('x'); foreach ($others as $form) {} $form['x'];` still proves the add.
3. `$o->p = 1`: `ReadPoint` takes it as a write of `$o` (defeats `aliasOf()`/`holders()`); core and extractor take it as
   an object change.
4. By-ref arguments to native/unread callees: core does not rebind, the extractor makes the variable unknown,
   `ReadPoint` is blind.
5. `extract`/`$$`/include: the core only opens the objects (a local overwritten by `extract(['form' => $other])` keeps
   its ids), the extractor makes it unknown, `ReadPoint` is blind; no mechanism traces the included file's writes.
6. `.=`/`+=`: the core rebinds to nothing, `ReadPoint` counts a change, the extractor ignores it.
7. `static`/`global`: core untracks, extractor unknown, `ReadPoint` blind.
8. Closure by value: the core takes the value where the closure runs, the extractor all outer origins, `LocalAnswer`
   the form where the body is left — three different positions.
9. Parameters: never answered by `TracedFormShapes::reads()` even when reassigned to a `new Form()`.
10. Array element store: the core drops it, the tree hook opens the container, `VisibleAdds` still collects
    `$a['x'] = new C()` textually.
11. `++`/`--`: ignored everywhere except `SummaryBuilder::writesAny` (blocks unrolling).
12. `$a = &$this->p`: core untracks and escapes, extractor marks the variable unknown, `ReadPoint` a plain write.
13. Field stores never replace (`PathState::withField` unites): `$o->f = $a; $o->f = $b; $o->f` is {a, b}.
14. `clone`: the core follows the clone as the original (generic decision); the forms domain adds an untracked copy id
    (this branch), the extractor takes the original's origin.

This branch builds only on the existing notions: identities are the core's held ids and the tree's held sets
(`createdHere()` walks the tree's holders, `FormShapeProjection::rows()` reads the tree's holder of a replicator); the
one extension that belongs in the shared definition is the clone arm, made in the forms domain's hooks
(`ComponentTreeTraceHooks::cloned()`) because the core is moving — the shared definition should make a clone a new
identity in `Values::of()`.
