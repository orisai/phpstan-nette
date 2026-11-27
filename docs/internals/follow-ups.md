Maintainer documentation; the user-facing guide is ../README.md.

# Follow-ups

Known open work and accepted residuals, by area. Sites are named by method because line numbers rot; re-check an entry
against the code before acting on it. User-visible gaps are in the known-limitations sections of each area doc, not
here.

## Architecture

The allowed directions and the rules pinning them are in the [architecture overview](README.md#architecture).

- **The form-macro sites live in Latte.** `src/Latte/Forms/` and their extractors `Latte2\FormSiteScanner` and
  `Latte3\NodeFormSiteCollector` are the bridge's data, produced by the Latte version adapters
  (`ExtractedFacts::getFormSites()`, the Latte 3 compile cache entry, the Latte facts snapshots). Moving them into
  `src/LatteForms/` needs a per-line fact extension point in both adapters: a Latte 2 source scanner and a Latte 3
  node collector fed by the one traversal of `NodeFactsExtractor`, extension facts carried and cached generically by
  `ExtractedFacts` and `Latte3Adapter`, and the Latte 3 lint and analysis exclusions for the bridge's own `Latte3/`
  directory. Until then a phpat rule keeps every Latte class outside `Latte\Version` from reading them.
- **The configuration schema and the area switches are still in the base.** `Configuration::schema()` declares every
  area's options and `ConfigurationGuard` answers `isFormsEnabled()`, `isLatteDiscoveryEnabled()`, … by key. Neither
  names an area class; contributing the schema per area means splitting the `NetteConfig` type the checks and
  `TestGuard` read.

## Profile of 2026-11-27

The [profile of 2026-11-27](profile-2026-11-27.md) (scripts in `tools/profiling/`) ranks the avoidable work of a
first, a cold and a warm run on a generated application. Its items and their state:

- the two Latte rule decorators around every rule (its cheap fix 1): done 2026-11-27, they return an empty result
  untouched without asking the scope (`LatteRuleDecoratorsCostTest`); not merged, since both are used apart
  (`LatteProvenanceTipRule::tipOf()` by `TemplateComponentExistenceRule`, each pinned by its own tests) and the cost
  left per call is a method call each;
- component-tree answers persisted (3i): done 2026-11-27 (`ChildAnswerStore`, [component.md](component.md#the-component-tree));
- tested models of the Kdyby replicator's attach chain and the nette/forms control constructors (4b): done
  2026-11-27 as the public `BodyModels` contract (8l A2 below);
- deleting the old forms engine (8i under Forms);
- a per-process memo of traced bodies, one trace per owner, persisting below the answer, the two-step parallel build
  and the warm coordinator (its proposals 1, 2, 3ii, 3iii, 5, and its open questions for the owner): not started.

## Forms

- **`setDefaults()`/`setValues()` read back as written** (F10, open, needs a decision): only a `setDefaultValue()`/
  `setValue()` on the control where the shape is built widens the read type. Options: (a) track writes the shape
  sees (`setDefaults([...])` with a literal or typed array on the form or a container in the builder) — precise, partial;
  (b) widen every text control's unvalidated read type by `int|float|bool|Stringable` — sound, noisy on every form;
  (c) leave it documented. Recommended: (a).

- **Shapes still closing empty.** Each was left for its own reason, and no test pins any of them
  ([why it matters](forms.md#a-closed-empty-shape-is-a-defect-until-proven)):
  - the fallback of `FormShapeAnalyzer` that returns `FormShape::empty()` when no fallback class is known (about 205
    firings on a large application). Opening it breaks
    `IndexShapeResolverTest::testSelfConstructedFactoryReturnResolvesClosedWithTheSiteClass`, which pins correct
    behaviour; it needs an `UNRESOLVED_ORIGIN` strip like the compensation for `REBIND_UNPROVEN`;
  - a site in `ContainerModel` that never fires, and so cannot be pinned;
  - the declared-class substitution in `IndexShapeResolver`, fixed on the producer side for the form-level case only.
- **Replicator naming.** The two channels name a replicator's own class differently: the index uses
  `Kdyby\Replicator\Container` from the catalog annotation, the in-file analyzer the concrete subclass. No application
  finding shows it.
- `$c['form']['nope']` on a bare receiver reports nothing; it shares its cause with the presence gap of
  `$this['form']['x'] ?? null` ([known limitations](forms.md#known-limitations)).
- **Accepted residuals of the registration index:**
  - `FormShapeAnalyzer`'s use of `FormShapeCache::remember()` is not salted by configuration identity;
  - `ContainerModel::aliasRootChain()` has a whole-file channel;
  - `FormOriginTracer` should be re-evaluated for whether it earns its keep;
  - the inert-constructor allowlist trusts the class name, not the declaring class;
  - `HandlerParamFormTypeResolver` overrides local narrowing and strips nullability, and its per-variable scan costs
    time;
  - the per-process memo of `ContainerModel::plainFileShape()` is by design.
- **`$scope->getType()` in `ContainerModel`.** Sites reached on demand must be scope-free, like the shipped fix of the
  builder-chain receiver; sites on the collector or consumer path are fine. The remaining sites are not audited.
- **A shape entry's recorded dependencies follow the AST cache.** The same form shape, computed in one process with the
  shared rich parse's limits as configured and with limits keeping every file, was persisted with different
  dependency maps (a `--debug` analysis of `tests/Unit`, 9436 entries): in another order, and under the configured
  limits three entries with one fixture file more (`ExistenceCheck.php`, `UnusableInnerShapeOffset.php`,
  `ReplicatorSetFactoryReplacesRowFactory.php`). The values were equal; which context records a shape first decides
  its dependencies.
- The Forms core architecture (the registration index) is described only in the maintainer's design record
  (`docs/superpowers/specs/2026-07-11-forms-registration-index-design.md`, not committed); forms.md covers it barely.

- **Forms on core, the remaining slices** (8d landed the domain, 8e reads answered from it with the old engine as the
  fallback, [forms.md](forms.md#which-answer-a-read-takes)):
  - the coordinator cost is resolved by keeping the traced answers in the shape store and asking the trace only for
    open indexed shapes ([forms.md](forms.md#the-forms-domain-on-the-tracing-core)); left: a cold run with an empty
    store still traces each open answer once, serially in the coordinator before the fork (template values typed by
    `ScopeValueTyper`), and the end-of-run `LatteFormsRule` still recomputes `FormPairing` and the indexed
    `classComponentShape()` on every run, warm ones included (about 0.4 s of a 1.9 s warm run of a generated
    application of 450 templates, profiled 3.9 s on a large real one, unchanged since before 8e). Reading the pairing
    from the store needs the whole `classComponentShape()` answer persisted under (class, component) with what it
    captured (its files and contributor fingerprints); the indexed walk borrows the asking scope, so it first has to be
    proven independent of it ([A shape does not depend on who asks](forms.md#a-shape-does-not-depend-on-who-asks));
  - a traced answer's dependencies are the files the trace read, vendor included, and the classes its first-party read
    files name and the reflection lacks; a class reflected but not named in a read file (the declared type of a
    property or a return a call resolved through) is covered only through the files the trace records for other
    reasons, the same boundary the shape store has elsewhere;
  - every form read asks the trace since G-1 (2026-11-27); a closed indexed shape takes from it only the names it says
    may be there, so where the old engine closes a shape wrongly in another way the trace does not correct it;
  - the sites the trace does not know (parity, 2 of 425 after 8g's rounds of 2026-11-26 and 2026-11-27, 15 before the
    second, 37 of 416 before the first): an owner that is no container (1, `Integration:31`, blocks 8i) and a local a
    function writes by reference (1, deliberate). The cause left unestablished is known: in
    `DivergentCallsitesStayIComponent` the builder of `b` hands its container `y` to a helper reading `p`, which `y`
    never holds, so the read throws on every path and the trace rightly has no form (now "old wrong"). Names held in locals
    (8) and methods handed the form by calls on `$this` (3) are known now;
  - **decision for the owner: the form of a method that is not private.** The helper-method round first joined such a
    method's form with an open one, since code the trace does not read may call it; on a consumer application that made
    `public function disableInputs(ApplicationForm $form) { if (…) { $form['personal']['citizenship']->setDisabled(true); } }`,
    called only by the same class's builder after `$form->addContainer('personal')`, report "Form component 'personal'
    may not exist." Built now (A): the join of what its own class's calls hand it, opened for names they do not hold,
    keeping what every known call hands it certain — the example reports nothing, a read of a name no known call holds
    is possible, and the public `loadDefaultValues($form)` of the same class reports the `int` it writes into the text
    control `house_number` (`writeWiderThanRead`, kept by the owner). The trade-off: another class calling the method
    with a form lacking a name the known calls hold gets no finding there. The alternative (B): the round's first
    version, an open join, every unguarded read in a public helper possible (the example reports `personal`). A third,
    (A) with the callers in other classes, needs a project-wide call index: the components' outside-add facts record
    calls handing an object with the callee's name, but they are judged at the end of the run, not available to a
    worker typing a read, and an answer depending on every file is not covered by the shape store's per-file
    dependencies;
  - a `foreach` over a literal array adding each element is unrolled (built 2026-11-26, [forms.md](forms.md#the-forms-domain-on-the-tracing-core));
    left: a loop over more than eight items, or one whose body may leave early, adds each name on some paths only, and
    the old engine still answers such a loop maybe, so a closed indexed shape lacking an unknown reason keeps maybe
    (the trace is asked only where the indexed shape is open);
  - the old engine resolves the external mutation of a helper by its method name across classes: a private `fill()` of
    one fixture class opened the handler shape of another class's `fill()` (`UndecidableStaysIComponent`); left to the
    deletion of the old engine (8i);
  - still open from 8d: validation scopes projected into
    `ScopedSubmitter`s (until then a slot's scope flags keep the old engine's answer), typing written values and items
    through declarations or a scope, the items a custom choice control's constructor is handed, a row factory that is
    no closure (a `new` replicator's constructor argument included), finer unknown reasons than `UNFOLLOWED_CALL` for an
    escape, owners that are no container, a private property of a parent class read on a subclass's trace (the
    generated factory held in it is lost, the answer falls back), and an abstract owner's own answer (a join over its
    concrete subclasses);
  - the in-file walk (reads inside the method building a local form, `ExistenceCheck` EC-21–24, `AliasedFormOpen`) and
    bare receivers (`$owner['form']` of a parameter) are not answered by the trace yet;
  - 8f (built 2026-11-26 as below, [forms.md](forms.md#a-read-of-a-form-instance)): a read of a form instance the
    analysis knows (`$this['form']['x']`, a handler a factory registers, `{input x}`) whose shape lacks the name and is
    open only for `EXTERNAL_MUTATION_UNMODELLED` is judged at the end of the run by the instance rules; the presence is
    still the selected shape's, and a closed shape keeps its certain answer. Left:
    - **decision for the owner: judge closed shapes by instance too.** Built (B): only a shape open for outside
      mutations asks the instance rules, so no certain finding weakens. The alternative (A), every certain form read
      pending, is sounder (an outside add the old engine's fold does not see would count) but on the library's fixtures
      it turns every certain read of a form into a possible one: a closure of a test double's submit button
      (`CustomSubmitButton::addRemoveOnClick()`, the Kdyby pattern the consumer application has too) hands
      `$button->getParent()` — a form part, which may be any form — to a callable, a reason for every form. (A) needs
      an instance for "the parent of an object of class B" (acts only on a form that may hold a B) before it is usable;
    - a path of several names below the form (`$this['form']['box']['x']`) and a read through a local holding the form
      keep the shape's answer; the tree's presence on forms is not used (stored callbacks, unfollowed builder
      chains);
  - 8g: handlers and submission order on the trace, a tested model of `Form::fireEvents()` (callbacks stored on an
    event adding a child later, methods handed the form by a call; until then the old engine's `CALLBACK_TIMING` keeps
    its answer). The groups of the parity's unknown sites (37 of 416 at the start of the round of 2026-11-26, 15 of 421
    after it, 2 of 421 after the round of 2026-11-27, which built G4–G6 and the G1 residue):
    (1) adds from outside the builder — built 2026-11-26 (G1, 9 → 1): the traced shape of a component folds the sites
    the registration index records for its name (`TracedFormShapes::withOutsideAdds()`): an add spelled on the
    component itself is traced on its own — a method of the class (a signal handler, a render or action method) on the
    traced object, a method of another class on its object — every path leaving it taken (a redirect included), and the
    names the instances of a related class hold there join as possibly present, each site an arm (two signals adding
    `either` as a text and a checkbox give `bool|string`, `MOutsideAddsArms`); a hand-over to a helper, an offset write
    of a child, an add through a local alias and an add the trace finds on no instance open the shape for
    `EXTERNAL_MUTATION_UNMODELLED`, whose reads the instance judgement decides (8f), and `ShapePrecision` no longer
    refuses the trace for that reason (it carries it itself). The boundary is the old engine's fold on purpose:
    `FormInstanceExistenceSpawnTest` pins the instance judgement's tips ("ReaderPresenter::fill() adds it") for exactly
    the sites the old fold leaves open; a fold of the hand-overs and offset writes the trace reads (it does, `fill()`
    and `handleWrite()`) would turn those tips into "holds it on some paths only" and needs the owner's decision
    (below). The handler parameter of a method handed the form by a call (`render() { $this->tweak($this['form']) }`)
    gets the same fold. Left: `MFormUnknownInputTrackedAsMixed` (an undeclared `add*()` extension method: the old
    engine adds its name as `mixed` and opens for extension methods, the trace opens for an unfollowed call and has no
    name); the two removal sites of `MUnfollowableCalleeKeepsShapeOpen` were re-classified as traced more precise (the
    trace proves the control removed, a name the indexed shape may hold is never given up);
    (2) callbacks adding later — built 2026-11-26 (G2, 9 → 0): after the builder, the trace fires the events of the
    forms and their containers once more (`TracedFormShapes::fired()`): each callable the code the trace read stored on
    an `on*` property (a closure with its captures, a method named by a callable array or a first-class callable) runs
    as an arm the path may skip (Composer's appended handlers), handed the container, so what it adds is possibly there
    from its registration on; while they run nothing is handed to code the trace does not read and the containers keep
    the openness they had (as the old engine's fold, which reads only whether the body registers). A handler stored on
    a control (a button's `onClick`) runs the same way since 2026-11-27 (the "lost capture" was no core defect: while
    firing, `FormsTraceHooks::handsOver()` answered no for every call, so `$form->addText()` on a captured form was not
    followed unless the form happened to hold a readable handler itself, `Composer::holdsReadHandler()` — the form's
    own events worked by that accident; calls are now followed while firing, what is handed to unread code still opens
    nothing). A handler stored where the trace cannot run it (`Closure::fromCallable()`, a whole-list assignment, a
    callable read off a property — the last one the old engine closes, now "old wrong") and that may add a component
    (a closure calling an `add*()` method or writing an offset, any handler whose body is not at hand) opens the
    containers holding it for `CALLBACK_TIMING`. `ShapePrecision` no longer refuses the trace for `CALLBACK_TIMING`. `MCallbackInvocationTiming`'s
    `viaLater` stays the old engine's certain "does not exist" although the public `runDeferred()` runs the callback
    (the trace says possibly; a certain absence of the indexed shape is never given up for a possible presence); (3) row factories — built 2026-11-26 (G3, 5 → 0): a row is traced with the traced
    object as `$this`, on a new container of the class the factory declares for its parameter (the configured default
    container class otherwise): a closure, a method of the traced object named by a callable array, a first-class
    callable or `Closure::fromCallable()`, the `__invoke()` of an object created there, the factory of a `new` replicator
    (its first such constructor argument) and of a vendor or third-party add method whose returned class carries
    `@form-replicator` (`MultiplierForm::addMultiplier()`); a factory throwing on every path creates no row (an empty
    closed row, as the old engine answers); the files a row's trace reads are the answer's dependencies
    (`MRowFactoryOwnerMethods`, `MRowFactoryFirstClassCallable`); (4) validation scopes projected per
    submitting button (5; needs the buttons' `onClick` expressions and whether they end the request, `HandlerEnds`
    answers class members only); (5) abstract owners / hook methods (4); (6) forms held in properties (3); (7) an owner
    that is no container (1). None of them blocks 8i: they are the sites the old engine answers and the trace does not,
    so deleting the old engine needs each group built or its sites accepted as open;
  - 8g, the rounds of 2026-11-26 and 2026-11-27 (unknown parity sites 15 → 2, traced less precise 10 → 4 of 421, 5 counting `MFormValidationScopeReplicator:17`, classified "both open"):
    - G4, validation scopes per submitting button — built 2026-11-27 (5 → 0): the projection builds a
      `ScopedSubmitter` per button below the projected container whose record holds a scope (`setValidationScope()`,
      a literal `null` clearing it, `addRemoveOnClick()` scoping to nothing): its name in the tree, the locals it was
      assigned to, its allocated class, the line of the call made on it from outside its own methods (the double's
      `addRemoveOnClick()` sets the scope on `$this`, the line is that call's), its `onClick` handlers and the callbacks
      handed to the replicator's click methods judged by `HandlerEnds::ofHandlerOf()` (the class-member answerer
      replaced by the class of the body storing the handler, `OutOfClassScope` for members), and whether it empties
      `onSuccess` (the replicator's click methods); the scope's controls are the projected container's children it
      names, a control below them or a scope set by an argument the trace cannot read making it unknown, a scope set on
      some paths only not exact. A row's buttons scope the form the row is in (a control of the row in a scope unknown,
      as the old engine reads it), and a scoped button added under a name the trace does not know counts for a container
      open for a dynamic name (`DynamicForm:34`, now "traced"). `MFormValidationScopeReplicator:17` is equal on the
      scopes; its remaining difference is the replicator's own children the trace opens (below, F);
    - G5, abstract owners — built 2026-11-27 (4 → 0): a concrete subclass is traced as itself (its hook
      implementations known); a first-party abstract class answers the join of its own builder's trace and the traces
      of its concrete first-party subclasses (`SubclassUniverse`, over the classes the component side's add index reads
      the first-party files to declare, reflecting only those their declarations say may derive from it), opened for `UNFOLLOWED_CALL` when the class has an abstract method (its own
      trace runs none, `Composer::dispatch()` running an abstract method of an abstract entry as no call); the answer
      records the subclass set's fingerprint (`RegistrationIndex::currentFingerprint()` answers `SubclassUniverse`'s
      keys), so a subclass appearing or leaving moves it (`AbstractOwnerInvalidationTest`, cold = warm). A vendor
      abstract class (`Nette\Application\UI\Control`) keeps no traced answer. `MAbstractClassFormShapeResolves` is
      equal, `MAbstractHookBaseStaysOpen` and `MHookEarlyReturnKeepsOptional` traced (the subclasses' names possibly
      there), `AbstractHookBaseControl` "old wrong" (a subclass overriding `buildFooter()` adds no `footer`, which the
      old engine claims certain);
    - G6, forms held in properties — built 2026-11-27 (3 → 0): a container read from a property of the traced object
      the trace saw no write to (`$form = $this->prebuilt`, assigned by a constructor, an injection or code it does not
      read) is one object per class and property (`FormsTraceHooks::heldInProperties()`, an allocation of the
      property's declared class named for the property), created where the trace does not read (open,
      `UNREAD_CREATOR` → `UNRESOLVED_ORIGIN`): the same in the builder and in every method a trace of the class reads,
      holding what the traced code adds. `MParentRebindOffsetReadStaysOpen:41`, `:51` (the handler) and
      `MTwoFactoryRebindsStayOpen:72` are equal (both open, `{local}`), `Integration:646` (`createComponentPrebuilt`)
      too. A property written by the traced code keeps what was written; a rebind between an add and a read is the
      rebinding write, whose value is what the trace knows of it;
    - G7, owner that is no container — built 2026-11-27 (1 → 0): `Integration:31`, whose factory is called directly
      (`$form = $this->createComponentForm()` in `driver()`): the component of a class that is no container is what its
      first-party factory returns (`TracedFormShapes::computeDirect()`, the factory called as the trace's program, so
      the core hands the returned value to the program's frame; invoked as an entry, a returned value goes to a caller
      the trace does not read and escapes, which is why it was lost). Now "traced less precise" for the replicators'
      own children only (item F below), the trace knowing more elsewhere (the names of `addDateSelect()`, 26 scoping
      buttons where the old engine counts 13);
    - G1 residue — built 2026-11-27 (1 → 0): an `add*()` method a container does not declare (an extension method),
      with a literal name, adds a child of that name of a class the trace does not know (`mixed`) and opens the
      container for `EXTENSION_METHOD` (`FormsTraceHooks::extensionAdd()`), as the old engine does
      (`MFormUnknownInputTrackedAsMixed:12` equal);
    - deliberate (1): `MLocalNameSets:40` (a local written by `settype()`);
    - traced less precise — the round of 2026-11-27: the two button sites run (A above); the three callbacks invoked by
      a runner (`MCallbackInvocationTiming:32`, `MCallbackTimingKeepsFormsSeparate:22`, `:32`) are equal since a
      callable parameter the body never writes runs certainly where the body invokes it
      (`CallableComposition::isAssignedOnce()`, core, `ComposerTest`); `MCallbackInvocationTiming:43` (`viaLater`) is
      decided by G-1 (below). Left, each blocking 8i:
      - the array-literal form — built 2026-11-27 (`MDestructureListReadOnlyStaysClosed:12` equal,
        `MDestructureAliasStaysOpen` traced, `{viaAlias}` known): the core keeps the items of an array literal by key
        (`Tracing\Compose\ArrayLocals`) where the array is destructured where it is written, held in a local of the body
        that is only ever assigned an array literal with literal keys or a call's result at statement level and is
        otherwise only read by a literal key, destructured at statement level or returned, or returned by a followed call
        whose result is consumed so (destructured, or assigned to such a local); a returned array handed anywhere else
        hands its items to code the trace does not read (opened). Left as before: an array a local holds that is used in
        any other way (iterated, handed to a call, written by key, captured by a closure, read by a dynamic key, a body
        with `compact()`/`extract()`/`$$`), an array parameter, a nested array literal, a spread;
      - the two non-literal written values — built 2026-11-27 (`MFormSetDefaultsReadBackAsWritten:18` equal,
        `HelperParamDefaults:16` "old wrong": the builder calls `loadDefaultValues()`, which writes the `int` property
        into the text control, read back as written, `int|string`, where the old engine does not follow the write and
        gives `string`): a value `setDefaults()`/`setValues()`/`setDefaultValue()`/`setValue()` writes in first-party
        code that is no literal takes PHPStan's type of the expression at its place (`Tracing\Compose\ExpressionTypes`,
        implemented by the Latte side's per-body scope pass `ScopeValueTyper`, kept per body in the Latte analysis
        cache); the files the pass depends on are the answer's dependencies. Limits: the values extensions a pass
        declares through `DependencyTracker` are not recorded into the shape store's answer (the Latte envelopes record
        them), a whole array handed to `setDefaults($values)` is still typed per control as anything it accepts, and a
        first run with an empty store runs one scope pass per body writing such a value;
      - the replicator's own children — built 2026-11-27 as a tested model of Kdyby's replicator
        (`MInheritedHelperReplicatorResolves:18` traced, `MFormValidationScopeReplicator:17`,
        `ReplicatorOwnChildResolvesToItsType:13`, `ContainerRefDynamicReassignMirror:13` equal, `HelperParamOwnAdds`'s
        own children no longer opened by the trace): the openings were no hand-over to first-party code but Kdyby's own
        code the trace follows - `getContainers()` handing an arrow function capturing `$this` to `array_filter()`, the
        magic read `$this->form` in `attached()` - and the hand-over of the replicator holding fields to the component
        model's attach (`$this[$name] = $control` in `addDynamic()`). Kdyby's code adds and removes rows only (pinned
        against the real package, v2.0 and v3.0, by `KdybyReplicatorModelTest`), so what it and the vendor code it calls
        hand to code the trace does not read opens nothing, and attaching a replicator whose `attached()` is Kdyby's lets
        what it holds out of sight but keeps its own children (`FormsTraceHooks::inKdybyReplicator()`,
        `isKdybyReplicator()`; a first-party override of `attached()` keeps the opening). Not the old engine's ruling of
        a closed answer: a replicator handed to first-party code the trace cannot follow still opens its own children
        (R3);
    - G-1 (coordinator's default, design-rulings.md 2026-11-27): a name the trace says may be there is possibly there
      where the closed indexed shape claims it absent (`ShapePrecision::withPossiblyAdded()`); every form read now asks
      the trace. Moved: `MCallbackInvocationTiming:101` (`viaLater?: string`) and `:104` (certain → possibly); no
      safety-net fixture;
    - G-2, folding the hand-overs and offset writes of the owner's other methods — not done (design-rulings.md
      2026-11-27): folded, `FormInstanceExistenceSpawnTest` changes in two ways — the tips of `filled` and `written`
      become "The form holds it on some paths only" (the shape keeps no adder per name), and `dead`, added by the private
      `unused()` that only a DI `setup` calls, becomes a certain "does not exist": the trace of the class sees no caller
      of `unused()`, the instance judgement does (the DI-configured callers). Folding needs both: the adder site carried
      per maybe-name through the shape (a new shape field threaded everywhere, forms.md) and the DI-configured callers
      in the trace. Re-examined 2026-11-27, still not done, now a decision for the owner: carrying the adder text in
      the stored shape is not enough. `FormInstanceExistenceSpawnTest`'s second assertion (only `ReaderPresenter.php`
      analysed) pins `dead` as possibly missing ("ReaderPresenter::unused() adds it"), because a partial run judges per
      class (ruling (a) of the instance round). The first assertion (every file) pins it as certainly missing. A traced
      answer is one value per question in the shape store, valid whatever set of files a run analyses (cold = warm), so
      it cannot depend on that set. The proposal that keeps every pinned text: the fold marks each name it adds only from
      outside the builder (one flag per slot, container and replicator entry, through `FormShape`'s joins,
      `TypeCanonicalizer` and the store format), `getValues()` and Latte read the name as possibly there, and an
      existence read of a marked name is left pending for the instance judgement as an absent name of an open shape is
      today, so its tips and its per-run certainty stay the instance judgement's. DI-called methods (`ConfiguredCalls`)
      would then stay outside the trace. Cost: the new shape field and a pending path for present-but-marked names in
      `FormShapeUnknownAccessRule`;
    - cost — profiled 2026-11-27 (single process, per-method wall clock in `TracedFormShapes`, the generator of the
      last round, 150 controls): of 50 s, the outside sites took 8.3 s, each signal method (`handleAdd()`) traced from
      scratch and so building the form a second time through its lazy `$this['form']`; the stored callbacks fired 0.3
      s, the rows 0.2 s, the handler forms handed by calls 6.3 s. Fixed: a method of the class adding to the component
      from outside is traced on the instance the builder's trace built (`traceMethod()`'s `$built`), so its read does
      not run the factory again. Empty-store cold run, 16 processes, interleaved ×3, load 5.3–8.3: 14.8–15.1 s → 12.9–
      13.0 s wall, user 64.5–66.0 → 52.9–53.5 s, peak 323 MB both; warm 2.56 → 2.55 s; the same findings. Against the
      round before 8g (12.2–12.5 s, user 50 s) the rest is G-1's tracing of every read and the handler forms;
  - 8h: per-field presence as a neutral core facility (below, under Tracing);
  - 8i: delete the old engine. Not deletable yet (2026-11-27, updated after 8j below). Wired in 8j: the in-file walk
    of a local form (W1, but gated by the old engine's `FormFileIndex`), the class of a component read (W2), of a
    handler's form and the button-handler form (W3), top-level scripts and untracked method locals (W4 `file:`), the
    Latte pairing of closed forms (W5); in 8k `prop:`, `ctor:`, `fm:`, the closure reads, assignment targets and the
    untracked locals assigned once. Still answered by the old engine alone:
    - `vm:` through a component of a component an interface factory creates (8k R1), the join over callers of `mp:` in
      other classes (the owner's decision);
    - the gate deciding which locals are forms at all (`FormFileIndex::hasAnyTrackedForm()`/`trackedVariable()`), the
      `getValues()` projection's validated-context and submitter scoping read off the old in-file AST
      (`EventContextLocator`, `SubmitterContext::shapeAt()`), and the local reads the trace leaves out (a lazily
      created child, a rebound local, a read before its add that throws on every path; 8k R2);
    - the pairing of a template with an open traced form (`classComponentShape()` and
      `componentMayBeMutatedExternally()`, W5);
    - the outside-add fold of hand-overs and offset writes (D1, the instance judgement's tips depend on the index's
      sites), and bare receivers (W6, neither engine).
    Each needs a traced answer, or its sites classified, before the deletion. The 37 "indexed" parity sites would
    change on deletion: 25 "both open" (mostly an empty open indexed shape against no traced form, which types
    `getValues()` as a bare `ArrayHash` instead of `ArrayHash{...<mixed>}`, and handler forms the trace opens for an
    unfollowed call where the old engine closes them: `HandlerContextExistence` ×3, `ValuesPropertyIsGetValues` ×2,
    `MTraitFactoryAsAlias`), 7 "old wrong", 7 "traced more precise but kept" (scope flags, omissions, removals). The
    old engine is about 15.4k lines only it uses, plus about 2.05k kept alive by static helpers. The round's report
    lists the classes, entry points, stores and tests. Measured 2026-11-26 for the decision: tracing every form read against today's "only where
    the indexed shape is open or missing", on a generated application of 200 controls (each a builder with a
    conditional field, a container and a private helper adding in both branches, a generated factory's form, a static
    factory's form, a form with a dynamic method name, a trait builder; handlers reading them; 16 processes, 32 CPUs,
    load 2.0–2.6, interleaved ×3): with an empty store 5.00–5.07 s today against 5.08–5.09 s tracing everything, warm
    1.08 s against 1.07–1.18 s, peak 264–279 MB both, 1802 traced answers stored against 2002 (four of the five forms
    per control are open on the old engine already), the same findings. Tracing every form costs no measurable time
    there; the generator is kept in the scratchpad (`g10/gen.py`, `g10/bench.sh`).

  - 8j, wiring the reads only the old engine answered (round of 2026-11-27, the parity grew from 425 builder and
    handler sites to every read kind listed under 8i that is wired):
    - W1, the in-file walk of a local form — wired: a local of a method that the old engine's in-file walk types as a
      form (`FormAccessExpressionTypeResolver::variableType()`) asks `FormShapes::local(class, method, variable,
      offset)`, and `ShapeSelection::local()` takes the trace's form at the read where the trace's form where the body
      returns is at least as precise as the old engine's body answer (equal included: the old engine has no answer at
      a position), otherwise `select()`'s rule against the trace's body answer. The position answer is the join of
      the paths reaching the innermost statement or call holding the read (`Tracing\Compose\PathObserver`, the core's
      observer of a trace, and `Forms\Tracing\BodyPositions`); where the body never returns, the paths leaving it
      otherwise (a read throwing on every path). Kept per body in the shape store (`TracedFormShapes::bodyAnswer()`,
      the distinct shapes and an index per read offset), so a run with the store kept traces no body
      (`TracedShapeCostTest`: 5 bodies on the first analysis, 0 on the second). Not answered by the trace, on purpose:
      a read inside a closure (the trace runs a stored callback where it is stored, not where Nette fires it), the
      target of an assignment (`$form['x'] = …`), a component read by a call on a form whose `createComponent()` is
      first-party (it may create the child), `$this`, a parameter; the form at a `setMappedType()` call is the form
      where the body returns (the mapped type declares the values read later). A modifier read by its argument
      (`setFormat()`) called on some paths only now widens the value on the trace too (`FieldRecord::getSomeCalls()`;
      the join dropped it, a narrower value than the truth, found by `RuleCast::conditionalBranchFormatAppliesInBranchAndJoins`).
      Parity of the 932 local sites (`local$<name>`, `LocalFormParityRule`): 705 equal, 149 traced more precise, 62
      kept on the old engine, 16 contradicting (opened join); the 77 pinned differences: 39 "traced does not know"
      (23 a chained modifier after `setNullable()` the trace does not follow, `Asymmetry` g11_col; 11 no form: a local
      assigned `$this['form']`, a foreach item, `$button->getForm()`, which are W2/W3 reads; 2 names held in locals;
      3 adds through code the trace does not read), 26 unclassified by the builder classifier (mostly the trace more
      precise in ways it does not name), 8 traced more precise, 4 both open. User-visible: EC-21/23/24, AO-01/02/05/06
      no longer reported (the trace follows the chained button and the alias), EC-33 certain (it reads
      `setDefaults()` on the container), `InvalidCode` `earlyOnly` certainly missing after the branch returning
      early; the MatrixAssert expectations are the trace's now (29 sites: closures invoked in place, name sets, a
      removal followed, a rebound catch variable). The boundary left for the deletion: the trace is asked only where
      the old engine's in-file gate (`FormFileIndex::hasAnyTrackedForm()`/`trackedVariable()`) tracks the local, so a
      read before its add (`TracedLocalFormPositions` TP-01) or of a rebound local (TP-05) is answered by neither;
      deleting the old engine needs that gate replaced by "the local holds a container the trace created"; a
      duplicate add of a name (`Multiplicity::m05`, Nette throws) is the later add on the trace.

    - W2, `ComponentAccessTypeResolver` — wired: `ComponentClassResolver` hands the old engine's shape of the
      component (the factory's returned local, the parity's `local$<name>` site of the factory) to
      `ShapeSelection::component()`, so the class of `$this['form']` and of `$this['form']['x']` is the selected
      shape's, and a component the old engine has no shape for (a factory returning no local) takes the trace's. The
      constructor-built own shape (`resolveOwnChildClass()`, `$this['x']` of a form whose constructor adds `x`) is W4
      `ctor:`. Visible: `ConstantFactInvalidationTest` loses a duplicate `method.notFound` on a read of a component the
      form certainly lacks (`noSuchComponent` stays).

    - W3, the class of a handler's form parameter and the button-handler form — wired:
      `IndexShapeResolver::resolveMethodParamClass()` (`HandlerParamFormTypeResolver`) ends in
      `ShapeSelection::handlerClass()`, the class of the traced `handlerParam()` answer where it is the old engine's
      class or a subclass of it or the old engine has none, never for a traced form of unknown origin
      (`UNRESOLVED_ORIGIN`); the form and its class share one ask of the trace (`ShapeSelection` keeps the answer for
      the process, `TracedShapeCostTest` unchanged). `resolveButtonHandlerForm()` (`bf:`, `$button->getForm()` in a
      handler a button's `onClick` holds) asks `FormShapes::buttonForm()` through `ShapeSelection::button()`: the form
      each `createComponent<Name>()` factory of the class builds, where a button below it holds the method on
      `onClick` (`TracedFormShapes::computeButton()`, outside adds folded as for a component); a button a method that
      is no factory builds, or a closure on `onClick`, keeps the old engine's answer. Parity: 83 class sites (44
      equal, 38 only the trace knows a class — a method handed the form by calls, which the old engine's
      registration sites do not cover —, 1 kept: `MParentRebindOffsetReadStaysOpen:51`, a form of unknown origin) and
      2 button sites, both equal (`MButtonGetFormInClickHandler`). Visible: six method parameters typed as the class
      the calls hand them (`HelperParamOwnAdds::addsAlways()` is given an `ApplicationForm`).

    - W4, `ContainerModel` roots — `file:` wired, the rest not: the plain-file arm of `ContainerModel::resolveForRoot()`
      (`$form['x']` on a variable, the only read the old engine answers for a top-level script: its `getValues()` is
      phpstan-nette's bare `ArrayHash`) asks `ShapeSelection::script()` for a top-level read
      (`TracedFormShapes::script()`: the script's statements run as `Composer::invokeScript()` runs a template's,
      kept per file in the shape store like a method's body) and `ShapeSelection::local()` for a read in a method,
      which also covers a local the in-file gate of W1 does not track (`MFactoryAddComponentFoldResolves`: the reading
      method's trace follows the factory and unrolls its loop, `TextInput` where the old engine says `IComponent`;
      `DeepFactoryMutation`; `Integration` 234–271 the replicator row's `year` the old engine could not read). Fixture:
      `MScriptFormAtRead` (the container at each read of a script). A body tracing re-entering itself (its typed
      values ask PHPStan's scope, which reads a local of the same body) is cut and not stored, as `answer()` cuts.
      A read the trace now answers with a class less precise than the old engine's: a replicator a double's
      `addDynamic()` override returns is the catalog's Kdyby class on the trace, so its own button is Kdyby's
      `SubmitButton` (`ReplicatorDecimalStringOffsetResolves::constantOwnChildStillWins`, the "replicator naming"
      item above); `ShapePrecision` now compares a slot's control class against an indexed value-less component of
      the same name, which did not catch it (the old answer there is open). Not wired, each left to the next round:
      `prop:` (`$this->form`, `classPropertyShape()`: the trace has a per-class property object,
      `FormsTraceHooks::heldInProperties()`, but no answer for "the form the property holds after the binders", which
      needs every method binding the property traced and joined — the old engine's fold); `fm:` (factory methods of
      non-component classes) and `vm:` (vendor `createComponent*`): the trace's `computeDirect()` covers a
      first-party factory of a class that is no container, a vendor one needs a model; `ctor:` (a form whose
      constructor adds children, `$this['x']` inside it); `mp:` (methods handed the form: covered for calls on
      `$this` by `handedByCall()`, not for other callers).

    - D2, `$form->values` — built: the trace runs SmartObject's `values` of a form or container as `getValues()` (a
      write as `setValues()`) instead of entering vendor `__get()` (`FormsTraceHooks::magicAccessor()`), pinned on the
      installed nette/forms by `ValuesPropertyModelTest` (no declared property, the `@property`, the read equal to
      `getValues()`, the write setting the controls, no component added; run on the primary, lowest, php74 and
      latte2 profiles). Parity: `ValuesPropertyIsGetValues` builder, local and handler sites and `Aliases::g6_03`
      equal now (the trace no longer opens them for an unfollowed call).

    - W5, the Latte pairing — wired for closed traced forms: `FormPairing` asks
      `IndexShapeResolver::pairedComponentShape()`, which takes the trace's persisted answer where it is closed (no
      unknown reason in it or in a container or replicator of it; `ShapeSelection::closedTracedComponent()`) and then
      neither walks the indexed shape nor asks `componentMayBeMutatedExternally()` (a closed traced form folded the
      outside adds or would be open for `EXTERNAL_MUTATION_UNMODELLED`); an open or missing traced form keeps
      `classComponentShape()` and the index's mutation answer (taking an open traced form alone lost the certain
      `nope` of `narrowing.latte` on `dynamicForm`, `FormReadNarrowingTest`'s template reads). Coordinator's default,
      design-rulings.md. Measured (the generator below, 300 controls each pairing a template with a closed form): warm
      3.42–3.53 s → 3.29–3.36 s, cold 7.52–7.67 s → 7.29–7.42 s, peak 846 → 837 MB. Left: the open forms still walk
      the indexed shape on every run; removing that needs the selected answer persisted (the follow-up under "Forms on
      core, the remaining slices").

    - D1, folding the hand-overs and offset writes of the owner's other methods — not built (the round ran out at the
      item boundary; the coordinator's default stands, design-rulings.md 2026-11-27). What it needs, precisely: (1) a
      flag per `ComponentSlot`, container and replicator entry of `FormShape` ("added only from outside the builder"),
      threaded through every constructor, `with*()` helper, `merge()`/`joinBranch()`/`withLaterAdds()` (a join keeps
      the flag only where both sides carry it or one side lacks the name), `TypeCanonicalizer::canonicalizeShape()`,
      `ShapePrecision` (a flagged name counts as possibly present) and the store format (`TracedFormShapes::FORMAT_VERSION`,
      `FormsCodeVersion` rotates); (2) `withOutsideAdds()` tracing the hand-over sites (`$this->fill($this['form'])`,
      `$this['form']['written'] = …`) the way it traces the direct adds, each a skippable arm, its names flagged;
      (3) `FormShapeUnknownAccessRule` sending a read of a present flagged name to `FormPendingExistenceCollector` as
      it does an absent name of a shape open only for `EXTERNAL_MUTATION_UNMODELLED`, and `FormValuesProjector` and
      `ResolvedForm::lookup()` reading a flagged name as possible; (4) `FormInstanceExistenceSpawnTest` unchanged as the
      acceptance check, `MOutsideAddsArms` and `HelperParamOwnAdds` as safety nets.
    - W6, bare receivers (`$owner['form']`, `$owner` a parameter typed as a component class) — not wired; it does not
      fall out of W2: `ComponentAccessTypeResolver` resolves the owner from the scope's class (`ownerClass($scope)`),
      not from the receiver, and the existence rule has no path from a receiver's type to `FormShapes::shapeOf()`. The
      per-class join is `shapeOf(class, name)` already (the answer for every instance of the class); wiring it needs the
      receiver's single class as the owner in both and the carrier (`FormShapeType`) built from the selected shape.
    - Parity after 8j (`FormShapeParityTest`, 1,442 sites; before the round 425): builder 328, handler 98, local 932,
      handler class 83, button 2; 997 equal, 329 traced more precise, 96 kept on the old engine, 20 contradicting
      (opened join). Unknown to the trace among the pinned differences: 1 builder (`MLocalNameSets:40`, deliberate),
      39 local (see W1), 1 handler class (`MParentRebindOffsetReadStaysOpen:51`); "traced less precise" 0 by the
      classifier, but one read is less precise on a class (`ReplicatorDecimalStringOffsetResolves`, W4) and the 23 local
      sites of a chained modifier after `setNullable()` stay on the old engine.
    - Deletion verdict (2026-11-27): not yet. Every read kind the old engine answers is answered by the trace at least
      as precisely except, individually: `prop:`, `fm:`, `vm:`, `ctor:`, `mp:` (no traced answer, W4); the in-file gate
      and the local reads the trace leaves out (W1); open forms in the Latte pairing (W5); the replicator own-child class
      of a double's `addDynamic()` override (the catalog names Kdyby's class); a chained modifier after `setNullable()`
      (`Asymmetry` g11_col); D1's tips. Deletion brief, corrected: `Forms\Analyzer\*` (`FormShapeAnalyzer`,
      `CompositionState`, `CalleeShapeResolver`, `HandlerEnds` stays — the trace uses it), `Forms\Inference\FormFileIndex`,
      `IntraProceduralFormGate`, the in-file branch of `FormAccessExpressionTypeResolver` (its `$form` carrier then built
      from `FormShapes::local()` alone, gated by "the local holds a container the trace created"),
      `Forms\Component\ComponentClassResolver` (W2: the selection answers alone), `ContainerModel`'s
      `plainFileShape()`/`factoryMethodShape()`/`classPropertyShape()`/`vendorCreateComponentShape()` once their
      traced answers exist, `IndexShapeResolver`'s indexed walk (`registeredFormShapeFor()`, `compute()`,
      `resolveButtonHandlerForm()`'s sites, `resolveMethodParamClass()`'s sites, `componentMayBeMutatedExternally()`),
      `Forms\Index\RegistrationIndex`'s shape facts (its outside-add sites stay for `withOutsideAdds()` and the instance
      judgement), the `FormShapeCache` keys `prop:`/`file:`/`fm:`/`vm:`/`mp:`/`ctor:`/`bf:`; `ShapeSelection` then
      returns the traced answer, and `FormShapeParityTest`, `LocalFormParityRule` and the `forms.internals.tracedShapes`
      switch go; the tests pinning the old engine with tracing off (`InferenceExistenceCheckRuleTest`,
      `InferenceAliasedFormRuleTest` and the inference rule tests on `phpstan-test.neon`) move to the traced
      expectations (`InferenceTracedLocalFormRuleTest` shows the differences).
    - Cost of the round (generator in the scratchpad, `g17/gen.py <root> 300 10 25` plus 300 file-level scripts and
      300 controls each pairing a template; `bench.sh`; 16 processes, load 3–9): before (67a635b) / after W1–W4 / after
      W5, interleaved ×3: first run 16.1–16.3 s / 16.6 s / 16.2–16.3 s (user 90–92 s / 100–101 s / 98 s), cold
      7.5–7.7 s / 7.5–7.7 s / 7.3–7.4 s, warm 3.4–3.5 s / 3.5 s / 3.3–3.4 s, peak 1.03 GB, 847 MB cold both, 837 MB
      after W5; the same findings. Counted: `TracedShapeCostTest` (41 local reads, 5 bodies traced on the first
      analysis, 0 on the second).

  - 8k, wiring the rest of the reads (round of 2026-11-27, second):
    - R1, `ContainerModel` roots — `prop:`, `ctor:`, `fm:` wired, `mp:` without a gap, `vm:` not: `prop:`
      (`classPropertyShape()`) selects against `FormShapes::property()` (`TracedFormShapes::computeProperty()`: each
      method of the class binding the property with a plain assignment run on a new instance, after it each other
      method mentioning the property an arm the instance may run, joined; a property that is not private, read on
      another object of the class (`$other->form`) or written another way, `PropertyFormAccess::hasUnattributableAccess()`,
      open for `PROPERTY_WRITE_UNMODELLED` as the old engine). Three core corrections it needed: a property of the traced
      object the statement assigns holds what is assigned from there on (`FormsTraceHooks::heldInProperties()`; before,
      the write to `$this` was dropped and the property was the per-class object of unknown creator), a container stored
      in the property whose form is asked stays in sight (`ComponentTreeTraceHooks::keepProperty()`, that answer only),
      an offset of an object a property holds is what the object answers (`Values::of()` gave the form itself for
      `$this->form['x']`, so a call on the child was unresolved and opened the form), and PHPStan's `dumpType()` family
      runs nothing (`Composer::ANALYSIS_ONLY_FUNCTIONS`; it opened every form a fixture dumped a child of). `ctor:` (the
      own form of a container class, `ComponentClassResolver::ownShapeOf()`) selects against `shapeOf($class, '')`.
      `fm:` (`factoryMethodShape()`) selects against `FormShapes::factoryMethod()` (`computeDirect()` generalized to any
      first-party method of a concrete class) and then against the reading body's trace (`localAtRead()`, as `file:`).
      `mp:` already read through `ShapeSelection::handler()`; its 98 parity sites have no site the trace does not know
      (7 kept on the old engine: 4 both open, 2 old wrong, 1 traced more precise); the join over callers in other classes
      stays the owner's decision above (it needs a project-wide call index). `vm:` is answered by the trace wherever the
      trace has a form of the component (`classComponentShape()` asks the selection first); left: a read through a
      component of a component created by an interface factory (`MAbstractOwnerReadThroughConcrete:97`–`100`,
      `$this['viaFactory']['form']`), which needs the per-class answer of the inner component's declared class (W6).
      Parity: 10 property sites (4 equal, 6 both open or kept equal-open), 3 `own$` sites equal; `FormShapeParityTest`
      1,452 sites.
    - R2, the local reads W1 left — wired, but for two cases: a read of a local inside a closure capturing it (`use`,
      an arrow function's variable that is none of its parameters) and the target of an assignment take the form where
      the body is left (the closure runs where it is stored or handed, as the stored-callback rulings; a closure invoked
      in place is answered the same, as the old engine's whole-body answer); a local the in-file gate does not track
      is the trace's (`FormAccessExpressionTypeResolver::tracedOnly()`, `ShapeSelection::tracedLocal()`) where it is
      assigned once in the method, typed as a `Nette\Forms\Form`, and the trace holds at the read a form the body created
      that no container holds (`LocalAnswer::isCreated()`; a local alias of a component keeps its own paths, a row or a
      replicator holder is no form) — `UnknownAccess`/`UnknownValueReads` G12-05 (`$form = $this->buildForm()`) and
      `Integration:563`–`575` are answered now. `$this` and parameters stay out of `local()`: their reads are `ctor:`
      (R1) and `mp:`. Not answered: a read before its add that throws on every path (TP-01, TP-04): the trace's form
      where the body is left lacks the later add, so it contradicts the closed old answer and `atRead()` keeps the old
      engine's (a decision for the owner below); a rebound local (TP-05) and a local assigned in two branches
      (`MatrixAssert` Receivers r07): `FormReadNarrowingTest`'s guard rejects any finding on a name added earlier in the
      function, rebinding or not, so a local assigned more than once is left to neither engine; a component read by a
      call on a form whose `createComponent()` is first-party (lazily created) keeps the old engine's answer. The
      in-file gate is still consulted first; deleting it leaves `tracedOnly()` as the only path, which needs the TP-01
      decision and the guard's rebinding case.
    - R3, the Latte pairing of open traced forms — not wired, cause found: taking the traced answer whatever its
      openness (`pairedComponentShape()` asking the trace alone) loses the certain `nope` on `dynamicForm` of
      `narrowing.latte` because the template run's configuration (`FormReadNarrowingTest::templateFindings()`, first-party
      paths = the fixture directory) leaves the test doubles out of the first-party code, so the trace runs
      `ApplicationForm::addDynamic()` through the catalog's replicator factory (`CatalogContainerFactories`, matched by the
      method name) as Kdyby's `Kdyby\Replicator\Container` instead of the double's `CustomReplicatorContainer`: its
      `addSubmit('addRow')` resolves on Kdyby's class and the replicator's own children open, so the form is not closed.
      With the factory creating the subclass the override declares it returns (R4), the pairing taking any traced answer
      keeps every template finding (`FormReadNarrowingTest` both tests green, the Latte suites green). Both wait for R4.
    - R4, precision leftovers — not changed: (a) the override's declared replicator subclass (a `declaredSubclass()` in
      `CatalogContainerFactories`: an override declaring a concrete subclass of the catalog's container creates it) makes
      ten fixtures more precise — `ReplicatorDecimalStringOffsetResolves` (`CustomSubmitButton`), the rows of
      `MRowFactoryOwnerMethods` (`IComponent` → `FormContainer{x: string}`), `MRowFactoryFirstClassCallable`,
      `ReplicatorNonEnumerableStaysIComponent`, `ReplicatorSetFactoryReplacesRowFactory`,
      `ReplicatorUntypedParamStaysIComponent`, four `InferenceComponentShapeDumpTest` dumps, `MatrixAssert`,
      `CertainMissingComponentGuardTest` — and changes `MRowFactoryOwnerMethods`, a safety net that stays unchanged this
      round, so it is a decision for the owner (below); (b) `Asymmetry` g11_col is no trace gap: `ColorPicker` declares no
      `setNullable()` (PHPStan reports `method.notFound`, Nette throws), so the trace stops at the call and loses the
      chained `setRequired()` while the old engine records both — old wrong, 16 sites; the remaining 4 (`g11_text_*` with
      `setValue($native)` on a nullable text) are the trace less precise (`string|null` against `non-empty-string|null`:
      `ControlValueResolution::applyNullable()` narrows a value only where it is a string without null; removing null
      first narrows the text sites but breaks 8 nullable hidden-field sites, `g11_hid_09`–`16`, which expect `string|null`).
    - R5, D1 — not built (the round's budget went to R1, R2 and the measurements); the plan above stands unchanged.
    - R6, W6 bare receivers — not built; the vm: residue of R1 (`$this['viaFactory']['form']`, the component's declared
      class from an interface factory) is the same question: the per-class answer of a receiver's single class.
    - Read sites still on the old engine (2026-11-27, second round), by the oracle "every `ShapeSelection` answer the
      traced one alone" against the selected answers on the dumpType and inference fixture trees (dumped types and
      findings with traced shapes on): 33 sites, 5 of them the order of a values shape's keys only
      (`MClosureLocalFactoryDoesNotPollute:91`, `MFactoryNewCtorFieldsResolves:49`,
      `MParentCreateComponentGetValuesAggregates:28`, `MReassignInsideBranchJoins:28`,
      `MTwoHopFactoryInnerUnresolvableStaysOpen:56`); old wrong or pinned traced more precise (the trace's answer is the
      better one, the selection keeps the old engine's): `MEventStoredCallbackSpellings:148`, `MHelperFormParamCallers:44`,
      `:49`, `MUnfollowableCalleeKeepsShapeOpen:104`–`106`, `RemoveUnknownNameOpensShape:26`, `:51`,
      `MPassiveReaderHelperKeepsShapeClosed:68`, `ExistenceCheck:349`, `Asymmetry` g11_col (above); deliberate:
      `MLocalNameSets:54`; both open: `MTraitFactoryAsAlias:37`, `MTwoFactoryRebindsStayOpen:128`; contradicting:
      `ReplicatorSetFactoryReplacesRowFactory:30`, `:45` (a row factory replaced), `TracedLocalFormPositions:15`, `:48`
      (TP-01/TP-04, a read throwing on every path); traced less precise: `Asymmetry:82`, `:106`, `:114`, `:138` (R4 b),
      `OpaqueSlotOffset:65` (`mixed` where the old engine gives `BaseControl`); cause not established this round:
      `FormAdds:36`, `:83` (an `assertComponent()` the traced shape renders differently), `OpaqueChainShape:41` (the
      traced shape renders empty), `OpenShapeNoFalsePositive:37`, `:46` (the trace says certainly missing where the old
      engine says possibly: a false certain finding unless the trace is right), `RuleCast:271` (the trace types a value the
      old engine calls unknown, against the fixture's `mixed`). Outside `ShapeSelection`, the old engine alone answers
      `vm:` for `MAbstractOwnerReadThroughConcrete:97`–`100` (R1) and nothing else on these trees (`fm:` checked the same
      way, by switching the old arm off).
    - Deletion verdict (2026-11-27, second round): not yet. Every read kind the old engine answers has a traced answer
      now except `vm:` through a component of a component (R1/W6) and the bare receivers (W6, neither engine); the traced
      answer is at least as precise except at the sites listed just above as traced less precise, contradicting, or of
      unestablished cause (15 lines: `Asymmetry:82`, `:106`, `:114`, `:138`, `OpaqueSlotOffset:65`,
      `ReplicatorSetFactoryReplacesRowFactory:30`, `:45`, `TracedLocalFormPositions:15`, `:48`, `FormAdds:36`, `:83`,
      `OpaqueChainShape:41`, `OpenShapeNoFalsePositive:37`, `:46`, `RuleCast:271`), the open forms of the Latte pairing
      (R3, waits for R4 a), and D1. Deletion brief, corrected from 8j: its classes as there, plus
      `ContainerModel::classPropertyShape()`'s old arm (`IndexShapeResolver::classPropertyFormShape()`,
      `computePropertyShape()`, `mentionMutates()`, `locatedMethods()`; `Graph\PropertyFormAccess` stays, the trace's
      `computeProperty()` uses it), `ComponentClassResolver::computeOwn()` (the own form is `shapeOf($class, '')` alone),
      `factoryMethodShape()`'s `shapeVendorMethod()` arm (`FormShapes::factoryMethod()` alone); `FormAccessExpressionTypeResolver`
      keeps only `tracedOnly()` once the in-file gate goes (TP-01 and the rebinding guard decided first); `ShapeSelection`
      returns the traced answer, its `property()`, `own()`, `factory()`, `tracedLocal()` the trace's calls; the parity
      (`FormShapeParityTest` with `RootFormParityRule`, `OwnChildParityRule`, `LocalFormParityRule`) retires; the switch
      `forms.internals.tracedShapes` and the `FormShapeCache` keys `prop:`/`file:`/`fm:`/`vm:`/`mp:`/`ctor:`/`bf:` become
      meaningless.

  - 8l, the profile's first steps and the wiring leftovers (round of 2026-11-27, third):
    - A1 measured (the profile's generator at `120 200 60 120 2000`, 8 processes, interleaved ×3, load 1.8–6.4;
      before = 206a502, after = b91e534; the same 50,380 findings in every run): first run 39.9–41.1 s → 39.1–40.0 s
      wall, user 186–188 s → 182–184 s; cold with the stores kept 20.3–20.6 s → 18.9–19.1 s, user 128–131 s →
      119–120 s; warm 4.07–4.10 s → 4.02–4.12 s, user 3.7–3.8 s both; peak 1.32–1.40 GB first, 958–967 MB cold, 843–880
      MB warm, unchanged. The store holds 763 tree answers (5.3 MB) after a first run; a cold run traces none
      (`ComponentTreeStoreSpawnTest`), against 892 over the workers and 120 in the coordinator before.
    - B1, the replicator subclass a double's `addDynamic()` override declares (R4 a) — not landed (patch kept in the
      round's scratchpad): `CatalogContainerFactories::declaredSubclass()` makes `MRowFactoryOwnerMethods` and nine
      other fixtures more precise and right, each checked: the rows of `MRowFactoryOwnerMethods` (`FormContainer{x:
      string}`, `{invoked: string}` — the row factories add them) and its values closed, `MRowFactoryFirstClassCallable`
      (values closed), `ReplicatorDecimalStringOffsetResolves` (`CustomSubmitButton`, the double's `addSubmit()`),
      `ReplicatorNonEnumerableStaysIComponent` and `ReplicatorUntypedParamStaysIComponent` (`FormContainer{x: string}`:
      the double sets `containerClass`), `ReplicatorSetFactoryReplacesRowFactory::replacedOnSomePath()`
      (`FormContainer{first?: string, …+unknown}`, open where the second factory may run), `ScopeFreeConcreteLabelsResolve`
      and four `InferenceComponentShapeDumpTest` dumps (the replicator's own children closed: Kdyby's code adds rows only,
      D3), `MatrixAssert` `BranchContainerChildren:108`, `ClosureBodyNames:88`, `:173`, `Nested:47` (the subclass named,
      rows `{inner1?, inner2?}`). It also makes `ReplicatorOffsetAccess.php:34` (`$form['rows']['addNode']` on a
      replicator the double creates with no own child) a certain "does not exist", consistent with
      `UnknownNameOnClosedReplicatorOwnShape` (a name the closed own children lack is reported), but not what runs:
      Kdyby's `createComponent()` creates a row of any name, so the read never throws. `CertainMissingComponentGuardTest`,
      a safety net, has no entry for it, so B1 waits for the owner (decision below). B2 (the Latte pairing of open traced
      forms) waits with it: without B1 the pairing taking any traced answer loses `narrowing.latte`'s certain `nope`.
    - B3 — done: a read before its add that throws on every path takes the trace's answer for a local form the body
      created (`LocalAnswer::isThrown()`, kept in the body answer, `TracedFormShapes::FORMAT_VERSION` 16), and a local the
      in-file walk does not track is the trace's however often it is assigned, the guard of `FormReadNarrowingTest`
      stopping at an assignment of the variable. Moved: `TracedLocalFormPositions` TP-01 (`late` does not exist), TP-04
      (`$form['other'] ?? null` no longer reported as always existing), TP-05 (`first` does not exist),
      `MatrixAssert` Receivers r07 (a local assigned in two branches is the trace's open `Nette\Forms\Form{...}`);
      `InferenceTracedLocalFormRuleTest` and `CertainMissingComponentGuardTest` list the two certain findings
      (TRACED: a local at the read).
    - A2, models replacing vendor bodies — built as the public contract the owner asked for (`BodyModels`,
      [tracing.md](tracing.md#body-models)), its first consumers the library's models: Kdyby's `createOne()`,
      `createDefault()`, `getContainers()` and the constructor of nette/forms controls. Not modelled:
      `SubmitButton::setValidationScope()` (the validated values read the scope it keeps, and 3.1 throws on a name 3.2
      reads), Kdyby's `attached()` and `loadHttpData()` (their bodies are cheap once the calls they make are modelled).
      Differential: every suite green with the models on (the fixtures pin the full trace), and on the generated app
      the 50,380 findings are identical with `traceModelledBodies` on and off; one site differed during the work and
      the model was corrected to the full trace: the constructor without `new Rules($this)` lost the attachment tip
      "handed to code the analysis does not read" (`UnattachedParentAccessSoundnessTest`), which the full trace gives
      because it does not read the `Rules` constructor (the full trace is the less precise one there, the control is
      never attached by `Rules`; kept identical). Measured (as A1, before = c33da05, after = 1fb4dee, load 1.9–6.0):
      first run 39.0–39.9 s → 38.3–38.9 s wall, user 181–184 s → 176–177 s (the bodies traced in full on the same
      commit: 184.8 s), cold 18.5–19.2 s → 18.6–19.3 s, user 115.7–120.4 s → 117.1–121.5 s (no trace runs on a cold
      run; the 1 s is within the spread), warm 4.0–4.1 s both, peak unchanged. Next: models derived from the forms
      catalog's `@form-replicator` (a custom replicator annotated today stops being traced through), and, if a pattern
      shows on applications, `@form-wizard` steps and `Multiplier` rows as derived models.
    - B4, the sites of no established cause — established: `FormAdds:36`, `:83` (the trace follows the first-party
      body of a method tagged `@form-adds $name TextArea`/`SelectBox` that adds a `TextInput`; the old engine takes the
      tag, which the guide says wins over every body read; a fix is a model derived from `@form-adds`, the same step as
      `@form-replicator`), `OpaqueChainShape:41` (traced wrong: `$this->factory->create()->setLabel()->setPresenter()
      ->create()` — the interface factory's object, a method declared `mixed` and the last `create()` — gives a closed
      empty `ApplicationForm{}` where the body builds `title` and `rank`; the old engine's open answer is the safe one,
      and the deletion needs the trace to open a form whose origin it did not read), `OpenShapeNoFalsePositive:37`,
      `:46` (not a false finding: after `removeComponent($this->widget)` or `unset($form[$key])` the trace says
      `getValues()->anythingGoes` certainly missing, which is right, a removal adds nothing; the old engine opens on any
      removal), `RuleCast:271` (traced right and more precise: `setNullable()` in the helper makes the value
      `non-empty-string|null`, the old engine opens for the handed control), `OpaqueSlotOffset:65` (traced less
      precise: a control written to an offset from a parameter is `mixed`, the old engine takes the parameter's declared
      `BaseControl`), `Asymmetry:82`, `:106`, `:114`, `:138` (R4 b, unchanged). None fixed this round.
    - Oracle (every `ShapeSelection` answer the traced one alone, against the selected answers, both fixture trees,
      2026-11-27 third round): 31 sites, 33 before (TP-01 and TP-04 now take the trace). By class: order of a values
      shape's keys only 5 (`MClosureLocalFactoryDoesNotPollute:91`, `MFactoryNewCtorFieldsResolves:49`,
      `MParentCreateComponentGetValuesAggregates:28`, `MReassignInsideBranchJoins:28`,
      `MTwoHopFactoryInnerUnresolvableStaysOpen:56`); old wrong or traced more precise 13 (`MEventStoredCallbackSpellings:148`,
      `MHelperFormParamCallers:44`, `:49`, `MUnfollowableCalleeKeepsShapeOpen:104`–`106`, `RemoveUnknownNameOpensShape:26`,
      `:51`, `MPassiveReaderHelperKeepsShapeClosed:68`, `ExistenceCheck:349`, `OpenShapeNoFalsePositive:37`, `:46`,
      `RuleCast:271`); deliberate 1 (`MLocalNameSets:54`); both open 2 (`MTraitFactoryAsAlias:37`,
      `MTwoFactoryRebindsStayOpen:128`); contradicting 2 (`ReplicatorSetFactoryReplacesRowFactory:30`, `:45`, a row
      factory replaced: the trace is wrong there); traced less precise 5 (`Asymmetry:82`, `:106`, `:114`, `:138`,
      `OpaqueSlotOffset:65`); traced wrong 1 (`OpaqueChainShape:41`); the tag not honoured 2 (`FormAdds:36`, `:83`).
    - Deletion verdict (2026-11-27, third round): not yet. Left before the old engine can go: the trace wrong at
      `OpaqueChainShape:41` and `ReplicatorSetFactoryReplacesRowFactory:30`/`:45`, `@form-adds` on followed
      first-party bodies (`FormAdds`), the less precise sites (`Asymmetry`, `OpaqueSlotOffset:65`), `vm:` through a
      component of a component and the bare receivers (W6), the open forms of the Latte pairing (B2, waits for B1), D1.

  - 8m, the owner's rulings on the replicator rows and the models (round of 2026-11-27, fourth):
    - R1, a name a replicator's own children lack is a row (design-rulings.md) — done, with B1 landed: the read is the
      row factory's shape where the own children are closed, nothing is reported, `isset()` of it is not judged constant
      (`ShapePath::isRowSegment()`/`isCertainRowSegment()` in `FormShapeUnknownAccessRule::classifyReplicatorPath()`,
      `FormReplicatorType::pathType()`, `replicatorHasDefinitePath()`, `FormExistenceCheckConstantRule`). Pinned on
      kdyby/forms-replicator 2.0 and 3.0 (`KdybyReplicatorUnknownNameTest`). Moved: `UnknownNameOnClosedReplicatorOwnShape`
      (flipped: a row, no finding), `ExistenceCheck` EC-16, EC-19, EC-25 and `ComponentPathAccess` CP-18 (no finding;
      their entries left `CertainMissingComponentGuardTest`, `InferenceExistenceCheckRuleTest`,
      `InferenceTracedLocalFormRuleTest`, `InferenceComponentPathRuleTest`), EC-21, EC-23, EC-24 on the old engine (an
      open own shape lacking the name: a row or the own child, never missing), `ReplicatorOffsetAccess.php:34` (a row,
      no finding), three reads of `ComponentReadNarrowingTest` the shape now types itself. B1's ten fixtures checked
      again: as 8l lists them, plus the `MatrixAssert` entries `BranchContainerChildren:108`, `ClosureBodyNames:88`,
      `:172`, `Nested:47`.
    - R2 (B2), the Latte pairing of open traced forms — done: `IndexShapeResolver::pairedComponentShape()` takes the
      trace's persisted answer whatever its openness (`ShapeSelection::tracedComponent()`), `classComponentShape()` and
      the index's mutation answer only where the trace has no form of the component. Every suite green, the Latte
      ones on the primary, latte2 and latte30 profiles (`FormReadNarrowingTest`'s template reads keep `nope` on
      `dynamicForm`).
      Measured (the profile's generator at `120 200 60 120 2000`, 8 processes, interleaved ×3, load 2.9–3.9; before =
      ea5783e, after = 024ea4b): warm 4.42–4.47 s → 4.35 s wall, user 4.02–4.05 → 3.94–3.97 s, peak 862–878 → 844 MB;
      the same 50,379 findings.
    - T1, `OpaqueChainShape:41` — fixed. Cause: the trace had no answer at all (`computeTraced()` returned null where
      the only value under the name is a child of unknown origin, `cmp:@this/form`), and the oracle's "trace alone"
      fell through to the old engine's builder-chain arm of `ContainerModel`, which substitutes the declared class
      closed and empty (`FormShape::empty($declared)`, line ~3364, removed with the old engine). Now a factory returning
      a value whose origin the trace cannot establish answers the container class it declares, open for
      `UNRESOLVED_ORIGIN` (`TracedFormShapes::unresolvedForm()`, in `computeTraced()` and `computeDirect()`; an
      abstract factory stays its subclasses' answer, `MAbstractOwnerReadThroughConcrete`). Guard:
      `TracedFormShapesTest::testAFormOfUnknownOriginIsOpen()`. Parity: two "new-none, old empty" sites equal now
      (`OpaqueChainShape:28`, `UndecidableStaysIComponent:27`).
    - T2, `ReplicatorSetFactoryReplacesRowFactory:30`, `:45` — fixed: the trace did not read Kdyby's `setFactory()` and
      built the rows with the factory the replicator was created with. Now the call keeps its factory under a key the
      replicator's record holds as the call's argument (`FormsTraceHooks::keepReplacedRowFactory()`, an argument that
      is no row factory `"\0unknown"`), and the projection builds the rows with the one set last on every path, else
      joins the created one with each set on some path (`FormShapeProjection::rowFactories()`). `:30` is
      `{third: …}` on the trace, `:45` `{first?: string, second?: string}` (the selected answer joins the old engine's
      open one: `{first?, second?, …+unknown}`, the fixture updated).
    - R3 (a), a model carries the standing of the body it replaces — done. The trace: a model's frame keeps the modelled
      body's file as its standing (`Frame::getStandingFile()`, `Composer::enter()`, closures inherit it), used for the
      vendor budget and by `FormsTraceHooks` (`written()`, `inKdybyReplicator()`). The add index: that alone left
      `BodyModelSpawnTest` "possibly" — the class-level judgement read the replaced body's syntax ("ModelMaker::create()
      adds it"); now `ComponentAddExtractor` skips the methods a model replaces and `ComponentAddIndex` reads the model
      file of a first-party class as that class's code (`ReplacedBodies`/`ModelledMembers`; `ComponentAddIndex`
      format 18, `TypedAddsCollector` 13, both salted by the model digest; `LatteFormsCodeVersion` salts `Tracing`).
      Checked by hand: a reader of the class no trace reaches (`function read(ModelBox $box)`) gets `modelled` possibly
      ("ModelMaker::create() adds it"), `real` and `other` certainly missing. `BodyModelSpawnTest`'s first expectation
      is the certain `noSuchComponent` now; the vendor models are unchanged (every suite green).
    - R3 (b), the vocabulary — done: `maybe()`, `anyName()`, `unread(...$values)` in `OriPhpstan\Nette\Tracing\Model`
      (`ModelVocabulary`, declarations in `functions.php` scanned by `config/component.neon`), recognised by name in
      `Composer::functionCall()`; "zero or more times" is the loop idiom `while (maybe())` rather than a `times()`
      function (a closure handed to a function would be a stored callable, not a body run in place). The Kdyby model
      uses `anyName()` and `while (maybe())` where it used `(string) mt_rand()` and `mt_rand() === 0`; the nette/forms
      constructor model has no such idiom (its `new Rules($this)` is what the body does). Differential: every suite
      green with the models on (the fixtures pin the full trace); the benchmark repository's `make findings` writes its
      `var/`, so it was not run (read-only); the generated application of the profile checked instead (below).
    - R3 (c), models derived from the tags — done: `TraceHooks::replaces()` (new, every hook implements it; the forms
      domain answers it, the attachment, Latte and component-tree hooks say no), asked by `Composer` before entering a
      first-party body; yes for one `@form-adds` or a `@form-replicator` on the method or on the class it declares it
      returns, where `CatalogContainerFactories` gives the factory (a tag-derived replicator factory added there,
      `replicatorMetaForMethod()`). The oracle's `FormAdds:36` is the tag's `TextArea` now (parity: 1,004 equal, 99
      kept); left: `FormAdds:81` (two `@form-adds` on one method: one call of a container factory creates one child, so
      the body is followed; it adds two `TextInput`s where the second tag says `SelectBox`). A method-level tag must name
      a class the catalog knows as a replicator (tagged or descending from a catalog container): the projection decides
      a container is a replicator by its class. A tag drops the body's modifiers (`addText($name)->setNullable()` under
      `@form-adds $name` is `string`, the runtime `string|null`), as the old engine does (decision below).
    - T2, second step: with the test doubles first-party (the oracle's configuration) the replicator is created by
      the double's `addDynamic()` body, whose allocation had no record to keep `setFactory()`'s factory on, so the
      trace kept the created factory; a replicator gets an empty record when it is allocated
      (`FormsTraceHooks::allocation()`), so a path without `setFactory()` joins as "not called". Both sites agree with
      the selected answers now (parity 1,008 equal, 95 kept).
    - T3 (a), `Asymmetry:82`, `:106`, `:114`, `:138` — fixed, and the 8 hidden sites stay: the rule is "a string written
      to a nullable control whose value excludes `''` reads back non-empty" (`FieldValues::resolution()`: where
      `applyNullable()` narrowed the value to `non-empty-string|null`, the written strings are intersected with
      `non-empty-string`, `''` dropping out; TextBase::getValue() maps `''` to null). A nullable hidden field's value
      stays `string|null` (`applyNullable()` does not narrow it), so its written strings stay as written.
    - T3 (b), `OpaqueSlotOffset:65` — fixed: an object of unknown origin written under a literal name in first-party
      code (`$form['a'] = $external`) keeps the class PHPStan declares for it as the floor of the child
      (`FormsTraceHooks::declaredChild()`, `FieldRecord::withDeclaredClass()`, joined only where equal;
      `FormShapeProjection::declaredClassOf()`). Moved: `MatrixAssert` `ExplicitAdd:54` (a `FormContainer` parameter
      written to `a` is an open `FormContainer{...}` instead of `*mixed*`). Not done for `addComponent($x, 'a')`.
    - T4, `vm:` through a component of a component an interface factory creates and W6 bare receivers — not built.
      Why: the trace has the per-class answer (`shapeOf(Project, 'form')`), but nothing asks it for these reads.
      `$this['viaFactory']['form']` is answered by `ContainerModel::classComponentShape()`/`vendorShapeByReceiver()`
      for the owner class of `$this['viaFactory']`, which the component read types as the factory's DECLARED return
      (the abstract `MAbstractOwnerReadThroughConcrete`, whose traced answer joins every concrete subclass:
      `widget_view_type_id?`, `slide?`), while the precise class is what the interface factory's `create()` declares
      (`…Project`); the old engine follows the factory body to that class. Wiring needs (1) `computeTraced()` to fall
      back, for an allocation the trace holds at an intermediate segment that does not hold the next name, to
      `compute(allocatedClass, rest of the path)` (the trace allocates `Project` there: the generated factory), and
      (2) the vm:/W6 readers to ask `ShapeSelection` with the owner path from the outer class (or the receiver's single
      class for W6) instead of the declared class; (2) touches `ComponentAccessTypeResolver`'s owner resolution and
      the existence rule's receiver path, which is not small.
    - T5, D1 (marking names added only from outside the builder) — not built (left last, as allowed; the plan above
      stands unchanged).
    - Oracle (every `ShapeSelection` answer the traced one alone, both fixture trees, the configuration of 8l with the
      test doubles first-party; script `g20/oracle.sh`, hack `g18/hack.py`), 2026-11-27 fourth round: 23 sites, 31
      before. By class: order of a values shape's keys only 5 (as 8l); old wrong or traced more precise 14 (8l's 13 and
      `ReplicatorSetFactoryReplacesRowFactory:45`, the trace `{first?, second?}` against the selected open join);
      deliberate 1 (`MLocalNameSets:54`); both open 2 (`MTraitFactoryAsAlias:37`, `MTwoFactoryRebindsStayOpen:128`);
      the tag not honoured 1 (`FormAdds:83`, two `@form-adds` on one method). Traced wrong 0, traced less precise 0,
      contradicting 0. Gone: `OpaqueChainShape:41` (T1), `ReplicatorSetFactoryReplacesRowFactory:30` (T2), `Asymmetry`
      ×4 (T3), `OpaqueSlotOffset:65` (T3), `FormAdds:36` (R3 c).
    - Deletion verdict (2026-11-27, fourth round): not yet, but no site of these trees has the trace wrong or less
      precise any more. Left: `vm:` through a component of a component and the bare receivers (T4/W6), two `@form-adds`
      on one method (`FormAdds:83`), D1's tips, and the in-file gate's replacement by "the local holds a container the
      trace created" (8k R2). The deletion brief of 8k stands; with B2 in, `componentMayBeMutatedExternally()` is used
      only where the trace has no form of the component.
    - Cost of the round (the profile's generator at `120 200 60 120 2000`, 8 processes, interleaved ×3, load 3.2–8.6;
      before = f9b0e37, after = 5c2a888, the same 50,379 findings in every run, identical to the bodies traced in
      full on 5c2a888): first run 39.1–40.6 s → 37.9–38.0 s wall, user 181.3 s → 172.3–173.1 s, peak 1.32–1.34 GB →
      1.31 GB; cold with the stores kept 19.3–19.8 s → 19.0–20.0 s, user 117–122 s → 116–123 s, peak 957–973 → 945 MB;
      warm 4.57–4.83 s → 4.47–4.58 s, user 4.0–4.2 s → 3.9–4.1 s, peak 860 → 844 MB.
    - The consumer regression of the round (62 new findings, mostly `possiblyNoSuchComponent` with "opened by:
      unresolved_origin" and `IComponent::hasErrors()` in templates of controls whose form a factory service in a
      private property of an abstract base creates) — fixed. Cause, bisected on
      `tests/Integration/LatteForms/Fixtures/FactoryService` (one finding on f9b0e37, `ea5783e` and `024ea4b`, six on
      `b3505e3` and after): `DeclaredClasses` resolved `$this->formFactory` against the class running the body, which
      does not see a private property of its parent, so the trace of a concrete subclass had no class for the call,
      no form, and T1 (`b3505e3`) answered the open, empty `ServiceForm`; R2 (`024ea4b`) had the pairing take it
      without the selection, replacing the old engine's closed form. Fixed: `$this->x` in a body of a class declaring a
      private `x` is that property (`DeclaredClasses::ownPrivate()`), so the trace reads the factory's form and every
      add of the base and the hook; the pairing takes an open traced form only where `ShapePrecision` says it is at
      least as precise (`ShapeSelection::paired()`, design-rulings.md). Guards: `FactoryServiceFormsSpawnTest` (the
      fixture's template findings and control classes with the trace on and off, no template finding only the trace
      gives, the coordinator asking the trace once per paired form and computing nothing on later runs),
      `PrivateFactoryPropertyTest`, `ShapeSelectionTest::testThePairingNeverTakesATracedFormLessPreciseThanTheIndexedOne`.
      The generator writes the shape now (`Coop*Control`, 20 controls at the profiled size; the benchmark repository was
      generated before it). Not reproduced in the library: the consumer's main-process peak of +120–140 MB (the
      generator's warm main process: 707–722 MB on f9b0e37, 521c13b and the fix alike, 400 answers loaded, none
      computed), and the findings of `uploadInvoiceForm.latte`, `baseProfile.latte` and `reservationsControl.latte`
      (fixtures of their shapes as read, `UploadControl`, `ProfileControl`, `FilterControl`, give the same findings on
      f9b0e37, 521c13b and the fix).

  - 8n, the last blockers before the deletion (round of 2026-11-27, fifth):
    - N1, tags and bodies — done (design-rulings.md, "Tags and bodies"): `TraceHooks::replaces()` no longer answers a
      `@form-adds` method; its first-party body is traced, and the child added under the value of a tagged parameter
      (`FormsTraceHooks::taggedClass()` for a factory call, `taggedChild()` for an element write, the parameter followed
      through `Frame::boundParameter()` into the bodies it is handed to) records the tag's class
      (`FieldRecord::withTaggedClass()`, which the projection takes before the allocated class and which drops the vendor
      factory's value). `FormAdds:83` (two tags) is equal on both engines now (parity 1,010 equal, 330 traced). Pinned:
      `TracedFormShapesTest::testATaggedAddMethodIsItsTag()` (`nick: non-empty-string|null` from `setNullable()` under
      `@form-adds $name`, `one`/`two` of the tags' classes with two tags, `sneaky` the body's other write) and
      `MFormAddsTagKeepsBodyModifiers` (the consumer's shape: a factory service in a private property of an abstract
      base, a hook in the concrete subclass, a presenter reading `$this['control']['form']['nick']`). Not visible yet:
      the old engine's closed answer drops `setNullable()` and a closed indexed shape takes only the trace's maybe-names,
      so the selected answer stays `string` until the deletion (an oracle site, below). `TracedFormShapes::FORMAT_VERSION`
      17. Cost to watch: a tagged helper of a shared trait (`addContainer()`, `addEmail()`, `addSubmit()` — the
      consumer tags its trait's helpers so, and the profiling generator its `addSubmit()`) is entered on every call
      instead of being modelled from the tag; a tagged replicator factory (`@form-replicator` on it or its class) is
      still modelled.

    - N2, T4 and W6 — done. T4 (`$this['viaFactory']['form']`, a component created by an interface factory or of
      unknown origin): the trace answers a component that is no form, where every path holds it, with its class, open
      for `UNFOLLOWED_CALL` (it does not enumerate a control's children; `FormShape::empty(class)`, as the old engine's empty shape of a
      control, which is open there too): the class the trace allocated at the path (a `new`, the class an interface
      factory's `create()` declares), else the one component-holder class that is no form the factory declares
      (`TracedFormShapes::declaredComponentClass()`, a property never assigned). The read of the form below it then
      hops through `classComponentShape()` of that class, as before, so no new trace key is asked
      (`TracedShapeCostTest` unchanged but for one ask fewer on the second run: the answer for `CostPresenter::owned`
      is stored now, it was null and asked again). A path the trace is asked for directly (`shapeOf(owner, 'a-b')`)
      takes, below an intermediate component that is no form, the per-class answer of that component's class
      (`compute(class, rest of the path)`). Checked with both old arms switched off (TRACEDONLY and
      `vendorCreateComponentShape()` returning null): `MAbstractOwnerReadThroughConcrete:97`–`100` equal to the
      selected answers. W6 (bare receivers): a variable typed as a component class was already read through
      `classComponentShape()` of its class (the selection); added: any other receiver typed as one component-holder
      class that is no form — a property (`$this->held['form']`), a call's result (`$presenter->contract()['form']`) —
      (`ContainerModel::receiverClassWalk()`); and `ComponentAccessTypeResolver` answers `$this` reads only: before, a
      read on any other object (`$form['first']` of a helper's parameter, `HelperParamTwoForms:44` with the trace off)
      was typed with the enclosing class's component of that name (`ApplicationForm` there, now phpstan-nette's
      `IComponent`; with the trace on unchanged, `TextInput`). The receiver's class is PHPStan's type; an abstract class
      is the join over its known concrete subclasses (the abstract-owner rule, open for its abstract methods), a
      non-final concrete class is its own answer, as `$this['form']` in that class (the rule `$this` reads have; no new
      subclass join, no new cost). Parity: `ReceiverFormParityRule` (`holder$`, `path$`, `receiver$` sites); the 13
      "new-none, old empty" builder sites of controls are equal now; no new site has the trace less precise or
      contradicting (parity 1,059 equal, 384 traced, 82 kept, 20 contradicting). Fixture in the consumer's shapes:
      `MBareOwnerReceivers` (a factory service in a private property of an abstract base with a hook, two concrete
      subclasses, an interface factory creating the control a presenter's factory declares as the base,
      `$this['contract']['form']['ico']`, a reader class handed the control as a parameter, holding it in a property,
      reading it from a presenter's method, a concrete subclass reading another instance's form). Found on the way
      and fixed: the trace kept `Form::addProtection()`'s `_token_` in `getValues()` (`CsrfProtection`'s constructor
      omits it; the model of the factory did not), so a traced form adding the protection was less precise than the
      old engine on every read of its values (no fixture read the values of a protected form). Visible: reads through
      a property or a call's result typed as a control are typed and judged (`$presenter->contract()['form']['ico']`
      was `IComponent`); a read on another object is no longer typed with the enclosing class's component;
      `MBareOwnerReceivers`'s five certain "does not exist" entered `CertainMissingComponentGuardTest` (true at
      runtime: the final classes' forms lack the name).

    - N3, D1 — done, by a set on the shape rather than a flag per entry: `FormShape::getOutsideNames()` lists the
      names of that shape (each nested container its own) that only code outside the builder adds by handing the
      form over (`$this->fill($this['form'])`) or writing an element (`$this['form']['written'] = …`); threaded through
      the constructor, every copy, `merge()` and `joinBranch()` (a name stays marked where each side marks it or lacks
      it), `withLaterAdds($later, $outside)` (marks what it adds, recursively), `TypeCanonicalizer::canonicalizeShape()`
      and `ShapePrecision::withPossiblyAdded()` (the trace's marks of the maybe-names it adds to a closed indexed
      shape); stored with the shape (`TracedFormShapes::FORMAT_VERSION` 19, 20 with N2's presence rule). `withOutsideAdds()` traces the hand-over
      and element-write sites as it traces the direct adds (each method an arm), joins their names apart and folds them
      marked; the shape stays open for `EXTERNAL_MUTATION_UNMODELLED` as before (the safety net `MOutsideAddsArms`
      pins the values open, and the instance judgement keys on that reason). Readers: the values projection
      (`FormValuesProjector::projectObject()`/`projectArray()`) reads the shape without its marked names, open
      (`FormShape::withoutOutsideNames()`): a marked name is possibly there as any unknown key, so `getValues()` is
      what it was where the old engine opened, and open where a closed indexed shape lacked the name; Latte finds a
      marked name present (it left an absent name of such a shape unreported before); `FormShapeUnknownAccessRule`
      sends a read of a marked name, and of a name a shape with marked names lacks, to the instance judgement
      (pending; a marked name with no adder the judgement finds reads "The form holds it on some paths only"), and a
      read with no known instance reads such a shape as open for `EXTERNAL_MUTATION_UNMODELLED`. Acceptance:
      `FormInstanceExistenceSpawnTest` unchanged; `MOutsideAddsArms`, `MExternalMutationUnreadableOpens`,
      `HelperParamOwnAdds` unchanged. What it changes, found by the fixture in the consumer's shape
      (`MOutsideHandedNamesPossible`: a factory service in a private property of an abstract base, a hook in the
      concrete subclass, a signal handler handing `$this['form']` to a private method and one writing an element, a
      presenter reading `$this['control']['form']`): before, both engines answered the subclass's form closed (the
      old engine's closed answer won, the trace's open one only lent its maybe-names, and it had none), so
      `$this['form']['filled']` and `['written']` were certainly missing although the signal handlers add them, and
      `getValues()` was closed; now the marked names reach the selected answer, the reads go to the instance
      judgement and the values are open.

    - N4, the in-file gate — not done (the round's budget went to N1–N3 and the brief). What consults the gate today,
      exactly: `FormAccessExpressionTypeResolver::getType()`/`getTypeUntracked()` return null for a file in which
      `FormFileIndex::hasAnyTrackedForm()` finds no function with a local assigned exactly once a `new` of a container
      class (`IntraProceduralFormGate::trackedVariables()`), so in such a file no local, method call or offset read
      is typed by this resolver at all (a builder whose form comes from a call, `$form =
      $this->formFactory->createForm()`, in a file with no `new Form()` local: its `$form['x']` and `$form->getValues()`
      are answered by `ContainerModel` and phpstan-nette instead); in a file that has one, `variableType()` asks
      `trackedVariable()` first and only an untracked local goes to `tracedOnly()`, which needs the method node from
      `FormFileIndex::enclosingFunctionLike()` (the old engine's parse). Nothing else reads the gate
      (`ContainerModel` only mentions it). Replacing it needs (a) a prefilter that is not the old engine's and costs
      nothing on files without forms — the candidates: PHPStan's type of the variable (`$scope->getType($expr)` is a
      `Nette\Forms\Container`, already the test of `tracedOnly()`), asked on every variable read of every file, or a
      per-file syntactic one the trace owns (the file mentions a container class or an `add*()` call); (b) the method
      node from the trace's own summaries (`MethodSummaries::methodNode()`) instead of `enclosingFunctionLike()`; (c)
      `tracedOnly()` as the only path, which then answers every local the trace holds a created form in (8l B3 made
      it answer rebound locals too). Its cost is what the profile has to decide: today every file of the consumer
      without a tracked local skips the resolver on its first line. After it, the gate is needed by nothing.

    - Oracle (every `ShapeSelection` answer the traced one alone, both fixture trees, the test doubles first-party; run
      on snapshots of 64abb64 and 8aff537, `g22/oracle2.sh`), 2026-11-27 fifth round: 24 sites, 23 before. Gone: `FormAdds:83`
      (N1, two tags). New: `MFormAddsTagKeepsBodyModifiers:89`, `:109` (the old engine drops the tagged body's
      `setNullable()`; old wrong). `MBareOwnerReceivers` and `MOutsideHandedNamesPossible` have no differing site; the
      `vm:` arm was checked off separately (N2). By class, each with why it does not block:
      - order of a values shape's keys only, 5 (`MClosureLocalFactoryDoesNotPollute:91`, `MFactoryNewCtorFieldsResolves:49`,
        `MParentCreateComponentGetValuesAggregates:28`, `MReassignInsideBranchJoins:28`,
        `MTwoHopFactoryInnerUnresolvableStaysOpen:56`): the same keys and types in another order, no finding moves;
      - old wrong or traced more precise, 16 (`MEventStoredCallbackSpellings:148`, `MHelperFormParamCallers:44`, `:49`,
        `MUnfollowableCalleeKeepsShapeOpen:104`–`106`, `RemoveUnknownNameOpensShape:26`, `:51`,
        `MPassiveReaderHelperKeepsShapeClosed:68`, `ReplicatorSetFactoryReplacesRowFactory:45`, `ExistenceCheck:349`,
        `OpenShapeNoFalsePositive:37`, `:46`, `RuleCast:271`, `MFormAddsTagKeepsBodyModifiers:89`, `:109`): the
        trace's answer is the one PHP gives (each established in 8l–8m and above); at the deletion the fixtures'
        expectations move to it;
      - deliberate, 1 (`MLocalNameSets:54`, the name a local holds on some paths, 8j);
      - both open, 2 (`MTraitFactoryAsAlias:37`, `MTwoFactoryRebindsStayOpen:128`): open on either engine for a
        reason of its own, the trace's open answer is no less safe;
      - traced wrong 0, traced less precise 0, contradicting 0, the tag not honoured 0.
    - Parity at the end of the round (`FormShapeParityTest`): 1,054 equal, 401 traced more precise, 83 kept on the old
      engine, 20 contradicting (opened join); the new `holder$`/`path$`/`receiver$` sites have none less precise.
    - Deletion verdict (2026-11-27, fifth round): no site of these trees blocks the deletion; `T4`, `W6`,
      `FormAdds:83` and D1 are done. One thing blocks deleting `FormFileIndex` and `IntraProceduralFormGate` without a
      change of behaviour: the in-file gate (N4), which `FormAccessExpressionTypeResolver` consults first on every
      expression; its replacement (a prefilter of the trace's own, `tracedOnly()` the only path) has to be built and
      measured first. Everything else in the brief below can go in its order.
    - Cost of the round (the profile's generator at `120 200 60 120 2000`, with the factory-service controls; 8
      processes, interleaved ×3, load 4.9–9.2; before = 2d436cf, after = 8aff537; the same 50,555 findings in every
      run): first run (all stores and PHPStan's cache empty) 38.7–39.4 s → 39.9–40.0 s wall, user 174.8–175.5 s →
      184.0–185.8 s, peak 1.30–1.36 GB → 1.30 GB; cold with the stores kept 19.8–19.9 s → 19.8–20.0 s, user
      121.4–122.4 s → 122.1–122.9 s, peak 940 MB both; warm 4.6 s both, user 4.2–4.3 s → 4.1–4.2 s, peak 828 → 828–846
      MB. Cold and warm are within noise; the first run costs about 9 s of CPU (5 %) and 1 s of wall more. The generator
      has no hand-over (D1 traces nothing new there), so the cause is N1's tagged bodies entered on every call (its
      `addSubmit()` is tagged, 141 calls) and N2's answers for controls (a hop through a control's class now asks that
      class's trace); not split further this round.
    - Deletion brief (2026-11-27, fifth round), final.
      What goes, in this order (each step a commit that keeps every suite green):
      1. The switch and the selection: `ShapeSelection` returns the traced answer on every path (`component()`,
         `paired()`, `factory()`, `own()`, `property()`, `handler()`, `handlerClass()`, `button()`, `local()`,
         `tracedLocal()`, `script()`; `select()`, `atRead()`, `withPossiblyAdded()`, `closed()` go), the switch
         `forms.internals.tracedShapes` (config/forms.neon, `Configuration` schema), `ShapePrecision` (kept only if a
         consumer outside the selection still compares; today none). The expectations moving at that step are the
         oracle's sites above (each listed with its class) and the five key-order sites (no type change).
      2. The readers' old arms, each now dead code once the selection returns the trace: `IndexShapeResolver`
         (`registeredFormShapeFor()`, `compute()`, `classComponentShape()`'s indexed half, `classPropertyFormShape()`,
         `computePropertyShape()`, `mentionMutates()`, `locatedMethods()`, `resolveButtonHandlerForm()`'s sites,
         `resolveMethodParamClass()`'s sites, `componentMayBeMutatedExternally()`, `pairedComponentShape()`'s indexed
         half); `ContainerModel`'s `plainFileShape()`, `shapePlainFileVar()`, `factoryMethodShape()`'s
         `shapeVendorMethod()` arm, `classPropertyShape()`'s old arm, `vendorCreateComponentShape()`,
         `vendorShapeByReceiver()`, `vendorMethodFormShape()`, `vendorParentCallbackShape()` (the trace's
         `classComponentShape()` answer reaches every one of their reads; checked for `vm:` this round by switching it
         off), `localVariableShape()`, `paramShapeForVariable()`, `eventCallbackFormParamShape()`,
         `closureUseShapeForVariable()`, `aliasRootChain()`; `ComponentClassResolver::compute()`/`computeOwn()` (the
         selection answers alone); `FormAccessExpressionTypeResolver`'s in-file branch (`variableType()` keeps
         `tracedOnly()`); `ConstructorFormShapeResolver`.
      3. The old engine: `Forms\Analyzer\*` (12 files, 8.2k lines: `FormShapeAnalyzer`, `CompositionState`,
         `CalleeShapeResolver`, …; `HandlerEnds` stays, the trace uses it), `Forms\Graph\NodeContributionSummaryFactory`,
         `NodeContributionSummary`, `TaggedNode`, `StructuralContext`, `VariableBindingCounter`, `VariableEscapeDetector`,
         `MethodChainSpine`, `FirstClassCallableDetector`, `RegisteringMethodName`, `NodeId` (`PropertyFormAccess`
         stays: `computeProperty()` uses it), `Forms\Inference\FormFileIndex`, `IntraProceduralFormGate`,
         `EnclosingFunctionLikeLocator` where only the old walk uses it, `Forms\Index\RegistrationIndex`'s shape facts
         (handler, pass-through and registration facts; its component-mutation sites stay for `withOutsideAdds()` and
         the instance judgement), the `FormShapeCache` keys `prop:`/`file:`/`fm:`/`vm:`/`mp:`/`ctor:`/`bf:` and their
         `InterproceduralShapeKey` constructors (`forClassProperty()`, `forPlainFile()`, `forFactoryMethod()`,
         `forVendorMethod()`, `forMethodParam()`, `forButtonHandlerForm()`, `forConstructor()`; `forClassComponent()`
         stays as the traced answer's demand-side key or goes with `classComponentShape()`'s memo), the services wiring
         them in config/forms.neon (`indexShapeResolver`, `registrationIndex`'s shape part, the analyzer stack).
      4. The tests: `FormShapeParityTest` with `FormShapeParityRule`, `RootFormParityRule`, `OwnChildParityRule`,
         `LocalFormParityRule`, `ReceiverFormParityRule`, `ParityShapes`, `Parity/differences.php`, `parity.neon`;
         `FormReadNarrowingTest`'s off run (`narrowing-off.neon`) and its `differences.php` (the guard of names added
         earlier stays, run on the trace alone); `tests/Unit/Forms/Index/shadow-compare*.neon` and their tests;
         `FactoryServiceFormsSpawnTest`'s off run (`OLD_ENGINE_ONLY`); the inference rule tests on `phpstan-test.neon`
         that pin the old engine with tracing off (`InferenceExistenceCheckRuleTest`, `InferenceAliasedFormRuleTest`,
         …) move to the traced expectations (`InferenceTracedLocalFormRuleTest` shows them).
      Order that keeps every commit green: (0) N4's replacement of the in-file gate, measured; (1) flip the selection to
      the trace and update the expectations the oracle
      names (one commit, the fixtures and `CertainMissingComponentGuardTest`'s entries move only where the oracle says);
      (2) remove the switch and the tests pinning the old engine with tracing off, moving their fixtures to the traced
      expectations; (3) delete the readers' old arms (each dead after (1)), the parity and narrowing comparisons with
      them; (4) delete the old engine's classes, services and store keys, bump `FormShapeCache`'s format (the keys
      go) and `FormsCodeVersion` rotates by itself; (5) the docs (forms.md's old-engine chapters, follow-ups 8i–8n
      folded into one record). Each step runs `make gates SET=local`.
      What changes for a user at the deletion: the oracle's sites above, by class — none where a finding appears that
      is false at runtime; the values of a `@form-adds` body's `setNullable()` become nullable; the key order of five
      values shapes; the reads the old engine typed through the class of the enclosing component for a receiver that
      is not `$this` are gone already (N2). Removed configuration: `forms.internals.tracedShapes` (internal).
      Expected cost effect: the profile of 2026-11-27 attributed 8–10 % of every non-warm run to the old engine (its
      in-file walk, the indexed shapes the selection compares against, the registration index's shape facts); a
      warm run reads the persisted answers either way, so the warm run should not move, the first and cold runs
      should lose up to that share, minus what the trace then answers alone that the old engine's memo had covered
      (the reads of locals in files without a tracked form, N4, are the one place the trace would do work it does not
      do today).

- **Reads under a correlated condition** (ruled 2026-11-26: guard with `isset()`, [design rulings](design-rulings.md)):
  a field added under a condition and read under the same condition — the same property or method in the builder and
  a handler (`if ($this->project->isSk()) { $form->addSelect('admin_sk') }` … `if ($this->project->isSk()) {
  $form['admin_sk'] }`), a template flag the renderer derives from it (`{if $showReview}` around `{input action}`), a
  values key implying the field — stays `possiblyNoSuchComponent`. About a fifth of the application's new findings were
  of this kind. The spike of 2026-11-26 on the case inside one body, reusing PHPStan's remembered expressions:
  - the read side is cheap: the scope at the read answers whether the condition's expression is known true there
    (`$scope->getType($cond)->isTrue()`, keyed by the printed expression, `rememberPossiblyImpureFunctionValues`
    keeping a method call's result until an impure call on its object);
  - the add side is not: the add's condition is not in the shape. `ComponentSlot`'s presence would have to carry the
    printed condition of every path that adds the name, threaded through every construction and join, the shape
    store, `TypeCanonicalizer` and the trace's domain ([a new shape field is threaded everywhere](forms.md#a-new-shape-field-is-threaded-everywhere)),
    with a new cache format;
  - and it is not sound by the scope alone: after the first `if` without an `else` the merged scope no longer knows the
    condition, so the scope at the read proves the condition true now, not that it had the same value when the add ran.
    A write of the property, an impure call on its object or a by-reference call in between may change it; telling
    that needs a statement-level "unchanged since" check of the condition's operands (a ReadPoint-like walk over the
    statements between, treating every call as possibly writing), which PHPStan does not expose.
  So it was not built. A read in another method is out of reach of both sides.

- **Missing form values read in other methods** (ruling R3 2026-11-22, open): a read of a possibly missing field is
  judged where it is read (`FormValueReadRule`) only while the values keep their carrier type — the variable a
  `getValues()` call or a handler parameter was assigned to, in the same function. Passed to another method, the
  values take that method's parameter type and the read there is not judged; an ArrayHash narrowed by
  `property_exists()` (an intersection) and nested container values of an array are not judged either. The fix is a
  framework-neutral facility in the tracing core, see "Per-field presence carried by a value" under Tracing.

- **Dynamic forms: specific names and processors** (owner's direction 2026-11-22, refined 2026-11-23; pinned by
  `InferenceDynamicFormSnapshotTest`):
  - An unguarded literal name on an open shape is `possiblyNoSuchComponent` in the builder, its handlers and other
    methods, a helper handed the form by a call on `$this` included (`$this->process($form)` in
    `DynamicForm::processBuilt()`).
  - Certain findings on a component read the guard pins as complete although code may have run in between:
    `MCallbackInvocationTiming` (`viaLater`, a callback proven to run later is left out of the shape) and
    `MEventStoredCallbackSpellings` (`viaHandler`, added by an event handler) are certain in another method of the
    class; whether that method can run after the callback or the handler is not traced.
  - A form class built in a trait method, a non-private helper or a static factory, and a form a generated factory
    creates, keeps an open shape in its handlers (possibly tier) instead of the full one.
  - A literal read on a `Nette\Application\UI\Multiplier` row is `possiblyNoSuchComponent` on nette/application 3.2+
    and not reported on 3.1 (`DynamicMethodGuards::handleItem()`; the two expected files differ there); at runtime the
    factory creates any row, so neither is wrong, but the lines disagree.
  - `getComponent('code')` and `getComponent('code', false)` of a literal name an open shape does not know type as
    `mixed~null` while phpstan-nette's component typing is on (the snapshot's configuration); with the documented
    switches off they are `IComponent` / `IComponent|null`.
  - A processor `foreach ($form->getControls() as $control)` with `instanceof` branches reads each control class's own
    values (2026-11-24, [forms.md](forms.md#a-control-the-shape-does-not-know)), and `isFilled()` narrows them. Open:
    a required `TextInput` is not a `string` there — a text control holds any scalar or `Stringable` written to it, and
    `isRequired()` cannot narrow (a validation scope or `setDisabled()` leaves a required control empty in
    `onSuccess`); only the shape knows the control's provenance (`addText()` without a numeric rule or a default). A
    union receiver is not narrowed by `isFilled()` (PHPStan asks a type-specifying extension on one class only), and
    `setDefaultValue()` and a choice control's `setValue()` do not forget a remembered `getValue()` (`BaseControl` is
    not stubbed, `ChoiceControl::setValue()`'s PHPDoc names `BackedEnum`, absent on PHP 7.4).

## DI

- The DI usage provider does not mark a service's method a compiled container calls to create another service
  (`factory: @maker::make()`): `Maker::make()` is reported unused by the dead-code detector
  (`InjectNotConfiguredSpawnTest` pins it).
- Rename `MultiContainerRegistry::resolveProfiles()` to `resolveReceiver()`.
- A site whose expression PHPStan types as an error (`$button->parent->parent` on nette/component-model 3, where
  `IContainer` declares no `$parent`) is no object to the typed tier of outside adds and drops the syntax's reason; on
  component-model 4 the same site keeps it. Found by the parent-of-a-form-part fixture, whose case was removed; an
  error type should leave the syntax's answer, as `mixed` held by a variable does.
- **Inject members** ([dic.md](dic.md#inject-members-the-container-does-not-set)): a creation in doubt (a service a
  factory method of another service creates) assumes every member injected, where its compiled setups name the
  members the container does set; keeping them would mark those inject methods called for the dead-code detector too,
  which `DicUsageProvider` misses for an object it did not see `new`-ed. Test code counts as creating objects (the
  component adds' `fromTests` convention would need the test paths outside the component area, in `Support`). A
  `callInjects()` is typed by the syntax, not by PHPStan's scope, because PHPStan's property extensions answer in the
  worker of the class's file, before any collected data exists; typed facts would make `callInjects($this->get())` reach
  only the classes it returns. phpstan/phpstan-nette's own `@inject` property answer is unconditional.
- `DicUsageProvider` could emit `ClassMethodRef`s so that shipmonk's `DeadCodeRule::findDefinerKeys()` resolves the
  ancestors, instead of the memoised `is_a()` walk.

## Component attachment

- The invalidation audit covers a body edit of a callee in another file (`AttachmentInvalidationTest`); the add and
  remove directions of the [scenario template](invalidation.md#scenario-template) (a new or deleted helper method, a
  deleted file) are not run yet.
- A call inside a body the trace entered is judged only from that body's own trace (unknown parameters). Judging it
  for every caller that passes a detached component needs the callers of the body, the project-wide call index below.
- The top level of a script is not traced (`MethodSummaries::scriptNode()` would give it); only function-likes are.
- The `catch` widening (`ConvergingState`) collects the states of the `try`'s own body, not those inside the bodies it
  calls.
- A `foreach` over `getComponents()` yields every held child in every run, so a child removed in an earlier run is
  possibly detached in a later one (T4); a deep or filtered `getComponents()` (component-model 3) and
  `getComponentTree()` yield nothing the trace knows.
- `removeComponent()` is taken as detaching even where a monitor's detached callback puts the child back (the vendor
  body checks `getParent()` again); the callbacks are not run.
- `beforeCall()` adds unknown to every escaped component at every call; a call the trace reads to its end and that
  reaches no store could keep it (a summary of what a body can reach).
## Component tree

Component types come from the tree (slices T1, T2; [component.md](component.md#component-types-from-the-tree)). Open
from T2:

- **Outside adds by instance, what is left** (R1–R3 of 2026-11-26, [component.md](component.md#outside-adds-by-instance)):
  a read through a local holding the child (`$grid = $this['grid']; $grid['x']`) is judged per class; a child whose
  object the trace does not know keeps the open answer for a nested path; the trace does not enumerate a first-party
  interface's implementations (the child handed to one is open, R3, and the tip says "handed to code the trace does not
  read" without the site); the tree's open reasons name no site at all; a handler the DI container registers is not
  followed (a method a DI configuration may call counts as called since 2026-11-26, but the instance it is handed is not
  typed); a method called only by dead methods still counts as called (the
  names are per file, not per caller); an event fired with a component whose handlers only the container registers
  hands it to nothing; a partial run judges everything per class.
- **Strings that are not valid UTF-8 in collected data.** PHPStan's transport of a worker's collected data keeps
  valid UTF-8 only; `Packed` and `ComponentAddIndex::encode()` base64-encode their serialised fallback since
  2026-11-26. Not audited further, and plain strings in collected data: the declarations `TypedAddsCollector` sends one
  per line (a class or method name with bytes above 0x7f is a valid PHP identifier that need not be UTF-8) and the
  names of pending entries (`PendingExistenceCollector`, `FormPendingExistenceCollector`, the template ones), a child
  name spelled with such bytes.

- **The tree only narrows, so a Forms answer narrower than the truth would stay.** A factory's returns are joined
  (2026-11-24): `ContainerModel`'s vendor shaping reads every return outside a closure as an arm, `ComponentClassResolver`
  every local-variable return, and `FormShape::joinBranch()` joins arms of unrelated classes to their deepest common
  class. Arms of related classes still keep the narrower (a less precise arm is taken as less informed), which is
  wrong where a factory really returns a form and its subclass on different paths; telling the two apart needs the
  arms' origins. `createComponentFallback()`, `ComponentAccessTypeResolver`, `ComponentClassResolver` and
  `ComponentConstructionLocator` stay the fallback where the tree knows no class (a receiver the tree has no factory
  for, a dynamic or unpacked name, a merged template receiver).
- **Template reads on other values.** The component–Latte bridge ([component.md](component.md#reads-in-templates))
  answers a read on the renderer variables (`$control`, `$presenter`) and the control provider (`{control}`,
  `{form}`) per renderer. A read on another template value (`$grid['filter']` of a variable PHP assigned a grid) is
  typed per class of its type and not judged for existence, a constant `isset()` in a template is not reported
  (`constantExistenceCheck`), and a `{control x:part}` naming a `render<Part>()` the child does not declare is not
  reported. `getComponent('x', false)` on a renderer without the factory is phpstan-nette's `mixed`, so a union with
  it is `mixed`. A `{form x}` naming a child no renderer holds is reported by no bridge: telling an opener from
  nette/forms 3.3's nested `{form scope x}` needs the eliminator to keep which one it was.
- From T3: a handler a factory appends to its child runs in the signal step from its own frame, not with the factory
  run's captures (the child fires it in its own trace; running it in the renderer's needs the child's fire there, or
  the deferred arm under Tracing); the Latte domain drops the `cmp:` identities of children it does not hold (an
  opaque call handed one opened the template sets, `IndirectMutator`), and its map of `$this` is open from the start,
  so no read there certainly throws; a signal of a nested component runs the first level's factory only; the cost of
  one signal arm per factory was measured on `tests/Unit` only (+2 % for the build), not on an application with
  large factories.
- Known gaps from T1: a joined name in one argument (`getComponent('a-b')`) is split by the trace only where every hop
  is held (no factory runs for an earlier hop).

- **The nette/forms model** (read by the tree and the attachment domain). Whether a class overrides a method the package calls on itself is asked for the whole package
  (`SELF_CALLED`): per claimed method, from the methods its body reaches, a form overriding `setValues()` would keep
  `addText()` modelled. Extension methods (`Container::extensionMethod()`, Kdyby's `addDynamic()`) and an integer
  name (`addContainer(0)`) are not modelled.

Next, in order:

- **T5 — existence on the tree** (landed for presenters and controls, `ComponentExistenceRule`, with the outside adds
  of first-party code, `Component\Adds`, [component.md](component.md#outside-adds); open):
  - *outside adds, precision*: an add to a parameter counts for every class its type admits (a constructor forwarding
    `$parent` to a vendor grid opens every container of a project); the callers of the body, a project-wide call index
    (under Tracing), would name the objects passed. An object reaching unread code through an array or another
    object's property, a by-reference write and reflection-free dynamic invocations beyond `Closure`/`Reflection*` are
    not followed; a path of more than one name and an anonymous class keep the open answer;
  - *outside adds, the openers of a consumer application* (2026-11-26, classified from the application's sources with
    the extractor of the rulings of 2026-11-26 run standalone over the files, and from the collected data of its last
    full run; the judgement was not replayed, since the workers' resolutions changed with B1–B5). Of the 9 reasons each
    presenter pair kept after 2026-11-25, these go: the grid closure `function ($item, Html $el) use ($condition, …)
    { $condition($item); … }` of a static grid helper (its dynamic call is no evidence, and its captured `$presenter` is
    the helper's `Presenter` parameter, whose `link()` gives a string), the two static calls `$grid::create…($parent,
    …)` on a variable PHPStan types as the final first-party grid class (resolved to its static method, whose own
    facts then give only `setConfirm($confirm)` of a parameter PHPStan types `null`, no object), and the values of a
    nested `foreach` over `$values = $values['filter']` handed to the grid's `saveSessionData()` (now element reads of
    `getValues()`, data). What stays, each right under the rulings, with the rule that could remove it (proposals):
    - `$callback($replicator, $parent)` of a `callable` parameter in a submit button helper (`$parent` is
      `$button->getParent()` of the `SubmitButton` the click handler gets) and `Kdyby\Replicator\Container::remove()`,
      the same `$parent` handed to the replicator's vendor method — dropped by the ruling that the parent of a form
      control is a form container (2026-11-26, [design rulings](design-rulings.md#guards-and-outside-adds-settled));
      `$replicator->remove($submitButton->parent, true)` of a filter form control is the magic `->parent` and goes too;
    - a grid callback forwarding unpacked unknown arguments to a dynamic call — genuinely dynamic; none without the
      grid's callback types;
    - `IComponent::setItems($tmpArr)` on `$this['form'][$key]`, `$tmpArr` a `Closure` call's result — the receiver's
      class is unknown; the receiver is a form part (ruling of 2026-11-26), so a model of the form parts' methods, or
      `$tmpArr` read as an array because the body passes it to `array_keys()` before (flow-sensitive), would drop it;
    - `$form['users']->setOption(…)` handed to `renderPair()` in a template — not removed by B1: the template's fact
      is `call setOption` on `dim` of `Helpers::form()`, whose receiver the syntax types as the `IComponent`
      `offsetGet()` declares, so the method does not resolve; the compiled template is an untyped scope (it calls
      `extract()`), so no types refine it. Refining facts of compiled templates whose expressions read no extracted
      variable (`Helpers::form('x')['users']` reads none) would type the value as the shape's control and drop it, as
      would a `dim` origin keeping its literal name for the tree.
    That leaves 5 per presenter pair (`UserPresenter` regzecForm and emailGroupHistory,
    `CommunicationPresenter::emailGroupMailsHistory`, the `@layout.latte` reads on `GuestPresenter`), so the reads stay
    `possiblyNoSuchComponent`. For `ProjectTestControl::projectFilterForm` (17 before) the same four go; of the nine
    template reasons on form children some are now form parts (ruling of 2026-11-26) where their origin is a child read
    from a form container: those of `Helpers::form()` reads (`$form['x']` in `{form}`, `Helpers::form()` declaring
    `UI\Form`) are, so they should go; the
    `setOption()` hand and the reasons above stay. The expectation for a fresh run: the same five per presenter pair
    and fewer on the control, no certain finding newly; to be confirmed by the coordinator's run. The untyped
    parameters counting only because of a `self`/`static`/`$this` return (B6): one before, `setLang($value)` of a
    profile control (`@return $this`, its value handed to `Strings::lower()`), none after; it gave no reason to any
    pair. The round of 2026-11-26 (a known override of a fluent method checked, the callable's arguments by their
    types) removes none of the five and adds none: the application declares no first-party override of a fluent
    nette method (no `clone $this` return in a component class; its `setRequired()`, `setItems()` and `setDisabled()`
    declare no fluent parent method), so the same five per presenter pair, and on `ProjectTestControl::projectFilterForm`
    the `setOption()` hand and the four above, are expected. With the parent of a form control a form container
    (2026-11-26) two of the five go, the callable's `$parent` and the replicator's `remove()` it is handed to, so three
    are expected per presenter pair: the grid callback forwarding unpacked unknown arguments, `IComponent::setItems()`
    on a form child and the template's `setOption()` hand; the reads stay `possiblyNoSuchComponent`. Not replayed
    here; to be confirmed by the coordinator's run.
  - *outside adds, the zero-reflection judgement on that application*: seven facts of one constructor calling methods
    on another constructor parameter (`$param->select()->from()->where($value)`) have no callees in the worker (the
    parameter's classes are what the constructor's calls pass), so the judgement reflects one class per pair there and
    declares `RerunValueExtension`;
  - *outside adds, the end-of-run judgement*: a trait's body is never refined by types (its sites are typed in the
    workers of its users' files, keyed by those files, [component.md](component.md#judged-at-the-end-of-the-run)); a
    fact through a constructor's parameter or `$this` of a trait is still typed at the end of the run by reflection;
    a value of a class that is not final and no container is sent, as PHPStan relates it to an interface container
    and to a subclass that may be one;
  - *constant existence checks*: a joined `isset($this['a']['b'])` is answered only when the outer hop is certain;
  - *forms on the tree*: the Forms shape decides inside forms (an unguarded literal name on an open shape is the
    possibly tier everywhere since 2026-11-23); its presence is not the tree's yet;
  - a first-party override of `getComponent()`/`offsetGet()` is not judged; a read in a body after a certain throw is
    unreachable to the trace and falls back to the class answer.

## Tracing

- **Handlers other classes append** (A1, shipped over-approximated, [tracing.md](tracing.md#handlers-other-classes-append)):
  - every append runs at every fire, a never-called appending method included; a call index (below) would keep only
    the appends of methods that run, and of the instance that fires;
  - `$this` of the appending class is an object the trace does not follow, also where the appender is the firing
    object's parent; an identity for the parent of the traced object would let `$this['grid']` there be the entry;
  - an append inside a closure of a method, through a variable assigned from another variable more than three hops
    away, or to an object whose origin is none of those recorded (an array element, a call on a local of unknown type)
    is not recorded.
  - the classes of an append kept across runs (`ResolvedAppendStore`) are as complete as the files they record: a
    PHPDoc type a declaration reads from a file other than its class's hierarchy and type alias imports (a constant's
    value, a type the configuration defines is salted) is not one of them.
- **Values the coordinator recomputes on a fully warm run.** PHPStan re-asks every value a kept result recorded before
  it forks. The DI bridge reads each compiled container once per process (about 8 ms for
  the four containers of a consumer application) and reflects the few classes its setups append to. Neither is kept.

- **Per-field presence carried by a value** (design note for ruling R3 2026-11-22, open; also wanted by another
  package for ORM entities whose select filter narrows which properties are loaded). A *record value*: a value with
  a set of named fields, each `present`, `maybe` or `missing`, with a cause per non-present field (a free-form
  string the producer supplies). Extension points, all domain-neutral:
  - a **producer** hook: an expression whose result is a record value (`getValues()`, a repository `select()`), giving
    the field set and causes; the domain decides how (here: the form shape and `SubmitterContext`);
  - **carriage** by the trace: the record identity flows like any traced value — through assignments, returns,
    arguments of followed calls (same-class private methods first, then any followed callee), properties of traced
    objects — so a read in a callee sees the producer's fields; a callee reached from several producers joins them
    per field (`present` only if present in all);
  - **guards** as path-state facts keyed by (record, field): `isset()`, `??`, `array_key_exists()`/`property_exists()`,
    a comparison with null, and a domain predicate (here `$button->isSubmittedBy()`, there a "was loaded" check)
    narrow a field to `present` on the true arm; early return/throw keep the narrowing after the condition, joins
    meet it;
  - a **judge** at read sites (property fetch, offset fetch) with the field state at the read: `missing` certain,
    `maybe` possible, reported with the producer's cause; the domain picks the identifiers and messages.
  The current forms implementation is the intra-procedural special case: the carrier is a PHPStan type
  (`FormValuesObjectShapeType`, `FormMappedValuesType`) or the last assignment from `getValues()`, guards are PHPStan's
  own narrowing (`hasExpressionType()`, the narrowed array type) plus `SubmitterContext`.

- The Latte domain keeps its own first-party boundary (`Latte\Includes\FirstPartyPaths`); `VendorBoundary::ofPaths()`
  is the same containment for the core.
- The Latte domain does not ask for the `ConvergingState` loop fixpoint and `catch` widening: its observations are
  created per run. A domain state free of run-created objects would let it.
- A project-wide call index: whether an uncalled public method counts in a project
  ([tracing.md](tracing.md#known-limitations)), and the callers of a body for the attachment rule (above).
- `Support\PackageType` (the root `composer.json` `type`, `orisai.nette.packageType`) is part of the `PhpFactsCache`
  envelope only: changing the root `type` re-analyses no file on a warm run (verified on a consumer project). That is
  correct while the package type affects no finding, but once the call index uses it the package type must reach the
  PHPStan result cache key too (cold equals warm), with an invalidation test.

- **Dead-body knowledge for dead-code detection** (ruling 2026-11-18). Where the tracer knows a body is never called
  (no path enters it) and a dead-code detector cannot determine it, provide that knowledge to the detector, e.g.
  through a usage provider next to `src/Dic/DeadCode/`.
- **The trace's own receivers through PHPStan's scope** (ruling 2026-11-19 moved template values only).
  `AssignedValueTyper` still types, without a scope, which class a call goes to, whether a value is a Latte engine and
  the constant names of located templates; on the reference application those are 40,000 of 41,500 typed sites in
  2,333 bodies, a pass over which costs 36 s cold (15 s with the turbo extension). Serving the bodies a value pass
  walks anyway from the same pass is possible (their receivers are in the pass), but changes which bodies the trace
  enters (11,472 receivers resolved where the typer gives up, 2,084 to a more specific class) and needs its own
  comparison over the corpora. The typer's inline `@var` still applies to the whole body.
- A later-invoked callable handed to a call, or stored where the trace does not follow it, runs there once, as an arm; "at any later point" would run it before every
  later observation (a render, a call the domain judges) of the path, or as a deferred arm the domains join where the
  path ends. PHPStan's `isImmediatelyInvokedCallable()` already tells the two apart (`keptCallables()`).
- A closure escaping into a property or array element of the renderer itself, or of another object under a name that is
  not an `on<Event>` list, runs nowhere unless the class calls it; one appended to another object's `on<Event>` list runs
  in the signal step only (`SignalWiring`), not in a render or after the factory statement that appends it. The general
  rule — every escaping first-party closure joins as a maybe arm on each path after the escape — needs the deferred arm
  above, and a component factory, which runs only when the component is requested, a point where it is requested.
- A component a closure captures, or a by-reference parameter writes, is not exact in the attachment domain, so an
  attach through it is weak (`possibly`). Carrying the creating frame's must-alias entry into the closure's fields, and
  the callee's exact entry back through the by-reference write, would make it strong.
- A body using `goto` is not read (an opaque call). Modelling it means splitting the body at its labels into blocks, a
  forward jump an arm skipping to the label's block, a backward one a loop over the blocks between, the way
  `Composer::loop()` repeats a body until its locals stop growing.
- A generator kept in a local and iterated later in the same body opens what it is handed (`deferred`). Running it
  where the local is iterated needs the generator value to keep its call's bound arguments (as a callable value keeps
  its captures) and the iteration sites (`foreach`, `iterator_to_array()`, `yield from`, `current()`/`next()`/`send()`)
  to run it with them.

## Latte

- **One unparsable compiled template hides the compile errors of the others.** In a corpus run with Latte 3.1.10's
  sandbox pipe test (`{="abc" |> "strtoupper"}`, PHP 8.5 syntax Latte prints as written) analysed for PHP 8.4, the
  compiled code fails PHPStan's parser (`phpstan.parse`) and every other template's `orisai.nette.latte.parseError`
  was missing from the run (30 templates read as analysed instead of compile errors). The harvest now skips such tests
  (`@phpversion`); an application template using `|>` below PHP 8.5 would hit the same loss. Not investigated further:
  whether PHPStan skips the collected-data rules after a parse error, and whether the template should get a compile
  error ("PHP 8.5 syntax") instead.
- A response the trace cannot tell apart from one rendering the template (`sendResponse()`, `sendJson()`,
  `sendPayload()`, `sendTemplate($other)`) keeps a `setFile()` another path of the same action runs from being
  certain when both end at the same call and step (`NetteModel::VAR_RESPONDED_AT`); telling the responses rendering
  the template apart would let it be certain.
- A presenter's constructor calling `getTemplate()` fails at runtime for want of the template factory
  (`LifecycleStepsParityTest`); the trace takes the paths through it as rendering. Ending them as failed would be
  exact.
- **Dead-code usages of templates** (`TemplateUsageProvider`, [latte.md](latte.md#dead-code-usages)): a read is not
  related to the include that passes the variable, so a variable an include passes explicitly, or the template assigns
  before reading it, still reads the includer's template class property; a renderer's `$template->x = …` on a
  `DefaultTemplate` writes no property and needs none. A template a renderer renders through an engine of its own reads
  no template class (it has none). Methods and properties a template calls (`{$control->foo()}`) are ordinary usages of
  the compiled template already. The owner ("Kinda weird, not really an issue. What would it cost to fix it if we don't
  leave it?") asked for the cost; estimated 2026-11-26, not built:
  - *(i) explicit include arguments shadowing an includer's property.* The data is there: every edge of
    `TemplateEdgeIndex` keeps its site's `argsSource` (stored in `TemplateFacts` already), the version adapters'
    `parseTagArguments()` give its names, and `EdgeScope::inheritsScope()` tells a sandbox or an isolated include,
    whose target sees none of the includer's variables (also not modelled by the provider today: a sandboxed partial's
    reads count on the includer). The fix is in `TemplateUsageProvider::templateClassesOf()`: per read name instead of
    per template, an upward walk over `incomingEdges()` that does not pass an edge whose explicit arguments name the
    variable (include and embed; `{extends file, args}` on Latte 3.1) or that does not inherit the scope, the
    template's own `{templateType}` and renderers counting as now. About 100 lines in one file and a helper, no new
    stored fact, no format change; the arguments are parsed once per site (memoised), the walk is over the few edges
    above a template, so the cost is noise beside the compile. The invalidation to check: `EdgeFingerprint` hashes
    `argsSource`, so an includer edit changing the arguments moves the fingerprint; whether the partial's provider run
    depends on its incoming edges' fingerprints (and not only on its ancestor set) has to be pinned by a warm/cold
    test. Risk low: the semantics are `EdgeScope`'s, which `IncludeSemanticsParityTest` pins per line.
  - *(ii) variables a template defines itself* (`{var}`, `{foreach … as $x}`, `{capture $x}`, `{define}` parameters).
    PHPStan's scope cannot answer it: the compiled `main()` and each block method start from `extract()` of the
    parameters, after which a local assignment and the extracted parameter are both a certainly defined variable of
    the same certainty — `hasVariableType()` tells definedness, not origin — and the provider runs on the class node,
    with no scope per read. What would work is a must-assignment pass over the compiled AST the provider already walks
    (`TemplateVariableReads`): a read counts as a read of the property unless every path from the method's start to it
    passes a local assignment of the variable (branches joined by intersection, a loop body's assignments not
    reaching past the loop, a foreach target assigned inside its body, a closure's own scope, a `{define}` block's
    destructuring of `$ʟ_args` as an assignment), while an assignment reading the parameters — `{parameters}`
    compiles to `$x = $this->params['x'] ?? …`, `{default}` to `extract([…], EXTR_SKIP)` — is no shadowing. About 250
    lines (a new walker replacing `TemplateVariableReads`) and a parity test per Latte line (2.11, 3.0, 3.1 compile
    these tags differently), no stored fact, no format change, one more walk of an AST already in memory. Risk medium:
    a wrong "certainly local" drops a real read and the detector reports a used property as never read, so the pass
    must stay a must-analysis and fall back to "read" on anything it does not model (`goto`, `extract()` after the
    start, references).
- **A renderer's file is parsed twice by a cold discovery build of a project larger than the kept files.** The pass
  ahead of the walks ([parses](tracing.md#parses)) reads it, and its walk reads it again once the kept files no longer
  hold it (670 of 1746 files on `tests/Unit`), which makes a build without a fold slower than before the pass (about
  20 % there). Reading ahead only when something folds, from the fold's own parse of the files not walked yet, would
  keep that build as it was, at the price of the files walked before the fold being parsed twice.
- A feature consuming the dead-code detector's verdicts (a template rendered only by dead PHP is orphaned) yields
  little for presenters and controls: the detector's `NetteUsageProvider` marks their convention methods as used by
  name, by design.

## Upstream

- The runtime-polyfill ordering fix ([runtime polyfills on PHP 7.4](phpstan-workarounds.md#runtime-polyfills-on-php-74))
  is on the fork branch `result-cache-meta-after-bootstrap`; it is not filed upstream yet.
- The other upstream drafts (`docs/superpowers/prototypes/`, not committed) wait for the owner's decision on filing.
