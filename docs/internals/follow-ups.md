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
- **The tracing core's leaks before the extraction** ([trace-extraction.md](trace-extraction.md)):
  - offer the array-locals helpers and a statement's scope access through public core calls; drop the two baselined
    `phpat.testTheAreasUseOnlyTheTracingCoresPublicApi` entries of `tools/phpstan.common.neon`
    (`ComponentTreeTraceHooks` → `ArrayLocals`, `StatementMentions` → `ScopeAccess`);
  - `TraceRecording::isDebugFunction()`: the `Testing` functions of any `OriPhpstan\` package are debug functions
    (step 1 replaced the 17-character `oriphpstan\nette\` prefix by the vendor prefix); a list the domains contribute
    if a package outside the vendor needs it.

## Profile of 2026-11-27

The [profile of 2026-11-27](profile-2026-11-27.md) (scripts in `tools/profiling/`) ranks the avoidable work of a
first, a cold and a warm run on a generated application. Its items still open (the decorators' early return, the
persisted tree answers, the body models, the old engine's deletion, the Latte facts' parallel build and the warm
token facts are done; step 1 of the parallel build for tree and forms answers was evaluated and not built, under 1 s
of first-run wall):

- the warm coordinator, what is left (generated app `120 200 60 120 2000`, 8 processes, sampled at 1 ms, warm coordinator
  ≈2.8 s of samples, library ≈1.2 s):
  - PHPStan's `ClassResultCacheValueExtension` in `AnalyserResultFinalizer` → `getCollectedDataRuleValues()` parses
    files through `LatteRoutingParser` for the classes the `CollectedDataNode` rules that always rerun reflected
    (`LatteFormsRule` among them): 0.20–0.27 s on every warm run, the largest remaining item. A rule that reruns by
    `RerunValueExtension` still gets every found symbol's value computed after it ran, which nothing reads back
    (`WarmRunCostSpawnTest` bounds the set: the paired form classes for `LatteFormsRule`, the renderers and their
    template classes for `LatteTemplateGraphRule`, with their ancestors);
  - the rules PHPStan runs on every run in the main process (2026-11-30, counted on `WarmRunCostSpawnTest`'s project,
    warm run): `LatteFormsRule` (`RerunValueExtension`) joins the macro sites, the discovery links and the stored
    shapes (3 pairings, no forms answer, no macro scan) and reflects the paired form classes (14 with ancestors, was
    26 while it judged adds); `LatteTemplateGraphRule` (`RerunValueExtension`) joins the discovery store with the
    collected data and reflects the renderers and their template classes (19 with ancestors); PHPStan parses 17
    files for the values of both (was 26). `LatteSiteScopeWriterRule` (`RerunValueExtension`, narrowing only, off in
    that project) writes the committed store from the collected data. Reused while their collected data and values
    are unchanged, so nothing on a warm run there: `ComponentAddsJudgementRule` (the pending reads of every area, the
    form macros included since 2026-11-30, computed again only where a judgement reflects or reads the index) and
    `InjectNotConfiguredRule` (collected data only). Left: the class values PHPStan computes after the rerun rules
    (the first item above) and the reflection those two rules do, which a stored copy of the renderer and template
    class facts they read would remove;
  - the same files are hashed up to five times per run by separate memos: `RegistrationIndex::contentHash()` (twice
    per file, prime and build), `DependencyRecorder::hash()`, `ComponentAddIndex::entryOf()`, `SubclassUniverse` and
    `FileHashes`, ≈0.10–0.15 s of `sha1_file`/`is_file` per warm run; handing them the shared `orisai.trace.fileHashes`
    would leave one hash per file;
  - the `PhpFactsCache` envelope read path of the pre-analysis build, ≈0.18 s: reading and unserialising the ≈3,000
    envelopes is only ≈35 ms, the rest one-time loads (the DI container for the factory default, ≈20 ms) and the
    recorded value dependencies (`ValueDependencyLog::isCurrent()`, PHPStan's own class values and
    `EventHandlerValues` ≈60 ms), which `restore()` evaluates again with PHPStan's extension instances; an index of
    envelope digests would save at most the 35 ms;
  - `LatteFormsRule` (finalizer, stored forms shapes through `TracedFormShapes::shapeOf()`) ≈0.1 s and the DIC value
    extensions (`DicUsageValueExtension` ≈0.1 s, `InjectionValueExtension` ≈0.09 s);
  - `ComponentAddIndex::runtime()` still salts with `get_loaded_extensions()`: a profiler run discards the component
    adds index. It reflects PHP's own functions for by-reference parameters, so the `RuntimeOnlySymbols` salt (or the
    list of functions it reflects) would do;
- a per-process memo of traced bodies, one trace per owner, persisting below the answer (its proposals 1, 2, 3ii, 5,
  and its open questions for the owner): measured 2026-11-29, not built ([tracing.md](tracing.md#per-process-reuse-of-traces)):
  a root-body memo would save about 2–2.5 % of a first run, the constructor prefix about 0.3 %; both are core changes in
  `Composer.php`. Questions for the owner:
  1. May a provisional answer be reused in a later generation where every question it consulted is cut as it was?
     Example: `P19Presenter`'s tree path `grid` is computed 7 times in one first run with the same answer, each time
     with `grid`'s `onReload` handler's forms question cut; the rule keeps it only within its generation. Today 10 % of
     the tree's body entries on the generated application.
  2. Is a forked `Composer` after the constructor an acceptable core contract (`Composer::fork()` with the domain
     hooks' own copy), so tree and forms traces of one class share the constructor prefix? Example: `AppForm` 253 tree
     traces each repeating its constructor; ≈7 % of tree and forms entries.

## Forms

- **One finding for a certainly missing component** (coordinator, 2026-11-30). Built in PHP for the reads decided at
  the read: `Forms\Rule\FormReadJudge` decides a read once, `FormShapeUnknownAccessRule` reports its verdict and
  `FormAccessExpressionTypeResolver` types a certain one as `ErrorType` (`ReadTypeAgreementSpawnTest`: every certain read
  of the fixtures is `ErrorType`, no other read is; the projector's and `ContainerModel`'s own `ErrorType`s are gone). A
  read decided at the end of the run keeps `IComponent` and the follow-up tip, which the component rule now attaches on
  its direct path too. A read decided only at the end of the run keeps PHPStan's follow-up beside the library's finding,
  accepted as is (design-rulings.md, 2026-12-04). Left:
  - a field macro under a container of a dynamic name (`{formContainer rows-{$id}}{input inner}`, `inner` a container)
    gets no error type where `LatteFormsRule` reports it unfit. Not closable without breaking the agreement (an error
    type only where the rule reports): the rule's rows proof is that every compiled call at the name's line and pattern
    types its dynamic values as row keys (`FormMacroNameCollector`), an AND over the calls of every include context's
    clone of `main()` (`latteMain_ctxN`) and over every macro of that line and pattern. When `isUnfitAt()` types the
    reference, the clones after the current one are not analysed yet, and PHPStan gives no scope for a node other than
    the one being analysed; the current clone's own proof would give the error type in a context where another context
    keeps the rule silent (`{foreach $rows as $id => $_}` with `$rows` a `list` in one includer and `array{a: …}` in
    another). Closing it needs the previous run's answer (a store, stale across edits) or a re-analysis round
    (wishlist 1, 7 in [phpstan-workarounds.md](phpstan-workarounds.md#upstream-wishlist)). Cost today: none seen, the
    unfit dynamic-row macros of `TemplateRowsSpawnTest` (`RowsControl.latte` 12, 13) get one finding each and no
    PHPStan follow-up;
- **A replicator held in a local the body creates with `new` and no container holds** (`$rows = new Replicator($f);
  $rows[0]`) is PHPStan's plain object type: phpstan/phpstan-nette's `Container.stub` (`ArrayAccess<string, …>`) reports
  an integer offset as `offsetAccess.notFound`, whatever the row factory. Rows are projected under the parent holding the
  replicator (`FormShapeProjection::rows()`), and a local's answer does not carry the class of a vendor `new`. Once a
  form holds it, `$form['rows'][0]` and the local read the open or traced row (built 2026-11-30 for an unresolved
  factory, `ReplicatorUnresolvedFactoryRows`).
- **Shapes still closing empty.** Each was left for its own reason, and no test pins any of them
  ([why it matters](forms.md#a-closed-empty-shape-is-a-defect-until-proven)):
  - a site in `ContainerModel` that never fires, and so cannot be pinned.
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

- **Forms on core** (slices 8a–8n, closed 2026-11-28): the form shapes are traced on the tracing core and every read
  takes the traced answer; the old engine (the in-file walk, the indexed shapes, the selection, the parity, the switch
  `forms.internals.tracedShapes`) is deleted. The record of the slices is in the history before the deletion (commit
  3b5cf5a, this file's section of that name). Done 2026-11-28: `$probe->getForm()->addText('late')` (the closed false
  absence), the nullsafe add chain losing `setRequired()`, `setNullable($flag)` with a local literal (`ClosureBodyNames`
  c05/c07 read the flag). Left after it:
  - precision the old engine had and the trace does not: a local rebound to a value the trace does not know (by
    reference, a destructuring, a `catch` variable) is untyped (`RebindForms`); two factories rebinding one local in a
    `foreach` lose the `local` name (`MTwoFactoryRebindsStayOpen`); an unknown row class of a replicator shows
    `Kdyby\Replicator\Container` (`x05`); a form mutated two offsets deep from a parent, or through a mutation keyed
    to a base or a subclass, is open (the removed `FormPairingTest` rows);
  - the values shape's keys come in the trace's insertion order (5 fixture sites), not the old engine's;
  - the rule side of a large builder: the syntax a read point asks is the tracing core's variable effects, computed
    once per body (since 2026-11-30; `SyntaxMemo` before) and equal slots shared (`SlotInterner`) since 2026-11-29. Left, O(controls) per read by design (one shape per read position), each about
    1/12 of an 800-control run and 0.05 s at 200 controls (SPX at 800 controls: `FieldRecord::joinedWith` and
    `FieldValues::resolution` 641.6 K calls each, 1.45 + 1.24 s; `BodyPositions::at` 1.22 s; `FormShape::describe`
    0.78 s; `TracedFormShapes::createdHere` 0.36 s):
    - `positionAnswers`' per-position projection (`held()` → `project()`): positions between two writes of the form
      share one state, so a memo of `held()` keyed by the paths' states would project once per write; in a builder
      where every statement adds, every position is a write and only an incremental projection (shape k = shape k−1
      plus the slots of statement k) is linear. Not built: it needs the projection to be split per field record;
    - `BodyPositions::at()` scans every reached statement per read: positions are nested spans, a sorted index with
      parent links makes it O(log n) (the core's `Facts\Structure` holds them for a body's statements, as the read point
      asks since 2026-12-04);
    - `FormShape::describe()` per read (`FormShapeType::describe(cache)`): a description kept per `FormShape` instance
      would share it between the reads of one position;
    - `addedBefore()` scans backwards over the statements before the read until it finds the add (O(distance)), and
      `changedBetween()` filters the function's variable assignments (O(assignments)) per read; linear in a builder
      whose adds precede their reads closely;
  - **L2**, a field added in one callback and read in another on the same form (`LinkAccessForm.php:146/153` of a
    consumer): `getComponents()` of a replicator yields its rows and own children since 2026-11-29
    (`ComponentModelAccessDynamicReturnTypeExtension::replicatorComponents()`, `ReplicatorGetComponentsRows*`), also
    for a local holding `addDynamic()`'s return (`TracedFormShapes::held()` carries the rows since the local-shapes
    merge, 2026-11-29), so the consumer's shape is closed. Left: `getComponents(true, …)` (deep) is not typed. The
    Benchmark grids read a child of Ublaboo's filter or inline form (L1's modelling question);
  - handlers on the builder's trace (L3 done 2026-11-28): a values position is unknown there (the values are no
    object of the trace); the existence rule of the component tree does not read the tree's sender path
    (`HandlerSenders`, types only); a subclass's registrations of an inherited handler are not read (unsupported, user
    guide);
  - the cost of the first run: the tagged bodies (`@form-adds`) are entered on every call — Kdyby's `addDynamic()`
    (6.6 s of 188 s CPU single-process on the profile's generator: its constructor 6.1, `attached()` 4.3,
    `loadHttpData()` 1.8, `createDefault()` 1.2) and `addSubmit()` (2.3 s, 1,703 entries: the button constructors and
    the `BaseControl` model 1.1). Kdyby's `attached()` and `loadHttpData()` are modelled since 2026-11-28 (one
    process, instrumented: `addDynamic()` 5.45 → 3.24 s inclusive, bodies entered 95,249 → 86,135, findings of the
    generated app identical); left: the Kdyby constructor's own 1.1 s (the two `monitor()` registrations and
    `Closure::fromCallable()`), `createDefault()`'s rows (the row factories run per row), `addSubmit()` 2.1 s (the
    button constructor and the `BaseControl` model with its monitor closure, 2,616 entries), for which a per-process
    memo of vendor constructor effects (keyed by body, entry class and projected input, the owner's two memo rulings)
    is the candidate; a model derived from the tag alone would lose the body's modifiers;
  - `RegistrationIndex`'s handler and pass-through folds (`handlerSites()`, `passThroughEdgesInto()`), the facts
    `FileFactIndex` keeps for them and `InterproceduralShapeKey::forMethodParam()`/`forButtonHandlerForm()` are used
    only by their own tests since the deletion: the trace records only the component-mutation and subclass-set
    fingerprints;
  - the prose of about 40 fixture and test docblocks still explains a case against the old engine's behaviour.
- **Order-independence, what is left** (rounds of 2026-11-28). Done: `AnswerOrderSpawnTest` (one process and workers,
  both file orders, a warm run after each, a cycle of two forms and a handler's helper: identical), the `cycle` reason
  of a cut form, and the storage of answers that were never stored: an answer cut only by itself (a local body whose
  scope pass asks the body again) is stored at once, the members of a cycle together, each valid while every member's
  files are (`TracedFormShapes::persist()`, `TracedShapeCostTest::testTheAnswersOfACycleAreStored()`; a frame reusing
  an answer computed with cuts inherits them, `OpenQuestions::reuse()`). The memos and stores of the audit since (round of 2026-11-29): a provisional answer reused by a frame makes the frame
  provisional and one computed with no question open is computed again at once (`QuestionMemoTest`); every non-question
  memo deriving from an answer is a `Tracing\Support\QuestionMemo`; the tree memo passes its cuts on; `ContainerModel`
  keeps no answers and its re-entry guards are `OpenQuestions` guards, cut for themselves only (2026-11-29); a value is
  stored only when it is not provisional and nothing but its own question was cut beneath it
  (`OpenQuestions::lastStorable()`), a cycle is completed as soon as a member is answered and its cuts are absorbed by
  the frame asking a member, so a warm run computes nothing (`WarmRunCostSpawnTest`, 2026-11-29). Left:
  - the never-stabilising file of a consumer's warm run (one file re-analysed on every warm run at 5447e0f1) did not
    reproduce on the fixtures (`WarmRunCostSpawnTest` re-analyses 0 files on two warm runs, forked and spawned workers,
    before and after the fix); the likeliest value was `LatteRenderFactsValueExtension`'s, computed afresh in the main
    process on every restore while the facts were never stored, and read from the store since; to be confirmed there;
  - the cycle of `AnswerOrderSpawnTest` is real since 2026-11-29: two controls each holding the other as a child read
    the peer's form through `$this['peer']['form']` (typed by the peer's shape; a property `$this->other['form']` is
    not), so the provisional answer of the form asked first (its peer computed with it cut, `count` known) differs from
    the settled one (the peer cut, `count` a control of an open form); the other ways one trace reads another form's
    shape considered: a form a factory service builds read by two controls (one answer, no cycle) and `setDefaults()` of
    another form's values read through `$this['peer']['form']->getValues()` (the same path, not built as a fixture); the settled cycle answers
    are less precise than a fixpoint would be (the peer's own `count` does not depend on the asker), as ruled;
  - the memo rule has an allow-list since 2026-11-29 (`AnswerMemoPropertiesTest`: every empty-initialised private array
    property of the tracing, forms, component-tree and Latte bridge namespaces listed with its justification, a new one
    fails); not a proof: what each entry says was read once, and `TracedFormShapes::$returned` (a side output of the
    trace memo, written whenever the trace runs, outside `QuestionMemo`) is listed as it is, to be checked;
  - `ResolvedAppendStore` stores a resolution by `OpenQuestions::lastStorable()` and keeps for the process one computed
    with no question open;
    `ComponentReadTypeResolver::$fromMixed` (a mark of the PHPStan walk of one file, set and read within it) and the
    parallel build's merge (a worker's results are now its canonical answers only) were read, not tested;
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
  - Since PHPStan 2.4.0 (`TypeCombinator::union()` keeps the later of two types each the other's supertype) the
    library's answer for `$this['form']` wins over phpstan-nette's plain class there, so `handleSubmitted()` reads the
    open shape as the factory does. The snapshot stays as it is (coordinator's decision 2026-12-04: it shows what a user
    with both extensions gets); `InferenceDynamicFormSnapshotTest::testTheLibrarysAnswerAloneDiffersOnlyInTheReadsPhpstanNetteTypes`
    runs the same file with `netteComponentModelDynamicReturnType: false` and pins that the library alone differs only in
    the `getComponent('code')` reads (`IComponent` there, `mixed~null` with phpstan-nette's extension: 8 lines). The two
    findings at line 179 (`Form field extra|lines has no matching property on mapped type DynamicFormDto`) are correct,
    not an artefact of the union: the factory certainly adds the container `extra` (`addContainer()`) and the replicator
    `lines` (`addDynamic()`), `DynamicFormDto` declares only `$title` and `$code`, and the library alone reports both the
    same (the extension off changes no line of `handleSubmitted()`). Before 2.4.0 phpstan-nette's plain class won at
    `$this['form']`, so the rule saw no shape there and was silent.
  - A processor `foreach ($form->getControls() as $control)` with `instanceof` branches reads each control class's own
    values (2026-11-24, [forms.md](forms.md#a-control-the-shape-does-not-know)), and `isFilled()` narrows them. Open:
    a required `TextInput` is not a `string` there — a text control holds any scalar or `Stringable` written to it, and
    `isRequired()` cannot narrow (a validation scope or `setDisabled()` leaves a required control empty in
    `onSuccess`); only the shape knows the control's provenance (`addText()` without a numeric rule or a default). A
    union receiver is not narrowed by `isFilled()` (PHPStan asks a type-specifying extension on one class only), and
    `setDefaultValue()` and a choice control's `setValue()` do not forget a remembered `getValue()` (`BaseControl` is
    not stubbed, `ChoiceControl::setValue()`'s PHPDoc names `BackedEnum`, absent on PHP 7.4).

- **Local shapes** (the local-shapes merge, 2026-11-29):
  - a clone is an object of its own (the core, since orisai/phpstan-trace 0a37355) that the tree does not follow: the
    copy is open. For a forms container that is final: `Nette\Forms\Container::__clone()` throws on every supported
    line ([forms.md](forms.md), `FormCloneVendorTest`), so the code after `clone $form` never runs. The clone itself is
    reported (`FormCloneRule`, 2026-12-04); a control's clone is certain where the method's component trace proves a
    form child attached at the clone, possible otherwise (the proofs left are listed below). A clone of a local, a property of `$this` or a child of either holding a form the trace created ends the
    trace's path (`FormsTraceHooks::throwsAt()`; properties and children since 2026-12-04). A control of a form is
    cloned detached and never reported (coordinator's default 2026-12-04, design-rulings.md). Open: (2) the facts' side
    (`Assumptions::withCall($clone, CallEffect::terminating(NotImplementedException::class))` where the forms rules read
    `flow()`) is not stated, so `ReadPoint` still counts statements after such a clone (vacuous: they never run; the read
    point reads no `flow()` but `returnsIn()`'s stopping points, so stating it there changes nothing it answers today),
    and a clone of a property the path holds no creation in (a prototype assigned in the constructor and cloned in a
    factory the trace starts on its own) stays an open copy; (3) the deep clone
    of a component-model container (children cloned into the copy) once a domain reads a cloned control's children;
    (4) identity models of nette/http's `UrlImmutable::with*()` / `Request::withUrl()` (copies), `Url` (mutable,
    fluent), `Nette\Utils\Html` (fluent `static` setters returning `$this`, `__clone()` deep-cloning its child
    elements) and `Nette\Utils\DateTime` (mutable `modify()`/`set*()` returning `$this`, `modifyClone()` a copy):
    no domain of this library traces such objects (Html appears only as a data getter in `NetteDataGetters`,
    `DateTimeImmutable` only as a control's value type), so none is built;
  - a value read after an explicit `$form->fireEvents()`/`validate()` in the same body is typed as unvalidated: with
    `addFilter(fn (): int => 7)` `$form['x']->getValue()` is `string` while runtime gives `7`. Pre-existing for
    `$form['x']`; a control local now reads the same (`ControlClassValuesRuntimeParityTest`, ignored in
    `tools/phpstan.common.neon`). Owner question;
  - Latte: template variables assigned from such a local (`$this->template->rows = $rows`) take the local's PHPStan type
    at the assignment; no Latte 2/3 fixture pins it;
  - properties and handler parameters holding a container or replicator (`$this->rows = $form->addDynamic(…)`) are not
    answered by the local rule (the property answer is a form's);
  - a local holding a row (`$row = $form['rows'][0]`) keeps PHPStan's offset type (the row shape); the trace's own view
    of a row is not the body's;
  - the variable writes, reads and aliases of the core, the forms rules and the component tree disagree in 14 places
    ([variable-effects-inventory.md](variable-effects-inventory.md)), input for one shared definition in the core.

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
  - *outside adds, the openers of a consumer application*: the three reasons left per presenter pair after the rounds
    of 2026-11-26 go with the call index round of 2026-11-28 (classified from the application's sources, not
    replayed):
    - `$cb(...$args)` with `$args = func_get_args()` in the condition callback of a data grid base control: the
      closure's arguments are untyped parameters, and its body shows no component evidence (`new ReflectionFunction`,
      `Closure::fromCallable()`, `getParameters()`, `getType()`, `Validators::isNumericInt()`, the dynamic call);
    - `$this['baseProfileForm'][$key]->setItems($tmpArr)`: the receiver is the `IComponent` of a computed name;
      outside nette/* and first-party code no file the autoloaders load declares `setItems()` (nette's
      `ChoiceControl`/`MultiChoiceControl` add nothing);
    - `$form->getRenderer()->renderPair(…)`/`renderPairMulti(…)` in form templates: `FormRenderer` declares neither;
      nette's `DefaultFormRenderer` and a first-party renderer are the only declarations.
    Expected: `UserPresenter` `regzecForm` and `emailGroupHistory`, `CommunicationPresenter::emailGroupMailsHistory`
    and `ProjectTestControl::projectFilterForm` (all four final) become certain `noSuchComponent`; the `@layout.latte`
    reads of `menu`, `crumbNavigation` and `projectBar` stay `possiblyNoSuchComponent` on `GuestPresenter` because 50
    renderers extending `BasePresenter` hold them (the renderer join, not the adds), and their tip loses the outside
    adds. To be confirmed by the coordinator's run;
  - *outside adds, not built in the call index round*: the callables that can reach a call of a value with unknown
    arguments (a `$callback(...$x)` whose `$x` is not `func_get_args()`, `call_user_func_array()`), whose arguments
    stay unknown; typing the facts of compiled templates that read no extracted variable — after the call index none
    of the four pairs needs it (the template's reason was the callee), and a fixture of the consumer's shape (`{form}`
    + `renderPair($form['users']->setOption(…))`) was certain before and after on Latte 2 and Latte 3, so no fixture
    pins what it would change; it waits for a reason that needs it;
  - *outside adds, implementations*: a class implementing an interface receiver that inherits the method from an
    ancestor not implementing it (`class Picker extends Vendor\Base implements IComponent`, `Base::setItems()`) is not
    seen; counting every non-final class declaring the method or `__call()` instead would keep such calls reasons on
    the consumer ([design rulings](design-rulings.md#outside-adds-the-call-index-coordinators-defaults-of-2026-11-28-owner-to-confirm));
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

- **Includes, step 2** ([tracing.md](tracing.md#includes), phpstan-spaghetti's `docs/internals/forms-bridge.md`):
  the trace runs a resolved target's top level in the including frame (`Frame::including()`, `_once` path flags, the
  observer's `left()`), and an included file's reads take the join of the traces of its includers through a contract
  naming the bodies that run a file; both wait for the owner's answers to the design's open questions. The exposure
  of step 1 stays the fallback where a target is not run.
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

- **`dumpTrace()`** ([tracing.md](tracing.md#recording-a-trace)):
  - domain-faithful replay: the dump runs its own neutral domain, so a vendor call reads "vendor, not read by the dump"
    and a domain's label, not what the forms trace itself did (its `boundaryCall()` models, the `@form-*` tags, its open
    reasons). Next step: let a domain run its trace of the body with the recorder attached (`TracedFormShapes` would
    build its composer for the owner as `local()` does and call `record()`; the history then rides beside the domain's
    state, e.g. a `PathState` slot for the recorder); needs a small hook in `TracedFormShapes` (hot) and a `PathState`
    field (core);
  - Latte would need a labeller (`setFile()`, template assignments) and, for domain-faithful output, the same replay
    hook in `RenderContextTracer`;
  - a branch join or a loop widening shows only through the events it makes uncertain (`only when …`), not as a line of
    its own; reads of a field holding the object are not events (stores are); a callable value's call
    (`$extend($form)`) reads "runs the callables the trace knows the value to be", as closure bodies have no
    `entered()` (`invokeClosure()`), and the events inside them are listed with `(in …{closure}())`; in a function a
    parameter's object is of unknown origin (`invokeFunction()` binds no parameters).
- **The forked build** (`Tracing\Support\ForkedRunner`, [latte.md](latte.md#template-file-discovery)):
  - the sibling `orisai/phpstan-spaghetti`'s `Summary\WalkRunner` should be replaced by `ForkedRunner` once it moves
    to `phpstan-trace` (same design: queue, results through files, redo in the main process, OPcache off, SIGKILL;
    neutral: jobs are strings, results any serialisable value, the worker count injected);
  - the readers of the read-ahead (Forms registration facts, event appends, ≈3.2 s on the profiling app) still run in
    the main process, overlapped with the read-ahead's workers; splitting them needs `RegistrationIndex` to prime one
    file instead of its universe's prefix, and the first of two files with equal content to be the one recording the
    shared entry's dependencies in every partition;
  - the value dependencies recorded per entry depend on the process's history
    ([phpstan-engine.md](phpstan-engine.md#result-cache)); recording every lookup made while an entry is computed,
    memoised or not, would make them exact and byte-identical across worker counts;
  - `ResolvedAppendStore` stores a stub's path as reflection names it (`…/SourceStubber/../../…` or normalised);
    `realpath`-normalised paths would make its entries byte-identical across processes.
- The Latte domain keeps its own first-party boundary (`Latte\Includes\FirstPartyPaths`); `VendorBoundary::ofPaths()`
  is the same containment for the core.
- The Latte domain does not ask for the `ConvergingState` loop fixpoint and `catch` widening: its observations are
  created per run. A domain state free of run-created objects would let it.
- A project-wide call index: whether an uncalled public method counts in a project
  ([tracing.md](tracing.md#known-limitations)), and the callers of a body for the attachment rule (above).
- Resolved 2026-12-04: `Tracing\Support\PackageType` is PHPStan's `projectType` (no longer the root `composer.json`
  `type`), a PHPStan parameter, so a change reaches PHPStan's result cache key and every store's salt
  (`PhpstanConfigSalt`) as well as the `PhpFactsCache` envelope; pinned by `ComponentAddsTestCodeSpawnTest` (the
  same scratch project analysed warm with `closed` then `open`) and `PhpFactsCacheTest`.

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

- **Unpacked and keyed include arguments** ([latte.md](latte.md#unpacked-and-keyed-arguments)): an unpacked or key
  expression is typed from the includer context's variables and the literals it is written with (2026-12-06); one
  reading anything else (a call, a constant, a property) opens the set although PHPStan's scope at the site may know
  its type (the edge-scope capture could carry it, as it does for named arguments under narrowing). A shape with an
  integer key opens the set for a block too, where it binds an own parameter by position.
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

- **Form macros in replicator rows** ([latte-forms.md](latte-forms.md)):
  - typing inside a dynamic row: `{formContainer rows-{$id}}` keeps `$formContainer` as `Nette\Forms\Container` and
    `{input name}` inside it as `BaseControl`: the typing (`FormMacroTypeResolver`) runs per template node, while the
    row proof of a dynamic segment is the aggregate rule's join of `FormMacroNameCollector`'s data. Typing the row
    needs the segment's type at the container's own node (the helper call `Helpers::formContainer("rows-{$id}")` has
    it) and the lexical path for the nested references;
  - constant members: `{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}` is not resolved; each member could be
    resolved as a literal (own child or row) and the findings joined;
  - the profiling generator writes `{formContainer rows-$id}`, which Latte 3 compiles as a subtraction, so the
    generated rows are not checked on Latte 3 (and the generated templates report `binaryOp.invalid` at level 2 and
    up); `rows-{$id}` checks them on both generations;
  - Latte 2 `{label}` lines: Latte 2's `FormMacros::macroLabel()` writes no `/* line */` comment, so the compiled label
    takes the next macro's line: the typing of `{label x /}` (`controlClassAt()`) and the value checks miss it.

- **Typed template properties** ([latte.md](latte.md#template-properties)):
  - per-action presenter template classes (`formatTemplateClass()` with the action): judge each action's contexts
    against its own class instead of leaving the presenter's template classes to PHPStan;
  - the cases in which the judge gives no answer (PHPStan's `property.uninitialized` stays), decided on the owner's
    principle ("report what is not analysable at its site; check the header of files outside analysed paths"):
    a dynamic template class (already `pairingOpaque`, nothing to add); end contexts (the renderer hands its template to
    code the trace does not read, `$this->vendorHelper->fill($this->template)`; legitimate, listed, no finding); a
    presenter with a per-action template class (above); a presenter whose lifecycle has no traced path (a `run()`
    override, library limit); a renderer rendering no template of its own or without discovery facts; a template class
    another first-party file creates, renders or hands on (`Mailer::send(LooseTemplate $t)` rendering it is the
    parameter contract, owner 2026-11-30); a failing render of a template whose creation the trace did not see or
    whose class is no constant;
    factory state the analysis cannot see (`$user`/`$baseUrl`/`$basePath` without `templateFactoryContainerLoader`, a
    control's `$presenter` not proven attached, a declared type that only maybe accepts the value: `ArticlePresenter
    $presenter` while the creator is a base presenter); `setFile($var)` and `{include $var}` do not stop the judge
    (already `fileDiscoveryOpaque` / `dynamicInclude`);
  - a template FILE outside the analysed paths: an include of it is `orisai.nette.latte.unknownInclude` ("exists but is
    outside the analysed paths") and its header (`{templateType}`, `{varType}`, `{parameters}`) is not read — the edge
    index holds analysed files only. Reading the header of such a target for the include contract needs a compile of
    the file outside the universe;
  - the `addComponent()` attachment (coordinator's default) matches a variable by name within a method or function and
    by line order: a reassignment between the attach and the render, or a closure defined before the attach and run
    after it, is not told apart;
  - a template class configured as the factory's `templateClass` without a container loader (scan of `.neon` files);
  - a template created at a site and stored in a property (`$this->stored = $template`, rendered in another method)
    is an end context: its class is left to PHPStan. Tracing the property within the class (the core's allocations)
    would let the render in the other method count;
  - the reason a template class is left to PHPStan is visible as the note `templatePropertiesNotFollowed` at the site
    for a non-constant class, a stored or escaped template and a per-action presenter (2026-11-30); not for factory
    state (`$presenter` not proven attached, `$user` without the loader), a lifecycle without a traced path or a
    template class another file creates or hands on (the note would stand in another file than the cause the user
    can fix; the user guide lists them);

- **Narrowing store passes** (measured 2026-11-30, [latte.md](latte.md#one-run-capture-lag-and-convergence)): a change
  travels one include per run; the writer now bounds the runs left in its tip. Fewer runs need captures that name what
  they depend on: an argument recorded as "the includer's captured `$e`" (a pass-through) could be resolved by the
  writer itself in one run; a computed one (`$e->getMessage()`) needs the template analysed again, which the finalizer
  cannot do. A block include or a cycle below a changed template leaves the bound unknown.

## Upstream

- A control's clone is certain only where the method's own component trace proves a form attached
  (design-rulings.md, 2026-12-04); proofs the trace has no facts for yet stay possible:
  - a callback other than the clone of the ancestor a forms container's attached handler receives (2026-12-05):
    `$form->monitor(Presenter::class, function () { clone $this->getPresenter(); })` (the trace does not run closures
    handed to `monitor()` with the form attached), a handler that is a method or first-class callable, and a call
    before the clone in the handler; the received ancestor is certain only as the form's parent (`$this['form']` for a
    class `$this` is of), possible through an unknown chain (a form parameter, a form under a child): proving a longer
    chain needs the tree's children between the ancestor and the form at the callback (design-rulings.md);
  - a guard on the attachment of a given form: `if ($form->getParent() === $this) { clone $this; }`, or a presence
    guard of a name added on some paths (`if ($add) { $this['f'] = new Form(); } if (isset($this['f'])) { clone
    $this; }`): the outcome of a branch condition is no fact on the trace's path (`TraceHooks::condition()` decides a
    condition, nothing assumes one; `ScopeFacts::conditionAt()` answers what PHPStan's types decide). Needs a core hook
    handing the domain the outcome a branch is entered on (design-rulings.md, 2026-12-05). A guard reading the child
    through the factory (`isset($this['form'])`, `getComponent('form', false)`) already proves by creation;
  - the life cycle: a signal handler of the form's own child, or a presenter's `render*()` after `{control form}` (no
    order of creation the trace knows);
  - a clone inside another expression (`[clone $this]`: the trace answers before the statement);
  - a parameter or property the method holds no creation in (`function (Holding $c) { $c['form']; clone $c; }`): the
    tree follows only objects the trace created and `$this`;
  - a clone of a value of a final class whose constructor attaches a form is certain only under the narrow proof of
    2026-12-06 (removals by code outside the class assumed absent); a class that is not final, a construction that may
    run the clone or lets the object escape, or any removal in the class's own code keep it possible (design-rulings.md,
    the full version below).

- PHPStan reports `catch.neverThrown` on `try { clone $form; } catch (Nette\NotImplementedException $e)`: nothing
  public lets the library say that a clone of a forms container throws (2.4.0's `CloneHandler` keeps only the cloned
  expression's throw points; `DynamicFunctionThrowTypeExtension` is asked for function calls, which covers PHP 8.5's
  `clone($form, [...])` only and is not built). Upstream wishlist #13 ([phpstan-workarounds.md](phpstan-workarounds.md#upstream-wishlist)).
- The runtime-polyfill ordering fix ([runtime polyfills on PHP 7.4](phpstan-workarounds.md#runtime-polyfills-on-php-74))
  is on the fork branch `result-cache-meta-after-bootstrap`; it is not filed upstream yet.
- The other upstream drafts (`docs/superpowers/prototypes/`, not committed) wait for the owner's decision on filing.

## Read point on the tracing core's facts (2026-11-30)

- Done 2026-12-05: by-reference arguments between an add and the read end the proof where the call may write them, by
  the scope tier of the core's whole-body pass (variable-effects-inventory.md, "By-reference arguments"). Open: the
  switch of `changedBetween()` to `ControlFlow::changedBetween()` (path-sensitive: a write after the read in a loop);
  the scope tier of a trait's method per using class (the core joins the contexts walked so far, so the read point
  takes the syntax tier there); `VisibleAdds` still asks without the scope tier (by-reference arguments not asked).
- Done 2026-12-04: the statements holding a read are the core's `Facts\Structure` (`chainOf()`, `isEarlierSibling()`,
  `closureAround()`), the closures of constant expressions its declarations (variable-effects-inventory.md, "The
  statements holding a node").
- `VisibleAdds::addsIn()`/`root()` still walk the syntax for adds (`calls()` and the assignment effects could give it).
- A `removeComponent()` (or `unset()` of the child) inside a closure that is only created between an add and the read
  ends the proof as if it ran there (`ReadPointClosureCreatedRemoval`, pinned by
  `InferenceReadPointRuleTest::testARemovalInAClosureOnlyCreatedBetweenTheAddAndTheReadEndsTheProof()`): conservative, until the read point tells a closure created from one called — the
  identity step of the read point.

## Closed project: class hierarchy and removal indexes (2026-12-06)

Both need a pre-analysis project-wide index; the design, the sites and the traps are in
[closed-project-audit.md](closed-project-audit.md).

- DONE (1) **The full version of the typed-clone proof** (owner, 2026-12-06: "Let's prefer standard solution,
  collector"): `ComponentRemovalCollector` collects every removal of the analysed files by the classes of its receiver
  and removed child, and `TypedCloneJudgementRule` judges the clone at the end of the run: certain where none may concern
  the class, possible naming the first that may (design-rulings.md, "The full typed-clone proof"). Left open:
  - DECIDED (owner, 2026-12-06) a removal of another, literal name keeps the proof possible: comparing names is "an
    assumption based on a convention that is not enforced, we won't do that";
  - DONE (owner, 2026-12-06) the receivers of a removal follow the rulings on explicit and implicit `mixed`: declared
    `mixed` is data, an untyped value counts in component context or where an analysed call gives its parameter a
    component (`ComponentArgumentCollector`, one hop); the adds still follow call sites only into a constructor's
    parameter — following them into an untyped method parameter for the adds too is OWNER-CONFIRMED 2026-12-06
    ("Yes") and TODO, design and estimate below;
  - a callable array assembled element by element from a method name that is no literal, reflection, `Closure::bind()`
    into the component model's private `$components` where PHPStan types it as an array, and vendor code detaching a
    child of an object handed to it are assumed absent;
  - the scanned set is PHPStan's analysed files; excluded paths are ignored as PHPStan ignores them (owner's ruling of
    2026-12-06; the hierarchy index leaves out what PHPStan excludes from scanning too).
- TODO (2) **"closed project and not extended" as an equivalent of `final`** at the sites the audit lists (the
  typed-clone proof N1, the overridable arm N2, certain adds N3, the `SUBCLASS` reason N4 and the core's `boundByCall()`
  T1 first; N2, N3 and T1 also need the methods each subclass declares): needs a class hierarchy index (the direct
  subclasses of each class over the closed project's files), owned by the tracing core (orisai/phpstan-trace), which
  already wanted it for the side effects of overridable methods in closed projects.

## Adds following call sites into an untyped method parameter (OWNER-CONFIRMED 2026-12-06, TODO)

Stopped after the design: larger than one focused change (estimate 1.5–2 days). The removals follow an untyped
parameter through collected data (`ComponentArgumentCollector` → `ClonedChildren::removals()` at the end of the run);
the adds cannot reuse that as is, because their facts are resolved in the workers and only judged at the end.

- **The fact.** An untyped parameter without component evidence resolves today to "no container" in the worker
  (`['untyped', E]`, E empty, judged by `untypedEvidence()`); its position is not in the origin. Needed: the origin
  carries the method and position (`['untyped', E, method, position]`, a fact format change, store salt bump), and the
  worker's resolution marks the add "fed" (a new index of the Resolved tuple: method lower, position, the declaring
  class's ancestors, as the removals' Fed) instead of dropping it — so the worker filters (`mayGiveReason()`,
  `reachesNoContainer()`) must keep such facts.
- **The judgement.** `ComponentAddsJudgementRule` reads `ComponentArgumentCollector`'s data from the
  `CollectedDataNode` (already collected for the clone rule, no new collector), matches by `argumentKey()` and the
  ancestors as `ComponentRemovals::fed()` does (overrides and interface methods count: the collector records the
  callee a call resolves to, a supertype's method matching the override in the class holding the add), and turns a fed
  add into an add on the given component's classes, converting `Described` ancestors into `ClassProfiles` relatedness;
  the reason names both sites. One hop.
- **The other paths.** The same in the reflection fallback (`RerunValueExtension`) and the syntactic tier
  (`TypedAddsParityTest` must stay at parity), and the interplay with `Instances` (R1/R2: an add on an instance
  given through a parameter).
- **Cost and invalidation.** Collected data is re-read on every run but computed only for re-analysed files, so a warm
  run computes nothing (`WarmRunCostSpawnTest` gains a fed add); a call added in file B giving the parameter a
  component changes the finding in file A re-analysing only B, pinned by a spawn test as `TypedCloneInvalidationTest`.
  No process-global state: the matching runs per judgement over the node.
- **Alternative considered**: extending `passedTo()` (constructor call sites through refs) to methods needs new Ref and
  Passes kinds and method-call resolution without reflection at the end, overrides through profiles — more code and a
  second index for what the collector already has.
- Differential report to write into `docs/internals/` once implemented (the fixtures and the benchmark).

## Type traversals and recursive types (audit of 2026-12-06)

Every method of `src/` walking a type into itself or its values, checked for a recursive type (PHPStan 2.4
`RecursiveType`, `__recursive<…>`/`__recursion<N>`, recursive aliases), whose value methods unfold to the body:

- `ComponentTypes::contains()` (what a collection may hold): a seen-set by cache description and 16 levels, answering
  "may" past the cap — terminates, `ComponentTypesTest::testARecursiveTypeEnds` (leaves with a component and data only).
- `VarTypeExpressionChecker::isValidSuperType()`: `MAX_DEPTH` and an equality stop — terminates.
- `ClassProfiles::atoms()`: recurses only through late-resolvable types and template bounds, never into values —
  terminates.
- `TypeCanonicalizer::canonicalize()`: recurses on union, intersection and `ArrayType` members only; a `RecursiveType`
  is a `CompoundType` without `getTypes()`, returned as is — terminates (structure is finite).
- `FormWriteAccessRule::checkShape()`: recurses on the form shape's containers (finite), the type only read a level per
  container — terminates.
- `ComponentAdds::handedTo()`: one level (an untyped receiver's method's own callees) — terminates;
  `ComponentAdds::typeOfOrigin()` (`dim`, `iter`, `dims`): bounded by the origin's length and a depth, `dims` joined
  at most 8 times until it stops growing (a recursive type's element is itself, so it converges at once) — terminates.
- `AssignedValueTyper::resolve()` (value, key, offset, element sources): a depth and a read set — terminates.
- `TypeTraverser::map()` users (`ScopeValueTyper`, `FieldValues`, `VarTypeExpressionChecker`): PHPStan's traversal
  stays on a recursive type's body — terminates by PHPStan's design.
- Single-level reads (`ComponentRemovalCollector::receiver()`, `ComponentArgumentCollector::elementComponents()`,
  `ChoicePartKeyRule`, `ChoiceItemKeyResolver`, `Lifecycle`, `FormValuesObjectShapeType`) do not recurse.
- `LatteEdgeScopeCollector::describeCapped()`: describes and reads back once (a recursive type's description is
  `__recursive<…>`, pinned by `LatteEdgeScopeCollectorTest`).

## Closed project: the class hierarchy's consumers (2026-12-06)

The core's index and `Finality` (orisai/phpstan-trace `docs/internals/class-hierarchy.md`) and the four combinations
measured in [closed-project-combinations.md](closed-project-combinations.md).

- TODO **N11, N12, N15 conservative**: the forms, tree and Latte traces' `mayOverride()`, `static::` read as the
  lexical class, `FormFactories::overridesPackage()`. Blocked on value dependencies in the persisted stores' envelopes
  (FormShapeCache, the component tree store, the Latte stores), replayed to the file that reads a stored answer; the
  open-project churn on the benchmark is 3 findings (closed-project-combinations.md).
- TODO **`traceAt()` and `construction()` with the scope**: `ComponentExistenceRule` and the cloned-children proof call
  the attachment tracer without a scope, so they keep the optimistic `mayOverride()` of first-party code; passing the
  scope (and recording the dependency) makes them use `Finality` too. Not touched here: the cloned-children proof is
  another branch's.
- TODO **Fold `DeclaredHierarchy` and `SubclassUniverse` into the core's index**: both are collected over the analysed
  set by different flows (collectors, the forms index); a later step once the stores carry dependencies.
- TODO **The constructor of a generated double**: the core records that a counted generated double may skip the
  constructor; no consumer reads it yet (N1 would).
- DECIDED (owner, 2026-12-06: "Agreed"): test doubles count by default (`countTestDoubles: true`), one switch for
  generated and hand-written doubles, no longer experimental (the recommendation in closed-project-combinations.md).
