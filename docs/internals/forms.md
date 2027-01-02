Maintainer documentation of the Forms analysis; what users write and see is in the user guide, [../forms.md](../forms.md).

# Forms

The Forms analysis infers the **shape** of every `Nette\ComponentModel\Container` a form reaches: its named children,
their classes, and for each control the value it reads and accepts. The code is in `src/Forms/`. It is built on the
component tree's trace (`src/NetteTracing/ComponentTree/`, [component.md](component.md)) and on the tracing core
orisai/phpstan-trace ([tracing.md](tracing.md)). The principles every rule here applies are in
[principles.md](principles.md): [follow calls](principles.md#follow-calls-to-prove-them), [closed and open
projects](principles.md#closed-and-open-projects), [a certain finding must be
provable](principles.md#a-certain-finding-must-be-provable), [names a loop or a choice
gives](principles.md#names-a-loop-or-a-choice-gives), [numeric names](principles.md#numeric-names) and [enum
names](principles.md#enum-names).

---

# Shapes and how a read is answered

## The shape

`Forms\Shape\FormShape` is one component's picture; `ComponentSlot` is one control in it.

- **Channels.** A name is held in one of four maps: `slots` (controls with a value), `containers`, `replicators`
  (own children and the row shape, `ReplicatorShape`) and `componentTypes` (the class of every component, the only
  record of a value-less control such as a submit button). A name two branches fill with different kinds is in
  several channels at once, each possibly present.
- **Presence and omission are two axes.** Presence (is the component attached) is per channel
  (`getContainerPresence()`, `getReplicatorPresence()`, `componentTypePresence()`, the slot's own); omission (does
  `isOmitted()` drop it from `getValues()`) is the slot's. A `setDisabled()` on some paths leaves the component
  certainly attached and the value nullable.
- **Presence only widens.** A branch join meets presences (`FormShape::joinBranch()`); nothing later promotes a
  maybe-present name to certain except an unconditional add.
- **A missing `componentTypes` presence reads as maybe**, the opposite default of `getContainerPresence()`: a wrong
  Yes there has no `|null` arm behind it. `ShapePath::hasDefiniteChild()` reads `componentTypes` last, so a name a
  shaped channel holds is answered by that channel (`ComponentTypesOnlyOffset` pins both ends, paths and replicator
  own children included).
- **A name that is a field on one path and a button on another** is read as either (`FormShapeProjector::valuelessOther()`),
  though each is held on some paths only, so the read is possibly missing.
- **A child of a value that is one of several forms** is that of any of them holding it, each read on its own
  (`ComponentModelAccessDynamicReturnTypeExtension::childOfEach()`): their shapes joined say only what may exist.
- **Unknown reasons.** An open shape carries `UnknownReason`s (`getUnknown()`); the `...<mixed>` tail of the rendered
  type has no room for them, so a finding's tip names them. `UnknownReason::LOST_FIELD_UNKNOWN_REASONS` are the
  reasons whose unread write may have removed or replaced a listed name as easily as added one: on such a shape a
  read of an unlisted name is never certain. The other reasons only promise further names.
- **Name reasons** (`withNameReason()`: `registered_outside_factory`, `deferred_read`) make no read of an unlisted
  name certain while the values keep the shape's types.
- **Outside names** (`getOutsideNames()`) are names only code outside the builder adds; see [Fields added from
  outside the builder](#fields-added-from-outside-the-builder).
- **Two shapes of one container class are distinct types.** `FormShapeType::isSuperTypeOf()` of another shape of the
  same class answers maybe, as for a validated form, so a union of two such containers keeps both shapes, an
  `instanceof Container` narrowing of it is the union of the containers with their shapes, and its `getComponents()`
  yields the children of each. Otherwise the first shape absorbs the second and the children of one are lost.

## One engine: the traced answer

Every read of a form takes the traced answer. `Forms\Shapes\FormShapes` (DI service `orisai.nette.forms.tracedShapes`,
not autowired, built only when asked) names no tracing type; `Forms\Tracing\TracedFormShapes` implements it:

| question | answers |
|---|---|
| `shapeOf(class, path)` | the form an object of the class holds at the component path after its constructor and a read of the path; `shapeOf(class, '')` is a container class's own form |
| `handlerParam(class, method, index)` | the form a method appended to an event is given at a position the event passes its object at ([handlers](#handlers-and-helpers-given-a-form)) |
| `buttonForm(class, method)` | a button handler's `$button->getForm()` |
| `property(class, name)` | a form held in a property ([Forms held in a property](#forms-held-in-a-property)) |
| `factoryMethod(class, method)` | the form a first-party method of a concrete class returns (a wizard's step, a factory called directly) |
| `local()`, `functionLocal()`, `script()` | a local of a body at a read ([A local's read](#a-locals-read)) |
| `handlerFactories(class, method)` | the `createComponent<Name>()` factories registering a handler |

- An answer is a `ShapeAnswer`: the shape (null for "no form there"), the first-party files read, the dependencies,
  and the component paths of the forms handed to a helper (`getHandedPaths()`).
- **First-party only.** The trace reads the code under the configured `paths`; a form built only in vendor code has
  no answer and its reads keep the declared types.
- A class that is no component container holds no component: its `createComponent<Name>()` is a method called
  directly, answered by running the first-party factory as the trace's program (`computeDirect()`).
- `ContainerModel` asks `shapeOf()` for a component of `$this` or of a variable holding a component holder (never of a
  form: a form's components are its own shape), and the other questions for their readers;
  `ComponentAccessTypeResolver` and `LatteForms\FormPairing` ask `shapeOf()`. A consumer keeps no answer of its own:
  the trace's memo replays what an answer consulted into the asking frame (`DependencyRecorder::replay()`), so the
  result cache covers every file the answer was read from.
- Each read path asks the trace once per process, and an answer the store holds is never computed again
  (`TracedShapeCostTest`).

**What the trace does not answer:** a method named only as a callable or reached only through one, a property code
outside the class may write, bare receivers other than the [bare-receiver rule](#a-bare-receiver), and code outside
the first-party paths. Those reads keep the declared types, except a literal child read of a forms container whose
add certainly ran before it on the same receiver (`ReadPoint::addedBefore()`): `$container->addSelect('x'); …
$container['x']` is the join of the classes the adds of that name on that receiver in the enclosing body declare
(`Forms\Inference\VisibleAdds`), also where the trace's shape is open and lacks the name. An add on another receiver,
in another method or after the read is no proof (`MCertainAddTypesUnestablishedRead`).

### A bare receiver

`$owner['form']` where `$owner` is not `$this` (a parameter, a property, a call's result) and PHPStan types it as one
component-holder class that is no form is that class's answer for the component: for an abstract class the join over
its known concrete subclasses (open for its abstract methods), for a concrete class its own answer, as `$this['form']`
in that class is. Another object's component never takes the reading class's answer (`ComponentAccessTypeResolver`).

**An abstract factory.** A read on an abstract class whose `createComponent<Name>()` is abstract (declared, or required
by an interface or a trait), or of a name the class does not declare, is answered by the project type
([closed and open projects](principles.md#closed-and-open-projects)):

- open: by the factory's declared return type alone (`TracedFormShapes::declaredForm()`). A forms container class is
  an empty shape of that class open for a subclass; anything else is no forms answer, so the read is the declared type
  (`IComponent`, `mixed` for an undeclared name, PHPStan's own `offsetAccess.nonOffsetAccessible` below it). The
  scanned subclasses add nothing.
- closed: the join of the concrete subclasses' forms (`TracedFormShapes::computeAbstract()`; a subclass giving no form
  is an open branch of it), joined with every class the component tree proves beside it and related to none of its
  classes (`ReadNarrowing::widened()`): `Form{}|TextInput`. A class only the forms answer names (a
  `@orisai-nette-form-adds` class) is kept. A subclass whose factory gives a class the tree does not know makes the read
  `IComponent`. A missing field is certain only where every concrete subclass gives a form
  lacking it.
- Fixtures `DumpTypeSubclass{Open,Closed}/MAbstractFactoryRead.php` and `MAbstractFactoryFields.php` (all forms, a
  mixed family, an interface, a trait, no concrete subclass, a subclass's own form class, a name only a subclass
  declares); `ComponentTreeParityTest` runs both project types with no parity exception for them.

### A component that is no form

The trace's answer for `$this['control']` of a component that is no form is the class the creating code creates (a
`new`, an interface factory's declared `create()`, else the factory's one declared component-holder class), open for
`UNFOLLOWED_CALL` (the trace does not enumerate a control's children); a read below it is that class's answer.
A form control holds nothing, so it is no answer there; `FormShapes::controlOf()` gives its class to a `{form x}`
naming it.

## Which machinery answers

Two pieces of code answer `$form['x']`, chosen by the root of the expression:

- **the shape projector** (`FormAccessExpressionTypeResolver` → `FormShapeProjector::offsetPath()` →
  `childType()`/`offset()`), for a read rooted at a local PHPStan types as a forms container (one scope lookup,
  nothing on any other variable);
- **the component-access walk** (a synthesised `offsetGet()` call to `ComponentModelAccessDynamicReturnTypeExtension`
  and the leaf arm of `ContainerModel::walk()`), for everything else: every `.latte`, every presenter or control that
  only consumes a form, and `$this['form'][…]` even inside the builder.

Rules for both:

- **They must not be merged.** `walk()` answers a component-tree lookup that throws, `offset()` a shape lookup that
  models absence; they differ on four axes ([implementation notes](implementation-notes.md#formscomponent)): the container and slot union, the
  `FormShapeProjector::isUsableInnerShape()` gate, `classHop()` (the projector has none) and the root reason. A merge
  with no effect on an application broke six fixture-pinned behaviours.
- `FormShapeProjector` calls `childType() ?? unknownLeaf()` in that order: `offset()` first reopens the blind spot of
  `componentTypes`, because its fall-through is total.
- Offset types never contain `|null` (`$form['x']` throws for an absent child); `??` and `isset()` come from
  `hasOffsetValueType()`. Offset and existence answers are honest on the positive side only: Yes when proven, else the
  parent's answer, never No, which would make PHPStan report what `FormShapeUnknownAccessRule` already reports.
- **A name two branches fill differently is the union of both, on either channel.** An arm that cannot name a class
  adds nothing to the union rather than widening it to `mixed` (an escaped container joins as its bare class, a slot
  whose value could not be read adds nothing). The replicator channel is not part of the union: a name it holds is
  reached only once the other two declined.
- **An unresolvable container or replicator is its bare class on both channels**, never `FormContainer{}`: an empty
  shape claims "owns nothing", which only a closed shape earned ([A closed empty
  shape](#a-closed-empty-shape-is-a-defect-until-proven)). A replicator is the exception: its rows exist for every
  name whatever its row factory is, so a row the trace cannot enumerate is the open shape of the class the
  replicator states for its rows (`FormShapeProjector::isRowShape()`, `ReplicatorRowClass::ofReplicator()`, reason
  `unresolved_row_factory`), and the replicator stays a `FormReplicatorType`; the bare class's `ArrayAccess<string,
  IComponent>` stub would answer an integer offset "does not exist".
- **The form itself carries its shape**, which puts every name on it in reach of the diagnostic: a template's
  `{var $form = $control['form']}` reads everything below off that carrier. A form whose origin was never read is open
  by construction.

Both answers then pass the component area's `Component\Tree\ComponentReadTypeResolver`, which narrows them to the
classes the component tree proves and never widens them: a `FormShapeType` or `FormReplicatorType` keeps its shape and
takes the subclass (`FormComponentTypeNarrowing`, `withClass()`), and a proven `*ERROR*` stays. With
`orisai.nette.forms.enabled: false` the tree narrows the declared types. The tree reads nette/forms' own factories from
its own model (`Component\Model\FormFactories`, independent of the Forms catalog), so a field the shape leaves `mixed`
is still typed by the class its factory creates.

## Reading a child

- **Throwing and no-throw spellings.** `$form['x']`, `getComponent('x')` and `offsetGet('x')` are the throwing read
  (`Nette\ComponentModel\ArrayAccess` delegates to `getComponent()`); `isset($form['x'])`, `offsetExists('x')` and
  `getComponent('x', false)` are existence checks, never reported as a read. The no-throw `getComponent()` adds `null`
  where the name may be missing and is exactly `null` where the throwing read is certainly missing.
- **Maybe-presence widens the value, not the component.** `$form['a']` of a conditional add is the control class (the
  throwing read never returns null); `getValues()` makes the field nullable. Only a name the shape proves absent is
  reported, once, by `orisai.nette.component.noSuchComponent`, never as a `null` arm guarded at every use.
- **One decision for finding and type.** `Forms\Rule\FormReadJudge` decides a read once, for
  `FormShapeUnknownAccessRule`'s findings and for `FormAccessExpressionTypeResolver`'s type, which asks it before any
  other answer for an offset, `getComponent()` or `offsetGet()` read (`judgeLookup()`). A certainly missing read is
  `*ERROR*`: an `IComponent` in its place makes PHPStan report the same mistake again (an undefined method of
  `IComponent`, an undefined property, `Cannot access offset`). Neither the projector nor the walk mints an `*ERROR*`
  of its own; an absence the judge does not report (a read in a closure) is `IComponent`, so PHPStan's error on what
  follows stands. `ReadTypeAgreementSpawnTest` walks every read of the fixtures: no certain read typed otherwise, no
  `*ERROR*` without a certain finding.
- A read judged at the end of the run (a handler's read of a form whose names other code may add) stays `IComponent`
  while the workers analyse; its certain `noSuchComponent` names PHPStan's error in its tip (`ReadFollowUpNodeVisitor`).
- A hop of an existence check `constantExistenceCheck` reports as never existing (`isset($form['nosuch']['inner'])`)
  is PHPStan's error type, computed by the rule's own `ExistenceCheckHop`, so PHPStan adds no
  `offsetAccess.nonOffsetAccessible` (`ReadTypeAgreementSpawnTest`).
- **A control whose value could not be read still resolves as its class**; only the value side degrades, and reaching
  it is reported once as `orisai.nette.forms.partiallyUnknown`.

## Closed shapes and dynamic access

What the analysis sees added is all a form has. At runtime any package may add, change or remove a component of any
form, but changing and removing that way almost never happens, so "every component possibly missing, every type
`mixed`" would be impractical; a package that adds a component handles it by name. The trade-off cannot be resolved
without a visibility concept in Nette's component model.

- A key the analysis does not know is an error statically, though not at runtime.
- A read with a computed name (`$form[$name]`, `getComponent($name)`, `offsetGet($name)`, `$values[$name]`,
  `$values->$name`) is not the union of the known children, because the component read is likely one somebody else
  added: it is the component model's `IComponent` (`IComponent|null` for the no-throw `getComponent()`), `mixed` (or
  PHP's dynamic property type of a mapped object) for values. The answer is `Component\Type\DynamicChildRead`, asked by
  `ComponentReadTypeResolver` (ahead of phpstan-nette's `mixed` for `getComponent()`) and by
  `ComponentModelAccessDynamicReturnTypeExtension`.
- A finite union of literal names is a set of explicit keys, each resolved; the read is the union, `IComponent` where
  one resolves to nothing (`MLiteralNameUnionOffset`).
- A replicator row read by a computed index is the row its factory creates.
- A literal name on an open shape (names from data, a dynamic method name, a component under a name the analysis
  cannot read) is `possiblyNoSuchComponent` wherever the form is read, unless a guard covers it: `isset()`,
  `getComponent('x', false) !== null`, an early return, `??` (`Component\Shape\ExistenceGuard`, shared with the
  component tree's rule), or a `try` catching `Nette\InvalidArgumentException` or a supertype. On a closed shape it is
  `noSuchComponent`, inside such a `try` too.
- A receiver typed by its class alone (an event handler's `Form $form`, `$form = $this['form']` in a signal) is judged
  against the shape `ContainerModel::resolveFormShapeFromExpression()` resolves (a variable through its last
  assignment before the read); where nothing resolves, nothing is judged.
- **A certain `noSuchComponent` needs a shape complete for the object read**: the builder at the time it runs, a
  component read, or the handler of a `createComponent<Name>()` factory returning the form (other code's adds folded
  in). A handler registered by any other method (a factory method returning the form, `addComponent()`, a property)
  gets `registered_outside_factory`, a read in a closure capturing the form and not certainly running in place
  `deferred_read` (the rule's own copy of the shape): both are at most `possiblyNoSuchComponent` and `possiblyMissingValue`.
- A form class building itself is read with what its parent's constructor adds (Nette's own constructors add nothing
  but the `_form_` tracker of a named form, never reported) and with its buttons (`componentTypes`).
- Every certain finding of the fixtures is pinned with its reason by `CertainMissingComponentGuardTest`.

## Component paths

`Container::getComponent()` splits a name on `IComponent::NameSeparator` (`-`) and descends, and
`ArrayAccess::offsetGet()` delegates to it, so `$form['a-b']`, `$form['a']['b']`, `getComponent('a-b')` and
`getComponent('a')->getComponent('b')` are one lookup. Every consumer resolves them through one walk,
`Forms\Shape\ShapePath` over the name syntax of `Component\Shape\ComponentPath`, whether it asks for a type, definite
existence or absence.

- **A decimal segment past a replicator is a row**, never an own child: Nette casts an int offset to a string and
  `NameRegexp` accepts digits, so `$rep[0]`, `$rep['0']` and the `0` in `$rep['0-x']` are one component. A name below
  it is judged on the row shape.
- **A row segment is a possible existence claim** to PHPStan's offset-existence question, so a check of a row is not
  reported as constant: the row may not be among those the defaults and the request give, though a read, and the check
  itself, creates it.
- **An empty segment** (`'a-'`, `'-a'`, `'a--b'`, `'-'`) can never name a component, since `addComponent()` applies the
  same `NameRegexp`: `shapeInvalidComponentName`, the one path diagnostic that needs no closed shape. Without the
  shared walk the template channel resolved such a path to `Container::createComponent()`'s own type (an unmatched
  segment falls back to a `createComponent<Name>` lookup and `ucfirst('')` is `''`); it degrades to `IComponent`.
- A provably absent intermediate segment is reported like an absent leaf (Nette throws the same message).
- An intermediate segment that exists but is no container degrades: the shape carries no reflection to prove a control
  class is not an `IContainer`.

## Iterating children

- `getComponents()` without arguments of any traced container yields the union of its immediate children, a container
  as its shape; `getControls()` yields every leaf control, containers and replicators flattened.
- Both narrow only where the shape is closed and reached directly (`$this[...]`, a handler's form parameter, a factory
  return, a value PHPStan types as a traced shape); otherwise the declared type stands (the union with the declared
  `IComponent` is `IComponent`).
- A UI component's children are no shape: its `createComponent<Name>()` factories name some of them, while
  `addComponent()`, an offset write, a subclass or a caller outside the class add others. `dumpComponent()` shows the
  factories' components in an open shape, and its `getComponents()` keeps the declared type.
- `getComponents(false, $class)` (component-model 3; on 4 any argument throws) yields the children the filter admits,
  and of a receiver whose children are not known (an open shape, a UI component) the filter's class;
  `getComponents(true, …)` is left to Nette's typing.
- Two containers of one class are two shapes in the union: `FormShapeType::isSuperTypeOf()` answers maybe for another
  shape of its class, as for a validated form. A value narrowed from it by `instanceof Container` is the union of the
  containers, and its own `getComponents()` yields each one's children (`ContainerModel::shapesForIterator()`).
- A local's trace never types an element of `getComponents()`: it may be a control as well as a container, which the
  trace does not tell apart and PHPStan's narrowing does (`TracedFormShapes::held()`). Typing it as the join of every
  child lost the controls of a nested loop. Pinned by `CmGetComponentsContainers{Iterator,Iterable,Array}`.
- Of a replicator, `getComponents(false, …)` on component-model 3 yields the rows and the own children
  (`ComponentModelAccessDynamicReturnTypeExtension::replicatorComponents()`). A closed own shape with no children has
  none (`ContainerModel::immediateChildrenOf()` answers `never`): "any component" joined with the filter `Container`
  swallowed the rows.
- A row Kdyby's own code creates (a read by a name the own children lack runs Kdyby's `createComponent()`, a default
  row) is a child of the replicator in the tree, and the projection leaves it out of the own children
  (`FormShapeProjection::kdybyRows()`: every object the name holds was created in Kdyby's replicator file)
  (`ReplicatorGetComponentsAfterRowRead`, Kdyby 2).
- **The collection type is the one the installed method declares**, the children as its value type
  (`ComponentModelAccessDynamicReturnTypeExtension` reads the native return): `array` → `array<int|string, …>`,
  `iterable` → `iterable<int|string, …>`, `\Iterator` → `Iterator<int|string, …>`, anything else not narrowed. A
  collection the method does not declare is unsound: nette/forms 3.3's `getControls(): iterable` returns an
  `IteratorAggregate`, and a narrowed `Iterator` let `->current()` through. nette/forms 3.3's `getControls()` yields
  each control under its name from a generator (`Iterables::repeatable()`), so a numeric name stays a string key:
  `iterable<string, …>`.

| installed | `getComponents()` | `getControls()` |
|---|---|---|
| component-model 3.0, forms 3.1 | `Iterator` | `Iterator` |
| component-model 3.2, forms 3.2 | `iterable` | `Iterator` |
| component-model 3.2, forms 3.3 | `iterable` | `iterable` |
| component-model 4, forms 3.3 | `array` | `iterable` |

On component-model 4 the unnarrowed `getComponents()` is `array<int|string, IComponent>` with Forms analysis on or off:
phpstan-nette's `Container.stub` declares `Iterator`, which PHPStan drops against the native `array`. No profile
installs component-model 3.2 with forms 3.3, so that row is untested. `CmGetComponentsControls`,
`CmGetComponentsIterable` and `CmGetComponentsArray` pin one other row each (the last also `->current()` reported);
`CmGetComponentsFormsDisabled` pins the fallback with Forms analysis off.

## A local's read

`FormAccessExpressionTypeResolver::variableType()` types a variable PHPStan types as a forms container or a
`BaseControl` (one lookup in the scope): the body's statements are traced on their own once (`FormShapes::local()`,
`functionLocal()`, `script()`), the paths reaching each statement and call observed (`Tracing\Compose\PathObserver`,
`Forms\Tracing\BodyPositions`), and the form each read of each local holds there is kept per body in the shape store
(`TracedFormShapes::bodyAnswer()`).

- **A local's read takes the trace's form at the read**: the join of the paths reaching the innermost statement or
  call holding it, so a name the body adds later is not there yet (`TracedLocalFormPositions`).
- A read before an add that throws on every path is the certain absence PHP gives (`$form = new AppForm();
  $form['late']; $form->addText('late');`).
- **"Added earlier" means added to the same traced object.** A local assigned again holds the object the last
  assignment reaching the read gave it (`$form = new A; $form->addText('first'); $form = new A; $form['first']`:
  `first` does not exist).
- **What is answered** (`TracedFormShapes::reads()`): every variable occurrence but `$this` and the parameters (a
  method's parameter is the handler's or helper's answer; a reassigned parameter is never answered). Inside a closure
  only a captured local, with the form at the closure's runs where it certainly runs in place
  ([below](#a-closure-running-in-place)), else with the form where the body is left; the target of a statement-level `=`/`=&` or an
  `offsetSet()` receiver also with the form where the body is left (`writtenAt()`); any other occurrence with the
  core's ids at the reached statement (`BodyPositions::at()`).
- **A local that may hold an object the body did not create is open** (`UNRESOLVED_ORIGIN`): a parameter or an
  arm of a ternary, a coalesce or a match the trace knows no object of holds the core's `ValueId::UNKNOWN`, so
  `$flag ? $other : $form` with a parameter `$other` reads every name as possible (`UnidentifiedArms`).
- **The answer is the projection of the identities the local holds at the read**, not a copy, so a later add through
  any reference to the same object is in it. A clone is a new identity (an add through either object does not reach
  the other).
- It is taken only where the body created the objects (`LocalAnswer::isCreated()`, `TracedFormShapes::createdHere()`):
  every identity walks up the tree's holders to a container no container holds. A holder that is no allocation (the
  traced `@this`, an unknown child) or a replicator (a row's children are its factory's) makes the answer not the
  body's.
- A value the body stores or passes on (`HandedExpressions`: a local, a call) also has the form it is from there to where
  the body is left (`LocalAnswer::getHanded()`), as a template it is handed to reads it later; asked for in a body naming a template only. The result of a call is
  kept to the end of the body under a local of its own (`FormsTraceHooks::handedResults()`).
- A container local → `FormShapeType`; a replicator local → `FormReplicatorType(own class, row class, rows, own)`
  only where the rows are usable and the class is within the declared type (`FormShapeProjection::rows()`: the same row
  callback `container()` runs, under the name and parent the tree holds the replicator at); a control local → the
  container slot's `FormControlType` (`heldControl()`), only within the declared type.
- A replicator local reads like the bracket expression: `ContainerModel::resolveForRoot()` reads a chain off a
  `FormReplicatorType` root and `resolveReplicatorInnerObject()` takes its row (`getRowType()`), so
  `ReplicatorMethodReturnTypeExtension` and `replicatorComponents()` answer it.
- A replicator a method creates without keeping it (`$form->addDynamic('rows', …)` whose result nothing holds, one
  added by `addComponent()` in a helper, a factory service's `create()`) is held by the form in the trace's tree, so its
  rows are the factory's shape wherever the form is read (`MUnheldLocalReplicator`).
- **A value read again under a condition on it.** PHPStan asks an expression type resolver before the type a condition
  specified, so `FormAccessExpressionTypeResolver` intersects a `getValue()`/`getValues()` answer with the scope's
  specified type where it holds one (`MValueNarrowedByCondition`).
- Pinned by `InferenceTracedLocalFormRuleTest`, `MScriptFormAtRead`, `MNoLocalFormInFile` (a factory-created form in a
  file with no `new Form()`, parameters, properties, a script), `MLocalAliasesShareTheObject`, `ReplicatorLocalRows`
  (Kdyby 3), `ReplicatorGetComponentsRows`, `AddIndexSaltTest` and `TracedShapeCostTest`.

### A closure running in place

A read of a captured local in a closure that certainly runs in place takes the form at that point
(`Forms\Tracing\ClosureRuns`, `ClosureUses`):

```php
array_map(static function () use ($form): void { isset($form['a']); }, [1]); // never exists
$form->addText('a');
```

- **In place** is what PHPStan takes as immediately invoked (a function's callable parameter unless
  `@param-later-invoked-callable`, a method's only with `@param-immediately-invoked-callable`), a closure called where it
  is written, and a local closure called in the same body or in a closure itself in place. The core answers it
  (`Frame::isInPlace()`); no list of functions is kept here.
- Every run counts: the read is judged on the join of the forms at the runs, so a name one run holds and another does
  not is possible. A run of a call whose body the trace follows to the invocation is taken there, with what the callee
  added before it.
- A callback and a recursive closure may run again: the join holds what the run left too (`if (!isset($form['a']))
  { $form->addText('a'); }` in an `array_map()` is no constant check).
- **Anything else done with the closure keeps the form where the body is left**: an event, a property, a return, an
  array, a later-invoked parameter, a closure written in such a closure. One both called and kept is judged on the join
  of both.
- An in-place read of the body's own form is no `deferred_read`: a name absent at every run is `noSuchComponent`, also
  where an add before the closure's creation would prove it, as a removal may stand between the creation and the run.
- A method's parameter captured by the closure stays the handler's or helper's answer.
- Pinned by `Fixtures/Rule/ClosuresInPlace.php` and `ClosureInPlaceInvalidationTest`.

## A name held on some paths only, at the read

A check of a container covers the children all containers of the name hold, and the tip names the methods adding the
child: [A control held on some paths only](latte-forms.md#a-control-held-on-some-paths-only).

A shape is the form's on every path, so a name held on some paths is `possiblyNoSuchComponent` where it is read
(`FormShapeUnknownAccessRule`). The rule also asks the read's own code (`Forms\Rule\ReadPoint`,
`InferenceReadPointRuleTest`): the statements that certainly ran before the read, in each enclosing statement list
(function body, branch arm, loop or closure body) the statements before the one holding it, nothing inside an earlier
branch.

- **A read of the name the code has passed proves it** ([A read already passed](component.md#a-read-already-passed)),
  by the scope, not by the statements.
- **An add of the name on the read's receiver among them proves it**, on every shape, closed or open, since the add
  certainly made the name exist: an `add…('x')` call, `addComponent($c, 'x')`, `$form['x'] = …`, an `if` with an
  `else` every arm of which adds it or leaves the function, and a call `$this->m($form)` of a method that cannot be
  overridden (private, final, of a final class) whose own statements certainly add it to that parameter and neither
  write the parameter nor remove a child (at most three calls deep; there an arm returning does not count as leaving).
- **In a template** the add is one its own code makes (`{do $form->addText('x')}`). A name the form lacks that the
  template adds anywhere else (on some paths, in another block, on another variable of the form), or an add under a name
  that is no literal, makes the finding possible (`TemplateAdds`), as a tag's is
  ([latte-forms.md](latte-forms.md)). The adds of an including template are
  not known to a read.
- Also through the variable holding a container (`$box = $form->addContainer('box'); … $box->addText('x'); …
  $form['box']['x']`), while the variable still holds the object the add was made on (below).
- A closure runs after it was created, so an add before its creation proves a read inside it of a by-value capture the
  closure does not write; a closure handed to the add of the name itself (a row factory reading the replicator) runs
  only once the add did.
- Components are taken as not removed in between, as the shapes take them.
- `isset()`/`getComponent($name, false) !== null` of the read a variable is an alias of guards it (`$edit =
  $form['inline_edit']` written once, before the read, from a read on `$this` or on a variable the function never
  writes).
- The `getComponent($name, false)` guard is looked up in both spellings PHPStan keys it by: `false` is `\false` outside
  a namespace, which is how a compiled template spells it.
- **A read the rule judges certain is typed as PHPStan's error type**, from the same verdict (`FormReadJudge`, one
  decision for the finding and the type), so nothing is reported twice; an error type never stands where no certain
  finding does.

### Read points on the core's variable effects

`ReadPoint`, `EventContextLocator` and `VisibleAdds::innermostClosure()` walk no syntax of their own: they ask
`Forms\Rule\Effects\Selection` over the core's `VariableEffects` of the body (`Effects\Bodies`: a function-like's, or
the statements no function-like holds as a `{main}` function). Only an add's or removal's own syntax (`addText('x')`,
`$form['x'] = …`) and the domain's events (`on*`, `addRule`/`addFilter`/`addCondition`) are read off the syntax.

**An add proves a later read only while the variable still holds the form it was made on.** Each a class of its own:

- a variable bound by reference anywhere in the body (`use (&$form)`, `$alias = &$form`, `global`, `static`, a
  by-reference parameter or `foreach`) may be changed by any call: no add on it proves a later read;
- an assignment, `unset($v)`, a `foreach` key or value, a destructuring (also of ignored values, `[$form] = [new
  Form()]`), `catch`, `++`/`--`, a reference rebinding, `include`, `eval` and `extract()` (every variable) between the
  add and the read change the variable, in the body holding the read or a closure enclosing it;
- a write in the body of a closure the read is not in changes no outer variable;
- a store into a property (`$form->action = …`) writes no variable: an alias of a read on it and the holder of a
  container stay valid;
- `unset($other)` changes `$other` only; `unset()` of an offset or a property and `removeComponent()` are removals of
  every name, which end every proof between;
- a variable passed by reference to a call that may write it ends the proof. `Selection::byReferenceWrites()` lists
  them at the syntax tier first; only when a receiver's name is among them is the body's scope tier completed
  (`ReadPoint::addedBefore()` with `Effects\ScopedBodies::complete()` from `FormReadJudge`, so the rule and the type
  judge alike; `VisibleAdds` passes none) by the core's whole-body pass (`ScopeWalks::ofBody()`, once per body and
  process, under the open question `read point scope\0<file>\0<position>`; a read typed inside that pass is cut and
  answers at the syntax tier). `fill($form)` taking `Form &$form` ends the proof, `keep($form)` by value or
  `preg_match(…, $matches)` do not; a by-reference parameter without `@param-out` ends it, `@param-out` or a callee
  the trace follows restores what is known after it. A trait's method, a file's top level and an anonymous class's
  method have no scope tier: any variable argument may write.

Each class is pinned in `Fixtures/Rule/ReadPointEffects.php` and `Fixtures/Type/ReadPointEffects.php`;
`ReadPointByReferenceTest` pins the three tiers (no completer, one that never completes, `ScopedBodies`).

**The statements holding a node** come from `VariableEffects::structure()`. `ReadPoint::point()` enters the body
whose structure knows the read, else the closure around it (`closureAround()`; the call it is handed to is
`Selection::callTaking()`), else the function, method or property hook whose span holds it; the statements before the
read are those before each position of `chainOf()`, and "ran before" is `isEarlierSibling()` in the body that knows
the write. A method of an anonymous class is a body of its own (an add before the statement creating the class proves
nothing in it); a closure of a constant expression (a property or parameter default, a class constant, an attribute)
starts a chain of its own, and `VisibleAdds` takes a property default's closure as the read's root
(`ReadPointDeclarationsTest`). `ReadPointCostTest` counts node visits of the effects pass: 1,331 at 100 controls,
2,656 at 200, linear in the body.

**A correlated condition is no guard.** `if ($this->isLocal) { $form->addSelect('sk'); }` read under another
`if ($this->isLocal)` stays possible; the user guards the read with `isset()`. About a fifth of a consumer
application's new findings were of this kind. Reading it inside one body would need:

- the read side, which is cheap: `$scope->getType($cond)->isTrue()` at the read, keyed by the printed expression,
  `rememberPossiblyImpureFunctionValues` keeping a method call's result until an impure call on its object;
- the add side, which is not: `ComponentSlot`'s presence would carry the printed condition of every path adding the
  name, threaded through every join, the store, `TypeCanonicalizer` and the trace's domain, with a new store format;
- soundness the scope does not give: after the first `if` without an `else` the merged scope forgets the condition,
  and the scope proves the condition true at the read, not unchanged since the add (a property write, an impure call
  or a by-reference call in between); telling that needs a statement-level "unchanged since" check PHPStan does not
  expose.

A read in another method is out of reach of both sides.

## A read of a form instance

A read whose form instance the analysis knows (a path of literal names from `$this`, the first parameter of a handler
the class's factories register, `FormShapes::handlerFactories()`, unwritten before the read, `{input x}` in
`{form form}` per renderer) is judged by the shape, except where the shape lacks the name and is open only for
`EXTERNAL_MUTATION_UNMODELLED`. There `FormShapeUnknownAccessRule` emits a pending entry
(`FormPendingExistenceCollector`) instead of `possiblyNoSuchComponent`, and the end of the run judges it through
`ChildExistence` with the instance rules of the component area ([component.md](component.md),
`FormExistencePendingJudgement`): no fact reaching the instance is a certain "does not exist", one is "may not exist"
with the tip naming what may add it. `{input x}` of a renderer's form asks the same adds
(`ResolvedForm::unresolvedOnlyOutside()`; `PendingFormMacroRule`, judged by `FormMacroPendingJudgement`, which reports
`noSuchComponent` where nothing reaches it and stays silent otherwise). One read gives one finding: the component rule
skips form containers; the identifiers and messages are the forms ones.

The presence stays the shape's. The component tree alone is less precise on forms (a callback stored on an event and
run later adds nothing in it; `MEventStoredCallbackSpellings` would turn certain), and a closed shape keeps its answer,
because on the fixtures the instance judgement makes every certain read on a form possible: a test double's submit
button closure hands `$button->getParent()` (which may be any form) to a callable, the Kdyby `addRemoveOnClick()`
pattern. Pinned by `FormInstanceExistenceSpawnTest` (a signal's and a helper's `add*()`, an element write, another
presenter's form, a method nothing calls, a delegating `add*()`, a handler, a template; per class on a run of the
reading file alone).

**An override of `offsetGet()`**, the form's own or of the component that gave the form or container, makes a read the
form does not answer `childReadOpaque` instead of missing or possibly missing (`FormReadJudge`, asking the component
area's `OverriddenReads`; the rule is in [component.md](component.md#orisainettecomponentchildreadopaque)). The read is
not typed as an error, `getComponent('x', false)` not as `null`, and an existence check of a form so given is silent.
Where only a subclass of the component giving the form has the override, the read is `possiblyNoSuchComponent`, with the
subclass in the tip.

## Existence checks whose answer is already known

The existence identifiers are the component area's (`noSuchComponent`, `possiblyNoSuchComponent`,
`constantExistenceCheck`, `shapeInvalidComponentName`): presenters and controls are judged from the component tree,
forms and form containers from the shape here, and the tree's rule stays silent on a form. The shape decides inside a
form because it is the more precise where they differ: it orders a callback's adds after the read
(`MCallbackInvocationTiming`, `$this['later']['viaLater']`: absent for the shape, maybe for the tree, which joins the
callback's add as a possible path), and it reads the form's annotations and catalogs.

- **`isset($form['x'])` is not passive.** `offsetExists()` is `getComponent($name, false) !== null`, which runs the
  lazy create-and-attach block. So a held child makes the check constantly true, and so does a declared
  `createComponentX()` factory, because the check builds and attaches the child (`createComponent()` throws for a
  factory that neither returns nor attaches). Constantly false is "neither held nor buildable".
- An `isset()` marks its access as an existence check, so the absence rule stays silent on it: a name gets at most one
  report from the pair, both reading presence through `ShapePath`.
- `empty($form['x'])` runs `offsetExists()`, then `offsetGet()` where that is true, and no component is falsy, so it is
  judged as `isset()` is: always held makes it false, never held makes it true, neither throws
  (`EmptyComponentOffsetTest`).
- The left side of `??` checks presence as `isset()` does (`offsetExists()`, and a component is never null), so it is
  reported in both cases, on any receiver the check reads (`$owner['form']['a'] ?? null`): the analysis takes the
  place of such a condition, and a silent one hides that its other branch is dead.
- **"Always" needs every hop of the chain held** and a root that is not null (PHPStan answers a node of the check with
  null already removed, so the rule asks a copy of it). A hop on a container that is no form (`$this['form']`) is held
  where its class declares the factory, which the check runs; otherwise the chain is not decided. The outermost hop on
  such a container is the component tree's.
- **A removal makes "always" possible.** A shape that is not the form at one position of the traced body
  (`FormShapeType::isPositional()`) knows no removal after the form was built, so `ReadPoint::maybeRemovedBefore()`
  looks for one: in the holding function a removal of the name, or of a name not read, before the check, in a loop around
  it, or anywhere for a check in a closure; in another function of the file a removal of that name from the same
  spelling of the receiver or from a variable. A removal in another file is not looked for ([closed
  shapes](#closed-shapes-and-dynamic-access)).
- **A row a replicator creates when read always exists**, the check creates it
  ([containers, replicators, wizards](#containers-replicators-wizards)).
- **An override of `offsetGet()` makes "always" possible** wherever the check runs it: `??` and `empty()` on their last offset, and
  every offset before the last. `isset($form['x'])` runs only `offsetExists()` on the last one and stays certain.
- **PHPStan's own finding of the same check is dropped** (`FormExistenceCheckIgnoreExtension`: `isset.offset`,
  `empty.offset`, `nullCoalesce.offset` on a bound form) wherever the rule decides the chain, a possible answer included, but where only
  a child added on some paths makes it possible: there PHPStan reads the condition around the check
  (`{ifset $form['x']}` with `n:ifset="$form['x']"` inside it), and its finding stays. It asks the
  container for the rule only at such a finding: PHPStan creates every `IgnoreErrorExtension` on each run, a warm one
  and the stubs' validation before `bootstrapFiles` included, where the rule would parse the catalogs. `??=` is left to
  PHPStan. In a trait PHPStan reports a check constant in every using class once more at the end of
  the run, where no extension can tell it is the forms'.
- Not reported: a maybe (open shape, one arm, non-constant offset, unresolvable receiver); a `-`-joined path (Nette resolves it hop by hop); a `$values` property; an `isset()` whose
  result is discarded (the side effect is not called out, and the shape does not model the attachment, as for
  `$form['x']`).
- **PHPStan 2.3 prices the narrowing an `isset()` leaves on `$c['x']`** by `Type::getOffsetValueType()`, which
  answers the declared `offsetGet()` return (`IComponent`) without asking the dynamic return type extensions, and later
  reads keep it. `ComponentReadTypeResolver` answers such a read with the plain read's type whenever the scope holds
  the bare `IComponent` for it; a more specific narrowing (`instanceof`) is left alone (`IssetOffsetControl`,
  `IssetOffsetPresenter` in `tests/Unit/Forms/Inference/Fixtures/Type/`).

---

# Building: what the trace reads

## The forms domain on the tracing core

`Forms\Tracing\FormsTraceHooks` runs over the component tree's hooks (`NetteTracing\ComponentTree\
ComponentTreeTraceHooks`): the tree adds, removes and reads the children; the domain state (`FormsTraceState`) carries
the tree and, by the tree's identities, a `FieldRecord` per control and container. Models are PHP code like a test
stub ([tracing.md](tracing.md)): a model of a first-party method is judged as first-party code, of a vendor method as
vendor code.

**Ancestors of a held child.** `getParent()`, `lookup(X::class)` and `getForm()` of an object the tree holds as a child
return the container holding it (the nearest of class X), joined with an unknown object where the child is held on
some paths only or the slot may hold another object (`ComponentTreeModel::ancestorCall()`); a `lookup()` the trace
cannot read opens every ancestor (`ESCAPED`). Only calls in first-party code: a vendor body the trace follows keeps
the model "changes no child". An add on a value the trace types unknown is dropped, which would close a shape it
changed; resolving the ancestor keeps it.

**A call that cannot return null.** The condition `$call !== null` (and `=== null`) of a nullsafe hop is answered
not-null where every receiver resolves the method to a native return type without null, or the call is
`getComponent($name, false)` of a literal name every receiver certainly holds
(`ComponentTreeTraceHooks::returnsNull()`); never answered "is null", since a replicator or a component factory creates
any name on read.

**What a method call changes.** Before a call, a method call on a traced object changes its record:

- `setRequired()` (not inside a condition; a message PHPStan types a string in first-party code, `setRequired(t('…'))`,
  is taken as not empty), `addRule(Form::Filled)` / `Form::Required` outside a condition (Nette stores it as the
  required rule; inside `addCondition()` it is the condition's, `FormRulesParityTest`);
- `setNullable()`, `setDisabled()` (handed an array, a choice control disables those items and stays enabled),
  `setOmitted()`, nette/forms 3.3.2's `setFixedValue()` (`setDisabled()->setOmitted(false)->setValue()`, checked as a
  `setValue()`: `MFormFixedValue332`, `WriteFixedValue`; on older lines a method of that name is not Nette's and is not
  read);
- `setDefaultValue()`/`setValue()`: the literal type written, else PHPStan's type of the expression in first-party
  code (`Tracing\Compose\ExpressionTypes`, `ScopeValueTyper`'s per-body scope pass), else unknown;
- `setItems()`, `checkDefaultValue()`, `addRule()` with a cast rule or `:enum` (inside a condition chain held as
  `rules:<depth>:<control>`), `setMappedType()`, `setValidationScope()` (projected per scoped button into a
  `ScopedSubmitter`);
- `setDefaults()`/`setValues()` on a container: a literal array key by key, each value typed as a `setValue()`
  argument, nested arrays into containers; anything else writes an unknown value to every control below;
- an `@orisai-nette-form-disabler` method (every control below disabled), and any other call with its literal first
  argument (the catalog's `@orisai-nette-form-modifier` and read-by-argument methods);
- a switch argument (`setRequired`, `setNullable`, `setDisabled`, `setOmitted`, `checkDefaultValue`) PHPStan types
  `true` or `false` in first-party code switches by it; anything else that is no literal is unknown.

A factory's record keeps the factory's name, whose catalog entry types the value, and a choice factory's items. Paths
join facet by facet: a call on some paths is maybe, an argument the trace cannot read unknown. Reading the values
(`getValues()` and its siblings) changes no child. `$form->values` runs as `getValues()` and its write as
`setValues()` (SmartObject; `ValuesPropertyModelTest` per supported line). The modelled methods are pinned on the real
forms by `FormValuesParityTest::testTheModifiersTheFormsDomainModels()`.

**What bounds a record.** A path joins a path that went on from it wherever a branch changes a control on one side,
so both sides hold the values written before the branch. `FieldRecord`'s written values are therefore a set keyed by
the type's description (`VerbosityLevel::cache()`), and past `FieldRecord::MAX_WRITTEN` (8) distinct values the record
is written with something unknown (`writtenUnknown`): the read widens to what the control accepts. As a concatenated
list it doubled on each join and took a worker to 4 GB on a vendor data grid building its inner form in many branches.
Every other facet is keyed by what the code names (factories, rules, enums, called methods and their literal
arguments, the item and click handler expressions, the scope's paths), the tree's children by name and abstract
identity (`ValueId`), so every join of the domain is a union of finite sets. `FieldRecordTest` counts the values after
ten joins; `TraceBoundsTest` traces a builder of 28 such branches and a vendor-like grid's inner form (`Vendor/`). A
trace past its budget ends open (`TRACE_BUDGET`, [tracing.md](tracing.md)).

**Reads of a large builder.** `TracedFormShapes::positionAnswers()` runs inside `FieldValues::remembering()`, so each
distinct (class, record) is resolved once per body (`FieldValuesMemoTest` counts `FieldValues::resolved()`): a builder
of 200 controls each read by `addConditionOn($form['x'], …)` went from 15.5 s to 4.5 s under load 28.

**Names held in locals.** The tree takes a name from the argument scope-free (`ComponentTreeModel::literalsOf()`): a
literal, a class constant, a concatenation of them, either arm of a ternary, a parameter bound to one through the
bodies entered, and a local every write of which gives one (a plain assignment, the key or value of a foreach over an
array known item by item, destructured too by the literal keys leading to the variable). An add of a local written
with several names adds each on some paths (at most `MAX_NAMES`, 8; more opens the container for `DYNAMIC_NAME`); a
foreach over an empty array adds none.

- An array is known item by item (`ComponentTreeModel::itemsOf()`) as an array literal with literal or implicit keys
  (a key written again keeps its place and takes the later value), a class constant (by native reflection), or a local
  or bound parameter every write of which is one of them and whose items nothing writes (`writesItems()`: no element
  assigned, appended, incremented or unset, none taken by reference, not iterated by reference nor an element made a
  loop variable, neither the array nor an element handed to a call that may take it by reference: a function by its
  reflection, any method, static call or `new`).
- A compound or by-reference assignment, a destructuring assignment, a variable variable, a by-reference closure
  capture and a by-reference function argument (`extract()`, `parse_str()`) leave the name unknown.
- Assumed: a method or constructor taking a scalar local by reference does not change it (as `DeclaredClasses` takes a
  local assigned once); an array local handed to one is not read.
- The core keeps the items of an array literal by key where it is destructured where written, held in a local read
  only by a literal key, destructured or returned, or returned to a call consuming it so (`Summary\KeptItems`).

**Names PHPStan types.** An add whose name the scope-free reading does not know takes, in first-party code where the
forms trace has a scope typer (`ComponentTreeModel::addedNames()`), PHPStan's type of the argument when it is a union of
at most 8 constant strings, each possibly added (`array_keys(self::PRESETS)`, `'preset' . ucfirst($key)` over a
literal, an array-shape return, a folded `array_map()`). The type is taken only where every local it reads is an
unchanged parameter or written by plain assignments and foreach loops over such expressions, the items of each
iterated local written nowhere (`typable()`): PHPStan 2.4 keeps `array{'a', 'b'}` after
`foreach ($names as &$one) { $one .= '_x'; }`, and an array appended to on some path is not read. The files the type
rests on join the trace's read set. The component tree's own trace (presenter and control children) has no typer and
reads names scope-free only. Reads and removals take one literal name only (`literalOf()`).

**A loop over a known array runs once per item** ([principles](principles.md#names-a-loop-or-a-choice-gives)). The core
unrolls a `foreach` whose body has no `break`, `continue`, `return`, `throw`, `goto` or `yield` of its own and writes no
loop variable (`SummaryBuilder::unrolled()`), at most eight arrays of eight items. The items come from an array
literal in the head or `ComponentTreeModel::iteratedItems()`: scope-free a class constant, a parameter bound to a known
array, a local assigned one once before the loop (no `goto`, `include` or `eval` in the body) whose items nothing
writes, or an enum's `cases()`; else, in first-party code, each constant array PHPStan types the expression as
(`typedItems()`, each combination of optional keys one array) where nothing takes an element by reference
(`referencesItems()`). The body runs per item with the loop variables bound in its frame (`Frame::withBoundLocals()`),
which `literalsOf()` reads first, also through a parameter of a called helper. A name read off a bound enum case is
its name, value or a method's return for it (`enumCasesOf()`, `EnumCases::property()`, `EnumCases::method()`, the
method's body through the core's `MethodSummaries`). Each name is then added for certain; a catch around the loop sees
each optional. Any other loop adds each name on some paths (`LiteralLoopAddsSpawnTest`, `KnownLoopAddsSpawnTest`,
`MatrixAssert/LoopNames`, `LoopNamesCertain`, `LoopNamesTyped`, `MatrixAssertPhp81/EnumNames`).

**Container factories.** `NetteTracing\ComponentTree\ContainerFactories` is the tree's extension point for methods
outside the component model that add a child of a known class: `Forms\Tracing\CatalogContainerFactories` answers a
vendor method whose only `@orisai-nette-form-adds` names a class, a catalog replicator factory (Kdyby's `addDynamic()`,
also as an extension method, offered through the core's `TraceHooks::undeclaredCall()`), and an undeclared `add*()`
whose `@method` returns one component class. A row factory (a closure handed to a catalog replicator method) is kept by
its parent and name and run with a row as its first parameter (`Composer::invokeClosure()`).

**Kdyby's replicator code changes rows only** (`FormsTraceHooks::inKdybyReplicator()`, pinned against kdyby/forms-
replicator 2.0 and 3.0 by `KdybyReplicatorModelTest`): what Kdyby's frames, and the vendor frames they call, hand to
code the trace does not read opens nothing, and attaching a replicator whose `attached()` is Kdyby's keeps its own
children; a first-party override of `attached()` keeps the opening.

**The projection.** `FormShapeProjection` turns the tree's children (names, presence, classes, nested containers, a
replicator's row and own children) and the records (`FieldValues`, the value resolution of an add call's chain) into a
`FormShape`. Why the tree may hold more children becomes the unknown reasons (`FormShapeProjection::OPEN_REASONS`):
`DYNAMIC_NAME`, `UNFOLLOWED_CALL` for a container handed to unread code or an override, `UNRESOLVED_ORIGIN` for one
created by unread code or a child whose object the trace does not know, `EXTENSION_METHOD` for an add method the
container does not declare, `CALLBACK_TIMING` for a stored handler the trace does not run, `TRACE_BUDGET`.

**Beyond the builder**, the trace's answer of a component (`TracedFormShapes`) holds:

- the rows of its replicators, traced with the owning class as `$this` (`row()`, every spelling of the row factory). A row
  asked for again while it is traced (a row factory registering a replicator whose rows it builds, a comment tree, two
  factories building each other's rows) is cut by an `OpenQuestions` guard and is open for `CYCLE`, the rows read
  before the cut keeping their shape (`ReplicatorRowFactoryRecursion`, which ran out of memory without the cut);
- the adds the registration index records outside the builder ([outside adds](#fields-added-from-outside-the-builder));
- the callbacks stored on the events of its forms and containers ([stored callbacks](#callbacks-stored-on-an-event)).

`FormReadNarrowingTest` (`tests/Integration/Forms/Narrowing`) analyses every form read of the Forms fixtures and pins
that no finding downgrades an add the read's own code proves, template reads through the Latte bridge included.

## Adds, conditions and removals

- `add*()`, an offset assignment and `addComponent()` contribute the same shape, containers and replicators included
  (`$form['rep'] = new Replicator($factory)` reads the factory from the constructor call). A non-literal name opens the
  shape.
- An add reached only under a runtime condition is maybe-present: a statement-level `if`/`switch`/loop, a ternary arm,
  the right of `&&`/`||`, a `??`/`??=` fallback, a `match` arm, a nullsafe receiver. A compound statement's header runs
  at least once (`if`/`switch`/`do`/`while` condition, `foreach` expression, `for` init: present), a `for` step and an
  `elseif` condition may not (optional).
- A modifier on the control never proves the add ran, whichever spelling reaches it (chained, a bound variable, an
  offset or `getComponent()` re-read).
- `removeComponent()` and `unset()` with a literal name drop the child; under a condition it becomes optional; by a
  non-literal name the shape opens.
- A factory returning different forms on different paths is the join of them, a field of one path maybe-present.
- An `include`/`require` exposes the locals its `IncludeResolver` answer names, every local and `$this` without an
  answer ([tracing.md](tracing.md)); a form no named local reaches stays closed after it. A local the include may
  write (no answer, or a target file writing it) may hold another form after it: every field becomes maybe-present.

## Aliases, rebinds, pulled children and helpers

The trace follows objects, not variable names, so these are identity facts of the core
([object-identity.md](object-identity.md)):

- An alias shares the object: an add through it reaches the form (`MLocalAliasesShareTheObject`: container, alias,
  nested, reassigned, closure by value and by reference, helper handed, control switches through a local and an
  alias).
- A rebind points the variable at another object; what the earlier object held does not describe it. A rebind to an
  object the trace does not know (by reference, a destructuring, a `catch` variable) leaves the local untyped
  (`RebindForms`).
- A child pulled into a local is the tree's child: an add through `$probe->getForm()` adds to the form
  (`PulledChildHandle`).
- A helper the form is handed to is followed ([principles](principles.md#follow-calls-to-prove-them)), so what it adds
  belongs to the form handed at each call; a helper's `return` is an exit with the form as it stands there. A body the
  trace cannot read opens the containers it is handed (`UNFOLLOWED_CALL`).
- **"The body attaches nothing" is kept apart from "the body could not be read."** PHPStan hands a file outside the
  CLI-narrowed analysed set to a parser that strips method bodies, and a stripped body is an empty one.
  `CalleeShapeResolver` proves the statements it holds are the source's: every top-level statement carries a source
  position (a stripped body's are synthesised and carry none), and an empty list is believed only where the source
  between the method's braces is empty (`bodyIsFullyVisible()`, `sourceBodyIsEmpty()`); a body it cannot vouch for is
  left unread. It also skips `phar://` and missing files before parsing.

## Callbacks and events

**A callable handed to a call** runs as PHPStan's `@param-immediately-invoked-callable` / `@param-later-invoked-callable`
on the parameter says (the core's `CallableComposition`): immediately, its adds are in the shape; later, the
render-time shape lacks them and stays closed; unknown, it runs as an arm the path may skip. Absence is the dangerous
direction, since absence is what becomes a report, so an unknown timing never claims it.

### Callbacks stored on an event

`$form->onSuccess[] = …` is a store, not a call. Each handler stored on an event of a form or container is fired once
after the builder as an arm the path may skip (`TracedFormShapes::fired()`); a handler stored on a control, or one the
trace cannot run that may add a component, opens the containers it is stored on for `CALLBACK_TIMING`
(`openedForUnfired()`). What a fired handler hands to code the trace does not read opens nothing.

The answer is maybe and never no: Nette fires `onSuccess` during processing, before rendering, so the registration is
deferred relative to the factory but not to every reader, and a reader may be any method of the class, one reached
from the handler or under `if ($form->isSuccess())` included. Proving absence needs the reader set enumerable, which a
`public` method's is not, and `private` is necessary but not sufficient (a closure of the class reaches it). A handler
that only processes values, nearly every real one, registers nothing and the shape stays closed.

Each handler is handed the object it is stored on at the positions the event passes it at, by the handler's own answer
(`EventSenders::handlerPositions()` through `Forms\Tracing\FiredHandlerArguments`, the core's per-handler
`Tracing\Compose\HandlerArguments`): `$this->onPick($value, $this)` binds a handler's second parameter; a parameter
nette/forms gives the values (`array $values` first, before 3.3 any second one) is unknown, never the form; a handler of
a type-dispatched event whose parameters the trace cannot read is handed nothing.

## Handlers and helpers given a form

- **`handlerParam()`** is the form a method appended to an event is given: `onSuccess`, `onSubmit`, `onError`,
  `onValidate`, `onRender`, an application form's `onAnchor`, a first-party form's own `$this->onSelect($this, …)`
  ([component.md](component.md), event senders); joined over the methods appending it and over the objects (a handler
  on two forms reads a name only one holds as possible). A method that is no component factory hands the form on
  (`REGISTERED_OUTSIDE_FACTORY`); appended to an object the trace does not know, the handler is given a form open with
  `UNRESOLVED_ORIGIN`.
- **The handler parameter is the form only where the handler is bound on that form.** A factory building several forms
  and binding a handler on one it does not return gives that handler the bound form's shape, never the returned one's.
- **A button handler** gets the button; `$button->getForm()` is typed (`ButtonFormTypeResolver` through
  `ContainerModel::resolveButtonFormShape()`) as the form the button was added to. The receiver of `onClick` is peeled
  back to the form variable (`RegistrationRecognizer::eventReceiverRoot()`: `add*` calls, literal offsets,
  `getComponent()` hops, a local bound once to such a chain). A method handler is indexed under `bf:<class>::<method>`,
  so the button parameter is never typed as the form, and only from a `createComponent*()` returning that form; the
  button must be the first parameter, typed `SubmitButton` or a subclass, never reassigned, and `getForm()` must use the
  default `$throw`. nette/forms 3.3's `addSubmit('save', 'Save', fn)` appends to `onClick` too (`FormButtonsParityTest`).
- **A private method the class's own calls hand the form to** (`$this->render($this['form'])`) is given what each call
  hands it, with what may be added until that method ends, each possibly there (`TracedFormShapes::handedByCall()`: the
  class's call graph, traced from each non-private method reaching the call through private callers, after the
  constructor; `FormShape::withLaterAdds()` keeps what the form held at the call, so a removal after it does not weaken
  it), joined over the calls.
- **A handler a factory registers starts with its sender parameters bound** to the objects it was appended to
  (`Composer::invokeBound()`, from the state the factory's trace leaves): a handler receives the object it was
  registered on. A helper it hands its form to (`formSuccess(Form $form)` → `importByIds($form)` → `import($form, …)`)
  is given that form with the tier of the handler's own reads. The answer keeps the components the handed forms are held
  at (`ShapeAnswer::getHandedPaths()`), so `FormReadJudge::instances()` pends a helper's read on those instances as a
  handler's, and an add to a same-named component of another class leaves it certain (`WarmRunCostSpawnTest`'s
  `HelperFormControl`). The handler's own callers in the class are followed as a private method's.
- **A method that is not private** may be called by other classes, whose forms the trace does not read: it is given the
  same join over its own class's calls, opened (`UNRESOLVED_ORIGIN`) for the names it does not hold, while what every
  known call hands it stays as certain as it is. Joining it with an open form made every name of a public helper
  possible, a regression on a consumer application.
- A method named as a callable, or reached only through one, has no traced answer. The method's own adds are proven at
  the read by `ReadPoint`, not by the answer.

## Forms held in a property

`property(class, name)`: each method binding the property with a plain assignment runs on a new instance, and after it
each other method mentioning the property is an arm the instance may run or not; the binders are joined (two binders:
a field one of them adds is optional). The trace keeps what a statement assigns to a property of the traced object
(`FormsTraceHooks::heldInProperties()`); for this answer only a container stored there stays in sight
(`ComponentTreeTraceHooks::keepProperty()`).

Closing depends on who can write the property (`PROPERTY_WRITE_UNMODELLED`, a lost-field reason, where not):

| declared | shape |
|---|---|
| `private` | may close: no body outside the class touches it, and every body of the class is read |
| `protected`, closed project | closed where no counted subclass accesses the property |
| `protected`, open project | a concrete class: what the class and its parents write, subclasses known or not; an abstract class: open |
| `public` | open: code outside the class may write it |

- In a closed project a subclass may change what the property holds without writing it (`$this->form->addText('x')`
  reads `form`), so counting writers (`Finality::writersOf()`) is not enough: `TracedFormShapes::subclassMayAccess()`
  asks `Finality::accessorsOf()`, the counted subclasses whose code names the property at all (`->p`, `?->p`, `::$p`
  that is no method call; a dynamic name and a trait the index does not know count for every property; a generated
  double accesses nothing). The dependency is the writes key, so a subclass edit starting or stopping to access the
  property re-analyses the reader (`PropertyAccessInvalidationTest`). Where the index does not answer, the property
  stays open.
- The open-project row is the strict reading of [closed and open projects](principles.md#closed-and-open-projects);
  an abstract class's objects are subclasses the project may not see.
- Even a private property opens where `PropertyFormAccess` finds an access the fold cannot attribute: a method other
  than a binder mutates the form (a method only reading it, `getValues()`, an offset read, a `setRequired()` on a pulled
  control, does not); the property is returned; reached on another instance or by a dynamic name; bound or aliased by
  reference, or bound compoundly (`??=`).
- When no method binds the property, its declared type can never hold a `Nette\ComponentModel\Container`, or what it is
  bound to is not one, there is no shape and the declared type stands.
- `$other->form` resolves to nothing: the holder would come from the receiver's type, and every write through every
  other holder of that object is outside the per-class fold.
- Fixtures: `DumpTypeSubclass{Closed,Open}/MSubclassRows.php` (`$held` no subclass accesses, `$touched` one adds to,
  an abstract holder), `PropertyFormVisibilityOpens.php`.

**A property declared in a subclass and read by its parent.** PHP lets a parent read a protected property a subclass
declares; PHPStan types the read only through a `@property` tag of the parent, otherwise it reports `Access to an
undefined property` and nothing of the form is answered (`MChildPropertyUndeclaredParent`). Where the tag types it,
`TracedFormShapes::subclassProperty()` (`computeProperty()` for a class not declaring the property) answers:

- closed project: the join of the concrete scanned subclasses (`SubclassUniverse`), each declaring the property
  accessibly (itself, a class between, a trait) giving its own answer, one not declaring it (or declaring it private)
  and the class's own objects of a concrete class giving no form, an anonymous subclass or one without an answer an
  open branch. One subclass: its fields certain, others "does not exist"; two: the common fields certain, the others
  "may not exist"; a sibling without it: every field "may not exist". No finding names a subclass. The answer records
  the hierarchy value and reads every subclass's files;
- open project, mirroring the component rows: an abstract class's property is open (`SUBCLASS`, every field "may not
  exist"); a concrete class's holds nothing it does not define (every field "does not exist"), opened
  (`PROPERTY_WRITE_UNMODELLED`) where the class's own code may change the form
  (`PropertyFormAccess::onlyReadsProperty()`: anything but a read by name, `->values` or a reading method);
- no answer where `__get()` may answer the read: a `__get()` other than SmartObject's, or SmartObject's reaching a
  getter (`MagicProperties::getter()`), in the class or, closed, in a subclass not declaring the property; nor for a
  final or a vendor class. An abstract getter (`abstract public function getForm(): Form`) stays unanswered in both
  project types.

Fixtures `DumpTypeSubclass{Closed,Open}/MChildProperty.php`; invalidation `ChildPropertyInvalidationTest` (closed: an
edit of the subclass re-analyses the parent and the subclass, a new sibling the parent and the sibling; open: the
edited file alone).

## Fields added from outside the builder

Other code can reach a built component and add to it (`$control['supplierForm']->addInteger('x')` in the creating
presenter, a signal of the control). `Forms\Index\RegistrationIndex` records every such site (the mutation surface,
[latte-forms.md](latte-forms.md)); each `componentMutation` fact carries the mutating method and whether the site spells
the access directly (`via`: the receiver of an `add*` call or the target of an offset write).
`TracedFormShapes::withOutsideAdds()` folds the sites of the queried (owning class, component name) into the answer, so
`$this['x']` reads, handler parameters and template pairing all see them.

- **A `setItems()`** on a control of the component is a site too (`RegistrationFact::VIA_ITEMS`), for the keys of the
  control alone: it adds no name and opens nothing where it cannot be followed.
- **Which sites belong.** The owning class is the one the fact names (`$this['x']`) or the class the factory of the
  component it hops through declares (`$this['ctrl']['x']`); it belongs when it matches the queried class up or down
  the hierarchy, as the bridge's mutation gate does.
- **A scope is closed to them** (`TracedFormShapes::isClosedTo()`, [component.md](component.md)): of a form of a scope only
  the sites of the class, its parent classes and its subclasses belong. What other code may do is what the lines of
  `parent` and `anyone` say (code of a subclass is read, whatever a `subclass` line allows it), applied by `DeclaredOutside` to the shape with the sites: an `add` naming a component is a possible child of
  that class, any other `add` opens the shape (`allowed_outside`, which no add of the project settles), `remove` makes
  what is there possible, `change` joins each control with one of its class of unknown state (a value or a filter given
  from outside widens nothing, as for every write). A tag says the same in an open
  and a closed project. The forms of a class that is no scope (generic) are of whoever holds them, so every site
  belongs. `component.scopes.traceOutside` lets every site belong and leaves the tags out.
- **Traced on the builder's instance**, so classes, modifiers and conditional adds read as in a builder.
- **Always maybe-present.** Nothing proves the mutating code runs for every instance (another creator adds nothing, a
  signal fires on some requests), so every name a site adds joins an empty branch, never proven absent.
- **Otherwise open.** A belonging site the fold cannot read opens the shape with `external_mutation_unmodelled`, whose
  reads the [instance judgement](#a-read-of-a-form-instance) decides.
- **Marked names.** A hand-over (`$this->fill($this['form'])`) and an element write (`$this['form']['x'] = $c`) are
  traced like direct adds, and the names only they add are marked (`FormShape::getOutsideNames()`, a set on the
  shape): the shape stays open with `external_mutation_unmodelled` (so the values read every unknown key as possible,
  `MOutsideAddsArms`), the values never list a marked name (`withoutOutsideNames()` in `FormValuesProjector`), and a
  read of a marked name, or of a name a shape with marked names lacks, goes to the instance judgement.
- The fold records the `mut:<name>` contributor fingerprint and every mutating file it read, so a site added or edited
  re-analyses the readers (`ExternalMutationInvalidationTest`).
- **An add below the form** (`$this['form']['address']->addText()`, a row of a replicator) is a site of every component
  on the path, which the fact keeps as `below` (`RegistrationFact::componentMutationsAlong()`). The recognizer reads the
  path through locals, `foreach`, `??` and the methods of `$this` returning a component
  (`RegistrationRecognizer::reached()`); a fact read through such methods names them (`getters`) and counts for a class
  having those very methods (`TracedFormShapes::hasGetters()`). The trace adds the names at their path, in the row of a
  replicator to any row, and the other names stay certain.
- **Where the trace does not follow the path, the container at it opens** and nothing else
  (`TracedFormShapes::openedAt()`), its reads decided by the instance judgement: a computed name (`$form[$name]`), a
  joined one (`$this['form-address']`), an iteration, a hand-over or an element write into the container, and what lies
  below a row or in a row `createOne()` gives, as the row factory belongs to another trace.
- **Known names.** The name of a component of `$this` that is no literal is read from the syntax by
  `WrittenNames::of()`: a ternary, a `match`, a concatenation, a loop over a written array (its values or its keys), a
  local every write of which is one of these, a class constant. The site counts for each of up to eight names, the
  limit of the component tree. A class constant alone is traced as a literal is; under one of several names the trace
  does not follow the read, so the component at each name opens: the add is possible there, never certain, as it runs
  for one name at a time. A reference to a constant stays one in the fact (`RegistrationFact::getConstant()`), as the
  index reads no other file, and `TracedFormShapes` resolves it when a form asks and depends on the file of its class.
- **Reported, not followed: any other name of a component of `$this`** (`$this[$name]->addText('x')`), so a read of `x` is
  "does not exist" and the add is `changeNotFollowed` ([component.md](component.md#scopes-and-outside-actions)). Opening
  every form of the class instead is rejected: the values of all of them would hold unknown keys, and nothing would say
  so at the add.

**One trace for every form.** What a mutating method adds to components of a name does not depend on the form asking:
`TracedFormShapes::outsideAdds()` traces the method once and keeps, per component holding a child of that name, the
holder's class, the form projected, whether the child may be another object, the files read, whether the holder may be
of a subclass and what the method adds to that subclass's form; each asking class takes the holders it matches. The value is an entry of the
shape store with its own read files and recorded dependencies, which every reader replays.

- **A holder that may be of a subclass.** An object the trace knows only by a declared class (`$this['list']` of a
  factory declaring the abstract base) may be of any subclass, whose own factory builds another form. In these traces
  the lazy read of its child holds, beside the form its own factory gives, a stand-in container of the class that
  factory declares (`ComponentAdds::standIn()`, `ComponentTreeModel::standInFor()`), and an asking subclass takes the
  stand-in: what the method adds, without the fields of the base's factory and without its removals, as for every
  removal by other code. An object the trace saw created is of that very class and reaches no subclass. Where the
  factory declares no one container class the shape opens. `MBaseAdds` pins the arms.
- **A holder the trace does not follow** (`$this['two']['form']->addText('x')`, `two` one of two classes or of an
  unknown origin): the read keeps the path of the child (`ComponentAdds::addToUnfollowed()`), and the form of every
  class the holder may be of opens, beside what the method adds elsewhere (`UnfollowedOutsideAdds`).
- **Two strata.** The traced method may read the very form it adds to. Beneath the trace every form question is another
  one, without what methods add from outside (`WITHOUT_OUTSIDE` in its key): the form is open
  (`external_mutation_unmodelled`) wherever some site could add to it, and no method is traced for it. So the trace
  never asks for itself, its value is the same whoever asks first, and both answers are stored. What a frame computed
  beneath the trace carries the taint of `OUTSIDE_GUARD`, so no memo gives it to a question asked elsewhere; a frame
  that asked for no form serves both strata.
- The trace runs with no question of its asker open (`OpenQuestions::detached()`), so its value is the one a serial
  build has. A first trace that meets a cycle nobody had met is provisional and is repeated once
  (`OpenQuestions::settling()`); the second is kept. One still provisional is marked unkept (`markUnkept()`), and every
  process computes it.
- A value a frame computed by asking for a form belongs to the stratum it asked in. Frames that are no form question
  (guards, memos, kept scope passes) hand the stratum to the frame around them (`Support\OutsideStratum::leave()`),
  so a value of one stratum is never read in the other.
- **A stored answer of a cycle carries the cycle.** Its members are stored one by one, and one may be deleted or
  invalid alone, so a process can find one stored and another missing. Beneath the missing one the stored answer is not
  given (`TracedFormShapes::isBeneathCycle()`): a serial build cuts it there, and a value computed over the complete
  one would differ from it. The question is asked again, which meets the cycle. Read elsewhere it makes the cycle known
  (`Support\QuestionCycles::know()`). A kept scope pass names the cycles of the questions it asked
  (`QuestionCycles::closed()`), as it is valid only where none of them is cut.
- **Across processes** the first one asking claims the value (`FormShapeCache::claim()`, a lock per key) and its peers
  wait and read it; the methods no other process is tracing are traced first. Every form answer is claimed the same
  way. A process holding a claim waits only for a value of a higher rank (`FormShapeCache::CLAIM_*`: an answer, the
  joined answer of an abstract class, outside adds, then both answers without outside adds) and computes the others
  itself, so no two processes wait for each other. An answer is therefore claimed where a process asks for it first,
  not beneath another answer it computes: the peers ask for the outer one. The claim is held until the answer is
  settled (`TracedFormShapes::settled()`), a repeated attempt and a completed cycle included; one that cannot be
  stored is marked unkept, so its peers do not queue for it. Asked inside a computation of a dependent under a lock of
  its own, no claim is waited for (the core's `ComputedOnce::mayWait()`). `SharedOutsideAddsSpawnTest` counts the
  traces of a run, `AnswersAcrossProcessesTest` the answers computed by processes asking at once, `SharedStoreBench`
  their cost.

### The registration index

`Forms\Index` reads the mutation sites from the syntax alone, scope-free, so the index is complete before any file is
analysed.

- **Per file**, `FileFactIndex::factsFor()` keeps the facts `RegistrationRecognizer` reads from every class, trait and
  function of the file, as a store entry keyed by the file's content hash and the parser's PHP version
  (`configIdentity()`); a file that does not parse gives none. The fact kinds (`RegistrationFact`):
  - `componentMutation`: a tree-mutating call or offset write in a method or its closures on a literal component access
    ([the mutation surface](latte-forms.md#the-mutation-surface)), with the mutating class and method, the owner as the
    syntax names it (`self` for `$this['x']`, `component` for `$this['ctrl']['x']`, `unknown`), the mutated name (`*`
    where a getter hop names none), `via`, the path `below` the mutated component and, for a hand-over, the callee key it
    depends on;
  - `componentGetter`: a component a method returns, by its path from `$this` or from another such method; the fold
    replaces a site starting at a method's result by the paths the methods of that name return;
  - `paramMutation`: a parameter a method or a function mutates itself or hands on to another callee, keyed by the
    method name and the argument position (`RegistrationFact::calleeKey()`), not the class;
  - `traitUse`: a class or trait using a trait.
- **The fold**, `RegistrationIndex`, reads the facts of every file of the declared `paths` in sorted order and answers
  the same in any order: a trait's sites belong to every class using it, transitively, never to the trait; a hand-over
  site stays only where some callee of its key mutates the parameter, directly or by handing it on (closed over the
  hand-overs, bounded by their count); the sites of one name are deduplicated per file and fact and sorted.
  `componentMutationSites()` answers a name's sites with the `*` ones, `fingerprint()` the hash of a `mut:<name>` key's
  contributors (`sha1('')` for none).
- **Kept** in the shape store under a manifest of every file's content hash and the facts' configuration identity
  (`FormShapeCache::rememberRegistrationIndex()`, one process folds under a lock), built by the main process once per
  run ([PHPStan's result cache](#phpstans-result-cache), "The registration facts").
- `RegistrationRecognizer` also serves `ContainerModel` the syntax of a factory: `returnedVariableNames()` and
  `eventReceiverRoot()`, the variable a button's `onClick` receiver hangs off.

## The renderer

`setRenderer()` is a facet of the form's `FieldRecord` (`withRenderer()`): an argument on one receiver replaces the
renderers, on a receiver of several possible objects adds to them, `null` sets the default, an argument that is no
`FormRenderer` or of unknown class makes it unknown, as do more than `MAX_WRITTEN` renderers. A record one branch holds
and the other lacks while the other's tree tracks the object joins the default renderer
(`FieldRecord::withRendererUnsetJoined()` in `FormsTraceState`), so a renderer set on some paths only is a union with
`DefaultFormRenderer`. `FormShapeProjection` carries the result on the form's `FormShape` (`getRenderer()`), and
`FormGetRendererDynamicReturnTypeExtension` answers `getRenderer()` from it in PHP and in templates.
`FormAccessExpressionTypeResolver` reads `$form->renderer` as that call where the class has the magic property only.

The answer is the declared `FormRenderer` wherever the trace cannot prove the renderer:

- the tree is open for any reason but a dynamic name, or the shape or one of its containers carries an unknown reason
  but a dynamic name (the form was handed to unread code, its origin is unresolved, a subclass in an open project);
- the form's class or the receiver's class declares its own `getRenderer()` or `setRenderer()`;
- a join of shapes where one side has no known renderer.

A `setRenderer()` on a built form from another method is an outside mutation site
(`RegistrationRecognizer::isMutatingMethod()`), traced on the builder's instance and joined as a possible renderer.
The renderer is part of the cache-level description of a shape only, so two shapes differing in the renderer stay two
types while dumps are unchanged.

## A factory declaring classes beside its forms

The forms trace answers the forms a `createComponent<Name>()` body returns and drops what else it returns, while the
component tree reads both. So:

- **A read of a component is every class the factory's body or declaration gives it.** A class the factory's return
  type (as PHPStan resolves it, the PHPDoc where valid) names beside the forms, related to none of them, is a component
  the read may give (`ComponentModelAccessDynamicReturnTypeExtension::withDeclaredOthers()`), the forms keeping their
  shapes; a supertype (`IComponent`, `Control`) or a subclass of the form adds nothing. Only the factory of the name
  counts, not a container's generic `createComponent()`.
- **The body decides where it returns fewer classes than it declares**: `@return UiForm|TextInput` returning only
  `new UiForm()` is `UiForm{}`, as PHPStan itself reports the declared `TextInput` never returned. In an open project a
  non-final class is read as written ([principles](principles.md#where-an-open-project-is-read-as-written), "A factory
  of a non-final class is typed by its body"). No certain finding rests on the narrowing alone: the certain clone of
  `$this` inside a presence check needs a final class or a closed project with no scanned subclass declaring the
  factory (`ClonedChildren::deferredAt()`), and `CheckedUnion` stays possible.
- Fixtures: `DumpType/MFactoryDeclaredUnionRead.php`, `DumpTypePhp84/FactoryDeclaredNativeUnion.php`
  (`ComponentTreeParityTest`).

## Whether a call registers a component

The trace runs a first-party method's body, so whatever its name, a first-party method registers what its body
registers (`FormAdds.php`: an untagged `attachThing('ghost')` adds `ghost`). A **`@orisai-nette-form-adds` tag on a
first-party method names the class, the body runs**: the child the body adds under a tagged parameter's value is of the
tag's class where the body's class is not already it or a subclass, and keeps the modifiers the body calls
(`@orisai-nette-form-adds $name` over `return $this->addText($name)->setNullable();` is `string|null`, as at runtime;
`FormsTraceHooks::taggedClass()`, `FieldRecord::withTaggedClass()`). What else the body adds is added too
(`TracedTaggedForm::addNote()`'s `sneaky`), and a body adding nothing under the tagged parameter adds nothing. A vendor
method's tag is a model of the body.

A method the trace does not enter (declared outside the analysed paths) adds what its model, the catalog
(`FormValueTypeCatalog`) or a container factory (above) says of it. `Graph\ContainerRegistrationDetector` reads a
first-party body (`$this[$name] = …`, `$this->addComponent(…, $name)`, an `add*` call on `$this`, closure interiors
excluded) only for `UnannotatedRegistrarRule`. `Graph\RegisteringMethodName` is the `add*` surface that registers
(every `add*` but `addError`, `addRule`, `addCondition`, `addConditionOn`, `addFilter`, `addGroup`, plus `offsetSet`):
an unknown `add*` counts, since treating it as something else drops a component the reader can see.

**The analysed-path line** is drawn from the project's paths with realpath containment
(the core's `VendorBoundary`), never from a `vendor/` spelling or PHPStan's CLI-narrowed file list,
so a run over a part of the configured paths draws it where a whole-project run does.

- **Inside the analysed paths** a container method registering exactly one component under a parameter without
  `@orisai-nette-form-adds` is `orisai.nette.forms.unannotatedRegistrar` (`UnannotatedRegistrarRule`, through the same
  detector): the shape is right, but the registration disappears without a diagnostic the day the class moves into a
  package. Only annotatable methods are reported (several components, a name the declaration fixes, or a conditional
  registration are not); finality and visibility are not consulted; a trait's method is reported against the trait.
  Switched off by `orisai.nette.forms.reportUnannotatedRegistrars: false`.
- **Outside them the tag is the only channel**: the convention is one component named by argument 0, and where the
  body refutes it and no tag says otherwise, the name is dropped and the shape opens.

**A helper with no declared return type** is read off its returns scope-free (a `new X()`, a local bound to one, a
typed parameter, `$this`, another method's declared return), and the answer is then treated as a declared return (a
`@orisai-nette-form-replicator` container makes it a replicator, an annotated control brings its
`@orisai-nette-form-read-type`). PHPStan infers nothing from a body, so the reflected return is `mixed`. A method naming
any class in its return type, precisely or widened to a base control, is not read this way: widening is a deliberate
statement. Returns that disagree, a last statement that is no return, an unreadable return, or a stripped body leave the
slot present, `mixed`, one `partiallyUnknown`.

**A rule aimed at "a method registering a component" requires the method to return an `IComponent`**
(`ComponentNameRegistrationRule`: an `add*` with a `$name` parameter returning what it registered, plus
`addComponent()`'s second parameter). Without the gate Ublaboo's `DataGrid::addAction($key, $name, …)` and
`addColumnText($key, $name)` (a column title) gave 63 false positives on one application. Only a constant name is
judged; the shape still records an invalid literal name as a slot, so downstream reasoning sees a field that cannot
exist next to the registration error.

## Catalogs and annotations as maintained

The user-facing tags are documented in the user guide; this is how they are kept true.

**Every tag of this package is prefixed `orisai-nette-`** (`@orisai-nette-form-<name>`,
`@orisai-nette-latte-generic-render`), like its configuration keys, and has exactly one spelling: PHPStan reports a
`@phpstan-*` tag outside its own list as unknown, and the package's own prefix collides neither with a future standard
tag nor with another package's.

**Where the vendor facts live.** Nothing is a hardcoded name switch:

- the control class behind each factory is `Nette\Forms\Container::<method>()`'s declared return type, read live;
- the read type, and for `addInteger()`/`addFloat()` the write spec, come from `@orisai-nette-form-read-type` /
  `@orisai-nette-form-write-spec` tags on `Forms\Catalog\Stub\FormValueTypeCatalog`, a declaration-only interface
  mirroring Nette's factory names.

The value half is method-keyed because one class reads different things per factory (`addText()`, `addPassword()`,
`addEmail()`, `addInteger()`, `addFloat()` all build a `TextInput`; `addUpload()` and `addMultiUpload()` an
`UploadControl`). A catalog entry is also what makes a vendor method a value factory, as against `addContainer()`,
`addSubmit()` and `addButton()`. `@orisai-nette-form-write-spec` exists only for that catalog: `addInteger()` builds a
`TextInput`, which alone would be typed `text`; user controls use `@orisai-nette-form-write-type`.

**Why the vendor factories are not a `Nette\Forms\Container` stub** (measured):

- phpstan-nette ships `stubs/Forms/Container.stub`; a second stub of the class is a non-ignorable `class.duplicate`, so
  a consumer could never be green ([phpstan-workarounds.md](phpstan-workarounds.md), one stub per class);
- four non-ignorable `class.notFound` follow on the choice factories' returns once `ChoiceControl` is redeclared by
  `stubs/forms-control-value-types.stub`;
- five non-ignorable `missingType.*` follow for parameters Nette leaves untyped, fixable only by `@param` tags that
  differ from the vendor docblock the stub reproduces;
- `StubPhpDocProvider` resets a class's whole member map per stub file declaring it, so a second stub silently drops
  phpstan-nette's `@property` tags on `Container`, the winner chosen by stub order.

**`VendorCatalogFreshnessTest`** (`tests/Unit/Forms/`, `Catalog\Stub\VendorCatalogFreshness`) gates both halves, which
rot silently on a dependency update; the CI run against the newest allowed nette/forms catches them:

- a stub replaces the docblock it redeclares, so every vendor member tag of a redeclared class the stub does not
  restate is reported, by name only (the deliberate retyping `array<int|string, mixed>` stays free). nette/forms 3.3's
  `@property-deprecated` is no PHPStan tag and is ignored;
- a catalog entry whose factory Nette renames, drops or stops giving a control return type is reported.

Both are read as source text: reflection only locates the vendor file, since with a stub applied PHPStan's reflection
answers the stub's own docblock and the check could never fail. A vendor factory the catalog does not list is not
reported: that is a feature request, and the control degrades meanwhile.

**The keys of a choice control** have one source, the choice tag: `readTypeForClass()` answers a class with a choice
model by `ChoiceModel::getReadType()`, and a read type the class writes itself is only compared with it
(`FormTypeTagRule`, `choiceTypeContradiction`; `null` is ignored for an open single choice). The items narrow the keys:
literal ones by `ChoiceItemKeyResolver`, others by the key type of their PHPStan type (`FieldRecord` keeps it beside the
expression, `ChoiceKeys::ofItems()`) met with the tag's; items foreign to the tag leave the tag's keys. The read type
holds every key the control may read, wider where unsure, never `*NEVER*` (`ChoiceKeysRuntimeParityTest` submits each
key of `ChoiceKeysAsNetteReadsThem` on every line and compares the value read with the type asserted there):

- A key is what PHP's array makes of it: `'5'` is `5`, `null` is `''`, and so are the values of `setItems($values,
  false)`, where an unknown string may be either (`int|string`). The key type of an array is trusted as PHPStan has it:
  under `array<string, string>` a decimal string key is read as an `int` and typed `string`.
- `[null => null] + $items` is an unsealed array shape under bleeding edge (`array{'': null, ...<int, string>}`): the
  keys beside the listed ones (`getUnsealedTypes()`) count too.
- An array among the items is a group in `SelectBox` and `MultiSelectBox`, which flatten it, and an item of its own key
  in a radio or a checkbox list (`ChoiceModel::groupsItems()`).
- `setItems()` replaces the items where the call is on this control for certain, else it adds to them. A call from
  outside the builder, by a literal path from `$this` or a local copy of it, joins its items as possible ones
  (`RegistrationFact::VIA_ITEMS`, [outside adds](#fields-added-from-outside-the-builder)) and opens nothing.
- `ChoiceControl::isFilled()` is `getValue() !== null`: a key `''` passes `setRequired()`
  (`ComponentSlot::isEmptyFilled()`). A disabled item keeps its key in the type, an item outside `checkDefaultValue()`
  is read as `null`.
- An enum rule none of the keys fits narrows nothing.

**Stubs** (`stubs/forms-control-value-types.stub`):

- `ChoiceControl` and `MultiChoiceControl` are redeclared only to carry
  `@orisai-nette-form-read-type`/`@orisai-nette-form-choice`; the stub restates their vendor `@property` tags (`$items`,
  `$selectedItem(s)`, and nette/forms 3.2's `bool|array<bool> $disabled`, accurate on 3.1 too), typed
  `array<int|string, mixed>` where Nette writes `array` so the property itself does not trip
  `missingType.iterableValue`;
- `SubmitButton` and `BaseControl` are not redeclared: a stub would drop their vendor `@property` tags, which differ per
  line;
- the `setValue()` of every class declaring one is restated with its PHPDoc and `@phpstan-impure`, so PHPStan forgets
  a remembered `getValue()` once the value is written; `BaseControl::setDefaultValue()` and `ChoiceControl::setValue()`
  (its PHPDoc names `BackedEnum`, absent on PHP 7.4, so the stub would not validate there) are not marked;
- `Nette\Forms\Container` is never stubbed (phpstan-nette owns it).
- the read types of `TextInput`, `TextArea` and `HiddenField` are bounded by `mixed`, those of `ChoiceControl` and
  `MultiChoiceControl` by their key types; the other controls have no bound. `StubClassTagsRuntimeParityTest` checks
  each against the installed line: a control without a bound reads its type whatever `setValue()` takes, a choice
  control an item key, a text control reads back what it is written. Every button does too (`BaseControl::setValue()`,
  by `setValue()`, `setDefaultValue()` and `setDefaults()`), so a `Button`'s fixed read type holds only for what a
  submission gives, and a write beyond it is checked ([Writes checked](#writes-checked)); a `SubmitButton` and an
  `ImageButton` are omitted and claim no read type a write could break. A `Button` omits itself from nette/forms 3.2
  (its constructor calls `setOmitted()`): `new Button()` by its traced constructor, the one a vendor factory such as
  `addButton()` creates by `FormsTraceHooks::created()` reading the installed version, which `FormsCodeVersion` salts
  the shape store with. The version decides, as for the other per-version facts, not a reading of the installed
  `Button::__construct()`.

**Tags read by the trace.** A tag's class is written fully qualified (a docblock tag is not resolved against `use`).
`@orisai-nette-form-adds` is valid only on a method declared on a `Nette\Forms\Container` subclass; an invalid
occurrence is reported once and never used (`FormAddsAnnotationRule`, on the declaration, so an inherited tag is
reported where written and an uncalled helper is validated too). An override without the tag of its own takes the
inherited one (`Support\Tag\InheritedTags`, the adds tag is `AddsTag`): an occurrence valid where written, its
parameter matched by position and the class checked against the override's return type; where it does not fit,
`FormAddsAnnotationRule` reports it at the override, never again where it is valid. A method with a replicator tag
declares its registration (`UnannotatedRegistrarRule`), and a static method registers on no container of its own. The tag is taken as a
declaration, like a return type: nothing checks it against the body. On a trait, omitting the class makes the tag read the declared return, which PHPStan
attributes to the using class, so `addContainer($name): FormContainer` in the using class `FormContainer` looks fluent
and is `missingControlClass`: a trait's tag spells the class. A chained modifier after a repeated-tag call applies to
the returned control only.

**User catalogs** (`orisai.nette.forms.catalogs`) are classes the reader reads like the vendor catalog; their identity
rotates the store ([The shape store](#the-shape-store)).

**Magic `add*` methods** (`Container::extensionMethod()`) are not real methods: PHPStan reports the call undefined and
the trace opens the container (`EXTENSION_METHOD`); Kdyby's `addDynamic` is the exception the catalog replicator
factory answers.

---

# Values

## Read and write types

- `getValues()` is an `ArrayHash` whose fields are the shape's (`FormValuesObjectShapeType`), assignable where a plain
  `ArrayHash` is expected; `getValues(true)`/`('array')`, `getUntrustedValues()` and the deprecated `getUnsafeValues()`
  give the array shape (nette/forms 3.3 removed the `true` spelling). `stdClass` is typed as `ArrayHash`: both are bags
  Nette fills with the form's fields (`FormValuesProjector::isUniversalCrate()`). A mapped DTO is the bare class
  (`FormMappedValuesType`), its properties typed natively; the write side is the mapped-type rule's.
- `$form->values` is typed as the call wherever the call is (`FormAccessExpressionTypeResolver::valuesPropertyType()`
  for a tracked local, `FormGetValuesDynamicReturnTypeExtension` otherwise).
- The fields come off the receiver's shape, so the projection happens wherever the form carries one, a template's
  `{var $form = $control['form']}` included; a form without a shape stays flat.
- A nullable text reads `non-empty-string|null`: Nette maps an empty submission to `null`. `setRequired()` strips
  `null` only in a validated context.
- **An explicit `$form->fireEvents()` or `$form->validate()` makes no validated context**: the values read after it in
  the same body stay unvalidated (a required text keeps `null`, a cast rule its string), since the call does not tell
  whether the form is valid. Only a guard does (`isValid()`, `isSuccess()`, `ValidatedOnlyByAGuard`).
- **A filter's result is in every read of the control** (`addFilter()`, also under a condition): validation writes
  it back through `setValue()`, and a read does not tell whether validation ran (`validate()`, `fireEvents()`, a
  handler), so a text control reads its type joined with what the filter returns (`int|string`), by the callable's
  return type; a filter of an unknown result widens by any scalar or `Stringable`, what `setValue()` keeps. nette/forms
  handing on the filter it was given is not a filter of its own.
- **A written value reads back as written until a submission replaces it.** `setDefaultValue()`/`setValue()` on the
  control in the builder, and `setDefaults()`/`setValues()` with a literal array on the builder's form or container
  (`Analyzer\WrittenValues`), add the written type outside a validated context (`5|string`). In the builder a value
  reading a local variable widens by any scalar, a typed value by its type, values of unknown structure every text
  control by any scalar. A write from outside the builder widens nothing: the shape is the builder's. Choice controls
  and checkboxes normalize what is written.
- **Uploads read what `UploadControl::getValue()` of the installed nette/forms returns.** Validated: `FileUpload`,
  `list<FileUpload>`. Otherwise the read adds the unloaded value: 3.1 `null` for both; 3.2+ an empty `FileUpload` for
  both, `null` with `setNullable()`. A multi-upload on 3.2+ is therefore `list<FileUpload>|FileUpload`, a framework
  difference (`ParityForms::uploads()` pins each line).

**A control the shape does not know.** A processor of a runtime-built form reads controls by class (`foreach
($form->getControls() as $c)` with `instanceof`). There `getValue()` is what the class may hold in any configuration
(`Type\ControlClassValues`, answered by `ControlClassValueTypeResolver` after the shape's resolver, narrowed by the
declared return): a text control or hidden field `bool|float|int|string|Stringable|null` (`setValue()` keeps any scalar
or `Stringable`, a filter and a cast rule write through it), a checkbox `bool`, a single choice `int|string|null`, a
multi choice `list<int|string>`, an upload `array<FileUpload>|FileUpload|null`, a date control
`DateTimeImmutable|int|string|null`, a colour picker `non-empty-string`; the validated read is the same set. A class the
table does not know (a custom control, a nette class whose `getValue()`/`setValue()` a subclass outside nette/forms
overrides) keeps its declared type.

- Inside `if ($control->isFilled())` the read excludes what `isFilled()` is false for, by the declaring class
  (`ControlFilledTypeSpecifyingExtension`): `null`, `''`, `[]` for `BaseControl`, `false` for a checkbox, `null` for a
  choice, `[]` for a multi choice, `null` and `[]` for an upload. The narrowing's root is the call, so PHPStan never
  takes the check as always true, and a write (`setValue()`, impure in the stub) forgets it. PHPStan asks a
  type-specifying extension on a receiver of one class only, so `SelectBox|RadioList` is not narrowed.
- `isRequired()` narrows nothing: a required control is empty in `onSuccess` where the submitting button's validation
  scope leaves it out or it is disabled.
- `ControlClassValuesRuntimeParityTest` pins every entry on the installed line (fresh, written in each scalar type,
  submitted, filtered, cast while validating) and the two empty required controls; `InferenceDynamicFormSnapshotTest`
  pins the processor (`Fixtures/DynamicForm.php`, `DynamicFormProcessor`).
- The snapshot shows what a user with phpstan-nette's component typing and this library gets. From PHPStan 2.4.0
  (`TypeCombinator::union()` keeps the later of two types each the other's supertype) the library's answer for
  `$this['form']` wins over phpstan-nette's plain class. `testTheLibrarysAnswerAloneDiffersOnlyInTheReadsPhpstanNetteTypes`
  runs the file with `netteComponentModelDynamicReturnType: false`: only the `getComponent('code')` reads and the
  child of a multiplier (its class without the shape) differ. The
  two `has no matching property on mapped type DynamicFormDto` findings are correct (the factory certainly adds
  `extra` and `lines`, the DTO declares neither).

**A form built from runtime data stays open and claims nothing certain about its fields**: a mapped property without a
field and a key naming no control are not reported on an open shape; reading a control's value in an argument or
`echo` does not open the control; `$form['name']` of an unknown name is `IComponent`; an `isset()` around or before
guards it. Findings depending only on the context (a rule callback, `onError`, `onValidate`) still fire.

## Writes checked

`FormWriteAccessRule` reports what Nette does with a write (`FormValuesParityTest` pins it on every line):

- a type the control rejects, and a choice key it has no item of, throw: `writeType` (`possiblyWriteType` where only
  some values are rejected); an upload's `setValue()` has no effect: `writeNoEffect`;
- a scalar or `Stringable` a text control keeps beyond its read type (`5` into `addText()`, `1` into `addFloat()`) is
  `writeWiderThanRead` (possibly, where only some values are). It is reported where written even when harmless then:
  the finding points at what widens the type, a sign the field lacks validation;
- a value a `Button` keeps beyond its read type `string|null` is `writeWiderThanRead` too; its read type stays fixed,
  as what a submission gives. A key of `setDefaults()` naming a button is judged like any other: values of unknown
  structure (an entity's or a request's array) are already `writeUnknownValues`, and a known shape writing a button
  really sets its value. The tip of `writeUnknownValues` leaves buttons out, which no one means to write;
- a control whose class declares `@orisai-nette-form-write-type`, its own or inherited, a custom control or a subclass
  of a built-in one, is checked against that type instead of the kind's (`ControlValueResolution::getWriteSpec()`):
  the class states what `setValue()` keeps, so the read-back check does not apply; a choice control keeps the item
  check, which Nette makes whatever type the class accepts. The modifiers still follow the kind (`setNullable()` of a
  text control, `checkDefaultValue(false)` of a choice);
- the choice check follows the items the analysis knows; whatever they are, a value that no key of the class's
  `@orisai-nette-form-choice` (or free input of `choice-open`) can be is reported too, certain where no value of the
  type can be one, of a list where an element certainly present cannot. A decimal string is an `int` key, as in PHP's
  arrays. `checkDefaultValue(false)`, on all or some paths, turns the check off as Nette does;
- `setDefaults()`/`setValues()` are checked by PHPStan's type of the argument wherever called, as if the parameter
  were a closed array shape of the form's fields, every key optional and typed by what its control accepts: an array
  shape key by key (an optional key, or one only some union members have, the "possibly" variant); an object by the
  public properties `(array)` casts it to (a `stdClass` by those its type proves; nette/forms 3.3 deprecates an object
  that is neither `Traversable` nor `stdClass`). Values of unknown structure (`array<string, mixed>`, an `ArrayHash`, a
  `Traversable`, `iterable`, an object without provable properties) never prove that shape: `writeUnknownValues`, the
  tip spelling the shape, because a form extended in a vendor and a project easily gains fields they would not fit. A
  known key naming no control, container, replicator or button of a closed shape is `writeUnknownKey` (a typo; Nette
  ignores it); on an open shape it is not reported.
- `ChoiceItemsRule` reports items whose keys the choice tag does not take, where they are given to nette/forms'
  own `setItems()` or constructor (an override's arguments are its own): certain for a key the items certainly have,
  possible for a key type that is wider. Items of unknown keys (`array<mixed>`) are not reported;
- `ChoicePartKeyRule` reports `getControlPart()`/`getLabelPart()` of a key the choice control has no item of
  (`unknownChoiceItem`).
- Writing a known field of a values crate is not type-checked: the crate is a PHPStan object shape, whose properties
  are read-only, and the writable wrapper would be an `ExtendedPropertyReflection`, which PHPStan reserves
  (`@api-do-not-implement`). `FormValuesWriteIgnoreExtension` drops `assign.propertyReadOnly` for a field the shape
  lists, and only that.

## Validation

**Validated contexts** narrow every required field to its filled type (non-null, `non-empty-string`, `int`, a non-empty
list): an `onSuccess` body and its values parameter, a branch after `isValid()`/`isSuccess()`
(`FormValidatedTypeSpecifyingExtension`, `ValidatedContext`). `onError`/`onValidate`/`onSubmit` keep the broad type.
With `setRequired()` a closed single choice drops `null` and a closed multi choice becomes a non-empty list of keys.

**`getValues()` where the form is not valid** (`GetValuesOnInvalidFormRule`, `FormValuesParityTest` on every line):

- in a closure handed to `addRule()`, `addFilter()` or `addCondition()` it throws `InvalidStateException`
  (`getValuesDuringValidation`); a validator named by a callable (`[$this, 'validate']`, `[self::class, 'validate']`,
  `'Class::validate'`, a first-class callable) is a rule callback too, and keeps the certain finding;
- in an `onError` handler (a closure, or a method registered only there) it warns and returns the unconverted values
  (`getValuesInvalidForm`);
- in an `onValidate` handler, even with no rule that can fail, as an early warning, and in a method also registered for
  another event, it is `possiblyGetValuesInvalidForm`, the tip naming the `onError` registrations.
- The tip says to use `getUntrustedValues()`.
- The validity narrows these: `FormValidatedTypeSpecifyingExtension` remembers it as the value of `$form->hasErrors()`.
  Where `isValid()`/`isSuccess()` holds or `hasErrors()` does not (an early `if ($form->hasErrors()) return;`
  included), nothing is reported; where `hasErrors()` holds or `isValid()` does not, the warning is certain; a join
  forgets it. A control's own `hasErrors()`/`getErrors()` proves nothing about the form, and `isSuccess()` false may be
  an unsubmitted form. Inside a rule callback nothing helps.

**Rules and casts.**

- An unconditional cast rule casts only in a validated context: Nette converts while it validates, so before that (an
  unsubmitted form, `onValidate`, `onError`, `getUntrustedValues()`, `getValue()`) the value may be the submitted
  string. Outside it an `:integer` or `:float` rule, `addInteger()` and `addFloat()` included, adds `string`.
- A conditional rule may not run, so it widens instead of casting; `endCondition()` returns to unconditional.
- Inline chain, a separate statement on a control variable and a `Rules` variable fold identically.
- `Form::Enum` (nette/forms 3.3) validates without converting: unconditional, it narrows the validated value to the
  backing values, keeping the `null` and `''` an empty optional control skips the rule with; a multi choice narrows its
  items. An int-backed enum also admits a numeric string (`Validator::validateEnum()` reads a string through
  `FILTER_VALIDATE_INT`).
- `@orisai-nette-form-rule-cast` on `FormRuleTypeCatalog` teaches a rule its cast.
- A control named as a condition's target (`addConditionOn($has, …)`) is only read: it keeps its slot typed, and a
  helper returning a pulled-out control used there leaves the form closed.

## Missing values

A read of a field certainly or possibly missing is judged where it is read (`FormValueReadRule`): `$values->x` of an
`ArrayHash` (Nette warns and gives `null`), `$values['x']` of an array, `$dto->x` of a mapped object whose typed
property without default stays uninitialized (reading throws `Error`); `missingValue` where certain,
`possiblyMissingValue` otherwise, the tip naming the cause (disabled, omitted, added/disabled/omitted on some paths,
out of the validation scope of a button that may have submitted, an open shape). Each carrier is pinned on nette/forms
3.1–3.3.

- **A value read by name is a missing value, not a component**: `$values->x` and `$values['x']` give the
  `missingValue`/`possiblyMissingValue` identifiers and the one message family ("Form value 'x' does not exist"), once
  per read; component reads keep the component identifiers. A dynamic read is what its carrier allows: `mixed` for an
  array or an `ArrayHash` offset, PHP's own dynamic property typing for a mapped object.
- **The values are recognised** by their type (`FormValuesObjectShapeType`, `FormMappedValuesType`), or as a
  variable whose only write reaching the read (the core's reaching writes) assigns `getValues()`, or the values
  parameter of a handler no write reaches past; anything else reaching it (a `foreach`, a `catch`, `extract()`, a
  reference, a second assignment) leaves the values unknown. A call taking the variable as a whole argument is no
  write of it where its callee's declaration takes it by value at every position (`Support\PassedArguments`, by the
  core's `ArgumentPassing`, here and for `changedBetween()` below); a parameter taken by reference or a callee not
  known (a method of a receiver other than `$this`) may write it.
- **Guards** are PHPStan's own narrowing of the read (`isset()`, `??`, `empty()`, `array_key_exists()`,
  `property_exists()`, a null check, before or around, an early return or throw) and `SubmitterContext` at the read.
- **A guard of the control on the form the values come from** (`Rule\ControlExistence`) removes only the cause "the
  control may not exist": `isset($form['x'])`, an `isset()` of anything nested inside it, a checked
  `getComponent('x', false)`, an early return when it is missing, a throwing read of it in a statement that certainly
  ran before (also in a `try` whose every `catch` leaves, `ReadPoint::readBefore()`). The form is what
  `ValuesOrigin::formOf()` names: the receiver of the `getValues()` call (also through its variable), or a handler's
  first parameter where the values are a later one, not changed between the values and the read (the core's
  `changedBetween()`; a receiver chain also no write through its variable and no call in between); a throwing read
  counts only on that same object, its variable not changed between it and the read. A known control with no
  other cause is then not reported; a name an open shape does not know stays possible, the tip saying the control
  exists but its disabled, omitted or scoped-out state is unknown. A name a closed shape lacks stays certain (the guard
  is never true there, `constantExistenceCheck`). A guard in another method or on another variable's form is not read.
- A certainly missing array key is PHPStan's own `offsetAccess.notFound`; where the rule reports, PHPStan's
  `offsetAccess.notFound`/`property.notFound` of the same read is ignored (`FormValueReadIgnoreExtension`). On a closed
  shape the property and `ArrayHash` reads are the certain `missingValue`.
- A `setDisabled()`/`setOmitted()` is followed on a control the builder holds in a variable, not on `$form['x']` nor on
  a variable holding a chained modifier's result.
- **Validation scopes.** A button's `setValidationScope([...])` (`Analyzer\ValidationScopes`) records the button on
  every control outside the scope (`ComponentSlot::getScopedOutBy()`); a scope naming what the builder cannot resolve
  records it on every control. `SubmitterContext` decides which recorded buttons reach the read: each makes its
  out-of-scope controls possibly missing, the submitting button itself (inside its own `onClick`, or proven by a
  condition) certainly. A click handler runs before `onSuccess` for a valid form, so a button whose click handlers end
  the request on every path (`Analyzer\HandlerEnds`: a throw, exit, a `never` method such as `redirect()`,
  `forward()`, `sendResponse()`, `sendJson()`, `terminate()`, `error()`, through `$this`, typed parameters, properties
  and return types) or empty `onSuccess` (the replicator's `addCreateOnClick()`/`addRemoveOnClick()`, the latter also
  setting an empty scope) does not reach `onSuccess`; an unreadable handler may continue, a conditional end is maybe.
  `onError` and `onSubmit` run for an invalid form, without the click handlers, so every scoped button reaches them,
  even one whose `onClick` redirects. `$form['x']->isSubmittedBy()`, `$button->isSubmittedBy()`,
  `$form->isSubmitted() === $form['x']` / `!==` (an early return included) and `$form->isSubmitted() instanceof …`
  narrow the buttons. `FormValuesParityTest` pins the order, the values per carrier (a scope `[]` reads no field, only
  the containers, empty) and the replicator buttons.

## DTO mapping

`FormValuesMappedTypeRule` checks `setMappedType()` and `getValues(Dto::class)`:

- the DTO is not instantiable; a field has no matching property (written as a dynamic property, deprecated in PHP 8.2,
  unless `#[AllowDynamicProperties]`) or constructor parameter; a required member is left unset (a constructor
  parameter with no field, a typed property with no default and no field: the first read throws); the target property
  is non-public or read-only;
- **a mapping is checked against the context it runs in.** Validated, the field's validated type against the
  property's native type (`mappedTypeWrite`: Nette's typed write throws `TypeError`). Outside a validated context
  (`getValues(Dto::class)`/`getUntrustedValues(Dto::class)` anywhere but `onSuccess` and after `isValid()`, and
  `getValues()` of a mapped form there) the unconverted value (`'x'` or `''` for an `int`) is checked too
  (`possiblyMappedTypeWrite`, tip: take the array or `ArrayHash` values); untrusted values are never cast;
- a value the native type takes but the PHPDoc forbids is `mappedTypePhpDocWrite`: Nette checks native types only, the
  object holds the value, so it is a weaker finding than the runtime failure;
- the mapping site keeps only a typed property without default the form has no field of (`mappedTypeWrite`); an
  omitted, disabled or conditional field is judged at its reads ([Missing values](#missing-values));
- a backed-enum target accepts a field whose every non-null value is one of its cases (nette/forms 3.2.4+ converts it;
  from 3.2.10 an int-backed case also from a numeric string); another value is reported, because Nette leaves it raw;
- nested containers and self-mapped replicator items recurse to any depth; a nested container's own
  `setMappedType()` maps its part of the crate and of the array view alike (Nette hands the child the parent's property
  type, which a crate has none of);
- `getUntrustedValues()` applies the mapped type from nette/forms 3.2 (its default return type null), an explicit
  `null` on every line; `getValues(true)` ignores it.
- Only a direct `setMappedType(Dto::class)` with a class-constant literal is captured.
- **The shape holds the classes a container may be mapped to** (`FormShape::getMappedTypes()`, `null` for the
  unmapped values). A call on the object for certain replaces them, one that may be on another object adds its class;
  a join takes those of both paths, a path holding the object without a record joining the unmapped ones. The values
  are the union of what each gives (`FormValuesProjector::mapped()`: a DTO, the crate or the array). A finding of one
  of several classes is possible: `possiblyMappedTypeWrite` for the rows of a replicator, `possiblyMissingValue` for a
  read of a field any of the alternatives misses, unless all of them certainly do (`FormValueReadRule`).

`CreateComponentReturnsUiFormRule` (`createComponentNonUiForm`) reports a `createComponent*` returning a bare
`Nette\Forms\Form`: only `Nette\Application\UI\Form` wires presenter signals and submission.

---

# Containers, replicators, wizards

**Containers.**

- A container built differently across arms claims no arm's children: a field of one arm is optional.
- A container written into an offset keeps its class, read off the builder's own code (a factory method's declared
  return, a typed property or parameter), never the asking scope. A `new X()` is shaped by `X`'s constructor and may
  close; another producer (a generated factory, a helper) contributes its declared class's constructor fields and
  leaves the container open.
- An offset write whose value has no resolvable class leaves an opaque field and opens the shape with
  `unresolved_origin`, so `partiallyUnknown` names a reason.
- `addContainer('a')` as a whole statement drops the reference: nothing can add to it, so it stays closed and empty and
  `$form['a']['nope']` is reported.

**Replicators** (Kdyby's `addDynamic`, contributte's `addMultiplier`, an `@orisai-nette-form-replicator` class, `FormReplicatorCatalog`).

- **A name the replicator's own children lack is a row.** Kdyby's `createComponent()` creates a row for every name
  Nette's name pattern accepts, attached or not, decimal or not, before or after `createDefault()` (the factory is a
  constructor argument), so `$form['rep']['nope']` is the row shape where the own children are closed (`IComponent`
  where open, since it may be an unknown own child; `ShapePath::isRowSegment()`, `isCertainRowSegment()`,
  `KdybyReplicatorUnknownNameTest` on 2.0 and 3.0). Only a name the pattern rejects throws. A tagged replicator's unknown name is a row too; whether the read creates it is its
  class's `createComponent()`.
- **A row read by a literal name exists where the read creates it** (`$form['rows'][0]`, `$form['rows-0-name']`,
  `$rows->getComponent('0')`): the replicator's class overrides `createComponent()`
  (`ContainerLazyRead::isCreationOverridden()`), as Kdyby's does for every valid name; the override is trusted to
  create the row. What is below the row is judged on the row shape, in a joined path too. Under a replicator held on
  some paths only the joined path is possible.
- **An existence check of such a row creates it too** (`isset()`, `empty()`, `??`, `offsetExists()`, each through
  Nette's `offsetExists()`, `CreatedRowRuntimeParityTest`), so it is `constantExistenceCheck`, "always", on every
  spelling of one constant name and wherever the row was removed before; the tip says why. A certain answer needs more
  than a read (`ExistenceCheckHop::createsRows()`): the `createComponent()` run is Kdyby's own, or an override whose
  return type (native, PHPDoc) admits no null, and `offsetExists()` is not overridden. An override that may return null
  is what the check asks, so it is silent, and so is a replicator only a subclass of which creates rows. The field
  below follows the row shape: always, never or silent; `ReadPoint::maybeRemovedBefore()` is always asked for it, as
  a removal in another method of the file may come later. Silent too: a computed key (`-1` names no row), a joined path, a name an own child has on
  some paths, a check below a decimal name the own children hold (the name itself the check creates or finds).
- **What the code adds to one row, any row may have** (`$form['rows'][0]->addText('extra')`, a row read by a computed
  name, given by `createOne()` or iterated): the rows share one shape, so the name is optional in it
  (`FormShapeProjection::withAddsToRows()`, `ReplicatorRowGivenMore`). A row of a name the trace does not know is one
  stand-in object per replicator (`ComponentAdds::standsForUnnamed()`); a container the row factory gave the row is
  no object of the trace, so an add below it opens that container.
- **What the code removes from one row, any row may lack** (`unset($form['rows'][0]['x'])`, `removeComponent()`, a
  removal in a loop over the rows or from a container below a row): the name is possible in every row, every name for
  one the trace does not know. The rows are not told apart, as usual code does not know which row it changes
  (`FormsTraceState::withRemoval()`, `FormShapeProjection::withRemovals()`, `NestedOutsideAddsSpawnTest`).
- **On a replicator without such an override** (one that adds its rows when attached or told to, as contributte's
  multiplier does) the row is `possiblyNoSuchComponent` until it is checked (`isset()`, `??`, a checked `getComponent('0', false)`, an early
  return, a `try` catching the exception) or created before the read (`createOne('0')`, a write of the child). A row
  of an iteration and a computed name are not judged. A guard spelled as another path (`isset($form['rows-0'])` around
  `$form['rows'][0]`) is not recognised.
- **A form a multiplier's factory builds has its shape** under a literal name (`$this['forms']['5']['title']`,
  `ContainerModel::componentAt()`), joined with what other methods add below any child of the multiplier: an add under a
  computed name opens the shape. How sure the child itself is: [component.md](component.md).
  A check of a field of it is "always" only where the multiplier creates the child (`MultiplierRows::creates()`).
- **A row is read by any non-constant name**: `$replicator[$k]` and `getComponent($k)` with a key PHPStan types as
  `int`, `string` or their union is the row. The key is not joined with the own non-row children (an
  `addSubmit('add')`): that would type every `$replicator[$id]['name']` as a button or a row and report the offset on
  the button. A constant name resolves an own child first.
- **Row keys are `int|string`**: Kdyby creates a row under any name its defaults, a read or the submitted data give
  (`attached()` runs `loadHttpData()`, `KdybyReplicatorRowKeysTest::testTheSubmittedDataNamesRows`); only `createOne()`
  keys by integer. The dumps spell `ReplicatorClass<array<int|string, Row{…}>>`.
- An offset with no constant value whose type PHPStan proves a decimal-integer string (`(string) $i`, a `ctype_digit()`
  guard) is a row; a `numeric-string` (`'1.5'`) is not. `non-decimal-int-string` gives no name to look up, so it is not
  acted on.
- Kdyby's `setFactory()` replaces the row factory: the last `setFactory()` after the capture builds the rows, one on
  some paths joins the rows of each factory that may be the last.
- `getContainers()` follows the installed kdyby/forms-replicator: 2 declares `Iterator`, 3 `array`
  (`ReplicatorMethodReturnTypeExtension` reads the native return of the `Kdyby\Replicator\Container` ancestor, memoised;
  any other declared type falls back to `Iterator`).
- **A bare replicator leaf** (`$form['rep']`) is the replicator's class wrapping the row shape (`FormReplicatorType`),
  which keeps `createOne()`/`getContainers()` callable and answers an integer offset with the row; a plain row-shape
  type would answer a string offset with a row field. `FormReplicatorType`: an integer offset is a row, a constant string
  matching an own child is that child's type (never the row, never `ErrorType`), anything else what the wrapped class
  answers. `hasOffsetValueType()` is Maybe for a row, Yes for a definite own child.
- **The row class is the narrowest class the code states** (`ReplicatorRowClass`): the row factory's declared
  parameter type, the `callable(X)` type of the parameter the factory is passed to (an `add*` method's, a replicator
  constructor's), and the replicator's own: where Kdyby's `createContainer()` builds the row, the class the trace saw
  written to `$containerClass` on every path, otherwise its declared `class-string<X>` (a default value alone proves
  nothing, the property is public); where a subclass overrides `createContainer()`, the class it declares. A write on
  some paths only or of an unknown class leaves the declared class, and code stating nothing `Nette\Forms\Container`.
  A write outside the traced code (`$form['rows']->containerClass = Other::class` from another method) is not seen and
  does not open the row class: such a write is not expected in an application.
  A replicator with no `createContainer()` states no row class, and an unknown row class is no row type:
  `$form['rep']` is the replicator's class alone (`ReplicatorObjectType`, which answers an integer offset as a row
  that may exist, the row typed by the class). A type over an invented class would be worse, since PHPStan takes it
  literally and reports `class.notFound` on every later member.
- **A replicator typed by its class alone** (a `new` of it, a parameter or property declared as a replicator class or
  as an ancestor a replicator may be, `Nette\Forms\Container` among them) has no shape to type: PHPStan's
  `offsetAccess.notFound` on it is ignored (`ReplicatorOffsetIgnoreExtension`), since its rows are created on demand. A
  class no replicator descends from as far as the declarations tell (a form, a container subclass with no replicator
  tag) keeps the error.
- **A row factory the trace cannot resolve leaves the rows open, no field of theirs missing** (a factory held in a property or a
  parameter, a non-constant callable, an interface method). Every name is a row (`$form['rows'][0]`,
  `['anything']`, `getContainers()`, `getComponents()`, `foreach`), typed as the open shape of the class the
  replicator states (`ReplicatorRowClass::ofReplicator()`; Kdyby 2.0 and 3.0: `Nette\Forms\Container` unless
  `$containerClass` says otherwise), reason `unresolved_row_factory`; the own children stay exact. A name read in such a
  row is `possiblyNoSuchComponent` at most and reads as `IComponent`; a method only a custom `$containerClass`
  declares needs an `instanceof`, as PHPStan's reading of Kdyby's `getContainers()` does. The reason carries no site:
  it is part of the persisted shape, and a line in it would change the shape with every edit above it.
- **Own children** are the replicator holder's (`$rep->addSubmit('addNode')` on the captured return); the row
  factory's are every row's. Kdyby's `removeNode` / `<name>-addNode` buttons are ordinary application code:
  `addRemoveOnClick()`/`addCreateOnClick()` only attach `onClick` to a button the application added. A value-less
  control exists as a component: reaching it is not reading its value.
- A test double's `addDynamic()` override names the replicator subclass it declares.

**Wizards** (`@orisai-nette-form-wizard`, `WizardMeta`, `WizardGetValuesDynamicReturnTypeExtension`): `getValues()` is
keyed by step number, each optional; the steps come from the class's own `createStep<N>()` methods (or the tag's
prefix), so a wizard needs no add-site handling and is projected wherever reached.

**Non-form subcomponents** of a form are known children of their declared type with an unknown value.

---

# Cloning

`Nette\Forms\Container::__clone()` throws `NotImplementedException` ("Form cloning is not supported yet.") on every
supported nette/forms line (`FormCloneVendorTest` pins 3.1, 3.2 and 3.3). `FormCloneRule` reports it.

## What is reported

- `clone $form`, `clone $form['container']`, a Kdyby replicator and PHP 8.5's `clone($form, [...])` are
  `cloneNotSupported` where every class the value may be resolves `__clone()` to that method (every override on the way
  calls `parent::__clone()`; its body is read), `possiblyCloneNotSupported` where only some may (a union, a component
  interface that may be a form, an unreadable body).
- Not reported where an override on the way does not call its parent's, nor inside a `try` whose `catch` takes the
  exception or a supertype, in a method, function, closure or a file's top level alike (`FormCloneCaughtOutsideMethods`).
  A closure or arrow function created in the `try` runs outside it. PHPStan's own `catch.neverThrown` on such a catch
  stays (no extension point).
- **A forms control is cloned detached and never reported.** nette/component-model's `Component::__clone()` (3.x:
  `$this->parent = $this->parent->_isCloning()`, null outside a container's clone, then `refreshMonitors(0)`; 4.0:
  `detachMonitors(0)`, `changeParent(null)`) detaches the copy and throws nothing; the copy keeps its value and shares
  its `Rules` object with the original (`FormCloneVendorTest::testAControlAttachedToAFormIsClonedDetached`,
  `InferenceFormCloneRuleTest::testAControlOfAFormIsClonedDetachedAndNotReported`).
- **A component-model container** (a `Control`) clones the children attached at that moment, so it throws only while a
  forms container is attached (`FormCloneVendorTest::testAControlThrowsOnlyWhileAFormIsAttachedToIt`: completes before
  the factory ran and after a removal; throws after `$c['form']`, `getComponent('form')`, `$c['x'] = new Form`,
  `addComponent()`, and with the form under a child). It is possible where a `createComponent<Name>()` of its class may
  return a form container, certain only where the attachment is provable at the clone (below).

## The trace at a clone

- The core gives a `clone` an allocation of its own at the clone site (`Values::cloneOf()`), which the tree does not
  track: an add through the copy does not reach the original nor the reverse, and the copy's projection is an
  unresolved-origin empty shape. No tree of the copy is built, since the clone of a form never completes.
- **A clone of a forms container ends the path.** A clone of a local, of a property of `$this` or of a child of either
  read by literal names (`clone $form['c']`, `clone $this->prototype`) holding only forms containers the trace created,
  whose class keeps `Container::__clone()`, ends the path there by a throw of `NotImplementedException`
  (`FormsTraceHooks::throwsAt()` over `Values::of()`, no call evaluated again; the core's `TerminatingOperations`); a
  catch taking it continues, and what follows has no traced answer (PHPStan's type stands; a child's copy is typed as
  its source by PHPStan's clone). `MCloneOfAFormNeverCompletes` pins the answers (an add to the copy or the original, a
  loop, a handle read before, `clone $form['c']`, a replicator, a prototype cloned in a factory). Any other clone (a
  property the path holds no creation in, a parameter, a call's result, a class overriding `__clone()`) completes as an
  open copy.
- A control's clone completes; the core gives a clone of a tree child no allocation, so the copy is PHPStan's type. The
  deep clone of a component-model container (each child cloned into the copy) is not modelled, since no domain reads a
  cloned control's children.

## Proofs that a control's clone throws

All of these make `cloneNotSupported` certain; everything else stays possible. The tip names the attached classes.

- **The component trace proves it on every path reaching the clone** (`AttachmentTraceHooks::throwsAt()`, the
  attachment domain implementing the core's `TerminatingOperations`; `AttachmentTrace::formsClonedAt()`, answered to
  forms by `Component\Tree\ClonedChildren`, which declares the files the trace read as value dependencies). Before the
  clone's statement runs, every object the cloned local, `$this`, property of `$this` or literal child of either may be
  holds a child present for certain whose objects are all forms containers the trace created with nette's `__clone()`,
  or a child every object of which is a component-model container the trace created holding such a child in turn
  (`$this['grid']['form']`; the rule reads the `__clone()` bodies of the classes between: each must call its
  parent's, since a child not cloning its children keeps the form uncloned,
  `FormCloneVendorTest::testAFormUnderAChildIsClonedThroughChildrenKeepingTheDeepClone`). The path ends there where every
  object copied keeps the component model's `Container::__clone()` itself; an override calling its parent's is
  reported certainly but does not end the path. Statements after it have no traced attachment or existence answer
  (`UnattachedParentAccessTracingRuleTest::testAProvenCloneOfAControlEndsThePath`).
- **The clone must be the statement's whole expression, an assigned value or a returned value**, and every class of
  the value must reach the component model's `__clone()`. The trace answers for the state before the statement and the
  core gives no order of a statement's operations, so `[clone $this]` and `$this->keep(clone $this)` stay possible.
- **Guards** (`FormCloneVendorTest::testWhatEachGuardProves`, component-model 3.0, 3.2, 4.0); Nette has no
  `isAttached()`:
  - `isset($c['form'])` and `$c->getComponent('form', false)` run the factory and attach what it returns whatever the
    outcome (a factory returning nothing makes both throw `UnexpectedValueException`), so the tree's creation proves
    the clone after either, inside the guard or not (`FormCloneGuarded`);
  - `$form->getParent() === $c` proves `$form` a direct child of `$c` (on the core's branch-outcome hook);
  - `$form->lookup(X::class, false) === $c` / `lookupPath()` prove `$c` an ancestor, reached only through children
    keeping the deep clone, which nothing names: no proof;
  - `hasPresenter()`, `getPresenterIfExists() !== null`, `isAnchored()`, `getComponents()`/`getComponentTree()`: no
    proof for `$c`;
  - a presence guard of a name added on some paths is a proof on a container the trace created, possible on `$this`.
- **A constructor attaching a form proves the clone of an object the body creates**: `$c = new X(); clone $c;` where
  `X`'s constructor adds, assigns or fetches a form, and `new UiForm($this, 'name'); clone $this;` (nette/application's
  form attaches itself to the parent it is given) (`FormCloneVendorTest::testAConstructorAttachingAFormProvesTheCloneOfTheObjectItCreated`).
- **A `monitor()` callback of a forms container proves the clone of the ancestor it receives only where that ancestor
  is the form's parent**: `monitor()` called on a child of `$this` read by one literal name (`$this['form']`,
  `$this->getComponent('form')`) for a class `$this` is of (`FormCloneRule::monitoringForms()`,
  `ReadPoint::closureHolding()`). The attached handler runs with the component attached under the ancestor, registered
  before the attach or after (component-model 3.0, 3.2, 4.0), and a child between not calling its parent's
  `__clone()` keeps the form uncloned (`FormCloneVendorTest::testAMonitorCallbackOfAFormReceivesAnAncestorItIsAttachedUnder`),
  so through an unknown chain it is possible. The clone is the handler's first parameter (the arrow function's whole
  expression, or the whole operation of a closure's statement with no write of the parameter and no call before it:
  `ControlFlow::reachingWrites()`/`ranBefore()`), the closure is the attached handler (`Selection::callTaking()`), and
  the receiver typed in the callback is a forms container keeping nette/forms' `__clone()`. The deprecated `attached()`
  is no proof (component-model 4 has none; on 3.x the class may call it itself). Proven from PHPStan's types and the
  closure's facts, not from the trace.
- **A value of a final class whose constructor attaches a form** (`ClonedChildren::formsConstructed()`), every class
  the value may be qualifying:
  - final by keyword (an `@final` tag prevents no subclass; a subclass of a non-final class skipping the parent's
    constructor holds no form, `FormCloneVendorTest::testTheConstructorOfAFinalClassProvesTheCloneOfEveryObjectOfIt`);
  - its construction attaches the form on every path: `AttachmentTracer::construction()` traces `new X()` as a script
    of its own followed by a clone (a constructor argument is unknown, so a form handed in proves nothing);
  - the construction neither reaches the clone (`clone $this` in a method the constructor calls, before or after the
    add) nor lets the object escape to code the trace does not read;
  - no code of the class's hierarchy may detach a child: every method, inherited or from a trait, is read (any property
    hook keeps it possible); `removeComponent()`, `offsetUnset()`, `setParent()` on any receiver, an `unset()` of any
    element, a call by a dynamic name, `call_user_func()`, a function called by a value, or a string naming a detaching
    method keep it possible, of whatever name, since the construction's answer carries classes, not names. The
    component model's and nette/application's own methods are not read (none detaches unless called to). Replacing the
    form by `$this['form'] = …` needs a removal first (`addComponent()` throws on a taken name). An unreadable method
    keeps it possible;
  - each class between the value and a form under children reaches the component model's `__clone()` and is read for
    removals as the class's.
  - The construction trace is memoised per class for one analysis; the clone's file declares the construction's files,
    the hierarchy's and the children between's as value dependencies (`ComponentTreeValueExtension`), so an ancestor
    gaining a removal or the class dropping `final` re-analyses the clone (`TypedCloneInvalidationTest`); a warm run
    computes nothing (`WarmRunCostSpawnTest`, `CloneTypedControl`).

## A clone under a presence check on `$this`

- **A presence check on `$this` outside the constructor defers the clone.** In the arm of `isset($this['form'])`, a
  truthy `getComponent('x', false)` or `offsetExists('x')`, and after a read `$this['x']`, the trace holds the name
  present with the factory's objects and the child a method running before may have added. Per path reaching the
  clone, `AttachmentTraceHooks::getDeferred()` records the literal names `$this` holds for certain with the forms
  created under them. `ClonedChildren::deferredAt()` keeps a name only where the class answer (`TracedComponentChildren`)
  is open for nothing but what a later method may add, the factory or constructor creates forms only, keeping
  nette/forms' `__clone()`, and every object of the class is of a class so judged.
- `FormCloneRule` pends it (`PendingGuardedCloneCollector`); `GuardedClonePendingJudgement` judges it at the end of the
  run: certain where on every path some name has, for every add the analysed code may make under it to an object of
  the class (`ComponentAdds::allReasons()`), a literal add of a form created there; otherwise possible. A dynamic-name
  add, a handing, an add of a value not created there, a non-form add or a reason with no add leave it possible.
  nette/component-model 3.x and 4.0: `offsetExists()` is `getComponent($name, false) !== null`, and a factory
  returning no component throws `UnexpectedValueException`, so a `?Form`, untyped or `void` factory adds no other
  object to the arm. `GuardedCloneInvalidationTest` (fixtures `CheckedNames`, `ClosedCheckedNames`).
- **Which classes are judged** (`ClonedChildren::judgedClasses()` over the core's `Finality::hierarchyOf()`). An open
  project is strict: a non-final class stays possible. In a closed project a concrete class is judged with each
  concrete scanned subclass that may run another `createComponent<Name>()`, `createComponent()` or constructor
  (`AttachmentTracer::concreteSubclassesOf()`), an abstract class or interface by its concrete subclasses alone, one
  nothing concrete extends as final. Each is read by its exact answer (`TracedComponentChildren::exactChildOf()`, the
  late-bound factory resolved by `HierarchyOverrides`; an override of any other method keeps the call open) and must
  give forms only. Possible, with a tip naming the subclass, where one does not, where an anonymous subclass overrides
  the factory, a subclass uses a trait the index does not read, or a counted test double may replace the class
  (`AttachmentTracer::constructedClasses()`); uncounted doubles add "Its test doubles are not counted.". The certain
  tip states the assumption ("Closed project: the concrete subclasses of X that may run another
  createComponentForm(), createComponent() or constructor are A, B."). Fixtures `ClosedOverride*`/`CheckedOverride*`
  (the same classes in both project types), `GuardedCloneOverrideInvalidationTest`.
- The read `$this['form']` before the clone is the same deferral and follows the overrides (`ClosedOverrideRead`).
  `FormCloneRule::mayHoldForm()`, the class-level possible finding, reads the class's factories and, in a closed
  project, those of its concrete subclasses (`ClonedChildren::concreteSubclasses()`, `ClosedOverrideSubclassOnly`).
- **A presence check on another receiver stays possible** (`AttachmentOrderSpawnTest`): `$peer = $this['peer']` holds
  the factory's object and the child a method running before may have added, and a check proving the name on one of
  two objects is no fact one path state can hold. A parameter of a final class is no object the trace holds; a local
  the method creates (`$peer = new Second()`) is proven.

## Removals by other code: the end-of-run judgement

For the final-class proof, removals anywhere in the analysed files are judged from PHPStan's types.

- **Judged at the end of the run.** A collector's data reaches only a rule on `CollectedDataNode`, which cannot withdraw
  another rule's error, so `FormCloneRule` reports nothing for this proof: it emits the clone site
  (`PendingTypedCloneCollector`, not registered, like the other pending collectors) with what the message needs, and
  `TypedCloneJudgementRule` reports once at the clone's line: certain where no collected removal may concern it,
  possible naming the file of the first removal that may (and how many more; `ClonedChildren::removedAt()`). PHPStan
  applies `@phpstan-ignore` and the baseline to collected-data errors by file and line (`AnalyserResultFinalizer`); the
  judgement reads only collected data, so PHPStan may reuse its errors (`featureToggles.reuseCollectedDataRuleErrors`)
  and it needs no `RerunValueExtension`. The other clone proofs stay per-node findings.
- **What is collected** (`Component\Tree\ComponentRemovalCollector`, every analysed file, the classes PHPStan's types
  allow, `Component\Tree\ComponentRemovals`): `removeComponent()` (receiver and removed child), `offsetUnset()` and
  `unset($x[…])` on a value that may be an object, `setParent()` whose parent may be null, a static or `parent::` call
  of one of them (receiver `$this`), a method called by a non-constant name, an array callable `[$object, $name]` whose
  name is unknown or names one of them, and a string literal naming one among the items of an array, or written into an
  element of one, holding something that may be an object. Callable values (`$f()`, `call_user_func($f)`) are not
  removals themselves: a callable reaching a detaching method is created as one of the collected forms. In a trait the
  site is the trait's file.
- **Which receivers count** follows the rules on explicit and implicit `mixed` the adds follow (component.md), through
  the same code:
  - a type declared `mixed` (natively, `@param`, `@return`, `@var`, a vendor's `mixed` getter) is data
    (`ComponentAdds::isData()`), as is a type that cannot be an object;
  - a type allowing an object counts by its object part (`object`, `IContainer`, `ArrayAccess`, `array|IContainer`;
    an `iterable`'s object part is a `Traversable`);
  - an untyped value counts only in component context: read from a component (`TypedAddSites::describe()`), or a
    variable by the origins the adds' extractor follows (`ComponentAddExtractor::receivers()`,
    `ComponentAdds::untypedMayBeContainer()`); an untyped `$this->items` only where its writes show a component;
  - where nothing shows a component, an untyped parameter (also captured by value into a closure) is what analysed
    calls proven to give it a component give it: `ComponentArgumentCollector` keeps every argument typed as an
    `IComponent` by the resolved method (a supertype's method matches an override in the class holding the removal) and
    position, and the tip names both sites. One hop only: a parameter passed on to another untyped one may lose any
    child of what it is given ([component.md](component.md#adds-follow-call-sites-into-an-untyped-parameter)); a
    closure's own parameter is not followed. A parameter fed a
    component through a value of no component type (an untyped variable, `onSuccess[]`, reflection) is not seen and the
    finding may stay certain; the user types the parameter.
  - The names a removal spells are not compared, since names are a convention nothing enforces: `unset($h['other'])`
    keeps the proof for `form` possible.
- **A string naming a detaching method** has no receiver and calls nothing; `$x->$name()` and `[$x, $name]` are judged
  where they call, and a static callable string cannot call these instance methods. It counts only as an array item, or
  an element write, beside something that may be an object (`$cb = [$h]; $cb[] = 'removeComponent';`); a string in
  data, a translation, a key, a return value or an argument is data.
- **What a removal concerns.** A described class is its name, ancestors, interfaces and whether final or an interface;
  two classes may share an object where one extends or implements the other, or neither is final and one is an
  interface. An unknown class, `object` or an untyped value in component context may be anything. A removal concerns
  the clone where its receiver may hold the form (the cloned class or a child between: `removeComponent()` of a child
  that may be the form or a child between, an unset or `offsetUnset()` of any name), may be the form or a child between
  (`setParent()`), or may be any of them (a name not known). A supertype receiver (`Control`, `IContainer`,
  `ArrayAccess`, `object`) counts unless the removed child provably is not the form or a child between
  (`removeComponent($button)` of a `Button`); another final class, a class sharing no object with the cloned class, an
  array, or `setParent()` given a parent does not.
- **Vendor pins** (`FormCloneVendorTest::testEveryKeptRemovalChangesTheCloneOfAFormAttachedByAConstructor`, every
  component-model line): `removeComponent()`, `unset()`, `offsetUnset()` on the holder, and a removal from a child
  between or of it, detach the form and the clone completes; `setParent(null)` on the form leaves it among the holder's
  children without a parent, after which the clone fails otherwise (not with `NotImplementedException`), so it counts;
  `setParent()` with a parent on an attached form throws `InvalidStateException` and detaches nothing.
- **A project and a library alike**: a library's analysed files may remove the form too, so both judge by the
  collector. The certain tip states what stays assumed: code outside the analysed files (vendor code, excluded paths,
  a library's users, the files not given on the command line), reflection (`ReflectionMethod::invoke()`,
  `ReflectionProperty::setValue()` on `$components`), `Closure::bind()` reaching `$components` where PHPStan types it
  as an array, `eval()`, a callable array assembled from a non-literal method name, and objects created without the
  constructor (`newInstanceWithoutConstructor()`).
- **Test code** follows the adds (`component.adds.fromTests`, `orisai.nette.component.testCode`): in a project a removal
  in test code is not counted, in a library it is.
- **Excluded paths are ignored as PHPStan ignores them**: the collector sees PHPStan's analysed files, and the core's
  hierarchy index leaves out what PHPStan excludes from scanning.
- **The cache**: the collector runs only on re-analysed files and PHPStan keeps its data per file; the judgement runs
  over cached and fresh data every run, so a removal added to or dropped from file B changes the finding in file A
  re-analysing only B (`TypedCloneInvalidationTest`, with and without reused collected-data errors, also a call giving
  a component to an untyped helper re-analysing only the caller); a warm run computes nothing.

**Pins.** `Typed\*` fixtures (certain: a parameter, a property, inside another expression, a parent constructor, a
union of final classes, `clone $this`, a clone outside the class, `RemovesUnrelated`; possible: not final, a
conditional add, a removal by `removeComponent()`, `unset()` or a trait, a union with a non-final class, `clone $this`
run by the constructor before the add, the object handed to an interface, and with `Cloning` a removal elsewhere by
the exact type, a supertype receiver, a trait, an unknown name, `setParent(null)`), with the receivers in
`testTheReceiverOfARemovalFollowsTheRulingsOnMixed` (`RemovesData`, `UntypedHelper`, `GivesComponent`,
`RemovesWithEvidence`, `RemovesByWideTypes`, `RemovesFromComponentProperty`, `NamesInArray`); `FormCloneMonitored`,
`FormCloneConstructed`, `FormCloneGuarded`, `FormCloneUnderChild`, `FormCloneAttached` (`addComponent()`, `$c['x'] =`,
`$c['form']`, `getComponent()`, a local control; possible: not fetched yet, on some paths, removed again, inside
another expression or a closure, a parameter, a `monitor()` callback); the warm-run project's `CloneControl`.

---

# Caching and invalidation

Two caches sit under this analysis: the **shape store**, which remembers what a form resolved to, and PHPStan's
**result cache**, which decides whether a file is re-analysed. The second is fed by the first: the files the store
records for a shape are the files its readers depend on.

## No answer depends on which ran first

Within a process and in the store, an answer is a function of its question and its recorded dependencies, never of
the process or the order that computed it. The bookkeeping is the core's `Tracing\Support\OpenQuestions`, shared with
the component tree's answers and the scope passes.

- **Cycles.** A question asked while another question of its cycle is open is cut, so the questions of a cycle are
  computed with each other unknown whichever is asked first. A cut form is an open, empty form with the reason `cycle`
  (`UnknownReason::CYCLE`), so a read of it says why. A scope pass records the questions it consulted and is valid only
  where they are cut as they were when it ran.
- **Nodes.** Forms compares a node of the scope with the nodes of its file by identity (the closure a parameter belongs
  to, the position of a read). It may, as the core serves one tree of a file for as long as anything holds it, whatever
  PHPStan's AST cache evicted
  ([tracing.md](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/tracing.md)).
- **Provisional answers.** The answer to a question asked again while it is open, and one computed while a question
  other than itself was open beneath it, depend on who asked first: they are provisional, kept only until the outermost
  open question is answered; a frame reusing one is provisional too (`OpenQuestions::taint()`). One computed with no
  question open is computed again at once with the cycle known, so no reader gets it. An answer whose only cut question
  was itself is kept for the process.
- **Completing a cycle.** As soon as one member is answered with the others cut, the members this process has no
  answer for are computed there as where they are asked first (`OpenQuestions::detached()`: no question open, the
  cycles known, the open frames recording nothing of it); every member then answers with the dependencies of every
  member, and the frame asking the member takes back the cuts leaving it raised (`OpenQuestions::absorb()`). They are a
  property of the member's answer, the same for every asker in every order, so what the frame computes is stored. A
  cycle completed only where a member is answered with no question open is never completed for a member a template's
  render facts ask, and a consumer's warm run then recomputes every cycle's render facts, scope passes and forms
  answers in the main process during the result cache restore.
- **Storing** (`TracedFormShapes::persist()`): stored only where it does not depend on who asked first, cut by itself
  only, or a member of a cycle stored with the whole cycle, each entry valid while the files of every member are; a
  tree question in the cycle keeps it unstored. A scope pass, a Latte facts envelope (`PhpFactsCache`), a resolved
  append or a component-tree answer is stored only when not provisional and nothing but its own question was cut
  beneath it (`OpenQuestions::lastStorable()`, the one predicate of every store).
- **Settling.** A store recomputing a value provisional with no question open, or with none of the value's cycle open
  around it, does so through `OpenQuestions::settling()`: at most twice, the second value the answer whatever it is.
  Only a provisional value is recomputed: one computed with a question cut beneath it but settled is not stored and,
  computed with no question open, kept for the process (`PhpFactsCache`, `ResolvedAppendStore`); recomputing it would
  find the same cut every time, without end (`AnswerOrderSpawnTest` renders a template typed by the cycle). A value
  computed inside a guard with the guard cut stays unstored (it is computed only where the guard is open), and the
  answer asking it is stored.
- **Guards.** The reader's re-entry guards (`ContainerModel`: an event closure's form parameter, a button's
  `getForm()`) are `OpenQuestions::guard()`. A guard re-entering itself with no question asked in between (PHPStan
  typing the closure's calls) is cut for itself only and joins no cycle; whatever the frames above computed with it cut
  is provisional for that guard: not stored, reused (`OpenQuestions::valid()`) only while the guard is open; the
  guard's own frame is not provisional for it. Re-entered through a question (the builder's form, whose trace types the
  closure again), the guard runs again nested, so that question's answer is the one it has where asked first, its own
  re-ask cut (`MFormSetDefaultsReadBackAsWritten`). Cutting the guard there instead makes the builder's answer
  provisional under every guard and traces it again for each (`InferenceDynamicFormSnapshotTest` on nette/forms 3.1:
  6 s against 62 s).
- **Memos.** A reader keeps no answer of its own (`ContainerModel`). Every other in-process memo of a value derived from
  an answer (the traces, a handler's seeds, a replicator's rows, `LatteForms\FormPairing`) is a
  `Tracing\Support\QuestionMemo`: a value computed with nothing cut beneath it and not provisional is kept for the
  process, any other for wherever the questions and guards it read, those of the values beneath it included, are cut as
  they were and form the same cycles (`OpenQuestions::lastConditions()`,
  [why it is the value computed there](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/tracing.md)),
  and taking it asks the questions again so the asking frame records the cuts as a fresh computation would, and replays
  what the value was computed from (`DependencyRecorder::replay()`), or the second answer resting on it is stored
  without a file it depends on (`AnswersAcrossProcessesTest`). A scope pass
  is taken by the same rule: comparing everything open around it instead walks a body once more for every question
  opened on the way to it, and comparing only the cuts recorded beneath it once for every read of the form a helper fills
  (`RepeatedScopePassSpawnTest`, which also holds the types the same in either order of two forms and by workers). Every
  empty-initialised private array property of the forms, component-tree and Latte-bridge namespaces is listed in
  `AnswerMemoPropertiesTest` with why it is no memo or how it keeps these rules: a new one fails until its entry is written.
- **Resolutions.** A type extension asked for the expression it is resolving leaves it to PHPStan, so what a scope pass
  types depends on which of the expressions it asks for are being resolved around it, not on its questions alone. The
  extensions a pass can re-enter keep what they resolve in `Support\ResolvingExpressions`; `Support\OpenResolutions`
  notes what each pass asked for, the passes beneath it included. A kept pass is taken only where the same ones of them
  are being resolved, and one walked with any of them resolved around it is not stored
  (`ScopeValueTyperResolvedAroundTest`).
- **The failure this prevents**: a missing `writeWiderThanRead` on a first run only. A template's `{form}` asked for the
  form first, the form's trace typed the `onSuccess` closure by a scope pass whose `$form->getValues()` asked for the
  same form again, and the cut's empty answer was kept for the process; a cold run read the pass from its store and
  asked nothing again (`FirstRunDeterminismSpawnTest`).
- `WarmRunCostSpawnTest` counts every store's computations (`OpenQuestions::computations()`) in the main process of a
  first, two warm and a cold run. `TracedShapeInvalidationTest` pins that the main process alone (`--debug`), forked
  workers and spawned workers store byte-identical entries.

## The shape store

Shapes persist under `%tmpDir%/form-shape-cache/`, content-validated rather than cleared between runs. The directory is
`v<code>-t<first-party>[-m<models>][-i<includes>][-<catalogs>][-s<typer>]` (`FormShapeCache`):

- `v<code>` is `FormsCodeVersion::get()`: every `.php` file of the `FormsCodeVersion::SALTED_PACKAGES` areas
  (`Component`, `Configuration`, `Forms`, `NetteTracing`, `Support`; every area Forms code can load, pinned by
  `CodeVersionSaltReachTest`, adding one costs one full invalidation) and the tracing core's sources, the declared
  `paths` (`FormsCodeVersion::pathsDigest()`: resolved, deduplicated, sorted; the
  shapes derived under one answer of `VendorBoundary` persist under content-only keys, so a directory moving
  in or out of `paths` over unchanged files would be served stale; a respelling of the same set keeps the store), and
  the installed phpstan/phpstan version (its serialized `Type` layout may change);
- `-t` the first-party paths the trace counts and `earlyTerminatingMethodCalls` (`AnalysedPathsIdentityTest`); `-m`
  the body models and `-i` the include resolvers, where configured;
- `-<catalogs>` is `CatalogIdentity`: a sha1 over the sorted `orisai.nette.forms.catalogs` class names, each with
  `sha1_file()` of its declaring file; empty without user catalogs. Resolved on first use, since the reflection
  provider knows analysed classes only once analysis runs. The catalog reader records the same identity as a file
  every shape it fed read, so editing a catalog re-analyses the readers;
- `-s<typer>` is the scope typer's identity: its code (`ScopeValueTyper::codeVersion()`, its format and
  `LatteCodeVersion`) and the configuration it types under (`PhpstanConfigSalt`), since a `setRequired(<expr>)`
  message, a switch flag and a default value are typed by PHPStan's scope. The DI configuration hands both in: Forms
  names no Latte class and the layering keeps Forms off the tracing contracts; moving the typer out of `Latte` would not
  help, since its code version is the Latte tree it loads. Computed on first use, so a run answered from the result
  cache computes none.

Every process prunes directories of other versions once; the processes of one run share the directory. The main
process may never open the store in a run answered from the result cache, so pruning cannot be left to it.

**An entry** (`FormShapeCache::rememberValidated()`, key `TracedFormShapes::FORMAT_VERSION` and the question) is valid
while every file the trace and the value resolution read, first-party and vendor, has its recorded content, every
class, function or constant a read first-party file names that did not exist is still absent (the core's
`AbsentSymbols`), and each recorded contributor fingerprint is unchanged. Its value is the
answer's shape (`TypeCanonicalizer::canonicalizeShape()`, fresh and stored alike) with what a reader depends on (the
first-party read files, what the value resolution recorded, the absent symbols), replayed into the reader's frame
whichever answer is taken. The records include:

- a class referenced via reflection while resolving a class scope-free (a factory's declared return, a typed
  parameter, a property type): its declaring file;
- a class constant read for a name or a choice's item keys: the constant's declaring file (inherited constants
  differ), and through its initialiser every file that reads (`NAME = Other::X` brings `Other`);
- every class, constant and function named in the walked body and each registration statement
  (`ExpressionDependencies`), with parents, interfaces and traits, constants followed through their initialisers;
- a class found **missing** (a `new LateForm()` before `LateForm.php` exists): a marker re-checked against the
  reflection provider, stale once the class exists;
- every class the resulting shape references (its class, mapped DTO, slot control and value classes) with its parents,
  interfaces and traits;
- for a form held in a property, the file of every method of the declaring class (which methods are builders and
  whether another body mutates the form are part of the answer); a trait-declared builder brings the trait's file.

A dependency map holds files and, under keys starting with a null byte, everything else (a fingerprint, a missing class,
a value). A stored answer may hold more of both than the process that computed it knows: a peer completing a cycle stores
it with the dependencies of every member. Whoever builds on it takes the files as read files and replays the others
(`DependencyRecorder::split()`); a key is never handed to the file system untold.

Bump `TracedFormShapes::FORMAT_VERSION` with any change to the stored answer's layout.

## PHPStan's result cache

PHPStan re-queues a changed file's dependents only when its exported nodes (declarations) change. Nearly every
cross-file fact here is a method **body** fact (`$form->addText('id')` in a `createComponentX()` or a form's
constructor): adding, removing or retyping a field leaves every exported node identical, so a reader elsewhere would
keep a shape whose input is gone and swallow real errors.

Every consumer reading a shape therefore runs inside `DependencyRecorder::track()` (through
`FormShapeCache::trackDependencies()`, `ContainerModel::trackDependencies()` or
`ControlAnnotationValueTypeReader::trackDependencies()`): the type extensions, the dump/assert describers, the
mapped-type, `@orisai-nette-form-adds` and registrar rules, and the bridge's form-macro typing. Everything recorded into
the frame becomes a value dependency of the analysed file (`FormsValueExtension`):

- a **file** the computation parsed or reflected (`RecordingParser`, `ChoiceItemKeyResolver`,
  the catalog reader, the class trackers), keyed `FormsValueExtension::sourceKey()` and valued
  by a digest of its token stream with whitespace and `//`/`#`/`/* */` comments dropped and doc-comment whitespace
  collapsed (a PHP 8 attribute PHP 7.4 lexes as a `#` comment stays in), so a reformat or a comment in a builder
  re-analyses only the builder;
- a **contributor fingerprint** (the external-mutation key of a name the registration index answered),
  keyed `FormsValueExtension::contributorsKey()` and valued by `RegistrationIndex::fingerprint()`, so a registration
  appearing in or leaving any file of the universe re-analyses the readers of that key;
- a **missing class**, handed to PHPStan as `trackClassDependency()`, whose value moves when the class is created.

The records are the store's, so a reader depends on exactly what the store would recompute a shape for. Two conditions
keep that complete across files:

- every in-process memo serving a shape to more than one file replays what its first computation read: store entries
  do, `FormPairing` captures with `DependencyRecorder::capture()` and replays on every hit, `ContainerModel` and
  `ComponentAccessTypeResolver` replay the traced answer's dependencies on every hit. Memos keyed by the analysed file need not, since a later hit is the same
  file. Every read using an entry, in-memory hits included, replays; writes and existence checks do not;
- a cached class or AST lookup records its file on every read, not only on a miss (`CalleeShapeResolver::fileClasses()`).

**The registration facts.** The per-file facts the fold reads are content-addressed store entries
(`Index\FileFactIndex::factsFor()`). The main process's Latte discovery build reads them in its pass over the first-party
files ([tracing.md](tracing.md), parses) through `RegistrationFactsReader` and `RegistrationIndex::prime()`, in the
fold's order, from the parse the pass holds; a file the pass does not reach (a `.latte` of the universe) is read by the
fold. Where the build forks, its workers store the entries first (`RegistrationIndex::store()`, of two files of one
source only the first), so the pass reads them. At the end of the pass the main process builds the index (`RegistrationFactsReader::finish()`,
`RegistrationIndex::prepare()`) reusing the priming's content hashes: a forked worker inherits it, a spawned one hashes
the universe for the manifest and reads the fold the main process kept under it (`RegistrationIndexSpawnTest`).

A shape PHPStan infers outside the analysed file's walk (a private untyped property's type taken from a constructor in
another file) is declared through the scope without a node callback; PHPStan records it against the declaring file and
propagates it to dependents (`ValueDependencyCollector`'s `declarations` dependents).

**What stays cheap.** A comment, a reformat or a docblock reindent in a form-bearing file re-analyses only that file,
and editing a file no shape read re-analyses only itself. The price is paid on restore: the main process re-digests every
recorded source each run (one read and tokenisation per distinct file, memoised by content hash). The names a builder
spells over-record on purpose: an edit to a class the body names re-analyses the shape's readers although the field may
not have moved; recording them costs one node walk per computed shape. `TracedShapeInvalidationTest` pins an edit of a
traced file with the store kept and the result cache gone, with both kept and with both gone.

**Limits.** A shape input reached neither through a recorded file nor through the registration index is invisible,
for the store too. An expression typed through the scope is followed by the names it spells, not its types: a receiver
typed off a property or a method's return in another class (`$this->factory->create()->addText(...)`) depends on that
declaration only through files recorded for other reasons. Nothing reads PHP 8 attributes as form facts.

## A shape does not depend on who asks

A shape is computed once and served to every consumer (the builder's file, a presenter elsewhere, a compiled template);
whoever asks first computes it, with that consumer's scope. So the trace asks a scope only about expressions that mean
the same in every scope; anything else makes the shape, and every finding off it, a function of the job split and of
the subset a warm run re-analyses.

- **Component names** are the literals the building function assigns, never the asking scope's `$name`; `self::X`,
  `static::X`, `parent::X` resolve against the class lexically enclosing the walked function. Seen on a real project: a
  builder's `self::LOCALE_CONTAINER` container went missing when a template asked first, and a `foreach` key name was
  an unrelated method's `'user'`, closing an open shape.
- **A nested container's class** comes from the declared return of `addContainer()` on the class resolved for the
  receiver (a fluent `static` return excluded) before the scope, which in a consumer's file types `$form` as whatever
  that consumer bound.
- **The asking class is a key, the asking scope is not.** `$this->hook($form)` in a base-class builder means a
  different body per subclass. The trace runs an object of the class asked about, so `$this->m()`, `[$this, 'm']` and
  `static` callables dispatch to the deepest override; an abstract class's answer is the join of its concrete
  subclasses' (`SubclassUniverse`, its fingerprint recorded), and a builder calling an abstract method of `$this` the
  trace cannot enter opens every shape of the body with `UNFOLLOWED_CALL` (`HookOverrideInvalidationTest`).
- **An abstract class's answer depends on the subclass set**, which PHPStan recomputes on every warm run
  (`FormsValueExtension`, in the main process's restore) and every reader validates. So `SubclassUniverse` reflects only
  declared classes whose declarations may derive from it (`DeclaredHierarchy::mayDerive()`), and a read that is
  no abstract class's never takes its answer: a `new Concrete()` whose constructor an abstract parent declares keeps the
  constructed class, and a factory returning a subclass of the abstract class its `createComponent<Name>()` declares
  takes the call's narrower declared return (`ContainerModel`). Otherwise every reader depends on every subclass's file
  and reads names only some subclasses add as possibly missing.

Measured costs of the traced engine (warm, ordinary cold and empty-store runs on generated applications) are in
[performance.md](performance.md).

---

# Maintainer traps

## A new shape field is threaded everywhere

`Cache\TypeCanonicalizer::canonicalizeShape()` rebuilds every `FormShape` and `ComponentSlot` through their
constructors before a shape is cached or served. A field it does not pass is right in a fresh shape and silently lost
after a store round trip, and clearing the cache does not show it. Thread a new field through
`ComponentSlot::mergeDuplicate()`, `FormShape::joinBranch()`, `joinOutside()` and `empty()`, every `with*()` helper and
every construction site (`FormShapeProjection`, …). To debug a lost field, log in the constructor to prove the slot
was created with the value; the loss is downstream.

## A closed empty shape is a defect until proven

`FormShape::empty()` left closed claims "no children", so every access reports "does not exist" and the `*ERROR*`
stops every check downstream. It was found four times (replicator kinds, container placeholders, an early return of
the container composition, a non-inline row factory). Where the analysis cannot follow something, it opens the shape
with an `UnknownReason`; one site being unreachable says nothing of its siblings, so probe each. "Empty and open" is
the uninformative answer, "empty and closed" a proof (`FormShapeProjector::isUsableInnerShape()`).

## The store

- Some shapes cannot be serialized: an `ObjectType` whose class reflection holds an anonymous-class service makes
  `serialize()` throw. Such an entry is skipped, never a crash.
- The first cold run after an edit of a salted area rotates `FormsCodeVersion` and recomputes the store
  ([performance.md](performance.md)).

## Landmines

Preserve exactly:

- `Component\Tree\ComponentReadTypeResolver` re-entering `$scope->getType()` on the read under its guard; it must stay
  an expression type resolver registered before the Forms ones (`component.neon` is included first), since several
  return type extensions are unioned ([phpstan-workarounds.md](phpstan-workarounds.md));
- the `RecursionCtx` caps on `ContainerModel::walk()` and `classHop()`: cyclic vendor chains segfaulted without them;
- the `$hopped` flag of `walk()`/`classHop()`;
- the `phar://` and `is_file()` guards before parsing a vendor file ([phpstan-workarounds.md](phpstan-workarounds.md));
- the rich parser every analyzer holds, `formShapeRecordingRichParser` (`config/forms.neon`), a `RecordingParser` over
  the shared rich parse ([tracing.md](tracing.md), parses). A parse site handed `currentPhpVersionRichParser` parses
  the file again for every caller (up to 17 times a file) and crashes on a file it cannot parse, where the shared parse
  answers no statements; recording stays above the shared parse so a read served from memory is still a dependency.

---

# Debugging

`dumpType()` prints a shape's type. The four helpers of `OriPhpstan\Nette\Forms\Testing` (no-ops at runtime) are
answered by `ComponentShapeDumpRule`/`ComponentShapeAssertRule` (`ComponentShapeDescriber`,
`Shape\ComponentShapeRenderer`) and `FormValuesDumpRule`/`FormValuesAssertRule` (`FormValuesDescriber`):

- `dumpComponent($c, ?int $depth = null, bool $formValues = true)` / `assertComponent($c, $expected, …)`: a container
  is `ClassName{ field: …, }`, a control `ControlClass<write-type, read-type>`, a replicator
  `ReplicatorClass<array<int|string, Row{…}>>`, a wizard `step N: …`, an open shape a trailing `...<IComponent>`, an
  optional child `?`; `$depth` cuts nesting (`0` the root only, a cut node `ClassName{ … }`), `$formValues = false`
  drops the generics;
- `dumpFormValues($c)` / `assertFormValues($c, $expected)`: what `getValues()` yields, an open shape `...<mixed>`;
- all four are context-aware: in a validated branch or `onSuccess` the values narrow as `getValues()` does.

A shape's rendering is what fixtures pin, so a rendering change is a fixture-wide change.

---

# Known limitations

Accepted on purpose; open work is in [follow-ups.md](follow-ups.md).

- **Dynamic names.** A non-literal name opens the shape; a removal by one too. A name among at most eight known ones
  adds each as optional, a loop over a known array without an early exit each for certain.
- **A container pulled into a local** may gain fields from whatever is called on it; a `getComponent()` on one may
  create through `createComponent()`.
- **`$c['x'] ?? …` on PHPStan 2.3** types its left side `IComponent`: PHPStan prices the `??` from
  `Type::getOffsetValueType()`, which never asks the `offsetGet()` extensions, and the stored value does not pass an
  expression type resolver. `isset()` is restored ([existence checks](#existence-checks-whose-answer-is-already-known)),
  `??` is not.
- **Offset presence is not answered on a form reached in the same expression.** `$this['form']['x'] ?? null` keeps a
  null arm and `isset($this['form']['x'])` stays `bool` as types, while the check itself is reported: the maybe comes
  from `$this`'s own offset, a `Control`, which phpstan-nette's `Container` stub answers maybe for, and PHPStan asks the
  outer question of the whole chain. A bound form (`$form = $this['form']`) answers. Types are unaffected.
- **An integer index on a plain container** (never a `FormReplicatorType`): PHPStan's own offset-existence check falls
  back to the class's declared `ArrayAccess::offsetSet()` key type and may decide an int key "does not exist",
  independently of this extension (reproduces on a bare `Nette\Forms\Container` parameter). A container populated by
  `addContainer($i)` in a loop is no replicator.
- **A path past a replicator's own child** (`$form['rep-addNode-x']`) or past a control degrades: proving the throw
  needs the class to be no container.
- **Anonymous-class controls referenced from another file** fall back to a generic ancestor: the anonymous-class
  reference is not serialisable.
- **`eval()` / `extract()`** in a builder: the body cannot be read and the shape opens.
- **A method of an anonymous class** the builder creates is not followed: what it adds to the form it was handed opens
  the shape (`unfollowed_call`). Its own `$this->form` is never the builder's (`TraceOpensWhatItDoesNotFollow`).
- **An undetected registration in a package closes**, and so does a vendor trait composed into a project class (its
  method is reached through a class inside the analysed paths and is never body-read): the argument-0 convention
  stands.
- **The nag rule does not reach** a trait nobody uses (a trait is analysed only in a using class) nor package code.
