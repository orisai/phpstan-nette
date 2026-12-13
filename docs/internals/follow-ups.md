Maintainer documentation; the user-facing guide is ../README.md.

# Follow-ups

Open work only, by area, the most valuable first. Sites are named by class and method, never by line; re-check an
entry against the code before acting on it. User-visible gaps are in the known-limitations sections of each area doc,
the owner's decisions in [design-rulings.md](design-rulings.md). Work on the tracing core itself is in
orisai/phpstan-trace `docs/internals/follow-ups.md` ("the core's follow-ups" below).

- [Needs a look](#needs-a-look): results to confirm on a consumer application
- [Closed project](#closed-project): tips, the class hierarchy at N1, N3, N4, N9, N10, N12,
  folding the area indexes into the core's
- [Forms](#forms): values read in other methods, clones and copies, dynamic forms, the move onto the core, the read
  point, residuals
- [Component tree](#component-tree): outside adds, template reads, the nette/forms model
- [Component attachment](#component-attachment)
- [Latte](#latte): template properties, dead-code usages, form macros in rows, templates outside the analysed paths
- [DI](#di)
- [Tracing](#tracing): includes inside the including frame, `dumpTrace()`, receivers through the scope
- [Architecture](#architecture)
- [Performance](#performance)
- [Blocked on upstream](#blocked-on-upstream)
- Adds following call sites into an untyped method parameter: its own section, last

Deferred by the owner, recorded in the core's follow-ups: per-process reuse of traces and both reuse designs, the merged
walk, the query-builder domain ([query-tracing-study.md](query-tracing-study.md)).

## Needs a look

- **A file re-analysed on every warm run** of a consumer application did not reproduce on the fixtures
  (`WarmRunCostSpawnTest` re-analyses no file on two warm runs, forked and spawned workers). The likeliest value was
  `LatteRenderFactsValueExtension`'s, computed afresh in the main process on every restore while the facts were never
  stored, and read from the store since: to confirm there.
- **The openers left after the call index round** (outside adds, on a consumer application; classified from its
  sources, not replayed): `$cb(...$args)` with `$args = func_get_args()` in a data grid's condition callback, a
  `setItems()` call on the `IComponent` of a computed name that no first-party or autoloaded class declares, and
  `renderPair()`/`renderPairMulti()` on `$form->getRenderer()` (`FormRenderer` declares neither). Expected: four final
  presenters' and controls' reads become certain `noSuchComponent`; layout reads of children that 50 renderers
  extending a base presenter hold stay possible (the renderer join), their tip losing the outside adds. To confirm by
  a run.

## Closed project

Design, sites and traps: [closed-project-audit.md](closed-project-audit.md); the four combinations measured:
[closed-project-combinations.md](closed-project-combinations.md); the core's index and `Finality`: orisai/phpstan-trace
`docs/internals/class-hierarchy.md`. The owner's rulings: in a `closed` project "no scanned subclass of X (overriding
m)" is equivalent to `final`, a scanned subclass or a counted test double keeps an answer possible, and an open
project is read as written where nothing is known of the subclasses (the practical assumption of 2026-12-07); since
2026-12-08 evidence of a subclass counts in both project types and an open project reads a parent strictly
(design-rulings.md). An abstract class of a closed
project is answered from its subclasses as any class (the core's `Finality`, 2026-12-07). Built: the core's `ScopeFeed::boundByCall()` (T1), the attachment trace's `mayOverride()` (N2), N11, N12, N15
with the stores carrying the hierarchy values, N3, N4, N10 (protected members of a class nothing extends), the
attachment traces with the scope and N1 for a class nothing extends (status per site: closed-project-audit.md).

- **Open-project LSP violations are documented, not fixed** (the owner's principle of 2026-12-13,
  design-rulings.md): [lsp-violations.md](lsp-violations.md) lists every answer of an open project assuming what a
  subclass could legally break or reading a subclass's evidence for its parent. None is to be closed by new machinery
  before the interface question (a component's declared structure, what a subclass may add, change or remove) is
  settled; a new open-project trade-off is added there.
- **Tips of the forms and Latte findings** (DEFERRED by the owner 2026-12-11, the design kept; tips name first-party
  helpers only, design-rulings.md) (the tree's DONE 2026-12-11: `ChildAnswer` carries the tips of the traces
  behind it, `ChildAnswerStore` format 4, `ChildExistence::partial()` joins them into the closed tip; the reads the
  attachment trace observes state its tips). The forms traces of N11/N15 and the Latte render facts still keep their
  tips to themselves. Design (not built, the stores make it large): `FormShape` gains a list of tips (`toArray()` and
  `FormShapeCache` format bumped, excluded from the shape's equality where answers are compared for convergence, so a
  tip never changes which answer settles), `TracedFormShapes` sets it from the trace's `HierarchyOverrides::getTips()`,
  every derivation of a shape (`joinedWith()`, `restrictedTo()`, the projections, `withUnknownReason()`) unions or keeps
  it, and `FormReadVerdict`/`ControlExistence` and the values rules append it to their tips; the Latte render facts
  (`LatteRenderFacts` and its store) carry the tips of the render trace the same way, appended by
  `TemplateExistenceVerdict` and the variable rules. Each is a format bump of its store and a field threaded through
  the joins, in files the hierarchy work owns (`TracedFormShapes`).
- **Stores the hierarchy values do not reach.** `ResolvedAppendStore`/`CrossClassEventHandlers` (the handlers other
  classes append) and the outer read of `ComponentExistenceRule::classLevel()` do not record the class hierarchy values
  of the tree answers they read (nor their read files, a gap older than the closed project).
- **N3 has no fixture of its own.** Where `ReadPoint` decides a read the forms trace already answers the same way (the
  trace follows the helper as final by N11), so no finding moves by N3 alone in the fixtures written so far.
- **N10 for public members and for protected handlers of an extended class.** A public handler method or property,
  and a protected handler method of an extended class, stay open. Public members need a call index. A protected
  handler (`handedByCall()`) could stay closed where no subclass declares or calls it (`getOverriders()` plus a call
  scan of the kind `Finality::accessorsOf()` reads for properties, 2026-12-11). The untyped-property judgement of the
  adds (`ComponentAdds::untypedPropertyMayHold()`, protected of a non-final class counts) does not ask `Finality` yet:
  its answers are read during the analysis of a file without a scope to record the dependency on.
- **N12 in `LocalVariableClassTracker`**: `static::m()`'s declared return class is an upper bound (an override's
  return is covariant) and is kept; a narrower override's control class may type its value differently.
- **Fold `DeclaredHierarchy` into the core's index.** DONE 2026-12-08 for `SubclassUniverse` (the core builds the index
  in every project type; `SubclassUniverse` reads `HierarchyAnswer::getConcreteSubclasses()` and records the class's
  hierarchy value; the forms index's universe flow and its fingerprint are removed) and N9 (`computeFactoryMethod()`
  and `compute()` join a non-final class's answer with its concrete scanned subclasses changing the factory, lax in a
  closed project, strict in an open one; design-rulings.md 2026-12-08). Left: `DeclaredHierarchy` keeps its collector
  until `ComponentAdds` reads per-class answers with a dependency (its answers are read at the end of the run, without a
  scope).
- **Row 6, open half: what the declared return type's class defines, through a deeper chain (STOPPED 2026-12-08).**
  The ruling: for a class declaring an abstract `createComponentX(): T`, an open project reads as certain the children
  of X only what `T` itself (or its parents) defines. Built: the forms join reads nothing certain (`Form` defines no
  field) and the tree keeps what `T`'s constructor adds certain (`SubclassRowsOpenExistenceTest`, `own`). Not built: a `T` whose children come from its own
  `createComponent<Name>()` factories or a form class whose constructor adds fields, read through the abstract
  factory's declared return type. Design: `TracedComponentChildren::computeAnswer()` / `TracedFormShapes::computeAbstract()`
  take, for an abstract factory in an open project, the answer of the declared return class as a fresh object (its
  constructor and factories traced as for `new T()`, `ConstructedChildren`), each concrete scanned subclass's answer
  restricted to it (`strictlyJoined()`, `FormShape::restrictedTo()`), and record `T`'s hierarchy value too (a subclass of
  `T` returned by an implementation is the implementation's choice, read strictly); cost: one more trace per abstract
  factory, cached in the same stores.
- **Forms findings do not name the subclass.** The forms join's reason is the shape's unknown reason or a branch
  without the name (`Form component 'note' may not exist.` with "on some paths only"); the shapes carry no tip channel
  (the same gap as "Tips of the forms and Latte findings" above).
- **A removal in a subclass's overriding helper is not traced.** The strict reading of an override in an open project
  keeps the values handed to it as the class's own code leaves them (`HierarchyOverrides::strict()`); a removal the
  override makes (`unset($form['x'])` in the subclass's helper) is ignored, as a removal by code the analysis does not
  read is (R4). Reading it needs the override traced for removals only.
- The lower-value sites of the audit: N5 (`ComponentAdds::implementationsOf()`), N6 (the fluent assumption of
  `returnsThis()`), N8 (`ClassProfiles::noContainer()`), N14 (dead-code `possibleDescendant`), N16
  (`MacroSuitability`, a non-final non-container).


## Forms

- **Missing form values read in other methods** (ruling R3 of 2026-11-22): a read of a possibly missing field is judged
  where it is read (`FormValueReadRule`) only while the values keep their carrier type in the same function (the
  variable a `getValues()` call or a handler parameter was assigned to). Passed to another method the values take that
  method's parameter type and the read is not judged; an `ArrayHash` narrowed by `property_exists()` (an intersection)
  and nested container values of an array are not judged either. The fix is the core's per-field presence carried by a
  value (the core's follow-ups, "Composer").
- **Clones and copies** (the clone is reported since 2026-12-04, `FormCloneRule`; a control's clone is certain where
  attachment is provable, design-rulings.md):
  - proofs the trace has no facts for keep a control's clone possible: a callback other than the clone of the ancestor
    a forms container's attached handler receives (`$form->monitor(Presenter::class, function () { clone
    $this->getPresenter(); })`, a handler that is a method or first-class callable, a call before the clone in the
    handler; an ancestor through a longer chain needs the tree's children between it and the form); a guard on the
    attachment of a form the trace holds no object of (a parameter, `if ($form->getParent() === $this)`), of an ancestor
    (`lookup(X::class, false) === $c`), or a presence guard of a name on `$this` (open for what ran before the method;
    the guards on the branch outcome, design-rulings.md 2026-12-11); the life cycle (a signal handler of the form's
    own child, a presenter's `render*()` after `{control form}`); a clone inside another expression (`[clone $this]`,
    which the trace answers before the statement: the core's order within a statement); a parameter or property the
    method holds no creation in (`function (Holding $c) { $c['form']; clone $c; }`). The core's two items are in its
    follow-ups, "Composer";
  - the facts' side of a clone that always throws is not stated (`Assumptions::withCall($clone,
    CallEffect::terminating(NotImplementedException::class))` where the forms rules read `flow()`), so `ReadPoint`
    still counts statements after such a clone (vacuous: they never run, and the read point reads only `returnsIn()`'s
    stopping points). A clone of a property the path holds no creation in (a prototype assigned in the constructor,
    cloned in a factory the trace starts on its own) stays an open copy;
  - the deep clone of a component-model container (each child cloned into the copy, `Container::__clone()`), once a
    domain reads a cloned control's children (the core's step 7);
  - identity models for the copies and fluent objects of nette/http and nette/utils: `UrlImmutable::with*()` and
    `Request::withUrl()` (copies), `Url` (mutable, fluent), `Html` (fluent `static` setters returning `$this`,
    `__clone()` deep-cloning the child elements), `DateTime` (`modify()`/`set*()` returning `$this`, `modifyClone()` a
    copy). The design is the core's "Cloning, every way an object is copied" (general-semantics.md, owner 2026-11-30).
    No domain traces such objects yet (`Html` appears only as a data getter in `NetteDataGetters`), so none is built.
- **Dynamic forms** (owner's direction of 2026-11-22/23; `InferenceDynamicFormSnapshotTest`):
  - a certain finding on a component read the guard pins as complete although code may run in between: a callback
    proven to run later (`MCallbackInvocationTiming`, `viaLater`) and a name an event handler adds
    (`MEventStoredCallbackSpellings`, `viaHandler`) are left out of the shape in another method of the class; whether
    that method can run after them is not traced;
  - a form class built in a trait method, a non-private helper or a static factory, and a form a generated factory
    creates, keep an open shape in their handlers instead of the full one;
  - a literal read on a `Multiplier` row is `possiblyNoSuchComponent` on nette/application 3.2+ and not reported on 3.1
    (`DynamicMethodGuards::handleItem()`): neither is wrong (the factory creates any row), but the lines disagree;
  - a processor (`foreach ($form->getControls() as $control)` with `instanceof` branches): a required `TextInput` is
    not a `string` there (a text control holds any scalar or `Stringable` written to it, `isRequired()` cannot narrow;
    only the shape knows the control's provenance, design-rulings.md "Form values"); `setDefaultValue()` and a choice
    control's `setValue()` do not forget a remembered `getValue()` (`BaseControl` is not stubbed,
    `ChoiceControl::setValue()`'s PHPDoc names `BackedEnum`, absent on PHP 7.4). A union receiver is not narrowed by
    `isFilled()`: PHPStan asks a type-specifying extension on one class only.
- **Loops over a known array** (2026-12-13; design-rulings.md "Names a loop or a choice gives"): a loop variable over
  an array the domain knows item by item gives each name optional, never certain, because only the core binds a loop
  variable item by item. For `foreach ($presets as $name => [$caption, $key])` over a local literal (the shape seen on
  a consumer application) to add each name for certain the core's `SummaryBuilder::unrolled()` would need, under the
  conditions it already checks (a few items, no early leave in the body, no write of a loop variable): (1) an iterated
  local whose every write is one array literal and whose items nothing writes, the literal taken as the items (or the
  domain answering the items through a hook, as `TraceHooks::iterated()` answers objects), a class constant's value
  likewise; (2) a destructured value variable (`[$a, $b]`, `['k' => $a]`), each variable bound to the item's value at
  its literal keys (`Frame::withBoundLocals()` per variable, `null` where the item is no literal); (3) the items of a
  literal deduplicated by key (`['a' => 1, 'a' => 2]` runs once, with the later value; the unrolling runs it twice
  today, which adds the same name twice). With those the domain needs no change: `literalsOf()` reads a bound local
  first. Not wanted from the core: PHPStan's types in the IR, a loop over `count()`.
- **Several names for a read**: only adds take several names (`addedNames()`, PHPStan's constant strings among them);
  a read or removal under a name that is one of several (`$form[$flag ? 'a' : 'b']`, a loop variable over a known
  array) still resolves no child, as before.
- **Defaults written with `setDefaults()`/`setValues()`** on a form or container are read back unconverted (an `int`
  from a text input); documented as a limitation, the version review's finding F10 ([supported-versions.md](supported-versions.md#findings)),
  open for the owner's decision.
- **Local shapes** (the local-shapes merge of 2026-11-29):
  - a value read after an explicit `$form->fireEvents()`/`validate()` in the same body is typed as unvalidated (with
    `addFilter(fn (): int => 7)` `$form['x']->getValue()` is `string`, runtime gives `7`; ignored in
    `tools/phpstan.common.neon` for `ControlClassValuesRuntimeParityTest`): an owner question;
  - properties and handler parameters holding a container or replicator (`$this->rows = $form->addDynamic(…)`) are not
    answered by the local rule; a local holding a row (`$row = $form['rows'][0]`) keeps PHPStan's offset type;
  - template variables assigned from such a local (`$this->template->rows = $rows`) take the local's PHPStan type at
    the assignment; no Latte 2/3 fixture pins it.
- **An offset read straight on a call's result** (`$factory->create()['t']`, `$this->create()['c']['y']`, no local in
  between) is PHPStan's `IComponent` (then `mixed` and `offsetAccess` findings below it), while the same read through a
  local (`$form = $factory->create(); $form['t']`) is typed from the trace: the local rule asks for variables only.
  Found 2026-12-11 while pinning the unheld replicator (`MUnheldLocalReplicator`).
- **A replicator held in a local the body creates with `new`** and no container holds (`$rows = new Replicator($f);
  $rows[0]`) is PHPStan's plain object type: phpstan/phpstan-nette's `Container.stub` reports an integer offset as
  `offsetAccess.notFound`. Rows are projected under the parent holding the replicator
  (`FormShapeProjection::rows()`), and a local's answer does not carry the class of a vendor `new`.
- **One finding for a certainly missing component, what is left**: a field macro under a container of a dynamic name
  (`{formContainer rows-{$id}}{input inner}`, `inner` a container) gets no error type where `LatteFormsRule` reports it
  unfit; blocked on upstream (below).
- **The read point on the core's facts** (`ReadPoint`, `VisibleAdds`):
  - `changedBetween()` is to become the core's `ControlFlow::changedBetween()` (path-sensitive: a write after the read
    in a loop);
  - `VisibleAdds` asks without the scope tier (by-reference arguments between an add and the read not asked) and its
    `addsIn()`/`root()` still walk the syntax for adds (`calls()` and the assignment effects could give them);
  - a `removeComponent()` (or `unset()` of the child) inside a closure that is only created between an add and the
    read ends the proof as if it ran there (`ReadPointClosureCreatedRemoval`): conservative, until the read point tells
    a closure created from one called (identity).
- **Precision lost in the move onto the core** (slices 8a–8n, the old engine deleted 2026-11-28): a local rebound to a
  value the trace does not know (by reference, a destructuring, a `catch` variable) is untyped (`RebindForms`); two
  factories rebinding one local in a `foreach` lose the `local` name (`MTwoFactoryRebindsStayOpen`); an unknown row
  class of a replicator shows `Kdyby\Replicator\Container` (`x05`); a form mutated two offsets deep from a parent, or
  through a mutation keyed to a base or a subclass, is open. The values shape's keys come in the trace's insertion order
  (5 fixture sites).
- **`getComponents(true, …)` (deep) is not typed**; data grids reading a child of a vendor grid's filter or inline form
  are the modelling question L1.
- **Handlers on the builder's trace**: a values position is unknown there (the values are no object of the trace), and
  the component tree's existence rule does not read the tree's sender path (`HandlerSenders`, types only).
- **Order independence, what is left**: `AnswerMemoPropertiesTest`'s allow-list was read once, not proven, and lists
  `TracedFormShapes::$returned` (a side output of the trace memo, written outside `QuestionMemo`) as it is, to be
  checked; `ResolvedAppendStore` keeping for the process an answer computed with no question open,
  `ComponentReadTypeResolver::$fromMixed` and the parallel build's merge were read, not tested.
- **Shapes still closing empty**: a site in `ContainerModel` that never fires and so cannot be pinned
  ([why it matters](forms.md#a-closed-empty-shape-is-a-defect-until-proven)).
- `$c['form']['nope']` on a bare receiver reports nothing; it shares its cause with the presence gap of
  `$this['form']['x'] ?? null` ([known limitations](forms.md#known-limitations)).
- `$scope->getType()` in `ContainerModel`: sites reached on demand must be scope-free (sites on the collector or
  consumer path are fine); the remaining sites are not audited.
- `HandlerParamFormTypeResolver` overrides local narrowing and strips nullability, and its per-variable scan costs
  time.
- A shape entry's recorded dependencies follow the AST cache: the same form shape computed in one process with the
  shared rich parse's limits as configured and with limits keeping every file was persisted with different dependency
  maps (in another order, three entries with one fixture file more); the values were equal. Which context records a
  shape first decides its dependencies.
- Dead code since the old engine's deletion: `RegistrationIndex`'s handler and pass-through folds (`handlerSites()`,
  `passThroughEdgesInto()`), the facts `FileFactIndex` keeps for them and `InterproceduralShapeKey::forMethodParam()`/
  `forButtonHandlerForm()` are used only by their own tests; about 40 fixture and test docblocks still explain a case
  against the old engine.
- The registration index is described only in a design record that is not committed; forms.md covers it barely.

## Component tree

Component types come from the tree ([component.md](component.md#component-types-from-the-tree)); existence on the
tree landed for presenters and controls (`ComponentExistenceRule`, the outside adds of first-party code,
[component.md](component.md#outside-adds)).

- **Outside adds, precision**: an add to a parameter counts for every class its type admits (a constructor forwarding
  `$parent` to a vendor grid opens every container of a project; the callers of the body, a project-wide call index,
  would name the objects passed). An object reaching unread code through an array or another object's property, a
  by-reference write and dynamic invocations beyond `Closure`/`Reflection*` are not followed; a path of more than one
  name and an anonymous class keep the open answer. The callables that can reach a call of a value with unknown
  arguments (`$callback(...$x)` whose `$x` is not `func_get_args()`, `call_user_func_array()`) keep their arguments
  unknown.
- **Outside adds by instance** (R1–R3 of 2026-11-26, [component.md](component.md#outside-adds-by-instance)): a read
  through a local holding the child (`$grid = $this['grid']; $grid['x']`) is judged per class; a child whose object the
  trace does not know keeps the open answer for a nested path; a first-party interface's implementations are not
  enumerated (the child handed to one is open, R3, and the tip names no site); the tree's open reasons name no site; a
  handler the DI container registers is not followed (the instance it is handed is not typed); a method called only by
  dead methods still counts as called (the names are per file, not per caller); an event fired with a component whose
  handlers only the container registers hands it to nothing; a partial run judges everything per class.
- **Outside adds, implementations**: a class implementing an interface receiver that inherits the method from an
  ancestor not implementing it (`class Picker extends Vendor\Base implements IComponent`, `Base::setItems()`) is not
  seen ([design rulings](design-rulings.md#outside-adds-the-call-index-coordinators-defaults-of-2026-11-28-owner-confirmed-2026-12-04-i-generally-agree-with-everything-including-your-recommendations)).
- **Outside adds, the judgement**: seven facts of one constructor calling methods on another constructor parameter
  (`$param->select()->from()->where($value)`) have no callees in the worker, so the judgement reflects one class per
  pair on a consumer application and declares `RerunValueExtension`; a trait's body is never refined by types (its sites
  are typed in the workers of its users' files, [component.md](component.md#judged-at-the-end-of-the-run)); a fact
  through a constructor's parameter or `$this` of a trait is typed at the end of the run by reflection; a value of a
  non-final class that is no container is sent, as PHPStan relates it to an interface container and to a subclass that
  may be one.
- **Template reads on other values** ([component.md](component.md#reads-in-templates)): a read on a template value other
  than the renderer variables and the control provider (`$grid['filter']` of a variable PHP assigned a grid) is typed
  per class of its type and not judged for existence; a constant `isset()` in a template is not reported; a `{control
  x:part}` naming a `render<Part>()` the child does not declare is not reported; `getComponent('x', false)` on a
  renderer without the factory is phpstan-nette's `mixed`, so a union with it is `mixed`; a `{form x}` naming a child no
  renderer holds is reported by no bridge (telling an opener from nette/forms 3.3's nested `{form scope x}` needs the
  eliminator to keep which one it was).
- **The tree only narrows, so a Forms answer narrower than the truth stays**: a factory's returns of related classes
  keep the narrower arm, wrong where a factory really returns a form and its subclass on different paths; telling the
  two apart needs the arms' origins. A class unrelated to the Forms answer is added since 2026-12-13
  (`ReadNarrowing::widened()`); where the tree knows no class (a subclass's factory of unknown origin) the Forms answer
  of a closed abstract join still stands for the forms branches alone.
- **A closed abstract join keeps an open branch for a subclass giving no form** (design-rulings.md 2026-12-13): the
  forms trace cannot tell a subclass returning `new TextInput()` from one it cannot read, so `Form{name}` of one
  subclass beside a `TextInput` of another reads `Form{name?: string, …}|TextInput`, and a template whose renderers'
  reads join to the same classes keeps that open shape (`AbstractRendererReadSpawnTest`, closed). Telling them apart
  needs the trace's allocation of the subclass's return.
- **Signals** (from T3): a handler a factory appends to its child runs in the signal step from its own frame, not with
  the factory run's captures; a signal of a nested component runs the first level's factory only; the cost of one
  signal arm per factory was measured on `tests/Unit` only (+2 % for the build). The Latte domain drops the `cmp:`
  identities of children it does not hold (`IndirectMutator`) and its map of `$this` is open from the start, so no read
  there certainly throws.
- **Strings that are not valid UTF-8 in collected data**: `Packed` and `ComponentAddIndex::encode()` base64-encode their
  fallback; not audited are the plain strings of `TypedAddsCollector` (a class or method name with bytes above 0x7f)
  and the names of pending entries (`PendingExistenceCollector`, `FormPendingExistenceCollector`, the template ones).
- **The nette/forms model**: whether a class overrides a method the package calls on itself is asked for the whole
  package (`SELF_CALLED`); per claimed method, from the methods its body reaches, a form overriding `setValues()` would
  keep `addText()` modelled. Extension methods (`Container::extensionMethod()`, Kdyby's `addDynamic()`) and an integer
  name (`addContainer(0)`) are not modelled.
- A joined `isset($this['a']['b'])` is answered only when the outer hop is certain; a joined name in one argument
  (`getComponent('a-b')`) is split only where every hop is held.
- A first-party override of `getComponent()`/`offsetGet()` is not judged; a read in a body after a certain throw falls
  back to the class answer. The Forms shape decides inside forms; its presence is not the tree's yet.

## Component attachment

- The invalidation audit covers a body edit of a callee in another file (`AttachmentInvalidationTest`); the add and
  remove directions of the [scenario template](invalidation.md#scenario-template) (a new or deleted helper method, a
  deleted file) are not run.
- A call inside a body the trace entered is judged only from that body's own trace (unknown parameters); judging it for
  every caller passing a detached component needs the core's call index.
- The top level of a script is not traced (`MethodSummaries::scriptNode()` would give it).
- The `catch` widening (`ConvergingState`) collects the states of the `try`'s own body, not those inside the bodies it
  calls.
- A `foreach` over `getComponents()` yields every held child in every run, so a child removed in an earlier run is
  possibly detached in a later one (T4); a deep or filtered `getComponents()` (component-model 3) and
  `getComponentTree()` yield nothing the trace knows.
- `removeComponent()` is taken as detaching even where a monitor's detached callback puts the child back.
- `beforeCall()` adds unknown to every escaped component at every call; a call the trace reads to its end and that
  reaches no store could keep it (a summary of what a body can reach).
- A component a closure captures, or a by-reference parameter writes, is not exact, so an attach through it is weak;
  carrying the creating frame's must-alias entry into the closure's fields, and the callee's exact entry back through
  the by-reference write, would make it strong.
- **Handlers other classes append** (A1, over-approximated, [tracing.md](tracing.md#handlers-other-classes-append)):
  every append runs at every fire, a never-called appending method included (the core's call index would keep only the
  appends of methods that run, and of the instance that fires); an append inside a closure of a method, through a
  variable assigned more than three hops away, or to an object of an unrecorded origin is not recorded; the classes
  `ResolvedAppendStore` keeps are as complete as the files they record (a PHPDoc type read from another file than the
  class's hierarchy and type alias imports is not one of them).

## Latte

- **A template parameter beyond one hop** (ruling of 2026-12-13, [latte.md](latte.md#a-template-parameter)): a chain
  of methods passing the template keeps it open, as is a parameter handed on by a constructor or `new`
  (`new Helper($template)`), a variadic template parameter (whose context is an orphan, every variable undefined, as
  the trace runs no variadic item — pre-existing, `TemplateParameterSpawnTest`), and a call by the receiver's type rather
  than the name. Closing it means recording per context the whole chain of call sites and requiring, for each method
  of it, that its call sites be covered by contexts with that method as their outermost entry. The ruling of
  2026-11-17 (an uncalled public method counts only in a library) is not applied in Latte: an entry with no call site
  stays, so a closed application's uncalled template method keeps its own context.
- **The template factory's `$presenter` of an attached control** (ruling of 2026-12-13): possibly undefined
  (3.2+) or null (3.1) in every control's template, also where `TemplatePropertyJudge::attachment()` proves every object
  of the control attached. Closing it means persisting the judge's attachment answer per control (it is computed in the
  main process ahead of the workers, a store of its own or a key in `TemplatePropertyStore`) and reading it in
  `FactoryProvidedVars::unknownWriteOf()`, with the template's context invalidated where the answer changes (the
  answer depends on every file mentioning the control). Nette's `<Name>Template` of a control is resolved for the
  factory's variables only: the pairing ladder (`TemplateClassCandidates`) has no rung for it, so `RendererVariables`
  traces the renderer's assignments as for `DefaultTemplate` and the pairing rule and the template properties do not
  see the class (the latter for a control only; a presenter's `<Name>Template` they read). A `<Name>Template` written
  after a warm run is no dependency of the templates its renderer renders (a class that does not exist cannot be
  referenced), so they keep the factory's class until they or the renderer change.
- **Template files outside the analysed paths, what is left** (headers read since 2026-12-11,
  [latte.md](latte.md#cross-file-model--includes-layout-import-embed)): a non-`.latte` target (`{include 'x.html'}`) and
  a path Latte resolves above the project root stay unknown; an outside template's own include sites create no
  incoming edge, so an analysed partial only an outside layout includes stays unreached; a body-only edit of an
  outside template re-analyses its readers (the value is the content hash, a header digest would need the facts parse
  on every warm run).
- **Template properties** ([latte.md](latte.md#template-properties)): a presenter's per-action template classes
  (`formatTemplateClass()` reads the ACTION in effect when the template is created, never the view) are judged per
  entry action since 2026-12-12 where nothing can change the action first; left to PHPStan with the note: a presenter
  with `changeAction()`/`switch()` on its paths or called on another object anywhere, a template touched in a
  constructor or inject method, a project `formatTemplateClass()`/`checkTemplateClass()`. Design to close the first:
  the trace would record, per own context, the action in effect at the template's first access (`getTemplate()`,
  `$this->template`, `flashMessage()`, else `sendTemplate()`) - the lifecycle state carries the current action
  (`NetteModel::VAR_ACTION`, which `changeAction()` and the action phase's `switch()` set) - as a context fact next to
  `getAction()`, a literal `changeAction()` giving a known action and a non-literal one none (the class unknown: the
  context leaves the class to PHPStan); `actionClasses()` would then pick the class by that action instead of the entry
  action. It needs a hook in the template-access recording (`LatteTraceHooks`) and a `PhpFactsCache` bump. A per-action
  class of an action no context enters by (a template file the discovery cannot list without a presenter mapping) stays
  with PHPStan. The `addComponent()` attachment is a forward pass over the body (`AttachmentFlow`, 2026-12-12): a
  closure defined before the attach and run after it renders an object attached by then, but the closure's capture is
  judged where it is defined (possibly: a fresh capture is opened, never certain); a template class configured as the
  factory's `templateClass` without a container loader is not found (a scan of `.neon` files would); a template stored
  in a property and rendered in another method is not followed (no render context, no note: the class stays with
  PHPStan's `property.uninitialized`; tracing the property within the class would let it count). The container is
  read for the class claim of a control's `$presenter` since 2026-12-12 (`registered()`: its code naming the class, a
  related service type, a `create()`/`get()` returning one); without `latte.templateFactoryContainerLoader` the claim
  is possible only, so an application configuring only `dic.containerLoader` gets the render's finding and a possible
  one at the control (reading `dic.containerLoader` too would need the Latte area to reach the DI metadata, which the
  layering forbids today).
- **A renderer's other ways in** ([design-rulings.md](design-rulings.md#the-renderers-template-property-is-the-latte-domains-coordinators-defaults-of-2026-12-12-owner-to-confirm)):
  what another public method of a class without a lifecycle registers is possible at a render since 2026-12-12
  ([ruling](design-rulings.md#a-class-without-a-lifecycle-coordinators-defaults-of-2026-12-12-owner-to-confirm)). Left: a template stored into the renderer's template property
  keeps the file of the replaced one; a replacement lowers every render of the class, the one in the replacing method
  after the store too; a template a factory of another class writes on a created object (`$control->template->x = …`)
  is still not traced.
- **Unpacked and keyed include arguments** ([latte.md](latte.md#unpacked-and-keyed-arguments)): a method call is typed
  by its declared return, a PHP function call on literals and context variables as PHPStan types it, since 2026-12-11;
  a call of a project function (its declaration would have to become a dependency of every template the edge reaches,
  as `argumentCallClasses()` does for classes), a function reading the calling scope (`compact()`: the includer's
  locals are not in its contexts), a call on a union or nullable receiver, a constant or a property still open the set
  although PHPStan's scope at the site may know its type (the edge-scope capture could carry it); a shape with an
  integer key opens the set for a block too.
- **Dead-code usages of templates** (`TemplateUsageProvider`, [latte.md](latte.md#dead-code-usages)): a read is not
  related to the include passing the variable, so a variable an include passes explicitly, or the template assigns
  before reading it, still reads the includer's template class property. The owner asked for the cost ("Kinda weird,
  not really an issue. What would it cost to fix it if we don't leave it?"); estimated 2026-11-26, not built:
  - explicit include arguments shadowing an includer's property: in `TemplateUsageProvider::templateClassesOf()`, per
    read name, an upward walk over `incomingEdges()` not passing an edge whose explicit arguments name the variable
    (or that does not inherit the scope: a sandbox or isolated include, not modelled today either), from the
    `argsSource` each edge keeps and the adapters' `parseTagArguments()`. About 100 lines, no stored fact, no format
    change; to pin by a warm/cold test: whether the partial's provider run depends on its incoming edges'
    fingerprints (`EdgeFingerprint` hashes `argsSource`). Risk low (`IncludeSemanticsParityTest`);
  - variables a template defines itself (`{var}`, `{foreach … as $x}`, `{capture $x}`, `{define}` parameters): a
    must-assignment pass over the compiled AST replacing `TemplateVariableReads` (PHPStan's scope tells definedness,
    not origin, and the provider has no scope per read), with `{parameters}` and `{default}` no shadowing, a parity
    test per Latte line (2.11, 3.0, 3.1). About 250 lines, risk medium: a wrong "certainly local" makes a used
    property dead, so it must fall back to "read" on `goto`, a later `extract()` and references.
- **Narrowing store passes** ([latte.md](latte.md#one-run-capture-lag-and-convergence)): a change travels one include
  per run. An argument recorded as "the includer's captured `$e`" could be resolved by the writer in one run; a computed
  one (`$e->getMessage()`) needs the template analysed again. A block include or a cycle below a changed template
  leaves the bound on the runs left unknown.
- **Form macros in replicator rows** ([latte-forms.md](latte-forms.md)): inside `{formContainer rows-{$id}}`
  `$formContainer` stays `Nette\Forms\Container` and `{input name}` `BaseControl` (the typing runs per template node,
  the row proof is the aggregate rule's join; typing the row needs the segment's type at the container's own node and
  the lexical path); `{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}` is not resolved per member; Latte 2's
  `{label}` writes no line comment, so the typing of `{label x /}` and the value checks miss it.
- The profiling generator writes `{formContainer rows-$id}`, which Latte 3 compiles as a subtraction (the generated
  rows go unchecked on Latte 3 and the templates report `binaryOp.invalid` at level 2 and up); `rows-{$id}` checks them
  on both lines.
- A response the trace cannot tell from one rendering the template (`sendResponse()`, `sendJson()`, `sendPayload()`,
  `sendTemplate($other)`) keeps a `setFile()` of another path ending at the same call and step from being certain
  (`NetteModel::VAR_RESPONDED_AT`).
- A presenter's constructor calling `getTemplate()` fails at runtime (`LifecycleStepsParityTest`); the trace takes its
  paths as rendering. Ending them as failed would be exact.
- A renderer's file is parsed twice by a cold discovery build of a project larger than the kept files (the pass ahead
  of the walks, then the walk once the kept files no longer hold it: about 20 % slower on `tests/Unit` without a fold).
  Reading ahead only when something folds, from the fold's own parse, would keep that build as it was.
- The Latte domain keeps its own first-party boundary (`Latte\Includes\FirstPartyPaths`), the same containment as the
  core's `VendorBoundary::ofPaths()`; and it does not ask for the `ConvergingState` loop fixpoint and catch widening,
  as its observations are created per run (a domain state free of run-created objects would let it).

## DI

- The DI usage provider does not mark a service's method a compiled container calls to create another service
  (`factory: @maker::make()`): `Maker::make()` is reported unused by the dead-code detector
  (`InjectNotConfiguredSpawnTest` pins it).
- **Inject members** ([dic.md](dic.md#inject-members-the-container-does-not-set)): a creation in doubt (a service a
  factory method of another service creates) assumes every member injected, where its compiled setups name the members
  the container does set; keeping them would mark those inject methods called for the dead-code detector too, which
  `DicUsageProvider` misses for an object it did not see `new`-ed. Test code counts as creating objects (the adds'
  `fromTests` convention would need the test paths in `Support`). A `callInjects()` is typed by the syntax, not by
  PHPStan's scope (property extensions answer in the worker of the class's file, before any collected data exists).
- A site whose expression PHPStan types as an error (`$button->parent->parent` on nette/component-model 3, where
  `IContainer` declares no `$parent`) is no object to the typed tier of outside adds and drops the syntax's reason; on
  component-model 4 it keeps it. An error type should leave the syntax's answer, as `mixed` held by a variable does.
- `DicUsageProvider` could emit `ClassMethodRef`s so that shipmonk's `DeadCodeRule::findDefinerKeys()` resolves the
  ancestors, instead of the memoised `is_a()` walk.
- Rename `MultiContainerRegistry::resolveProfiles()` to `resolveReceiver()`.

## Tracing

- **What ruling B of 2026-12-11 leaves possible** (design-rulings.md, "The outcome a branch is entered on"; A and B are
  implemented): a name under a child of `$this` (`FormCloneUnderChild` 14/20: the deferral would need the class answer
  of the child's class and the adds under the name to objects of it); the same check on a child of `$this` held in a
  local (`$peer = $this['peer']; if ($peer->getComponent('form', false) !== null) { clone $peer; }`,
  `AttachmentOrderSpawnTest`: the local holds the factory's object and the child a method running before may have
  added, of any class, so the check proves the name on one of two objects, which one path state cannot hold, and the
  second is the name under a child just named), and on a parameter of a final class (the trace holds no object for it,
  so nothing undoes the check before the clone); a subclass overriding a helper the factory calls (`build()`,
  `ClosedOverrideHelper`: the class's own answer opens at the overridable call, so the tip names no subclass);
  and `NamedChildrenFixture` 37, a detach of the child read back (the receiver is the factory's object or the one a method
  running before added, both detached by the unset, but `judge()` proves a detach of one exact object only, since
  `Values::of()` of several objects is not known complete).
- **The rest of a statement's order in Latte** ([design-rulings.md](design-rulings.md#the-order-within-a-statement-per-position-owner-agreed-2026-12-11-implemented-2026-12-12)):
  the per-position hooks are in (2026-12-12); what a statement still reads at its end: the parameter methods
  (`setParameters()`, `addParameters()`), the registrations (`addFilter()`, `addFunction()`) and a located render nested
  in a statement, the receiver of a fluent `$template->setFile(...)->render()` (no render read, as before), and the
  template files a container stored in an array or a static property opens (`ComponentTreeModel::stored()`, at the
  split statement's end as at an unsplit one's).
- **Wrong certain answers found while probing the statement order** (2026-12-11, not order-related, reproduced with
  separate statements; not fixed):
  - an add through an array element holding a component (`$list = [$box]; $list[0]['w'] = new C(); $box['w']`) is
    lost: `$box['w']` is the certain "does not exist" (`$list[0]->addComponent()` and a local `$e = $list[0]` are seen);
  - a container stored in a static property and added to through it (`self::$kept = $box; self::$kept['z'] = new C();
    $box['z']`) is the certain "does not exist" even with the property typed: the add through `self::$kept` is no outside
    add and the trace does not see it;
  - forms: `$f = new Form(); $this->form = $f; $f->addText('a'); $this->form->getValues()` is the closed `ArrayHash{}`
    where another method of the class writes `$this->form = new Form()` (alone the property is unresolved): the write of
    a local into the property does not carry what is added through the local afterwards;
  - a child added on some paths in a method other than the constructor of test code a project does not count
    (`fromTests`), read after the add in that method, is the certain "does not exist": the trace's MAYBE carries the open
    reason "a method running after the constructor may add a child", which the judgement resolves to no adder;
  - forms: a local or a call result holding the form of an interface method (`$o = $this->outside->create(); $o['x']`,
    `$this->outside->create()['x']`, the property typed by the interface) is the closed `Form{}` and `'x'` the certain
    "does not exist" in the open and the closed project, even where the one implementation adds `x`: the component
    tree's made container of the declared class (`ComponentTreeTraceHooks::madeValue()`) stands for the result and no
    unfollowed call opens it (reproduced on 05c8f21b for the local, 2026-12-11).

The domain side; the core's own work is in its follow-ups.

- **Includes, step 2** ([tracing.md](tracing.md#includes); the design and the owner's answers of 2026-11-28 in
  phpstan-spaghetti's `docs/internals/forms-bridge.md`): the trace runs a resolved target's top level in the including
  frame (`Frame::including()`, `_once` path flags, the observer's `left()`), and an included file's reads take the join
  of the traces of its includers through a contract naming the bodies that run a file. Step 1's exposure stays the
  fallback where a target is not run.
- **Dead-body knowledge for dead-code detection** (ruling 2026-11-18): where the tracer knows a body is never entered
  and a dead-code detector cannot tell, hand it the knowledge (a usage provider beside `src/Dic/DeadCode/`).
- **The trace's own receivers through PHPStan's scope** (the ruling of 2026-11-19 moved template values only):
  `AssignedValueTyper` still types, without a scope, which class a call goes to, whether a value is a Latte engine and
  the constant names of located templates; on a reference application 40,000 of 41,500 typed sites in 2,333 bodies, a
  pass over which costs 36 s cold (15 s with the turbo extension). Serving the bodies a value pass walks anyway from that
  pass changes which bodies the trace enters (11,472 receivers resolved where the typer gives up, 2,084 to a more
  specific class) and needs its own comparison over the corpora. Its inline `@var` still applies to the whole body.
- **`dumpTrace()`** ([tracing.md](tracing.md#recording-a-trace)): the dump runs its own neutral domain, so a vendor call
  reads "vendor, not read by the dump" and a domain's label, not what the forms trace did (its `boundaryCall()` models,
  the `@form-*` tags, its open reasons). Next: let a domain run its trace with the recorder attached
  (`TracedFormShapes` building its composer for the owner as `local()` does and calling `record()`), which needs a
  small hook there (hot) and a `PathState` field for the recorder (core); Latte would need a labeller (`setFile()`,
  template assignments) and the same hook in `RenderContextTracer`. A branch join or a loop widening shows only through
  the events it makes uncertain; reads of a field holding the object are no events; a callable value's call reads
  "runs the callables the trace knows the value to be" (closure bodies have no `entered()`); in a function a
  parameter's object is of unknown origin (`invokeFunction()` binds no parameters).

## Architecture

The allowed directions and the rules pinning them are in the [architecture overview](README.md#architecture).

- **The form-macro sites live in Latte.** `src/Latte/Forms/` and their extractors `Latte2\FormSiteScanner` and
  `Latte3\NodeFormSiteCollector` are the bridge's data, produced by the Latte version adapters. Moving them into
  `src/LatteForms/` needs a per-line fact extension point in both adapters (a Latte 2 source scanner and a Latte 3 node
  collector fed by `NodeFactsExtractor`'s one traversal, extension facts carried and cached generically by
  `ExtractedFacts` and `Latte3Adapter`) and the Latte 3 lint and analysis exclusions for the bridge's own `Latte3/`
  directory. Until then a phpat rule keeps every Latte class outside `Latte\Version` from reading them.
- **The configuration schema and the area switches are still in the base.** `Configuration::schema()` declares every
  area's options and `ConfigurationGuard` answers `isFormsEnabled()`, `isLatteDiscoveryEnabled()`, … by key;
  contributing the schema per area means splitting the `NetteConfig` type the checks and `TestGuard` read.
- **The core's internals still reached**: the two baselined `phpat.testTheAreasUseOnlyTheTracingCoresPublicApi` entries
  of `tools/phpstan.common.neon` (`ComponentTreeTraceHooks` → `ArrayLocals`, `StatementMentions` → `ScopeAccess`) go
  once the core offers the array-locals helpers and a statement's scope access as public calls.

## Performance

From the [profile of 2026-11-27](profile-2026-11-27.md) (scripts in `tools/profiling/`) and later measurements on
the generated application.

- **The warm coordinator** (`120 200 60 120 2000`, 8 processes, ≈2.8 s of samples, library ≈1.2 s): the class values
  PHPStan computes after the rules rerun by `RerunValueExtension` (`LatteFormsRule`, `LatteTemplateGraphRule`) are the
  largest item, 0.20–0.27 s (blocked on upstream, below); the reflection those two rules do (the paired form classes,
  the renderers and their template classes with ancestors) would go with a stored copy of the facts they read.
  `LatteFormsRule`'s finalizer ≈0.1 s, `DicUsageValueExtension` ≈0.1 s and `InjectionValueExtension` ≈0.09 s.
  Measured again on 2026-12-07 ([performance.md](performance.md#expression-type-resolvers-on-a-cold-run)): the class
  values PHPStan computes for the collected-data rules are 0.3 s of a 1.9 s warm run and 0.5 s cold.
- **Forms' value dependencies per expression** ([measured](performance.md#expression-type-resolvers-on-a-cold-run)):
  a cold run of the generated application makes 2.0 million `DependencyRecorder::capture()` frames and 3.1 million
  `trackValueDependency()` calls, ≈1.4 keys per frame and mostly the scope's own file (`ContainerModel::fileClasses()`
  records it on every answer). Their own cost is ≈2–3 % of a cold run: `track()` 1.3 s exclusive, `capture()` 0.3 s,
  `record()` 0.4 s, PHPStan's `MutatingScope::trackValueDependency()` 1.2 s inclusive, of which 0.5 s is the
  `getByType(ValueDependencyCollector::class)` it makes on every call (an upstream ask: resolve the collector once). On
  our side `DependencyRecorder::track()` could skip the key of the file the scope analyses, whose change re-analyses
  it anyway, and remember the keys it has handed over for the current file (PHPStan keeps the first id per file
  only). Both change the stored dependencies: the self-edges of 2000 model files disappear, and a key recorded outside
  the walk (a declaration's, where `ValueDependencyCollector` decides by its node callback) must still be handed over,
  which PHPStan does not expose; to settle with the result-cache tests first.
- **The two rule decorators** (`LatteProvenanceTipRule` over `LatteFixStrippingRule` over every rule): 12 million
  `processNode()` calls on a cold run; each level costs ≈0.45 s (a micro-benchmark of the same chain), the sampler puts
  3.2 % of the run on them because the turbo extension's native time lands on the next userland frame. One decorator
  doing both would save one level, ≈0.4 % of a cold run, at the price of the tests of both.
- **One hash per file**: the same files are hashed up to five times per run by separate memos
  (`RegistrationIndex::contentHash()` twice, `DependencyRecorder::hash()`, `ComponentAddIndex::entryOf()`,
  `SubclassUniverse`, `FileHashes`), ≈0.10–0.15 s per warm run; handing them the shared `orisai.trace.fileHashes`
  leaves one.
- **The first run's tagged bodies** (`@form-adds`, entered on every call): Kdyby's constructor 1.1 s (the two
  `monitor()` registrations and `Closure::fromCallable()`), `createDefault()`'s rows (the row factories run per row),
  `addSubmit()` 2.1 s (the button constructor and the `BaseControl` model with its monitor closure, 2,616 entries). A
  per-process memo of vendor constructor effects (keyed by body, entry class and projected input) is the candidate; a
  model derived from the tag alone would lose the body's modifiers.
- **The forked build** (`ForkedRunner`, [latte.md](latte.md#template-file-discovery)): the readers of the read-ahead
  (Forms registration facts, event appends, ≈3.2 s on the profiling application) run in the main process; splitting
  them needs `RegistrationIndex` to prime one file instead of its universe's prefix, and the first of two files with
  equal content to record the shared entry's dependencies in every partition. The value dependencies recorded per entry
  depend on the process's history ([phpstan-engine.md](phpstan-engine.md#result-cache)): recording every lookup made
  while an entry is computed would make them exact and byte-identical across worker counts. `ResolvedAppendStore`
  stores a stub's path as reflection names it; `realpath`-normalised paths would make its entries byte-identical
  across processes.
- The `PhpFactsCache` envelope read path of the pre-analysis build, ≈0.18 s, is mostly one-time loads and recorded
  value dependencies evaluated again; an index of envelope digests would save at most the 35 ms of reading them.
- On a fully warm run the DI bridge reads each compiled container once per process (about 8 ms for four containers)
  and reflects the classes its setups append to; neither is kept.

## Blocked on upstream

PHPStan's side is in [phpstan-workarounds.md](phpstan-workarounds.md#upstream-wishlist) (the wishlist, by value).

- **`catch.neverThrown` around a clone of a forms container** (`try { clone $form; } catch (NotImplementedException
  $e)`): nothing public lets the library say that the clone throws (2.4.0's `CloneHandler` keeps only the cloned
  expression's throw points; the dynamic throw-type extensions are asked for calls, which covers PHP 8.5's
  `clone($form, [...])` only and is not built). Wishlist 13, issue draft `clone-throw-type.md`.
- **The dynamic-container error-type gap**: a field macro under a container of a dynamic name gets no error type where
  `LatteFormsRule` reports it unfit, and cannot without breaking the agreement "an error type only where the rule
  reports". The rule's rows proof is an AND over every include context's clone of `main()` and every macro of the line
  and pattern (`FormMacroNameCollector`); when `isUnfitAt()` types the reference the later clones are not analysed yet
  and PHPStan gives no scope for another node. Needs the previous run's answer (a store, stale across edits) or a
  re-analysis round (wishlist 1 and 7). Cost today: none seen (`TemplateRowsSpawnTest`'s unfit dynamic-row macros get
  one finding each and no PHPStan follow-up).
- **The class values after the rerun rules** (Performance, above): a rule rerun by `RerunValueExtension` still gets
  every found symbol's value computed after it ran, which nothing reads back; a volatile marker for `CollectedDataNode`
  rules (wishlist 7, issue draft `volatile-collected-data-rules.md`) removes it.
- **The runtime-polyfill ordering fix** ([runtime polyfills on PHP 7.4](phpstan-workarounds.md#runtime-polyfills-on-php-74))
  is on the fork branch `result-cache-meta-after-bootstrap`, not filed upstream yet; the other upstream drafts wait for
  the owner's decision on filing.

## Adds following call sites into an untyped method parameter (OWNER-CONFIRMED 2026-12-06, DONE 2026-12-06)

Implemented as designed (design-rulings.md, "Adds follow call sites into an untyped parameter"; differential in
[adds-call-sites-differential.md](adds-call-sites-differential.md)). What remains:

- **Two hops**: an untyped parameter passed on to another untyped parameter (`forward($h) { $this->drop($h); }`) is not
  followed, for the adds and the removals; the finding stays certain. Following it needs the collector to record
  arguments that are themselves fed parameters and a fixpoint at the end of the run. Deferred by the owner (2026-12-07)
  until a real project shows the need.
- **An array of components built in a variable before the call** (`$items = [$a, $b]; $helper->each($items);`) is
  seen by the typed tier only; the syntactic tier reads an array literal written in the call. A file no worker
  analysed is the reflection fallback, so the gap shows only where the index stands in for a file.
- **`Instances`**: an untyped origin keeps an unknown token, so a fed add may act on any instance of the classes the
  call gives (conservative). Narrowing it to the instances the call sites hand needs the arguments' instance tokens in
  the collected data.
- **A call on a fed untyped receiver** (`$parent->attachChild($x)` where `attachChild()` adds) stays a call the syntax
  cannot type: it counts for any class with the method, as before.
- **The constructor's own parameters**: a constructor's untyped parameter is followed through `passedTo()` as before;
  its second hop is not.

