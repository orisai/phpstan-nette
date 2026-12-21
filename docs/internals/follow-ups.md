Maintainer documentation; the user guide is [../README.md](../README.md).

# Follow-ups

Open work, by area: what, why, where to start. The tracing core's open work is in its own
[follow-ups](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/follow-ups.md).

## Needs a look

- **A compiled template's filter call opens the outside adds on a consumer application** — `func_get_args()` unpacked in a callback, `setItems()` on the `IComponent` of a computed name and `renderPair()` on the form renderer open no tree there. What keeps seven reads of four final presenters and controls possible, and stands in the tip of the layout reads the renderer join keeps possible, is the compiled code of templates no renderer types (`extract($this->params)` leaves every variable `mixed`) handing a variable to a filter (`($this->filters->name)($value)`), an object the analysis cannot type and does not read. Whether a filter call may add a child (the filters are callables the Latte configuration registers) is a design question; start at the hands of `ComponentAdds` and the filter calls of the compiled templates.

## Closed project

- **Tips of the forms and Latte findings** — the forms traces (N11, N15) and the Latte render facts keep their closed-project tips to themselves, so a certain forms or template finding resting on "no subclass overrides X" does not state it; also forms findings do not name the subclass (`Form component 'note' may not exist.` with "on some paths only") — `FormShape` gains a list of tips (`toArray()` and `FormShapeCache` format bumped, excluded from the shape's equality where answers are compared for convergence), `TracedFormShapes` sets it from `HierarchyOverrides::getTips()`, every derivation (`joinedWith()`, `restrictedTo()`, the projections, `withUnknownReason()`) unions or keeps it, `FormReadVerdict`/`ControlExistence` and the values rules append it; `LatteRenderFacts` and its store carry the render trace's tips, appended by `TemplateExistenceVerdict` and the variable rules. Each is a store format bump.
- **Stores the hierarchy values do not reach** — `ResolvedAppendStore`/`CrossClassEventHandlers` (handlers other classes append) and the outer read of `ComponentExistenceRule::classLevel()` record neither the class hierarchy values nor the read files of the tree answers they read, so a subclass appearing does not re-analyse them — record `Finality::dependency()` values as `ChildAnswer::track()` does. not probed for a wrong certain answer (it needs a warm run or a larger scenario).
- **N3 has no fixture of its own** — where `ReadPoint` decides a read, the forms trace already answers the same (it follows the helper as final by N11), so no finding moves by N3 alone — write a fixture where only `ReadPoint::finality()` decides (a read point outside the traced builder).
- **N10 for public members and protected handlers of an extended class** — they stay open; public members need a call index; a protected handler (`TracedFormShapes::handedByCall()`) could stay closed where no subclass declares or calls it (`getOverriders()` plus a call scan like `Finality::accessorsOf()`); `ComponentAdds::untypedPropertyMayHold()` (protected of a non-final class counts) does not ask `Finality`, as its answers are read without a scope to record the dependency on.
- **Fold `DeclaredHierarchy` into the core's index** — it keeps its own collector because `ComponentAdds` reads its answers at the end of the run without a scope — make `ComponentAdds` read per-class answers with a dependency, then read `HierarchyAnswer`.
- **Row 6, open half, through a deeper chain** — for an abstract `createComponentX(): T` an open project reads as certain only what `T` defines; built for a `Form` (no field) and for what `T`'s constructor adds; not built: `T`'s own `createComponent<Name>()` children or a form class whose constructor adds fields — `TracedComponentChildren::computeAnswer()` / `TracedFormShapes::computeAbstract()` take the declared return class's answer as a fresh object (traced as for `new T()`), restrict each concrete scanned subclass's answer to it (`strictlyJoined()`, `FormShape::restrictedTo()`) and record `T`'s hierarchy value; one more trace per abstract factory, cached in the same stores. Gives F5 its contract.
- **The sites still answering by the `final` keyword** — N5 `ComponentAdds::implementationsOf()`, N6 the fluent assumption of `ComponentAdds::returnsThis()`, N8 `ClassProfiles::noContainer()`, N14 the dead-code `possibleDescendant` (`TemplateUsageProvider`, `FrameworkUsageProvider`: `!isFinalByKeyword()`), N16 `MacroSuitability` (a non-final non-container could be reported), N17 `HandlerSenders` (subclass registrations not read) — ask `Finality` with a dependency; low value each.
- **More users of the removal collector** — the construction children of the existence domain (`TracedComponentChildren`, a child present after the constructor, `LATER` open) could answer "present" for a final class no analysed code removes from; the trace's proofs of a property of `$this` holding a form could extend to a property typed as a final class; `ClonedChildren::formsConstructed()` could let a removal of another literal name keep the proof once the construction answers names; `monitor()` callbacks proving an ancestor through children could ask whether anything detaches them between — start at `ComponentRemovals`.

## DI

- **An error-typed site drops the syntax's reason in the typed tier of outside adds** — `$button->parent->parent` on nette/component-model 3 (where `IContainer` declares no `$parent`) is no object to the typed tier; on component-model 4 it keeps the reason — an error type should leave the syntax's answer, as `mixed` held by a variable does; start at the typed tier of `ComponentAdds`.

## Forms

- **The renderer a DI `setup` sets is not read** — `setup: [setRenderer(@x)]` on a form service leaves
  `getRenderer()` the `FormRenderer` interface (the form's origin is unresolved); Forms does not depend on Dic, so the
  setup has to reach the forms trace as a fact of the service's creation — start at `FormsTraceHooks` (`setrenderer`)
  and the origin resolution of a service's form.
- **`$form->renderer` is not typed by the renderer** — the `@property-read` of `Form` declares `FormRenderer`; answer
  it from `FormShape::getRenderer()` as `getRenderer()` is (`FormGetRendererDynamicReturnTypeExtension`), by a property
  reflection or a type-specifying extension.
- **A record one branch creates only is joined as unset for the renderer alone** — `FormsTraceState::joinedWith()`
  joins a `FieldRecord` the other branch lacks with `withRendererUnsetJoined()`; the other facets of such a record
  (disabled, nullable, written values) keep the one side's answer — check whether a facet set on one branch of a lazily
  created record reads as certain, start at `FormsTraceState::joinedWith()`.
- **An `ImageButton` inherits the read type `string|null`** — a submission gives it `array{int, int}|null`
  (`ImageButton::loadHttpData()`); no read uses the tag (the button is omitted), but a subclass declaring its true
  read type is reported incompatible with `Button`'s, which has no bound — decide how the stub states an
  `ImageButton`'s own read type under it; start from the stub, `ReadTypeTag::incompatibility()`.
- **What a built-in control accepts is no tag** — the kinds' accepted values live in `ControlAcceptedTypeResolver`,
  so a subclass's own `@orisai-nette-form-write-type` is checked against no parent: one accepting less than
  `TextInput` without a read type of its own is not reported. Stating the kinds as `write-type` tags in the stub needs
  the bound question below settled first (a `TextInput` subclass accepting `int` only would be reported) — start from
  `WriteTypeTag`, the stub.
- **A bound under a parent write type without one is reported, which may be the wrong rule** — `WriteTypeTag`
  rejects it because a further subclass could accept less than a caller holding the class writes. A control's value
  type is in practice a parameter of the class: a `TextInput` holds `string` by default and a subclass makes it `int`,
  which breaks substitutability in theory and is how such controls are used. A type parameter on the control class
  for its value, read and written alike (a generic-like syntax), may state it better than a bound on each tag — start
  from `WriteTypeTag`, `ReadTypeTag`, principles.md ("A bound lets a subclass specialise a type tag").
- **A choice control's bound restricts nothing** — the stub bounds `ChoiceControl`'s read type by `int|string|null`
  and `MultiChoiceControl`'s by `list<int|string>`, its type, and `FieldValues::choice()` replaces the read type of a
  class with a choice model by the model's answer: the keys of the traced `setItems()` where every item set is
  constant, else the key type of `@orisai-nette-form-choice`, with `@orisai-nette-form-choice-open`'s type joined and
  `null` for a single choice. Nette's `getValue()` returns only a key of the items, also with
  `checkDefaultValue(false)`, so known items already limit the read. A bound should limit what keys may come where the
  items are unknown, which the `choice` key type does today. Missing: a subclass's own `read-type` is not read (one
  reading `int|null` reads `int|string|null` without items; only an own `choice` tag narrows), so the two tags state
  one fact twice and nothing checks them against each other; items of a known non-constant key type
  (`array<string, string>`) are not met with the key type; a write with unknown items is not checked against the key
  type (`'zz'` into a control whose keys are `int` cannot be an item, Nette throws); `choice-open`'s type has no bound
  of its own. Decide which tag carries the keys and derive or reject the other on a choice class — start from
  `FieldValues::choice()`, `ChoiceTag`, `ReadTypeTag`, `FormWriteAccessRule::writeErrors()`.
- **Missing form values read in other methods** — a possibly missing field is judged (`FormValueReadRule`) only while the values keep their carrier type in the same function (the variable a `getValues()` call or a handler parameter was assigned to); passed to another method they take its parameter type and are not judged; an `ArrayHash` narrowed by `property_exists()` (an intersection) and nested container values of an array are not judged either — start from the core's per-field presence carried by a value (the core's follow-ups, "Composer"), then `FormValueReadRule`, `Component\ValuesOrigin`.
- **Clone proofs the trace has no facts for** — a control's clone stays possible for: a callback other than the clone of the ancestor a forms container's attached handler receives (`$form->monitor(Presenter::class, function () { clone $this->getPresenter(); })`, a handler that is a method or first-class callable, a call before the clone in the handler; an ancestor through a longer chain needs the tree's children between it and the form); a guard on the attachment of a form the trace holds no object of (a parameter, `if ($form->getParent() === $this)`), of an ancestor (`lookup(X::class, false) === $c`), or a presence guard of a name on `$this` (open for what ran before the method); the life cycle (a signal handler of the form's own child, a presenter's `render*()` after `{control form}`); a clone inside another expression (`[clone $this]`, needs the core's order within a statement); a parameter or property the method holds no creation in (`function (Holding $c) { $c['form']; clone $c; }`) — start from `FormCloneRule`, `Component\Tree\ClonedChildren`, `AttachmentTraceHooks`; the core's two items are in its follow-ups, "Composer".
- **The facts' side of a clone that always throws is not stated** — `Assumptions::withCall($clone, CallEffect::terminating(NotImplementedException::class))` where the forms rules read `flow()`, so `ReadPoint` still counts statements after such a clone (vacuous: they never run, and `ReadPoint` reads only `returnsIn()`'s stopping points); a clone of a property the path holds no creation in (a prototype assigned in the constructor, cloned in a factory the trace starts on its own) stays an open copy — start from `FormsTraceHooks::throwsAt()`, `Forms\Rule\ReadPoint`.
- **Deep clone of a component-model container** — each child cloned into the copy (`Container::__clone()`) is not modelled; needed once a domain reads a cloned control's children (the core's cloning design) — start from the core's `Values::cloneOf()`, `ComponentTreeTraceHooks`.
- **Identity models for copies and fluent objects of nette/http and nette/utils** — `UrlImmutable::with*()` and `Request::withUrl()` (copies), `Url` (mutable, fluent), `Html` (fluent `static` setters returning `$this`, `__clone()` deep-cloning children), `DateTime` (`modify()`/`set*()` returning `$this`, `modifyClone()` a copy); the design is the core's "Cloning, every way an object is copied"; no domain traces such objects yet (`Html` is only a data getter in `NetteDataGetters`) — start when a domain needs one.
- **Dynamic forms: open shapes in handlers** — a form class built in a trait method, a non-private helper or a static factory, and a form a generated factory creates, keep an open shape in their handlers instead of the full one — start from `TracedFormShapes::handlerParam()`/`handedByCall()`, `InferenceDynamicFormSnapshotTest`.
- **Dynamic forms: a literal read on a `Multiplier` row** is `possiblyNoSuchComponent` on nette/application 3.2+ and not reported on 3.1 (`DynamicMethodGuards::handleItem()`); neither is wrong (the factory creates any row), but the lines disagree — start from the replicator row rule (`ShapePath::isRowSegment()`) and the `Multiplier` modelling.
- **Dynamic forms: a processor's required `TextInput`** is not a `string` (a text control holds any scalar or `Stringable` written to it, `isRequired()` cannot narrow; only the shape knows the control's provenance); a union receiver is not narrowed by `isFilled()` (PHPStan asks a type-specifying extension on one class only) — start from `Type\ControlClassValues`, `ControlFilledTypeSpecifyingExtension`, `stubs/forms-control-value-types.stub`.
- **Several names for a read or removal in the trace** — only adds take several names (`ComponentTreeModel::addedNames()`); the tree's reads and removals under a name that is one of several (`$form[$flag ? 'a' : 'b']`, a loop variable over a known array) take one literal only (`literalOf()`) and resolve no child (the PHPStan type of such a read is the union, `MLiteralNameUnionOffset`) — start from `ComponentTreeModel::literalOf()`, `readPresence()`, `removed()`.
- **A value read after an explicit `$form->fireEvents()`/`validate()` in the same body is typed as unvalidated** (a required text keeps `null`, a cast rule its string; a filter's result is in every read already) — decide whether those calls make a validated context — start from `ValidatedContext`, `FormValidatedTypeSpecifyingExtension`.
- **Properties and handler parameters holding a container or replicator** (`$this->rows = $form->addDynamic(…)`) are not answered by the local rule; a local holding a row (`$row = $form['rows'][0]`) keeps PHPStan's offset type — start from `FormAccessExpressionTypeResolver::variableType()`, `TracedFormShapes::held()`.
- **Template variables assigned from a container or replicator local** (`$this->template->rows = $rows`) take the local's PHPStan type at the assignment; no Latte 2/3 fixture pins it — add the fixtures (`tests/Integration/LatteForms`).
- **A property read in the method binding it takes the class's answer** — `$form = new Form(); $this->form = $form; $form->addText('a'); $this->form['a']` is "may not exist" (the binders joined, `property(class, name)`), although the trace of that method holds the field's object with `a` at the read; the body's answer per position (`TracedFormShapes::eachPositionAnswer()`) covers locals and call results only — add `$this->p` reads there and ask them from `FormAccessExpressionTypeResolver` and the read rule before the class's answer.
- **An offset read straight on a call's result** (`$factory->create()['t']`, `$this->create()['c']['y']`) is PHPStan's `IComponent` (then `mixed` and `offsetAccess` findings below), while the same read through a local is typed from the trace: the local rule asks for variables only — start from `FormAccessExpressionTypeResolver`.
- **A field macro under a container of a dynamic name** (`{formContainer rows-{$id}}{input inner}`, `inner` a container) gets no error type where `LatteFormsRule` reports it unfit; blocked on upstream — see latte-forms.md.
- **The read point on the core's facts** — `ReadPoint::changedBetween()` is to become the core's path-sensitive `ControlFlow::changedBetween()` (a write after the read in a loop); `VisibleAdds` asks without the scope tier (by-reference arguments between an add and the read not asked) and its `addsIn()`/`root()` walk the syntax for adds (`calls()` and the assignment effects could give them); a `removeComponent()`/`unset()` inside a closure only created between an add and the read ends the proof as if it ran there (`ReadPointClosureCreatedRemoval`), until the read point tells a created closure from a called one — start from `Forms\Rule\ReadPoint`, `Forms\Inference\VisibleAdds`.
- **Precision the traced engine does not have** — two factories rebinding one local in a `foreach` lose the `local` name (`MTwoFactoryRebindsStayOpen`); a non-numeric row name of a replicator is the row's shape through a local (`$form['rows']['x']`) but on nette/component-model 4 the bare row class through a component read (`$control['form']['rep']['x']`) and `IComponent` in the separator spelling (`['rep-x']`; on 3 both are the row, `G14ReplicatorRowNameWalkType`), and a path past a control (`$form['outer-a-x']`, which always throws) degrades to `IComponent` (`G11ComponentPathEquivalenceType`); an unknown row class of a replicator shows `Kdyby\Replicator\Container`; a form mutated two offsets deep from a parent, or through a mutation keyed to a base or a subclass, is open; the values shape's keys come in the trace's insertion order (5 fixture sites) — start from `TracedFormShapes::withOutsideAdds()`, `FormShapeProjection`.
- **Re-check the in-file walk's documented limitations under the trace** — each was a limitation of the deleted walk and is unpinned for the trace: a narrowing modifier on an added control inside a conditional expression (`$c && $control->setDisabled()`); a container `add*` in a compound statement's header (`foreach ($form->addContainer('rows')->getComponents() as …)`); a by-value capture rebound by the outer function, or mutated through a separate by-ref closure; a by-ref captured container variable rebound inside the closure; a closure parameter shadowing a bound container's name; a nested anonymous class's `$this->form` in a builder; a handler registered from several sites constructing different classes (labels of the declared class); value inputs typed through the asking scope (`$form['x'] = $control`, `addComponent($control, 'x')`, `setItems($items)`, a replicator's own class) — pin each with a fixture and either document it as a limitation in forms.md or drop it.
- **`getComponents(true, …)` (deep) is not typed**; data grids reading a child of a vendor grid's filter or inline form need a model of the grid — start from `ComponentModelAccessDynamicReturnTypeExtension`.
- **Handlers on the builder's trace** — a values position is unknown there (the values are no object of the trace), and the component tree's existence rule does not read the tree's sender path (`HandlerSenders`, types only) — start from `Forms\Tracing\FiredHandlerArguments`.
- **Order independence, what is left** — `AnswerMemoPropertiesTest`'s allow-list was read once, not proven, and lists `TracedFormShapes::$returned` (a side output of the trace memo, written outside `QuestionMemo`), to be checked; `ResolvedAppendStore` keeping for the process an answer computed with no question open, `ComponentReadTypeResolver::$fromMixed` and the parallel build's merge were read, not tested — add spawn tests.
- **Shapes still closing empty**: a site in `ContainerModel` that never fires and so cannot be pinned ([forms.md](forms.md#a-closed-empty-shape-is-a-defect-until-proven)) — find it and open it or delete it.
- **`$c['form']['nope']` on a bare receiver reports nothing**; it shares its cause with the presence gap of `$this['form']['x'] ?? null` ([forms.md](forms.md#known-limitations)).
- **`$scope->getType()` in `ContainerModel`**: sites reached on demand must be scope-free (sites on the collector or consumer path are fine); the remaining sites are not audited — audit `ContainerModel`.
- **`HandlerParamFormTypeResolver` overrides local narrowing and strips nullability**, and its per-variable scan costs time — start from `Forms\Component\HandlerParamFormTypeResolver`.
- **A shape entry's recorded dependencies follow the AST cache** — the same shape computed in one process with the shared rich parse's limits as configured and with limits keeping every file was persisted with different dependency maps (another order, three entries with one fixture file more); the values were equal; which context records a shape first decides its dependencies — start from `RecordingParser`, `FormShapeCache::rememberValidated()`.
- **An index of external write sites for properties** — would let a `public` or `protected` property with no external writer close, and a foreign receiver (`$other->form`) be resolved from its type; the counterpart of the mutation surface for `$ctrl['form']->addText(…)` — start from `Graph\PropertyFormAccess`, `RegistrationIndex`.
- **A non-private helper given a form** is given the join over its own class's calls, opened for the names it does not hold; an alternative (judging the names some caller outside the class may add) is open — start from `TracedFormShapes::handedByCall()`.

## Components

### Component attachment

- **Invalidation scenarios for added and removed helpers** — the audit covers a body edit of a callee in another file (`AttachmentInvalidationTest`), not the add and remove directions of the invalidation scenario template (a new or deleted helper method, a deleted file) — start in `tests/Integration/Component/` next to `AttachmentInvalidationTest`.
- **Judge a call inside an entered body for every caller** — a helper `check(TextInput $input) { $input->getForm(); }` is not reported for a caller passing a detached component; needs the tracing core's call index — `AttachmentTracer`, `AccessorCallVisitor`.
- **Trace the top level of a script** — scripts are not traced; `MethodSummaries::scriptNode()` of the core would give the node — `AttachmentTracer`.
- **`catch` from the states inside called bodies** — the `catch` widening (core `ConvergingState`) collects the states of the `try`'s own body only, so an attach inside a callee of the `try` is missed for the `catch` — tracing core `Compose/ConvergingState.php`.
- **`foreach` over `getComponents()` per run** — every held child is yielded in every run, so a child removed in an earlier run is possibly detached later; deep or filtered `getComponents()` (component-model 3) and `getComponentTree()` yield nothing known — `ComponentTreeModel`, `TraceHooks::iterated()` in `AttachmentTraceHooks`.
- **`removeComponent()` and monitors** — it is taken as detaching even where a monitor's detached callback puts the child back — `AttachmentTransitions`.
- **Keep escaped components across calls that reach no store** — `beforeCall()` adds unknown to every escaped component at every call; a summary of what a body can reach would keep it — `AttachmentTraceHooks::beforeCall()`.
- **Strong attach through closures and by-reference parameters** — a component a closure captures or a by-reference parameter writes is not exact, so an attach through it is weak; carry the creating frame's must-alias entry into the closure's fields and the callee's exact entry back through the by-reference write — `AttachmentTraceHooks::exactOf()`.
- **Handlers other classes append, precision** — every append runs at every fire, a never-called appending method included (the core's call index would keep only appends of methods that run and of the firing instance); an append inside a closure of a method, through a variable assigned more than three hops away, or to an object of an unrecorded origin is not recorded; `ResolvedAppendStore`'s classes are as complete as the files they record (a PHPDoc type read from a file outside the class's hierarchy and type alias imports is not one) — `src/Component/Tracing/Events/`.

### Component tree and existence

- **Flow-sensitive add receivers** — `ComponentAddExtractor::computeVariableOrigins()` joins every write of a local, so
  an add through a rebound local reaches every object the local ever holds; the reads there stay an open "may not
  exist" where the component may never exist; the core's reaching writes would make them precise, but
  `Component\Adds` may not depend on the trace (layering) — `Component\Adds\ComponentAddExtractor`.
- **Outside adds through method parameters by call index** — a parameter of a method or function counts for every class its type admits (only a constructor's is resolved through its calls); a constructor forwarding `$parent` of a method rather than its own opens every container; a project-wide call index would name the objects passed — `ComponentAdds::passedTo()`, `ComponentArgumentCollector`.
- **Follow objects reaching unread code indirectly** — an object reaching unread code through an array or another object's property, a by-reference write, dynamic invocations beyond `Closure`/`Reflection*`, and a call of a value with unknown arguments (`$callback(...$x)` not from `func_get_args()`, `call_user_func_array()`) are not followed — `ComponentAddExtractor`.
- **By instance, remaining precision** — a read through a local holding the child (`$grid = $this['grid']; $grid['x']`) is judged per class; a child whose object the trace does not know keeps the open answer for a nested path; a first-party interface's implementations are not enumerated (a child handed to one is open and the tip names no site); the tree's open reasons name no site; a handler the DI container registers is not followed (the instance it is handed is not typed); a method called only by dead methods still counts as called (names are per file, not per caller); an event fired with a component whose handlers only the container registers hands it to nothing; a partial run judges everything per class — `Component\Adds\Instances`, `CollectedAddFacts::instances()`.
- **End-of-run judgement without reflection, remaining facts** — facts of a constructor calling methods on another constructor parameter (`$param->select()->from()->where($value)`) have no callees in the worker, so the judgement reflects one class per pair and declares `RerunValueExtension`; a fact through a constructor's parameter or `$this` of a trait that the workers cannot resolve (forwarding chains, `new static`, `$x->__construct()`) is typed by reflection; a value of a non-final class that is no container is sent, as PHPStan relates it to an interface container and a subclass — `ComponentAdds::resolvedOf()`, `passesOf()`, `traitResolutions()`.
- **Refine a trait's body by types** — its sites would have to be typed in the worker of every user's file and joined (every first-party user analysed; an anonymous class and a user outside `%paths%` are not declarations the judgement knows) — `TypedAddsSiteCollector`, `traitResolutions()`.
- **Template reads on other values** — a read on a template value other than the renderer variables and the control provider (`$grid['filter']` of a variable PHP assigned a grid) is typed per class but not judged for existence; a constant `isset()` in a template is not reported; a `{control x:part}` naming a `render<Part>()` the child does not declare is not reported; `getComponent('x', false)` on a renderer without the factory is phpstan-nette's `mixed`, so a union with it is `mixed`; a `{form x}` naming a child no renderer holds is reported by no bridge (telling an opener from nette/forms 3.3's nested `{form scope x}` needs the eliminator to keep which one it was) — `src/LatteComponent/`, `TemplateComponentExistenceRule`.
- **A Forms answer narrower than the truth** — where the tree knows no class (a subclass's factory of unknown origin) the Forms answer of a closed abstract join stands for the forms branches alone — `ReadNarrowing`, `ComponentReadTypeResolver`.
- **Closed abstract join and a subclass giving no form** — the forms trace cannot tell a subclass returning `new TextInput()` from one it cannot read, so `Form{name}` beside a `TextInput` reads `Form{name?: string, …}|TextInput`, and a template whose renderers join to the same classes keeps that open shape (`AbstractRendererReadSpawnTest`, closed); needs the trace's allocation of the subclass's return — `TracedFormShapes::computeAbstract()`.
- **Signals in the Latte domain** — a handler a factory appends to its child runs in the signal step from its own frame, not with the factory run's captures; a signal of a nested component runs the first level's factory only; the cost of one signal arm per factory was measured on `tests/Unit` only (+2 % for the build); the Latte domain drops the `cmp:` identities of children it does not hold (`IndirectMutator`) and its map of `$this` is open from the start, so no read there certainly throws — `src/Latte/Bridge/Tracing/`.
- **Typing compiled-template facts that read no extracted variable** — waits for the core's call index — `src/Latte/Bridge/Tracing/`.
- **Strings that are not valid UTF-8 in collected data** — `Packed` and `ComponentAddIndex::encode()` fall back to base64; not audited are the plain strings of `TypedAddsCollector` (a class or method name with bytes above 0x7f) and the names of pending entries (`PendingExistenceCollector`, `FormPendingExistenceCollector`, the template ones).
- **The nette/forms model per claimed method** — whether a class overrides a method the package calls on itself is asked for the whole package (`FormFactories::SELF_CALLED`); asking per claimed method, from the methods its body reaches, would keep `addText()` modelled for a form overriding `setValues()`. Extension methods (`Container::extensionMethod()`, Kdyby's `addDynamic()`) and an integer name (`addContainer(0)`) are not modelled — `Component\Model\FormFactories`.
- **Joined names** — a joined `isset($this['a']['b'])` is answered only when the outer hop is certain; a joined name in one argument (`getComponent('a-b')`) is split only where every hop is held — `ComponentExistenceRule`, `ComponentChildren`.
- **First-party `getComponent()`/`offsetGet()` overrides and the Forms presence** — such an override is not judged; a read after a certain throw falls back to the class answer; inside forms the Forms shape decides and its presence is not the tree's — `ComponentExistenceRule`.

### Adds through untyped parameters

- **Two hops** — an untyped parameter passed on to another untyped parameter (`forward($h) { $this->drop($h); }`) is not followed for the adds and the removals, the finding stays certain; needs the collector to record arguments that are themselves fed parameters and a fixpoint at the end of the run; only when a real project shows the need — `ComponentArgumentCollector`, `ComponentAdds::resolvedFedGiven()`.
- **An array of components built in a variable before the call** (`$items = [$a, $b]; $helper->each($items);`) — seen by the typed tier only; the syntactic tier reads an array literal written in the call, so the gap shows where the index stands in for a file — `ComponentAdds::fedGiven()`.
- **Instances of a fed add** — an untyped origin keeps an unknown token, so a fed add may act on any instance of the classes the call gives; narrowing needs the arguments' instance tokens in the collected data — `Instances::tokensOf()`, `ComponentArgumentCollector`.
- **A call on a fed untyped receiver** (`$parent->attachChild($x)` where `attachChild()` adds) — stays a call the syntax cannot type and counts for any class with the method — `ComponentAdds`.

### Latte–Forms bridge

- **Move the form-macro sites into the bridge** — they live in `src/Latte/Forms/` because they are written against each Latte line's tokens; moving them needs a per-line fact extension point in both version adapters — `Latte2\FormSiteScanner`, `Latte3\NodeFormSiteCollector`.
- **Label-check `<label n:name="X">`** — the collector records `n:name` without its host tag; needs a new collector field and a cache-version bump — `FormSiteScanner`, `NodeFormSiteCollector`, `MacroSuitability`.
- **Class hop through a form subclass's own factories** — `$form['sub']` resolving through `createComponentSub()` on the form's class is not implemented and would give false positives; needs a reflection dependency the bridge avoids — `ResolvedForm`.
- **Unrendered controls** — the reverse direction (a control built but rendered by no template); open-world, needs the care of `orisai.nette.latte.orphanTemplate` — `src/LatteForms/`.
- **`{formPrint}`** — not modelled; it renders no user-written control names.
- **Dynamic rows in the typing path** — `{formContainer rows-{$id}}` keeps `$formContainer` a `Nette\Forms\Container`; the row proof is the aggregate rule's join of `FormMacroNameCollector`'s data, which the per-node typing lacks; and the typing path gives replicator rows no gate (`FormReplicatorType`) — `FormMacroTypeResolver`.

## Latte

- **A head `{var}` of a template extending a layout is undefined in its blocks** — `{layout 'l.latte'}{var $cl = 1}`
  then `{block content}{$cl}{/block}` reports `Undefined variable: $cl`, while Latte (2.11 and 3.1) hands the blocks
  what the head assigned (`$this->params` is set to the head's variables before the layout renders); a certain wrong
  finding, also for a template declaring `{parameters}` — start from `DeclarationInjector::applyBlockParams()` and the
  extender's `TemplateFacts::getTopLevelVars()`.
- **A default of `{parameters}` is no default for the include contract** — `{parameters string $q = 'a'}` included
  without `q` reports `includeMissingVariable` "has no default"; `IncludeContractChecker::defaultNamesFor()` reads only
  the top-level `{default}`s — add the parameters with an explicit default.
- **A layout above a template declaring `{parameters}` joins its renderers' variables** — the edge gives it only the
  parameters and the head's locals, but `RendererVariables` still reaches it through the template's renderers, so a
  layout reading a renderer's variable misses the finding (latte.md, known limitations) — drop the renderers' layer
  where every way reaching the layout passes a `{parameters}` template.
- **Blocks of a `{parameters}` template under a presenter's layout are only possibly restricted** — the auto-layout
  applies on the presenter's renders, not where the template is included or rendered by a control, so a variable
  other than the parameters is possibly undefined in its blocks; certain where every way is a presenter render with
  the layout — per context once the blocks are typed per context, or with the renderer classes of the auto-layout edges
  (`DeclarationInjector::layoutBlockParams()`).

- **One context per template: the union of the include sites, replacing the analysis per site** — a proposal.
  - *Where contexts come from.* Only include edges multiply them: `ContextResolver::resolveContextsTracked()` builds one
    `TemplateContext` per incoming edge and per context of its includer (`{include file}`, `{include block from file}`,
    `{layout}`/`{extends}` with the extender's top-level locals, `{import}`, `{embed}`, `{sandbox}`, the edges of
    templates outside the analysed paths, the datagrid model's binding edges), deduplicated by `canonicalHash()`, and
    `DeclarationInjector::cloneMainPerContext()` analyses `main()` once per context (`latteMain_ctx{i}`). Everything
    else is joined already: what the renderers assign (`RendererVariables`, over every way reaching the template, one
    layer in every context), the factory's variables (`FactoryProvidedVars::joinedRenderers()`, `$control` and
    `$presenter` folded to the deepest common class, edge-local), render-time filters, functions and tags
    (`RenderContextSelection`), the parameters of a block (`buildUnionParams()`, `unionPathVariables()`), a template
    parameter (`TemplateParameterJoin`). A template without an edge has one root context.
  - *Today's findings.* PHPStan reports every clone's errors, so one finding is repeated per context, and contexts that
    disagree give certain wrong findings. Two includers passing `$s` typed `string` and `$b` typed `bool` to a partial
    with `{if is_string($y)}` get both `function.alreadyNarrowedType` and `function.impossibleType` on that line;
    objects of `A` and `B` with `{if $z instanceof A}` get `instanceof.alwaysTrue` and `instanceof.alwaysFalse`; a
    variable one site passes and the other does not, under `{ifset $w}{$w}{/ifset}`, gets `Undefined variable: $w`,
    `isset.variable` "always exists" and "is never defined" at once; a layout extended by a view with
    `{var $robots = …}` and one without gets the same three on `{ifset $robots}`. The lone literal typed by its kind
    (`true` is `bool`) only hides the literal case. Two renders of one template (two actions assigning `true` and
    `false`, `'a'` and `B`) report nothing: renders are joined already, so only include edges break the rule.
  - *The design.* `ContextResolver` returns one context per template: per variable the union of the contexts' types
    (`TypeDescriptionUnion`, so `'x'|string` folds to `string`), certain where every context has it, possibly undefined
    otherwise, the reason naming a site that passes it and one that does not (`ContextResolver::siteReason()`, as two
    sites may be in one includer), as `PathVariables` reports it; the possibly undefined, late and open sets joined (an
    open context makes the whole template open). An `{include block from file}` edge joins into the block it names, not
    into the file: joined over the whole file, `{include plain from 'blocks.latte', x: 1}` beside sites of the file's
    other blocks makes `{define plain}{$x}{/define}` read `$x` as possibly undefined, while today the block takes the
    union of the contexts as certain, also where a second site of the same block passes no `x`. The clones and their
    indices go (`cloneMainPerContext()`, `EdgeAnchorInjector`, `LatteDebugDumpRule::contextForScope()`); the narrowing
    store keys an edge by the site alone (a store format change, regenerated by the next run).
    `IncludeContractChecker` checks each site against the target's declarations as now: from one includer context the
    rule "only definite violations" is unchanged. The main body of a template declaring `{parameters}` takes the
    parameters only, from the union as from each context now. `$control`/`$presenter` stay edge-local, the bridges read
    the renderer classes as now, and link resolution reads the folded `$presenter`, so nothing else is per context.
  - *Literals.* With the union a site passes a literal as its exact type (`'add'` and `'edit'` give `'add'|'edit'`,
    `true` and `false` give `bool`); `TagArgument` keeps the value on both Latte lines (`MacroTokensArguments`,
    `TagLexerArguments`) and the datagrid model drops its rule for `$outer`. A partial with a single site passing `true`
    then reports `{if $primary}` as always true, which is the truth of the project; a partial meant for any value
    declares it (`{varType bool $primary}`).
  - *What is lost.* The correlation of variables: one site passing `a` and `b`, another passing neither, makes
    `{ifset $a}{$b}{/ifset}` read `$b` as possibly undefined; an includer's inherited `$b` of another type joins too
    (`{ifset $a}{$a + $b}{/ifset}` reports `bool|int given`). A variable certainly undefined in one context and possibly
    provided by another (an open argument set) becomes "might not be defined", which is what "certain only when every
    way agrees" asks. Nothing else measured is lost.
  - *Judging per context instead.* An alternative keeping per-site precision: an ignore extension drops every error of
    the clones but the last, remembers them per file, and lets the last clone report only what every clone reported
    (PHPStan analyses a file's methods in order in one process). It would keep the correlation, but a type error one
    includer causes (`bool given` in its context only) would be dropped, contradictory findings vanish only because they
    differ, it depends on PHPStan's order of nodes and on per-file state in a service, and it keeps the cost of a clone
    per context. About four days with tests; not recommended.
  - *Measured.* The benchmark application has no template with more than one context (644 templates, one context each:
    the layout's 360 edges carry the same variables), so neither the findings nor the instruction count can move there;
    a prototype merging the contexts in `ContextResolver` changes no finding of it. The same prototype fails two tests of
    the suite: the reason text of one `includePossiblyMissingVariable`, and the block-from-file case above, so the
    fixtures hardly cover a template with several contexts; stage 2 adds them. A consumer application's 184 static
    file includes and 23 targets with several sites mostly pass no arguments, so its count of templates with several
    contexts is likely small; count it before stage 2 by logging `contextsFor()` on a run.
  - *Stages.* (1) The union in `ContextResolver` with the clones removed, the store key and the debug dump adjusted,
    two to three days; it also ends the repeated findings of a `{parameters}` template, whose restricted clones are
    alike (`DatagridBindingSpawnTest::testAFilterTemplateDeclaringParametersSeesOnlyThem`). (2) Exact literals and the
    datagrid rule removed, one to two days. (3) The docs (latte.md's cross-file model, the user guide's partials). Each
    stage keeps the suite and the benchmark green on its own.
  - *As phpstan-spaghetti does.* It analyses an included file once with the union of its real contexts (exact
    constants kept, `'add'|'edit'`), keeps per-site results only for what the includer sees after the include, and
    reports an unguarded read a site does not provide at that site ("Included file part.php reads $w, which is not
    defined here."), where the template would say "might not be defined" on its own line. Reporting an undeclared
    variable's absence at the site is worth a stage of its own after (2), in `IncludeContractChecker`, as
    `includeMissingVariable` already does for a declared one.
  - *Questions.* A partial with one site passing a literal reports what the literal decides (recommended: yes, with
    the declaration as the way out). Whether `$control` and `$presenter` of a template several renderers render join
    by union too instead of the common class (recommended: keep the fold until a consumer is measured; the fold keeps
    messages and memory small). Whether a variable one site does not provide is reported at that site instead of in the
    template (recommended: at the site, as phpstan-spaghetti does).

- **Templates handed to ublaboo/datagrid, what is left** — a bound template's other variables are possibly undefined
  (the edge's opener): type the grid's renders from `DataGrid::render()` and the factory's variables of the grid class
  (`$control` is the grid, a subclass included) and drop the opener. `DataGrid::setTemplateFile()` is not modelled: the
  file is rendered by the grid and `{extends $originalTemplate}`, the installed `datagrid.latte`, whose blocks it
  overrides with their render sites' locals (`{define col-<key>}` sees `item`); a vendor class as renderer is new to
  the model. The sites of `datagrid_tree.latte` are left out (its column site passes no row), as are
  `DatagridPaginator::setTemplateFile()` and `setTemplateParameters()` on an object other than the one `setItemsDetail()`
  returns (`getItemsDetail()`). A template locator for a modelled call adds a render of its own. Datagrid 6 is checked on
  Latte 2 only (`latte2`, `lowest`, `php74`) — `DatagridModel`, `TemplateEffects::recordBindings()`,
  `RenderFactsAssembler::withBindings()`, `TemplateEdgeIndex::bindingEdges()`.
- **A template beside a call the locator cannot locate is checked as rendered with no variables** — a class whose
  only located call is not located (the locator returns `null`, throws or fails validation) gets
  `fileDiscoveryOpaque`, while a `mail/x.latte` it may render, which nothing else renders, reports
  `Undefined variable: $count` as certain although the call passes `count`; such a template should be open or an
  orphan — start at `RenderFactsAssembler::withLocated()` and the context the template gets without a renderer.
- **A render whose path is unknown counts for nothing beside a known render of the same template** (a wrong certain
  answer) — `KnownRenderer::show()` renders `t/shared.latte` with `['a' => 1]`, `OpenRenderer::show()` renders
  `$this->file` (a path from a property, unknown) with `['a' => 1, 'b' => 2]`; `{$b}` in `t/shared.latte` is the
  certain `Undefined variable: $b` though `OpenRenderer` may render it with `$b`, and the open render reports nothing
  (no `fileDiscoveryOpaque` for an engine's `renderToString()`); a template no known render reaches is an orphan and
  loses its variable findings, as the orphan rules say. Counting an open render as possibly rendering every template
  makes every template's variables possibly undefined in a project holding one — a decision for the maintainer;
  start at `RenderFactsAssembler::withRenderTargets()` (the `UNKNOWN` alternatives) and `ContextResolver`.
- **A template parameter beyond one hop** — a chain of methods passing the template stays open where a relay has no `@orisai-nette-latte-generic-render`, as does a parameter handed on by a constructor or `new` (`new Helper($template)`), a variadic template parameter (its context is an orphan: the trace runs no variadic item, `TemplateParameterSpawnTest`), and a call by the receiver's type rather than the name — record per context the whole chain of call sites and require, for each method of it, that its call sites be covered by contexts with that method as their outermost entry (`RenderContextFact::getPassedAt()`, `TemplateParameterJoin`, `RenderContextTracer::callers()`).
- **Uncalled methods: receivers outside methods** — a receiver at a script's top level is any object and keeps every same-named method alive; templates outside the analysed paths are not read for calls; a script's functions stay ways in because functions are not indexed — index script top-level receivers and functions (`MethodCallIndex`, `MethodCallsReader`, `ReceiverTypes`, `PossibleCallers`).
- **An orphan in a directory holding a convention candidate keeps its findings** — the per-file reachability verdict counts every template of such a directory as possibly rendered by the convention — narrow it to the names the convention may build (`rendered-roots.php` writer in `PreAnalysisIndexBuilder`, layout reachability). not probed for a wrong certain answer (it needs a warm run or a larger scenario).
- **A control's `$presenter` where attachment is proved** — possibly undefined (3.2+) or null (3.1) in every control's template even where `TemplatePropertyJudge::attachment()` proves every object attached — persist the judge's attachment answer per control (main process, ahead of the workers: a store of its own or a key in `TemplatePropertyStore`) and read it in `FactoryProvidedVars::unknownWriteOf()`, invalidating the template's context where the answer changes (it depends on every file mentioning the control).
- **Template files outside the analysed paths, what is left** — a non-`.latte` target (`{include 'x.html'}`) and a path above the project root stay unknown; a template only an outside template no analysed template reaches includes stays unreached; a body-only edit of an outside template re-analyses its readers (the value is the content hash; a header digest would need the facts parse on every warm run) — `TemplateEdgeIndex`, `LatteTemplateSourceLocator`.
- **Template properties: action changed before the template is created** — a presenter with `changeAction()`/`switch()` on its paths or called on another object, a template touched in a constructor or inject method, or a project `formatTemplateClass()`/`checkTemplateClass()` leaves its per-action classes to PHPStan — record per own context the action in effect at the template's first access (`getTemplate()`, `$this->template`, `flashMessage()`, else `sendTemplate()`; the lifecycle state carries it in `NetteModel::VAR_ACTION`) as a context fact next to `getAction()` (a literal `changeAction()` known, a non-literal one unknown → class left to PHPStan), and let `TemplatePropertyJudge::actionClasses()` pick by it; needs a hook in `LatteTraceHooks` and a `PhpFactsCache` format bump.
- **Template properties: other gaps** — a closure defined before an attach and run after it is judged where it is defined (possibly, never certain); a template class configured as the factory's `templateClass` without a container loader is not found (a scan of `.neon` files would); a template stored in a property and rendered in another method has no render context and no note (tracing the property within the class would let it count); without `latte.templateFactoryContainerLoader` the class claim of a control's `$presenter` is possible only (reading `dic.containerLoader` needs the Latte area to reach the DI metadata, which the layering forbids) — `AttachmentFlow`, `TemplatePropertyJudge::registered()`, `TemplateFactoryDefaultResolver`.
- **Writes on a template of an object of no known class** — a write through an untyped or `object` parameter, a template handed in as a parameter, `$this['child']` whose factory declares no return type or is inherited, or a component of another object is given to no renderer (`OutsideTemplateWriteIndex`), so a variable only such a write assigns stays undefined — resolve a component by the tree's answer (`ComponentAdds`), and give a write of no known class to every renderer only for the variable it names, behind a setting if it costs findings (`OutsideTemplateWrites`, `RendererVariables::withOutsideWrites()`).
- **Unpacked and keyed include arguments still opening the set** — a call of a project function (its declaration must become a dependency of every template the edge reaches, as `argumentCallClasses()` does for classes), a function reading the calling scope (`compact()`), a call on a union or nullable receiver, a constant or a property open the set although PHPStan's scope at the site may know the type; a shape with an integer key opens the set for a block too — carry the type through the edge-scope capture (`ArgTyper`, `ContextResolver::argumentCallClasses()`, `LatteEdgeScopeCollector`).
- **Dead-code usages: explicit include arguments shadowing an includer's property** — a variable an include passes explicitly still reads the includer's template class property — in `TemplateUsageProvider::templateClassesOf()`, per read name, walk up `incomingEdges()` without passing an edge whose explicit arguments name the variable (or that does not inherit the scope: a sandbox or isolated include), from each edge's `argsSource` and the adapters' `parseTagArguments()`; about 100 lines, no stored fact, no format change; pin by a warm/cold test whether the partial's provider run depends on its incoming edges' fingerprints (`EdgeFingerprint` hashes `argsSource`); risk low (`IncludeSemanticsParityTest`).
- **Dead-code usages: variables a template defines itself** — a template assigning before reading (`{var}`, `{foreach … as $x}`, `{capture $x}`, `{define}` parameters) still reads the property — a must-assignment pass over the compiled AST replacing `TemplateVariableReads` (PHPStan's scope tells definedness, not origin, and the provider has no scope per read), `{parameters}` and `{default}` no shadowing, a parity test per Latte line (2.11, 3.0, 3.1); about 250 lines, risk medium: a wrong "certainly local" makes a used property dead, so fall back to "read" on `goto`, a later `extract()` and references.
- **Narrowing store passes** — a change travels one include per run; an argument recorded as "the includer's captured `$e`" could be resolved by the writer in one run, a computed one (`$e->getMessage()`) needs the template analysed again; a block include or a cycle below a changed template leaves the bound on the runs left unknown — resolve captured-variable arguments in the store writer (`NarrowingStoreWriter`/the end-of-run writer, `LatteEdgeScopeCollector`).
- **Form macros in replicator rows: typing** (for latte-forms.md) — inside `{formContainer rows-{$id}}` `$formContainer` stays `Nette\Forms\Container` and `{input name}` `BaseControl` (typing runs per template node, the row proof is the aggregate rule's join; typing the row needs the segment's type at the container's own node and the lexical path); `{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}` is not resolved per member; Latte 2's `{label}` writes no line comment, so the typing of `{label x /}` and the value checks miss it — `FormMacroNameCollector`, `FormMacroTypeResolver`.
- **Responses the trace cannot tell from a template render** — `sendResponse()`, `sendJson()`, `sendPayload()`, `sendTemplate($other)` keep a `setFile()` of another path ending at the same call and step from being certain — distinguish the response kind in `NetteModel::VAR_RESPONDED_AT`.
- **A presenter constructor calling `getTemplate()`** — fails at runtime (`LifecycleStepsParityTest`) but the trace takes its paths as rendering — end those paths as failed (`LifecycleSiteFacts`, `Lifecycle::constructed()`). not probed for a wrong certain answer (it needs a warm run or a larger scenario).
- **A renderer's file parsed twice by a cold discovery build** — on a project larger than the kept files the pass ahead of the walks and the walk both parse it (about 20 % slower on `tests/Unit` without a fold) — read ahead only when something folds, from the fold's own parse (`PreAnalysisIndexBuilder`, `FirstPartyFileReader`).
- **The Latte domain's own first-party boundary and fixpoint** — `Latte\Includes\FirstPartyPaths` duplicates the core's `VendorBoundary::ofPaths()`, and the domain does not ask for the `ConvergingState` loop fixpoint and catch widening because its observations are created per run — make the domain state free of run-created objects, then adopt both (`TemplateTraceState`, `LatteTraceHooks`).
- **Inherited sites anchored by line, not file** — `MutationFact` has no site file and discovery opaques are `{reason, line}`, so an inherited ineffective `setView()`/`changeAction()` reports at the ancestor's line number in the descendant's file and two classes whose `setFile` calls share a line number corroborate each other — add the site file to `MutationFact` and `DiscoveryFact` opaques and pairing observation sites, report at the declaring file (`LifecycleSiteFacts`, `LatteDiscoveryRule`, `PhpFactsCache` format bump). not probed for a wrong certain answer (it needs a warm run or a larger scenario).
- **Callback renders** — callables writing the template other than the lifecycle's event handlers are not followed; a write on another object's template counts as possibly defined, never certain, even where it provably runs before the render (a parent's factory reading the child) — trace them as maybe steps of the renderer's lifecycle (`RenderContextTracer`, `TemplateEffects`).
- **Component-tree render contexts** — a control's render contexts are per class, not per render site: the same control rendered from two parents (`{control a}` in two templates with different setups) joins every setup — make the contexts per render site by following the component tree from the parent's `{control}` to the child's render (`RenderContextTracer`, `RendererVariables`, the component–Latte bridge in `src/LatteComponent/`).

## Links

- **The action parameter in the trace** — a presenter reading the `action` parameter by name, also through a local or
  a method parameter holding the whole `getParameters()`, gets no `actionNotFound` (`ParameterReads::readsAction()`
  opens the answer) — give `NetteModel` the request's `action` parameter, so such a condition is decided per path and
  the answer stays known: it is the entry action, or no value where the entry action is `default` (Nette reads the
  missing key as `default`); the conditions on a local need the trace to keep what a local holds, which it keeps of
  objects and array literals only; start at `NetteModel::lifecycleValue()`.
- **Parameters read by other classes** — a presenter's parameter read by a helper class it calls
  (`$presenter->getParameter('x')` in a service) is not a read of the target, so the named argument is reported as
  undeclared — follow the calls of the target's methods that receive `$this`, or read literal `getParameter()` calls on
  receivers typed as the target; start at `ParameterReads`.
- **Destinations passed through a variable or a parameter** — `$this->redirect($action)` of a private method is reported
  as `dynamicDestination` — read the constant strings the callers pass (the trace's argument values of the method's
  call sites) as several destinations; start at `LinkCallRule::processNode()`.
- **Subclass readings beside test doubles** — `LinkJudge::runtimeClasses()` gives no readings where a generated or
  unknown test double of the linking class exists, counted or not, so a relative destination of such a class is
  `linkingClassOpaque` — a double replaces no link method's mapping, so its readings could be those of the class it doubles;
  without counted doubles (`countTestDoubles: false`) the tip would add "Its test doubles are not counted."; start at
  `LinkJudge::runtimeClasses()`.
- **The presenters of a control's template** — `{plink}` with a relative destination or a signal in a control's
  template is `presenterOpaque`, as no presenter renders the template — the presenters the control is attached to
  (the component tree's attachment answers) could be the readings; start at `TemplateLinkRule`.
- **Subcomponent signals** — `'grid:sort!'` and `'grid-sort!'` are `subcomponentSignalOpaque` — judge them as a signal
  of the subcomponent the component tree types (`ChildExistence`, `ComponentChildren`); `Link` may not depend on
  `Component`, so the answer comes through an interface `Link` declares, as `ActionPages` does; start at
  `LinkJudge::signal()`.
- **A `{link}` without a known control** — a template whose `{templateType}` declares no `$control` gives
  `TemplateRenderers::classesOf($scope, 'control')` no class, so its `{link}` is not judged and not reported — read
  the renderers of the template whatever its variables; start at `TemplateLinkRule`.
- **Named arguments of `{ifCurrent}` on Latte 3.0** — PHP refuses them at runtime (the method has no such parameter),
  the eliminator unpacks them and they are not judged — report the tag as an error of its own; start at
  `UiMacroEliminator::rewriteIfCurrent()`.
- **URL parts in an unparsed destination** — on nette/application 3.2 and newer `forward()` and `isLinkCurrent()` pass
  a destination with `//`, `?` or `#` to the link generator as a whole, and it is not judged — check what Nette makes
  of it (the action then holds the query) and report it; start at `LinkCallRule::UNPARSED`.
- **The presenter of `Presenter:*`** — `isLinkCurrent('Missing:*')` is not judged; Nette resolves the presenter
  first — judge the presenter part; start at `LinkJudge::action()`.

## Tracing

- **`#[Requires]` beyond `actions`** — the lifecycle reads `actions` of the attribute on the presenter class and on
  its action, render and signal methods (a step of another action throws). Not read: the attribute on a
  `createComponent<Name>()` method; `forward: true` (the action or the presenter is reached by `forward()`/`switch()`
  only, never by a link or a request of its own: a link to it is an error, and its paths start at the forwarding
  call); `ajax: true` (`isAjax()` is `true` on every path past the check, `false` with `ajax: false`). `methods` and
  `sameOrigin` depend on the request and restrict nothing the trace models.
- **Clone under a presence check: the cases left "possibly"** — the deferral proves only a literal name on `$this` held for certain — a name under a child of `$this` (`$this['holding']['form']`: needs the class answer of the child's class and the adds under the name to objects of it; fixture `FormCloneUnderChild`), the same check on a child of `$this` held in a local (`$peer = $this['peer']; if ($peer->getComponent('form', false) !== null) { clone $peer; }`: the local holds two objects and one path state cannot hold a check proving the name on one of them; `AttachmentOrderSpawnTest`), a parameter of a final class (the trace holds no object for it), a subclass overriding a helper the factory calls (`ClosedOverrideHelper`: the class's own answer opens at the overridable call), and a detach of the child read back (`NamedChildrenFixture`: `judge()` proves a detach of one exact object only, since `Values::of()` of several objects is not known complete) — start at `Component\Tree\ClonedChildren`, `AttachmentTraceHooks::getDeferred()`, `Component\Tracing\TracedComponentChildren::exactChildOf()`.
- **Abstract and interface methods as the join of their known implementations, in a closed project** — the core offers the join as an opt-in (`Composer::followImplementations()`); call it where a composer is built with a `Finality`, record `Composer::getValueDependencies()` beside `getReadFiles()` and drop the "an abstract first-party method may always be overridden" arm of `HierarchyOverrides::mayOverride()`; abstract presenters and controls calling their abstract factories change answers, so review them over the fixtures — `HierarchyOverrides`, the domains' composer construction.
- **Callee side effects for the attachment trace** — PHPStan's `getSideEffects()` (named effects, `writes-this`, written and called parameters) could replace part of the attachment trace's hand-kept function lists — `Component\Tracing\AttachmentTraceHooks`.
- **Named recursive aliases kept through templates** — `ScopeValueTyper::describe()` gives `mixed` for a description that does not read back (a named recursive alias such as `list<Item>`); trying `(string) $type->toPhpDocNode()` behind the same read-back check would keep such values typed in templates, includes and the compiled `@param`; bump `FORMAT_VERSION` — `Latte\Bridge\Tracing\ScopeValueTyper::describe()`.
- **The rest of a statement's order in Latte** — a split statement still reads at its end: the parameter methods (`setParameters()`, `addParameters()`), the registrations (`addFilter()`, `addFunction()`), a located render nested in a statement, the receiver of a fluent `$template->setFile(...)->render()` (no render read), and the template files a container stored in an array or a static property opens (`ComponentTreeModel::stored()`) — start at `LatteTraceHooks::assigned()`/`called()`/`splitLeaf()`, `TemplateEffects::nested()`.
- **Includes, running the targets** — the trace only exposes the locals an include's answer names; running a resolved target's top level in the including frame (`Frame::including()`, `_once` path flags, the observer's `left()`) and taking an included file's reads as the join of the traces of its includers (through a contract naming the bodies that run a file) would trace what includes do; the exposure stays the fallback — core first (`Composer`, `IncludeReach`), then the domains' `exposed()`.
- **Dead-body knowledge for dead-code detection** — where the tracer knows a body is never entered (an overridden ancestor method nothing calls, an unused static method) and a dead-code detector cannot tell, hand it the knowledge — a usage provider beside `src/DeadCode/FrameworkUsageProvider.php` reading `Composer::getEntered()` of the lifecycle traces.
- **The trace's own receivers through PHPStan's scope** — `AssignedValueTyper` still types without a scope which class a call goes to, whether a value is a Latte engine and the constant names of located templates (on a reference application 40,000 of 41,500 typed sites in 2,333 bodies; a scope pass over them costs 36 s cold, 15 s with the turbo extension); serving the bodies a value pass walks anyway from that pass changes which bodies the trace enters (11,472 receivers resolved where the typer gives up, 2,084 to a more specific class), so it needs its own comparison over the corpora — `Latte\Bridge\Tracing\AssignedValueTyper`, `ScopeValueTyper`.
- **Core queries the scope typer lacks** — `ScopeValueTyper` finds the body holding an expression (`locate()`) and the store key's rest of the file (`context()`) with `NodeFinder`, keeps array items and method receivers by a selection of its own (`wanted()`), and a script's top level feeds no scope tier — a core query "the function-like declared in a file that holds a position" and facts for array items and receivers would replace them — `ScopeValueTyper`, the core's `Facts`.
- **Cross-class handlers by the call index** — a handler another class appends runs at every fire, also where the appending method has no caller; in a closed project the call index the Latte domain uses for un-entered methods (`RenderContextTracer::mayRun()`, `PossibleCallers::isCalledOnlyAsWritten()`) could drop appends no call reaches — `Component\Tracing\Events\CrossClassEventHandlers`, `Latte\Bridge\Callers\MethodCallIndex`.
- **The two baselined reaches into the core's internals** — `ComponentTreeModel` uses `Compose\ArrayLocals` and `StatementMentions` uses `Summary\ScopeAccess` (baselined in `tools/phpstan.common.neon`) — offer public core calls for them, then drop the baseline entries.
- **Adds found by the core's facts** — `VisibleAdds::addsIn()`/`root()` find adds by walking the syntax, and the component tree's identities (`ComponentAddExtractor`, `TracedFormShapes::reads()`) keep their own variable treatment; the core's `calls()` and locals could give them — `Forms\Inference\VisibleAdds`, `Component\Adds\ComponentAddExtractor`.
- **Merged walks of several domains** — each domain runs its own walk; merging them (the core's keyed domain states, per-domain hooks, budgets and observers) gives answers at least as precise, not identical, so each pair of domains needs a differential test — core contracts first (its follow-ups), then `RenderContextTracer`, `TracedComponentChildren`, `TracedFormShapes`.

## Architecture

- **Split the configuration schema per area** — `Configuration::schema()` declares every area's options in one place, so the base knows every area. Where to start: `src/Configuration/Configuration.php:59`, `ConfigurationGuard`, `TestGuard`.

## Performance

- **Record the forked build's value dependencies exactly per lookup** — the forked pre-analysis build primes whole indexes. Where to start: `RegistrationIndex` priming, the realpath-normalised stub paths of `ResolvedAppendStore`.
- **Per-process memo of traced bodies** — at most about 2 % of a first run; the design and what the core must offer are in [performance.md](performance.md#reuse-of-traced-bodies).
- **A merged owner walk** — at most 1.1 % of a first run ([performance.md](performance.md#reuse-of-traced-bodies)).
- **Model `Replicator\Container` from `@orisai-nette-form-replicator` tags** — the body models are hand-written per package; tags would let a user's own replicator be modelled. Where to start: `models/KdybyReplicatorContainer.php`, `NetteBodyModels`.

## Blocked on upstream

- **`catch.neverThrown` on `clone`** — wait for PHPStan (wishlist 13 of phpstan-workarounds.md).
- **The error-type gap of dynamic containers** — needs inlined statements or a post-collect pass (wishlist 1 and 7; `TemplateRowsSpawnTest`).
- **Class values after the rerun rules** — wishlist 7.
- **The runtime-polyfill fork branch** — prototype exists on a fork, not filed upstream; file it with a reproducer.
- **`ValueDependencyCollector::getByType()`** — ask upstream (wishlist 14).
