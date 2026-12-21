# Implementation notes

Rules of the implementation that the code does not show, by namespace of `OriPhpstan\Nette`. Each names the class it
binds. Read the topic docs listed in [README.md](README.md) first; these notes only add what they do not state.

## Component

- `NullComparisonParentVisitor` tags the sides of a null comparison under its own attribute name, not PHP-Parser's
  `parent`, because PHPStan reports a deprecation for `phpParser.nodeConnectingAttribute`.
  (`NullComparisonParentVisitor`)

## Component\Attachment

- The rule and the return-type extension read one implementation of the throwing form of a parent accessor call: two
  copies could disagree, a type saying "never null" beside a rule saying the call may answer null. Anything unreadable
  answers false, the quiet direction for both (no report, the declared nullable type kept). (`ThrowingAccessorCall`)

## Component\Model

- `getComponent($name)` attaches a child only where the child is certainly absent and a `createComponent<Ucname>()`
  factory exists: a child held skips the lazy block, and without the factory `createComponent()` returns null and
  nothing is added. With both, the call returns an attached component or throws, since `createComponent()` throws when a
  factory neither returns nor attaches one. (`ContainerLazyRead::attachesChild()`)
- Whether the receiver holds the child after the read (what `isset($c['x'])` answers, `offsetExists()` being
  `getComponent($name, false) !== null`) is nearly the inverse: a declared factory makes it true, as the read runs it.
  Held before or a factory: true; certainly absent and no factory: false; otherwise maybe. Reasoning "not attached,
  therefore not set" inverts it. (`ContainerLazyRead::holdsChildAfterRead()`)
- `offsetGet()` and `offsetExists()` reach the same lazy path but register nothing in their own bodies, so no
  body-reading consumer asks about them and `ContainerLazyRead` does not answer for them.
- A '-'-joined name is resolved by Nette hop by hop, the lazy block applying to the first segment only: the caller
  splits it (`ComponentPath`) and hands over one segment, and a joined name degrades to UNKNOWN. Whether the delegated
  hop attaches inside that child is the child's question, not the receiver's. (`ContainerLazyRead`)

## Component\Tracing

- A class's component tree answer joins its concrete scanned subclasses only for first-party classes: a vendor class's
  subclasses are not joined, because its answer would then depend on every subclass's declarations.
  (`TracedComponentChildren`)

## Dic\DeadCode

- A constructor/setup usage is emitted against the class the container constructs, never against the class declaring the
  called method: the hierarchy hop (`new Helper` reaching `HelperBase::__construct`) lives in a third file that no
  container byte salts, so resolving it here would cache an ancestor's verdict against a descendant's content. The
  dead-code detector resolves the hop itself from collected class definitions; the only cross-file read left runs along
  the descendant-to-ancestor edge PHPStan already tracks. (`DicUsageProvider`)

## Forms\Analyzer

- A callee body is trusted as "adds nothing" only when it is fully visible: PHPStan's `CleaningParser` (used by
  `PathRoutingParser` for files outside the analysed set) rewrites a method body into synthesised `Expression`
  statements without a source position, so a top-level statement with a negative start position means a rewritten body,
  and an empty statement list counts only when the source between the braces holds nothing but empty statements (`;`).
  The check reads the source rather than trusting the parser wiring, so a wrong parser declines instead of manufacturing
  a shape.
  (`CalleeShapeResolver`)

## Forms\Cache

- `FingerprintValidator` is set on `DependencyRecorder` by a setter, not the constructor: `RegistrationIndex` implements
  it and depends on the cache, which depends on the recorder, so constructor injection would be a cycle.
  (`FingerprintValidator`)

## Forms\Catalog

- The bar for a registered component class is `Nette\ComponentModel\IComponent`, what `Container::addComponent()`
  accepts at runtime; a narrower bar would reject annotations (container, replicator, custom
  `@orisai-nette-form-read-type` classes) the model resolves well. (`ComponentClassName`)
- The `@orisai-nette-form-adds` pattern is anchored to the start of a docblock line (past `/**` or the leading `*`): the
  rule runs over every function of the analysed tree, and an unanchored pattern reads a prose mention of the tag as a
  declaration. It is read in two stages (the whole tail of the line, then `ADDS_OPERANDS`) because one combined pattern
  cannot tell a malformed occurrence, which must be reported, from an absent one. (`ControlAnnotationValueTypeReader`)
- `VendorCatalogFreshness` reads declarations with the tokeniser, not a parser: a docblock, a name and a return type are
  all it needs, and it runs without bootstrapping PHPStan. (`VendorCatalogFreshness`)

## Forms\Component

- The two channels of a component read (`FormShapeProjector::offset()`/`childType()` and the leaf arm of `walk()`) must
  agree on the channel order: the container and slot channels are unioned when both name the leaf, since two branches
  may fill one name with a container in one and a control in the other and either can be attached; the replicator
  channel is in neither union. No real-world site names one child in both channels, so only fixtures pin it:
  `MUnionContainerBranchesResolves.php` (walk) and `CollidingChannelsOffset.php` (projector). (`ContainerModel`)
- Both channels ask `FormShapeProjector::isUsableInnerShape()` before wrapping a container or replicator leaf, so an
  unresolvable multiplier/replicator is `IComponent` on either channel (`ReplicatorNonEnumerableStaysIComponent.php`,
  `ReplicatorUntypedParamStaysIComponent.php`). At the form level the gate keeps an empty open shape from turning
  "nothing was read" into a claim about the fields and the factory-resolved names;
  `TwoHopResolvesThroughDeclaredClasses.php` and `MPropertyFetchReturnResolves.php` break without it. (`ContainerModel`)
- `classHop()` is the walk's own channel: a name no channel of the shape holds is looked up as a
  `createComponent<Name>()` factory and the walk continues into its result (every `$this['xxxForm']`/`$this['grid']` of
  a presenter or control); the projector answers those names with `unknownLeaf()`'s mixed or ErrorType.
  (`ContainerModel`)
- A property root whose type is not a Nette container never reaches the property resolver; the gate is for cost, not
  correctness: the property resolver enumerates every method of the owning class before it can report a miss, and
  non-form properties (`$this->logger`) far outnumber form-held ones. (`ContainerModel`)
- Only rules and type extensions ask the model, so `$scope->getType()` types nodes of the asking position, with two
  exceptions. The receiver of the event a closure is registered on is a node of the method enclosing the closure: the
  closure's scope types it only where it reads no variable but `$this`, since a closure parameter or `use` of the same
  name is another variable (`ContainerModel::enclosingType()`). The receiver of the `getValues()` call a values
  variable was assigned from is typed at the read only where its variable is not rebound between them; a dynamic read
  of the values needs no form at all (`ValuesOrigin::shape()`, `isFormValues()`).
- Narrowing a bare handler-param `$form` to the class it is registered with makes the offset walk reflect the builder's
  add* returns on the constructed class, so nested container, submit and replicator reads at the handler, and same-file
  class-component reads, resolve to their concrete classes. The class is proven scope-free and walk-free, so typing the
  variable never recurses into the walk it enables. The class narrows the scope's own type of the variable (its
  `null`, an `instanceof`), and only where the parameter is the one write reaching the read: a rebound variable keeps
  the scope's type. (`HandlerParamFormTypeResolver`, `ContainerModel::handlerParamType()`)

## Forms\Index

- A hand-over is keyed by the callee's method name and argument position, not its class: the syntactic fold cannot
  resolve the receiver's runtime class, and the coarser key is conservative, since one mutating implementation opens
  every hand-over to that name. (`RegistrationFact::calleeKey()`)
- `RegistrationIndex` folds the config's declared `%paths%`, not PHPStan's CLI-narrowed `%analysedPaths%`: a single-file
  or IDE run must still fold the whole project's registrations. The class is not final because `enumerateUniverse()` is
  the seam a test uses to drive the fold in an explicit order (`FileFinder` always sorts). (`RegistrationIndex`)
- A known limitation of the syntactic fold: trait-use adaptations (`as`/`insteadof`) are not captured, so an aliased
  trait method is re-keyed verbatim. (`RegistrationIndex`)

## Forms\Inference

- PHPStan resolves a variable's carrier (a form's shape) outside `Scope::getType()`, while the analyzer's own
  `getType()` of that variable inside the resolution caches the uncarried type in the scope, so a receiver variable is
  typed from the trace before the scope is asked. (`FormAccessExpressionTypeResolver::receiverType()`)

## Forms\Rule

- `ExistenceCheckHop::declaresComponentFactory()` answers an unreadable class with null, while the walk's own factory
  question answers it TRUE: in the walk TRUE keeps the call descendable and a descent degrades, here TRUE claims a
  constant check. Whichever answer degrades is the safe one, and that depends on the consumer. (`ExistenceCheckHop`)
- `UnannotatedRegistrarRule` consults neither finality nor visibility: a specific form is as often non-final and public
  as a generic adder, so neither separates them. (`UnannotatedRegistrarRule`)
- `ComponentNameRegistrationRule` gates on the method returning an `IComponent`, not on the declaring class: a
  declaring-class gate would restrict it to Nette's own container classes and miss project traits wrapping
  `addContainer()`/`addDynamic()`. (`ComponentNameRegistrationRule`)

## Forms\Shape

- `FormShape::$componentTypePresence` is a map parallel to `componentTypes`, not folded into its entries, so the many
  class-name reads of `componentTypes` (some on hot paths) stay one array lookup. (`FormShape`)

## Forms\Type

- `FormReplicatorType::hasOffsetValueType()` does not apply `ShapePath::isRowKeyType()` for a non-constant
  decimal-int-string offset: with an `ArrayAccess` object receiver core reads this answer only to decide
  `offsetAccess.notFound`, which needs a No, so Yes and Maybe type `$rep[$i] ?? null` and `isset($rep[$i])` the same.
  (`FormReplicatorType`)
- In `FormShapeProjector::offset()` an arm that cannot name a class contributes nothing to the slot/container union
  instead of `mixed`, which would swallow the other arm; an opaque slot beside a container therefore resolves to the
  container's shape. (`FormShapeProjector`)
- An opaque slot (its value type unreadable) still names its component: its class is the `componentTypes` entry
  (`classlessChild()`), never `mixed`, as `ContainerModel`'s leaf arm declines the slot and falls to `componentTypes`
  too. (`FormShapeProjector`)
- `FormValuesObjectShapeType` extends `ObjectShapeType` instead of intersecting `ArrayHash` with an object shape:
  `ArrayHash` is `ArrayAccess<array-key, mixed>`, which widens offset access back to `mixed`.
  (`FormValuesObjectShapeType`)
- A `getValues()` class argument that is a universal crate (`ArrayHash`, `stdClass`) gets the projected shape; a DTO
  keeps its bare class, typed natively, since a projected shape would claim fields the class lacks
  (`FormValuesMappedTypeRule` checks the write side). Both `getValues()` channels
  (`FormGetValuesDynamicReturnTypeExtension`, `FormAccessExpressionTypeResolver`) must ask the one `isUniversalCrate()`.
  (`FormValuesProjector`)
- A values field that may be absent is widened with `null`, not marked optional: an optional object-shape property
  resolves to an error on a direct `->field` read. (`FormValuesProjector`)

## Latte\Bridge

- A render context's site is stored as a plain array: one more nested shape in `ContextShape` makes PHPStan give up on
  the facts' whole array shape. The slot also keeps what the parameter join reads (`passedAt`, `callers`, `generic`),
  which the siteless facts keep too (`LatteRenderFactsValueExtension::sitelessKey()`). (`RenderContextFact`)
- The vendor createTemplate() a component inherits counts as one more control shape (SELF), joined with the observed
  calls rather than preferred over them: a component that also calls `$factory->createTemplate()` somewhere joins to
  OTHER and claims no control. Being a component is no proof of having a control. (`TemplateClassCandidates`)
- The template factory's `$user` and `$httpRequest` are nullable only because nette/security and nette/http are
  optional, so whether an application wires them is read from the container it compiled, never from the constructor. No
  resolver wiring (null, no container) and an empty one (the container wires neither) are different answers: only the
  second proves a dependency absent. These container reads belong in a cache envelope, never a file hash.
  (`TemplateFactoryDefaultResolver`)

## Latte\Bridge\Discovery

- The discovery record source is resolved lazily from the container by its service name: the routing parser holds the
  ref resolver, and building the walk in the constructor would chain reflection, the source locators and
  `defaultAnalysisParser` back into the parser's own construction. (`DiscoveryRefResolver`)
- A signature-level edit of a renderer re-analyses the linked template on the same warm run; a body-only edit reaches it
  one run later, through the store file the writer rewrites. (`DiscoveryRefResolver`)
- Store records exist only for chosen, existing candidates; a missing or unchosen candidate stays in the facts, and the
  missing-template rule reads it from the facts envelope, never from the store. (`DiscoveryRecords`)
- The compile-key salt of the discovery records is per compiled template class, never store-wide: `LatteAnalysisCache`
  persists across runs, and a store-wide salt would make every cached compile result unreachable on any record change.
  Templates without records share one salt, so a store file appearing for a never-linked template does not change its
  compile key. (`DiscoveryStore`)
- Store records are written in a canonical order with duplicates collapsed, so regenerating the store is byte-identical
  whatever the derivation order. (`DiscoveryStore`)
- Native reflection reports a trait method with the using class as its declaring class but the trait's file, so the
  declaring identity of a convention method is re-attributed to the trait by file (the formula configuration names the
  trait). Only the resolved method counts: an overridden ancestor body never contributes. (`DiscoveryResolver`)
- The discovery build is never seeded from the store's own `linkedClasses()`: reading the previous run's index back
  would make a run depend on the artifact of the previous one. (`PreAnalysisIndexBuilder`)
- The build applies `excludePaths` to the templates itself rather than inside `LatteUniverse`: that service also tells
  `TemplateEdgeIndex` and `ContextResolver` which templates exist as include targets, and an analysed template including
  an excluded one must keep resolving it. (`PreAnalysisIndexBuilder`)

## Latte\Bridge\Pairing

- Pairing verdicts are recomputed every run and never persisted: they reflect over the candidates' class hierarchies,
  files outside the walk's read set that no envelope validates. (`PairingJudge`)

## Latte\Bridge\Tracing

- `TemplateRecognizer::isTrustedTemplateReturningCall()` is the one trust check every receiver-filtered domain
  (assignments, setFile, render) uses as is: no caller may widen it, only `isTemplateOrigin()` may grow. An entry class
  whose own createTemplate()/getTemplate() returns a non-template is rejected like an unrelated service.
  (`TemplateRecognizer`)
- `ScopeValueTyper::describe()`: `static`/`$this` become their class, a template type its bound, a late-resolvable type
  is resolved; an error, never, a callable without a signature or a `Closure` object become mixed (a missing type in the
  template's own declarations); a subtracted type or internal marker becomes mixed. The explicit never sealing an array
  shape must stay, or the shape reads back unsealed. (`ScopeValueTyper`)
- `ScopeValueTyper::answersHere()`: a pass that consulted a question cut where it ran is kept only where the same
  questions are cut, within one generation of the open questions, and never stored. (`ScopeValueTyper`)
- `TemplateEffects::adopted()`: what the path registered on the replaced own template before the store stays, as the
  property's reads always answered the renderer's template. (`TemplateEffects`)
- `TemplateRecognizer::setFileTarget` convention branch: it deliberately does not reuse `isTemplateOrigin()` or the
  receiver-type filter; it asks whether the argument is a self-derived call, not whether the receiver is a template.
  (`TemplateRecognizer`)

## Latte\Cache

- `LatteCodeVersion::SALTED_PACKAGES` lists every source area the Latte code can load (pinned by
  `CodeVersionSaltReachTest`); an area left out keeps serving cache entries its own fixes never invalidate. A consumer
  outside Latte writing entries of its own salts their keys itself. The shape family joins the version because the
  cached shapes are the family's (line marker, forms bridge, eliminator patterns). (`LatteCodeVersion`)

## Latte\Customs

- A `{templateType}` per-template entry carries whether the method is static: `FilterRewriter` dispatches an instance
  entry through `Helpers::templateTypeInstance($class)->method()`, which on a static method trips PHPStan's
  `staticMethod.dynamicCall`, so a static entry dispatches as a plain `Class::method()` call like a base-table entry.
  (`TemplateTypeCustoms`)

## Latte\DeadCode

- `TemplateUsageProvider` counts no write for `DefaultTemplate::add()`: it throws for a declared property, so it never
  writes one. (`TemplateUsageProvider`)

## Latte\Declarations

- `PropertyTypeResolver::resolveAllPublic()` is the one reflection walk of a `{templateType}` class for every consumer
  (`DeclaredVarsResolver`, `DeclarationConsistencyChecker`), so they cannot drift on which properties count or how a
  type resolves. (`PropertyTypeResolver`)

## Latte\Includes

- `DeclarationScanner` (mid-file `{varType}` placement) and `TemplateFactExtractor` (`blockDeclaredVars`) share one
  body-depth tracker with one name gate (an anonymous or `$`-named block/define gets no frame, as in
  `TemplateFactExtractor`'s block/define names), because two separate copies drift: a `{varType}` in an anonymous block
  was then checked by neither. (`BlockBodyTracker`)
- The edge fingerprint takes only the file's own outgoing sites, never incoming edges, so a neighbour's edit never moves
  it. It folds in `topLevelVars`/`topLevelDefaults` because a layout target reads the includer's top-level vars and an
  includer reads a target's defaults, neither of which is an outgoing site; without them a body-only `{var}`/`{default}`
  edit leaves the exported nodes unchanged and dependents stale. (`EdgeFingerprint`)
- The fingerprint folds in the file's own slice hash so a stale slice hash does not survive an already-scheduled
  reparse; the store-only path (a slice written while the file's bytes are unchanged) propagates through
  `LatteRoutingParser::emitSliceRefs()`, since PHPStan reparses a file only when its own content hash changed.
  (`EdgeFingerprint`)
- `ContextResolver::buildEdgeContext()` and `IncludeContractChecker::checkDeclaredVar()` take an edge's provided scope
  from `EdgeScope::resolve()` only, then `CapturedOverlay`, then their own declared-target overlay (which wins per
  variable, so a capture never overrides a declaration); a second computation drifts into false or missed
  `includeMissingVariable`/`includeTypeMismatch`. `ContextResolver::edgeProvenance()` asks `EdgeScope::isLayoutTag()`
  for the same reason. (`EdgeScope`, `CapturedOverlay`)
- The overlay never adds a name the edge does not provide, so a store entry capturing a since-removed variable stays
  inert; `getSlice()`'s `$declaredNames` strips names the target declares
  (`DeclarationInjector::capturedBlockArgTypes()` passes the block-body `{varType}`s) against a slice captured before
  the declaration existed. (`CapturedOverlay`)
- A capture spells a class as PHPStan describes it, an edge as its producer wrote it (`FactoryProvidedVars` leads with a
  backslash); an equal-modulo-backslash capture keeps the edge's spelling so the context's hash holds (a duplicate
  context would reach every layout the target extends), yet still counts as captured, which keeps an observed renderer
  identity through `ContextResolver::buildEdgeContext()`'s factory-value drop. (`CapturedOverlay`)
- `LatteRoutingParser` emits a `Helpers::analyzed(\LatteSlice_…::class)` reference only after
  `SiteScopeStore::hasSlice()`: a reference to a slice class whose file does not exist is a `class.notFound` error.
  (`SiteScopeStore`, `LatteRoutingParser`)
- With narrowing off, `LatteRoutingParser` passes `SiteScopeStore::emptySliceHash()` to the edge fingerprint instead of
  asking the store, so the fingerprint never depends on whether a store directory exists. (`SiteScopeStore`)
- Known limitation: two sites with the same includer, line, target and context (two identical `{include}` tags on one
  line) share a store key; the last capture overlays both edges, so one edge's argument types can reach the other's
  overlay. (`SiteScopeStore::key()`)
- An include edge drops the inherited factory `$control`/`$presenter` (they name the includer's renderer, not the
  target's): kept, a shared partial would get one context per includer class, multiplying its findings and baseline
  counts; the target's own discovery records give it these variables, and a partial without records reports
  `variable.undefined` for `$presenter`, a known false positive. A site passing `$control` explicitly keeps it. They are
  dropped before the captured overlay so a capture cannot carry the includer's identity back (an included partial that
  is also an auto-layout extender would hand every layout one more context per renderer).
  (`ContextResolver::buildEdgeContext()`)
- An edge also drops the variables the includer's renderers assign (unless passed explicitly): the target joins its
  renderers' variables over every way it is rendered (`RendererVariables`), while carried per includer they would look
  certain on one includer's way and split the contexts per includer. (`ContextResolver::buildEdgeContext()`)
- A context resolution that cut an edge (cycle or `DEPTH_CAP`) depends on the DFS entry point and is never memoised;
  depth-cap cuts are kept apart from cycle cuts so `orisai.nette.latte.includeCycle` does not depend on worker traversal
  order. (`ContextResolver`)
- A block include with a positional argument, or an unpacked literal array with an item without a key or with an
  integer key, drops the block's own params from its contract: params bind by position (`BlockDispatchEliminator`),
  `ArgTyper::typeArgs()` sees only named arguments (such an item names no variable), and trusting a same-named ambient value
  would report a variable the block never receives that way. The drop runs after merging the body `{varType}`s, which
  would re-add an untyped param that has one. (`IncludeContractChecker::blockContract()`)
- A block with at least one own param does not extract the other named arguments (`BlockMacros::extractMethod`, pinned
  by `CrossFileScopeParityTest`), so a named argument matching none of its params does not count as provided; the
  ambient value of that name still does. `EdgeScope` stays param-unaware: this restriction is applied in
  `IncludeContractChecker::checkDeclaredVar()` only, as `ContextResolver` never sees block-target sites.
  (`IncludeContractChecker`)
- The captured overlay only narrows a provided type, so the definite-no mismatch check can only gain mismatches through
  it, never lose a real one or invent one. (`IncludeContractChecker::checkDeclaredVar()`)
- `TemplateTypeChecker`, `RenderTimeCustoms` and `RendererVariables` resolve the discovery record source, the pairing
  judge and the reflection provider lazily by service name: the routing parser holds them, so resolving those in the
  constructor would chain reflection provider -> source locators -> analysis parser back into the parser's own
  construction. (`TemplateTypeChecker`)
- The orphan check's liveness roots are every existing candidate of every linked renderer, not only the store's chosen
  one: a control whose `render()` and `renderTable()` each set their own file reaches both.
  (`TemplateTypeChecker::renderedByFacts()`)
- A call site setting a control's template file name (usually from outside the class, e.g. a presenter's component
  factory) rewrites the basename of the class's default-named convention candidate; the result is a liveness root only,
  never a discovery record: an over-approximated root can only silence an orphan finding, while a record feeds
  chosen-selection, pairing and `templateMissing`, which need the opposite bias. The shared-fallback formula's fixed
  second candidate is not rewritten. (`TemplateTypeChecker::conventionNameRoots()`)
- Factory variables are not gated on the template-class creation channel: `TemplateClassFact::CHANNEL_NEW` is recorded
  both for `return new X` and for a trusted factory call inside a `createTemplate()` override, so refusing them there
  would report factory-created templates' variables undefined; manual construction is handled by `certaintyOf()`
  requiring a non-null default. (`FactoryProvidedVars`)
- Only public properties count although the vendor checks `property_exists()`: `Template::getParameters()` exports
  public properties only, and the factory's write would fail on a non-public one. (`FactoryProvidedVars`)
- `?User`/`?IRequest` on the factory constructor are nullable because the integrations are optional, so whether the
  value can be null is read from the compiled container's wiring, not the signature; without a container read it is
  MAYBE. (`FactoryProvidedVars::certaintyOf()`)
- A possibly written untyped property is typed nullable, not marked possibly undefined: the runtime exports its implicit
  null, and it is the only encoding that silences `variable.undefined` without making `isset()` always true.
  (`FactoryProvidedVars::typesFor()`)
- The template class list is kept even when the renderers' intersection is empty, so a property added to one of them
  still reanalyses the template through the ref. (`FactoryProvidedVars::resolve()`)
- The opaque and dynamic-primary clauses of `templateClassFor()` overlap on every renderer the walk reaches (it never
  records a class name reflection cannot resolve), so only their pair has a discriminating fixture; they stay separate
  because only the opaque clause survives a channel that starts recording unresolved names.
  (`FactoryProvidedVars::templateClassFor()`)
- A `$template` declaration strictly wider than the class Nette creates is satisfied by it, so the created class's
  properties are read; a declaration the created class does not satisfy is a real override and stands.
  (`FactoryProvidedVars::templateClassFor()`)
- The wired object's class refines a declared `@var` only where the declaration admits it; overruling a template class's
  own declared type on a container read is not claimed. (`FactoryProvidedVars::typeOf()`)
- On 3.1 a value that does not fit the property is a fatal write, so the template never renders and claiming nothing is
  equally right as on 3.2's TypeError skip. (`FactoryProvidedVars::writtenValueFits()`)
- An uninitialized `#[TemplateVariable]` property is claimed present: initialization is runtime state. Non-public ones
  throw in the vendor, static ones are not readable off `$this`. (`FactoryProvidedVars::templateVariablesOf()`)

## Latte\Postprocess

- Filter and function diagnostics of a generated source surface only on its first parse in a process: `CachedParser`
  hands back the already rewritten shared nodes for byte-identical source. (`AnalysisPipeline`)
- The filter and function tables are harvested on first use, not in the constructor: the pipeline is a dependency of
  `LatteRoutingParser` and is built on every run, Latte analysis enabled or not, and the harvest loads the container and
  creates the engine. (`AnalysisPipeline`)
- The untyped own params of a block take the union of the captures at its anchored dispatch sites; a block-to-block or
  imported-block dispatch gets no anchor, so it contributes nothing. (`DeclarationInjector`)
- The explicit include arguments of a param-less block are typed by `ArgTyper` from the site, not from the narrowing
  store: no anchor is written for them, so they never change the committed store. (`DeclarationInjector`)
- Narrowing-store keys name a context by its canonical hash, never by its clone index; `ContextResolver` must derive the
  identical hash for an identical context, or a capture resolves against the wrong context. (`EdgeAnchorInjector`)
- An imported-block anchor unions the declared names of every reachable origin of an ambiguous block name instead of
  skipping it: excluding too much from a manifest is safe, while the contract check must stay single-origin.
  (`EdgeAnchorInjector`)

## Latte\Reflection

- `LatteTemplateSourceLocator::fileFor()` re-reads the store files on a miss, since they are written while the run is
  under way and a forked worker inherits the memo; that helps only a name first asked after the write, as an earlier
  miss is memoised by PHPStan's `MemoizingReflector` and inherited by forks too. (`LatteTemplateSourceLocator`)

## Latte\Rule

- `LatteConventionNameCollector` emits the raw (receiver class, name) pair and stays file-local: whether the class has a
  convention candidate is decided in `TemplateTypeChecker::conventionNameRoots()`, as anything derived from the class's
  facts would be a global read frozen into per-file collected data. (`LatteConventionNameCollector`)
- A setView()/changeAction() inherited from an ancestor is reported by `LatteDiscoveryRule` at the ancestor's line
  number in the analysed file: `MutationFact` carries no site file (unlike `SetFileFact`); closing it needs the site
  file on the fact. (`LatteDiscoveryRule`)
- `LatteTemplateTypeDeclarationCollector` re-reads and re-scans the template source instead of reusing
  `LatteRoutingParser`'s memo: reaching the memo means reaching `defaultAnalysisParser!` (a DI cycle) and assuming the
  parser ran first for the file; the scan is a cheap string pass. (`LatteTemplateTypeDeclarationCollector`)
- `VarTypeExpressionChecker` stays apart from `DeclarationConsistencyChecker`: that one compares two declared type
  strings without a scope, this one needs the inferred type of an expression, which only a registered rule receives.
  (`VarTypeExpressionChecker`)

## Latte\Version\Latte2

- A part suffix of `{input x:part}` is split off the result of `MacroTokens::fetchWord()`, which keeps `:` and what
  follows in one word: `fetchWords()`, the vendor's own split, is deprecated and `TokenIterator::joinUntil()` internal.
  (`FormSiteScanner`)
- A harvested macro set is installed fresh by `X::install($compiler)`, never reused: a `MacroSet` builds its `PhpWriter`
  from the compiler it was constructed with, so a reused one would carry the harvest-time compiler's filters, functions
  and policy into every compile. (`LatteCompiler`)
- `LatteCompiler` keeps `Compiler::$functions` at the stock functions, so custom functions compile as literal function
  calls `FilterRewriter` rewrites: registering them would turn on the vendor's compile-time case-mismatch warning for
  each, which `CaseMismatchScanner` already covers for every name. (`FilterRewriter`, `CaseMismatchScanner`)

## LatteForms

- Absence and mismatch of a form macro reference are mutually exclusive (`MacroVerdict::of()`): a name reported absent
  resolves to no component on any form, so a line is never reported twice. A mismatch is certain only when it is the
  same mismatch on every linked renderer's form; a name that is a container on one and a control on another is a shared
  partial, like a single present answer for absence. (`MacroVerdict`)

## NetteTracing

- `mayOverride()` is asked for the code of the trace's entry class (a free trace's: the receiver's), so a stored answer
  is the same whichever file asks it; the value dependencies of the answers and the tips of those widened are kept.
  (`HierarchyOverrides`)
