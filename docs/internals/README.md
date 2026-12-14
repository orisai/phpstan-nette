Maintainer documentation; the user-facing guide is ../README.md.

# Internals

## Index

Architecture, invariants, cache design, test layout and known limitations, for someone changing the code.

- [design-rulings.md](design-rulings.md) – the owner's binding decisions on soundness, tracing, findings and
  acceptance; read first
- [forms.md](forms.md) – form and component shape inference, the shape store and result-cache dependencies
- [component.md](component.md) – component attachment and the `orisai.nette.component.*` rules
- [dic.md](dic.md) – DI container analysis: registry, receiver classes, rules, type inference, dead-code usage
- [latte.md](latte.md) – Latte template analysis: compile pipeline, cross-file model, narrowing, customs, discovery
- [tracing.md](tracing.md) – path tracing: method summaries, call resolution, the vendor boundary, composing paths,
  the Nette lifecycle, the Latte render contexts
- [latte-versions.md](latte-versions.md) – Latte 2/3 version seam, shape families, the Latte 3 compile, the upstream
  template corpus
- [latte-forms.md](latte-forms.md) – the bridge checking form control names in templates
- [supported-versions.md](supported-versions.md) – the newest release of every modelled package checked, per line, the
  guard failing on a newer one, the review procedure and its findings
- [phpstan-workarounds.md](phpstan-workarounds.md) – workarounds of PHPStan limitations and the upstream wishlist
- [phpstan-engine.md](phpstan-engine.md) – PHPStan engine behaviour the code relies on: foreign ASTs, the result cache,
  rule and extension dispatch
- [invalidation.md](invalidation.md) – keeping a warm run equal to a cold one: the defect class, where an input goes,
  the scenario template
- [object-identity.md](object-identity.md) – every `spl_object_id()` of the extension and what keeps its object alive;
  the rules and patterns are the core's [object identity guide](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/object-identity.md)
- [testing.md](testing.md) – fixtures, shape snapshots, traps of PHPStan's test harnesses, coverage of the spawned
  analyses, the coding standard
- [performance.md](performance.md) – measuring and profiling without fooling yourself, debugging a segfault
- [profile-2026-11-27.md](profile-2026-11-27.md) – where the time of a first, cold and warm run goes on a generated
  application, and the ranked avoidable work
- [gates.md](gates.md) – `make gates`: every CI check run on the committed code and recorded per tree, for a reviewer
- [lsp-violations.md](lsp-violations.md) – the open-project answers a legal subclass may break, documented by the
  owner's principle of 2026-12-13 instead of fixed
- [follow-ups.md](follow-ups.md) – open work
- [variable-effects-inventory.md](variable-effects-inventory.md) – how the core, the forms rules and the component tree
  treat variable writes, reads and aliases today, and where they disagree (input for a shared definition)

The [library-wide notes](#library-wide-notes) below cover the architecture, the configuration guard, result-cache
dependency tracking, test layout, dependency profiles, static analysis and running the gates.

## Architecture

The areas are namespaces under `OriPhpstan\Nette` (`src/<Area>/`). The directions follow the owner's
[architecture rulings](design-rulings.md#architecture); the phpat rules in `tests/Architecture/LayeringTest.php` pin
every one of them ([testing.md](testing.md#architecture-rules)).

| Area | May depend on | Never on |
|---|---|---|
| `Tracing` (core) | itself, PHPStan, PhpParser, PHP | any area |
| `NetteTracing` | `Tracing`, `Component\Model`, `Component\Shape` | any other area (an `EventHandlerSource` is how another area adds handlers), the rest of `Component` |
| `Support` | – | any area |
| `Configuration` (base) | – | any area, `Support` included |
| `Component` | `Configuration`, `Support`; `Component\Tracing` also `Tracing`, `NetteTracing` | `Forms`, `Latte`, `LatteForms`, `LatteComponent`, `Dic`; outside `Component\Tracing` the tracing; `Component\Tracing\Events` (the handlers other classes append) the rest of `Component\Tracing`; `Component\Adds` (the adds first-party code makes) `Component\Tracing` |
| `Dic` | `Configuration`, `Support` | `Component`, `Forms`, `Latte`, `LatteForms`, `LatteComponent`, the tracing |
| `Forms` | `Component`, `Configuration`, `Support`; `Forms\Tracing` (the forms domain) also `Tracing`, `NetteTracing` | `Latte`, `LatteForms`, `LatteComponent`, `Dic`, `Component\Tracing`, `Component\Tree` (it plugs into component types through `Component\Type`); outside `Forms\Tracing` the tracing and `Forms\Tracing` itself (its answers are `Forms\Shapes`) |
| `Latte` | `Tracing`, `NetteTracing`, `Component\Shape`, `Configuration`, `Support` | `Forms`, `LatteForms`, `LatteComponent`, `Dic`, the rest of `Component` |
| `LatteForms` (bridge) | the extension points of `Latte` and `Forms`, `Component\Shape`, `Configuration`, `Support` | `Dic`, the tracing, `LatteComponent`, any other class of `Latte` or `Forms` |
| `LatteComponent` (bridge) | the extension points of `Latte` (`FactoryProvidedVars`, `LatteUniverse`, `TemplatePath`, `Helpers`), the answers of `Component` (`Component\Tree`, `Component\Shape`, `Component\Type`), `Configuration`, `Support` | `Dic`, `DicTracing`, `Forms`, `LatteForms`, the tracing, the rest of `Component` and `Latte`; nothing depends on it |
| `DicTracing` (bridge) | `Dic`, `NetteTracing`, `Tracing`, `Support` | `Component`, `Configuration`, `Forms`, `Latte`, `LatteForms`, `LatteComponent`; nothing depends on it but the configuration wiring it as an `EventHandlerSource` |

- What Forms and Latte share with components lives in `Component\Shape`: `Certainty` and the name syntax of
  `ComponentPath` ([component.md](component.md)). The vendor facts of nette/component-model (`Component\Model`:
  the lazy read, the attachment transitions) depend on `Component\Shape` only, so the Nette tracing's component
  tree reads them without reaching a component feature.
- The bridge's extension points — the classes of Latte and Forms it may name — are listed in
  [latte-forms.md](latte-forms.md#for-maintainers). The form-macro sites it reads (`Latte\Forms`) are extracted by
  the Latte version adapters and read by no other Latte class ([follow-ups](follow-ups.md#architecture)).
- The component–Latte bridge (`LatteComponent`, ruling 2026-11-23) types and judges a template's reads of its
  renderer's children per renderer ([component.md](component.md#reads-in-templates)): it reads the renderers' classes
  Latte resolves for a template and asks the component area's answers (`Component\Tree\ComponentChildren`,
  `ChildExistence`), as the Latte–Forms bridge reads Latte's discovery and the Forms shapes.
- Each area contributes its own configuration checks to the base (see [configuration guard](#configuration-guard)).
- No library class depends on `Tests\`.

## Library-wide notes

The notes below concern every area.

### Configuration

`extension.neon` declares only the loose `orisai: arrayOf(array(), string())` schema every orisai extension shares, so
PHPStan does not check the `orisai.nette` subtree. `Configuration` (`src/Configuration/`, service
`orisai.nette.configuration`) validates it against the strict schema in `Configuration::schema()` with nette/schema, the
same way PHPStan validates `parametersSchema`. Services read options through it
(`@orisai.nette.configuration::get(latte.enabled)`), never through `%orisai.nette.…%`, so the first service built rejects
an invalid subtree before any value is used. Defaults stay in the `parameters:` blocks of `config/*.neon`.

### Configuration guard

`ConfigurationGuard` (`src/Configuration/`, service `orisai.nette.configurationGuard`) runs the cross-field checks the
schema cannot express; the user guide lists their messages. The base knows no area: each area contributes its checks as a
`ConfigurationCheck` service tagged `orisai.nette.configurationCheck`, and the guard runs them
in definition order — `FormsConfigurationCheck` (catalog classes and their methods), `DicConfigurationCheck` (the
container loader), `LatteConfigurationCheck` (the file extension, narrowing, the Latte version rows, the loaders, the
discovery formulas). The guard is also the one place services ask whether an area is on (`isFormsEnabled()`,
`isLatteDiscoveryEnabled()`, `isBridgeEnabled()`, …), so a new switch belongs there rather than in a service argument.

- `validate()` runs in rule constructors (`ConfigurationGuardRule` exists only for that). PHPStan builds rules when
  analysis starts, so an invalid config surfaces as an internal error on the first analysed file — and a run answered
  entirely from the result cache does not re-check.
- Type extensions validate on **first use**, after their node-kind filter, never in the constructor. PHPStan builds
  them in the stub-validator container too, before the analysed classes exist, where a catalog class check would fail
  spuriously. `validate()` may still throw inside that container for a future stub expression that passes a node
  filter; if a stub ever trips it, move the call further behind the filter.
- Collectors take the guard but do not validate: they are built before rules, and the guard rule reports.
- The Latte version rows (a supported `latte/latte` line, then the nette/forms and nette/application releases Latte 3
  and 3.1 need) run only with `orisai.nette.latte.enabled` on and read the installed versions through
  `ProjectInstalledVersions` (service `orisai.trace.installedVersions`), which tests override with
  `ProjectInstalledVersions::fromRawData()`; `TestGuard` builds a guard with the three area checks.
- The routing parser and the template source locator take plain `orisai.nette.latte.*` options instead of the guard.
  Injecting the guard there created a DI cycle through the reflection provider.

### Result-cache dependency tracking

No area discards PHPStan's whole result cache. Each consumer declares what the analysed file read besides its own code
through PHPStan's `DependencyTracker` (the scope rules, collectors and type extensions receive), and a
`ResultCacheValueExtension` (tag `phpstan.resultCacheValueExtension`) values each key so that only the files whose
recorded value moved are analysed again:

| Former whole-cache input | Now | Value extension / key |
|---|---|---|
| DI: compiled container files by profile (`ContainerResultCacheMetaExtension`) | per question | `ContainerValueExtension`, one key per registry query and its arguments, valued by the answer |
| DI dead code: the classes the containers construct | per class | `DicUsageValueExtension`, the called method names |
| Forms: `FormFactSalt` over the form-fact-bearing subset | per shape source | `FormsValueExtension` `source`: the normalised token digest of every file a shape read (`DependencyRecorder::track()`) |
| Forms: contributor sets of the external component mutations and of an abstract owner's subclasses | per key | `FormsValueExtension` `contributors`: `RegistrationIndex::fingerprint()` |
| Forms: `CatalogIdentity` | per shape source | the catalog class files, recorded by `ControlAnnotationValueTypeReader` |
| Latte: edge topology | per connected component | `LatteTemplateValueExtension` `neighbourhood`: `TemplateNeighbourhood::digest()` |
| Latte: discovery store template set / content | per connected component | the same digest folds every member's records, discovery edges and auto-layout ancestors |
| Latte: harvest salt | every template | `LatteTemplateValueExtension` `harvest` |
| Latte: template factory default and wiring | every template | `LatteTemplateValueExtension` `templateFactory` |
| (none: PHP-side render facts were never tracked) | per class | `LatteRenderFactsValueExtension`, `PhpRenderFacts::getCanonicalHash()`; templates track the facts without sites, render-time filters included |
| (none: narrowing slices outside `%paths%` were never tracked) | per template | file dependencies on the template's own slice and the slices of every transitive includer (`LatteDependencyRule`) |
| (none: include arguments past the first hop were never tracked) | per template | file dependencies on every transitive includer (`LatteDependencyRule`) |
| (none: the template hosting the harvest problems was never tracked) | per template | `LatteTemplateValueExtension` `harvestHost` |

`LatteResultCacheMeta` is still a `ResultCacheMetaExtension`, deprecated: `ResultCacheManager::restore()` calls it in the
coordinator before any file is parsed, the one moment the discovery store can be built (`PreAnalysisIndexBuilder`), and
PHPStan (2.4 too) has no other pre-analysis hook. Its hash is a constant, so it never discards the cache.

Every `Rule<CollectedDataNode>` of the library (`LatteTemplateGraphRule`, `LatteFormsRule`, `LatteSiteScopeWriterRule`)
reads stores, indexes or files besides its collected data, and the writer writes the narrowing
store. Each tracks `RerunValueExtension` (a value no two runs share), so `reuseCollectedDataRuleErrors` never replays
their errors or skips the writer.

Value extensions are asked for their values in the coordinator before bootstrap files run and in the workers while a
file is analysed; both must answer alike, or the file is analysed on every run. A value read off a service a container
loader creates is the trap: its classes may be loadable only through a bootstrap-registered autoloader, so the
readers of the loaders (`TemplateFactoryDefaultResolver`, `DiscoveryResolver`, `EngineSource`, the DI
`MultiContainerRegistry`) and the Forms configuration check of the catalog classes run `%bootstrapFiles%`
first (`BootstrapFilesLoader`, service `orisai.trace.bootstrapFilesLoader`). Without it a container class only
the bootstrap autoloader loads made every DI answer `unavailable:*` in the coordinator, and such a catalog class failed
the guard there, which fails a run with spawned workers outright. Forked workers inherit what the coordinator memoised and hide such a disagreement —
they then analyse with the coordinator's answer instead — so the spawn test of it (`BootstrapDependentWarmRunTest`)
spawns its workers (`InvalidationScenario::spawnWorkers()`; `singleProcess()` runs PHPStan's debug mode, its only
in-process analysis, for the other side of such a comparison). Spawn tests record which files a warm run analysed
(`AnalysedFileLog`, `AnalysisRun::getAnalysedFiles()`, the `reanalysed` step key of the invalidation matrices).

A persisted answer is only as fresh as what it records. Besides the files it read, two kinds of input reflect in no
file content and are recorded explicitly: a class an answer found **missing** (the Forms shape store keeps it as a
dependency `DependencyRecorder::recordAbsentClass()` re-checks and hands PHPStan as `trackClassDependency()`, the
`PhpFactsCache` envelope keeps the names `AbsentClassLog` collected from the render walk), and what an expression the
scope types means in other files (`ExpressionDependencies`, below in [forms.md](forms.md#phpstans-result-cache)).
Deleting `resultCache.php` alone does not show a stale persisted answer, so an invalidation test states the settled
error set and does not rely on cold == warm.

### Edit and invalidation matrix

Every row is a kind of input a finding depends on, every column an edit of it; a cell names the test pinning that a
warm run after the edit settles on the stated findings and on what a cold run reports (the matrix harnesses
`LatteInvalidationMatrixCase`, `FormsInvalidationMatrixCase`, `DicInvalidationMatrixCase`, most steps also stating the
re-analysed files). Latte tests are in `tests/Integration/Latte/Invalidation/` unless prefixed, Forms tests in
`tests/Integration/Forms/Invalidation/` (`Forms/`), DI tests in `tests/Integration/Dic/Invalidation/` (`Dic/`),
`Integration/` is `tests/Integration/Latte/Integration/`. *latte2*: the test runs on the Latte 2 profiles only.

| Kind | Side | Added | Removed | Changed |
|---|---|---|---|---|
| `{templateType}` | latte | – | `DeclarationInvalidationTest::testTemplateTypeChangedRemovedAndRestored` | same; `SignatureLevelInvalidationTest::testTemplateTypeDeclarationMovedToAnotherLine` (latte2) |
| `{varType}`, `{var}` | latte | `Integration/ResultCacheInvalidationTest` (latte2, no cold run) | `DeclarationInvalidationTest::testVarAndVarTypeEditedRemovedInTheTemplate` | same |
| `{parameters}` of an include target | latte | `DeclarationInvalidationTest::testIncludeTargetParametersRetypedRemovedAndRestored` | same | same |
| `{default}` | latte | spawn-pinned on its own line (`Integration/RendererVariablesSpawnTest::testDefaultReportsOnItsOwnLine`); edits ride the `{var}` row | | |
| `{ifset #block}` guard of an include | latte | spawn-pinned (`Integration/RendererVariablesSpawnTest::testABlockExistenceCheckGuardsTheInclude`); the guard is the template's own compiled code, so an edit is the file's own reanalysis | same | same |
| bare-engine render, a call's arguments for render parameters | php | spawn-pinned (`::testATemplateRenderedThroughABareEngineGetsNoFactoryVariables`, `::testRenderParametersBoundFromTheCallsOfAMethod`); both ride the renderer's facts (`RenderContextFact::isEngine()`, the bound parameters read in the renderer's own files), the `RendererEditInvalidationTest` rows | same | same |
| template class property | php | `SignatureLevelInvalidationTest::testPropertyRemovedAndAddedBack` (latte2) | same | `::testDocblockTypeAnnotationChanged` (latte2) |
| template class pairing (`formatTemplateClass()`) | php | `SignatureLevelInvalidationTest::testMethodAdded` (latte2) | `::testMethodRemoved` (latte2) | `BodyLevelInvalidationTest` (latte2), `AbsentClassInvalidationTest` |
| renderer assignment `$template->x = …` | php | `RendererEditInvalidationTest::testRenderFilePathChangedAndAnAssignmentAdded` (re-analyses the renderer's templates) | – | moved across the render: `RendererVariablesInvalidationTest::testAssignmentMovedAcrossTheRenderCall`; line shift above it: `::testTypeEditedInAnotherFileAndALineShiftAboveTheAssignment` |
| type of an assigned expression | php (other file) | – | – | return type edited in the declaring file, a local's flow changed in the assigning method: `RendererVariablesInvalidationTest::testTypeEditedInAnotherFileAndALineShiftAboveTheAssignment` |
| `render($file, $params)` arguments | php | spawn-pinned only (`Integration/RendererVariablesSpawnTest`); edits ride the renderer-assignment row | | |
| template matching a path pattern | latte | `RendererVariablesInvalidationTest::testTemplateMatchingAPathPatternCreatedAndDeleted` (bounded: the store-file over-invalidation of a created template) | same | – |
| render-time filter | php | `RenderTimeFilterInvalidationTest::testRegistrationAddedAndRemoved` | same | `::testClosureSignatureEditedInTheRegisteringFile`, `::testStaticMethodSignatureEditedInItsDeclaringFile`; line shift: `::testLineShiftAboveADynamicRegistrationKeepsTheMessage` |
| render-time filter on some paths only | php | view change in another action (the action's own template then rendered by no path): `RenderTimePathInvalidationTest::testViewChangeInAnotherActionReachesTheTemplate` | same | terminator in front of the registration, line shift: `::testTerminatorInFrontOfARegistrationAndALineShift`; moved across the render: `::testRegistrationMovedAcrossTheRenderCall` |
| render-time function | php | `RendererEditInvalidationTest::testRenderTimeFunctionAddedRetypedAndRemoved` | same | same |
| engine filter, function | php (loader) | `EngineInvalidationTest::testEngineFilterAndFunctionRetypedRemovedAndRestored` | same | same; declaring file: `EngineInvalidationTest::testDeclaringFileOfAnEngineFilterEditedReanalysesOnlyItsTemplates` |
| filter loader answer | php (loader) | `LoaderFilterInvalidationTest::testLoaderThatStartsAnsweringClearsTheFinding` | `::testLoaderThatStopsAnsweringReportsTheFilter` | – |
| Latte 2 macro set | php (loader) | `EngineInvalidationTest::testLatte2MacroRemovedFromTheEngineMacroSetAndAddedBack` (latte2) | same | – |
| Latte 3 extension | php (loader) | – | – | `Latte3/HarvestInvalidationTest` (tag factory, node file, edit outside the extension) |
| `setFile()` path | php | `BodyLevelInvalidationTest::testStatementAddedInsideAMethodBody` (latte2) | `::testStatementRemovedFromAMethodBody` (latte2) | `::testStaticConventionReturnEditedInATrait` (latte2), `LatteForms/LatteFormsBridgeInvalidationTest::testRepointingARendererLinkReachesTheTemplateWarmWithTheCacheRestored` |
| `render($file)` path | php | – | – | `RendererEditInvalidationTest::testRenderFilePathChangedAndAnAssignmentAdded` |
| convention template file (presenter view) | latte | `RendererEditInvalidationTest::testRenderMethodAddedItsTemplateCreatedRenamedAndTheMethodRemoved` | same (renamed) | – |
| auto-layout | latte | `RendererEditInvalidationTest::testAutoLayoutCreatedItsBlocksEditedAndDeleted` | same; `Integration/DiscoveryLayoutLinkInvalidationTest` (latte2, view deleted) | same (blocks) |
| trait registering a filter | php | – | – | `RenderTimeFilterInvalidationTest::testPrivateMethodSignatureEditedInTheTraitDeclaringIt` |
| trait supplying the pairing | php | `RendererEditInvalidationTest::testTraitSupplyingTheConventionHookAddedAndRemoved` | same | `BodyLevelInvalidationTest::testBodyEditInATraitTheRendererUsesReachesTheTemplate` (latte2) |
| `{include}` edge | latte | `IncludeTopologyInvalidationTest::testANewIncludeOfAnUneditedTemplateReanalysesItsComponentOnly` | same | retargeted: `DeclarationInvalidationTest::testIncludeRetargetedToAnotherTemplate`; arguments: `IncludeArgumentInvalidationTest` |
| `{extends}`/`{layout}` edge | latte | – | – | `DeclarationInvalidationTest::testExtendsRetargetedAndBack` |
| `{embed}` | latte | – | – | arguments and target declaration: `DeclarationInvalidationTest::testEmbedArgumentAndEmbeddedDeclarationChanged` |
| `{import}`, block | latte | – | import dropped, block removed: `DeclarationInvalidationTest::testImportedBlockRenamedRestoredRemovedAndImportDropped` | block renamed: same |
| included file | latte | `DeclarationInvalidationTest::testIncludedFileDeletedAndCreatedAgain` | same | – |
| PHP file | php | `FileLevelInvalidationTest::testClassFileAdded` (latte2), `Forms/FileLevelInvalidationTest::testFormBearingFileAdded` | `::testClassFileRemoved` (latte2), `Forms/…::testFormBearingFileRemoved` | renamed: `::testClassFileRenamed` (latte2), `Forms/…::testFormBearingFileRenamed`; class moved: `::testClassMovedBetweenExistingFiles` (latte2) |
| `.latte` file | latte | `FileLevelInvalidationTest::testTemplateFileAdded` (latte2), `RendererEditInvalidationTest::testRenderMethodAddedItsTemplateCreatedRenamedAndTheMethodRemoved` | `::testTemplateFileRemoved` (latte2) | renamed: `RendererEditInvalidationTest::testRenderMethodAddedItsTemplateCreatedRenamedAndTheMethodRemoved` |
| component factory `createComponent*()` | php | `Forms/SignatureLevelInvalidationTest::testFactoryMethodAdded` | `::testFactoryMethodRemoved` | return type: `::testFactoryReturnTypeRetypedRemovedAndMovedToTheDocblock`; renamed: `LatteForms/LatteFormsBridgeInvalidationTest::testRenamingAFormComponentMovesTheUnknownFormFindingWarm` |
| form field in the factory / base class | php | `Forms/BodyLevelInvalidationTest::testFieldAddedToAFormSubclassConstructorBody` | `::testFieldRemovedFromAFormSubclassConstructorBodyAndPutBack`, `LatteForms/…::testControlRemovedFromAnInheritedBuilderBodyReachesTheTemplateWarm` | `::testFieldRetypedInAFormSubclassConstructorBody`, `::testBodyEditTwoClassesUpTheHierarchy` |
| form field in a subclass override hook | php | – | – | `Forms/HookOverrideInvalidationTest::testBodyEditInTheOverrideOfAnAbstractHook` |
| form field from an external mutating class | php | – | `Forms/ExternalMutationInvalidationTest::testBodyEditInTheClassMutatingTheForm` | same |
| presenter render/action method | php | `RendererEditInvalidationTest::testRenderMethodAddedItsTemplateCreatedRenamedAndTheMethodRemoved` | same | – |
| renderer class hierarchy (parent swapped) | php | – | – | `RendererEditInvalidationTest::testPresenterParentSwappedAndBack`; `BodyLevelInvalidationTest::testBodyEditInAParentClass` (latte2) |
| `{link}`/`{control}` target | php | not covered: no finding checks a link or component name in templates (forms: the bridge's `unknownForm`, above) | | |
| extension option (neon) | neon | – | – | `InvalidationControlsTest::testLatteParameterChangeReachesTheConsumer` (latte2), `Forms/InvalidationControlsTest::testFormsParameterChangeReachesTheConsumers`, `FirstPartyPathsInvalidationTest` (latte2, no cold run) |
| DI container content | neon (DI) | `Dic/ContainerContentInvalidationTest::testServiceAddedToEveryContainer` | `::testSetupCallRemovedFromEveryContainer` | `::testParameterRetypedInEveryContainer`; profiles: `Dic/ProfileIdentityInvalidationTest` |
| Latte, library version | vendor | not covered by a spawn (the vendor set is fixed per run): `LatteAnalysisCacheTest::testCombineChangesWhenAnyTrackedPackageVersionInputChanges`, `ExtensionSourceSaltTest::testInstalledPackageIsSaltedByItsVersion` | | |

Known over-invalidation, pinned as bounds: creating a `.latte` file re-analyses the other templates whose discovery
store files are rewritten (`DeclarationInvalidationTest::testIncludedFileDeletedAndCreatedAgain`, `RendererEditInvalidationTest::testAutoLayoutCreatedItsBlocksEditedAndDeleted`),
and creating or deleting an auto-layout re-analyses every presenter class of the hierarchy.

### Test layout

- `tests/Unit/<Area>/` and `tests/Integration/<Area>/`, where an area is `Component`, `Configuration`, `Dic`, `Forms`,
  `Latte`, `LatteForms` or `Tracing`.
- Fixtures are colocated in a `Fixtures/` directory next to the tests using them, and every such directory is listed in
  `excludePaths` of `tools/phpstan.common.neon`.
- Test code that needs Latte 3 (or nette/application 3.3) at class-load time lives in a `Latte3/` directory
  (`tests/**/Latte3/`, e.g. `tests/Toolkit/Latte3/`), test code built on Latte-2-only symbols (`Latte\Parser`,
  `Latte\MacroTokens`, `Latte\Macros\*`, …) in a `Latte2/` directory (`tests/**/Latte2/`). Each config scans the
  other line's directories but does not analyse them (see [static analysis](#static-analysis)); callers reach them
  only behind an `InstalledVersionsGuard` check.
- A test which loads `src/Latte/Version/Latte3/` without Latte 3 installed (the adapter factory tests construct the
  Latte 3 adapter by class name) requires PHP 8 (`@requires PHP >= 8.0`): those sources need not parse on PHP 7.4.
- Tests are gated by version groups (see [dependency profiles](#dependency-profiles)); a test exercising the Latte 2
  path carries `@group latte2`.
- `tests/Doubles/` holds only doubles shared across areas (e.g. the `AppForm`/`FormContainer` family the Forms
  and bridge tests both build on); `tests/Fixtures/<Area>/` holds shared fixture configs.
- `tests/Toolkit/` is the shared harness: `AnalysisRun`, `InvalidationScenario`, `ScratchProject`,
  `IsolatedPhpstanConfig`, `LattePhpstanConfig`, `FormShapeTestCase`, `ShapeSnapshotAssertions`, `TestGuard`.
- The vendor-drift tests (`VendorCatalogFreshnessTest`, `ComponentModelApiFreshnessTest`, the Latte parity probes under
  `tests/Integration/Latte/Parity/`) are ordinary tests: run the suite against the newest allowed dependencies to catch
  an upstream change.

### Dependency profiles

The primary set is the newest one `composer.json` allows: `make update` (a plain `composer update`) installs Latte 3.1
with nette/application and nette/forms 3.3, nette/caching 4.0 and kdyby/forms-replicator 3 into `vendor/`, on PHP 8.3
or 8.4. The CI `coding-standard`, `static-analysis` and `tests` jobs install it the same way. The other supported sets
are profiles in `tools/profiles/<name>.json`, each a set of constraint overrides (`require`, `require-dev`), Composer
update flags (`update-flags`), ignored platform requirements (`ignore-platform-req`) and a PHP ceiling
(`php-ceiling`). Each profile runs in CI on its highest compatible PHP:

| Profile          | Installs                                                                   | component-model | dead-code-detector | PHP (CI) |
|------------------|----------------------------------------------------------------------------|-----------------|--------------------|----------|
| (primary)        | Latte 3.1, nette/application and nette/forms 3.3, nette/caching 4.0        | 4.0             | 1.4                | 8.3, 8.4 |
| `lowest`         | the lowest dependencies (`--prefer-lowest --prefer-stable`)                | 3.0             | 0.15               | 7.4      |
| `php74`          | the newest set PHP 7.4 resolves: Latte 2.11, nette 3.1, the newest PHPStan | 3.0             | 0.15               | 7.4      |
| `latte2`         | Latte 2.11, nette/application and nette/forms 3.1, forms-replicator 2      | 3.0             | 1.4                | 8.3      |
| `latte2-nette32` | Latte 2.11, nette/application 3.2, nette/forms 3.2                         | 3.2             | 1.4                | 8.3      |
| `latte30`        | Latte 3.0, nette/application 3.2, nette/forms 3.2                          | 3.2             | 1.4                | 8.4      |
| `php-next`       | the primary set on the PHPs above orisai/coding-standard's 8.4 ceiling      | 4.0             | 1.4                | 8.5, 8.6 |

nette/component-model 4 needs nette/application and nette/forms 3.3 and PHP 8.3, so only the primary set installs it;
shipmonk/dead-code-detector 1.x needs PHP 8.1, so `lowest` and `php74` keep 0.15. Code which differs between the
component-model majors reads the installed declaration (`ComponentModelAccessDynamicReturnTypeExtension`, see
[forms.md](forms.md#iterating-children)); `DicUsageProvider` uses only API both detector majors share.

Latte 3.0 with nette/application and nette/forms 3.1 is allowed by the guard but not covered by CI. `lowest` resolves
the floors `composer.json` declares — Latte 2.11.7, nette/application and nette/forms 3.1.15, phpstan/phpstan 2.4.0 on
PHP 7.4 — which are the lowest versions the suite passes on: raise a floor rather than let the `lowest` suite fail. A
test whose expectation needs a newer PHPStan than the floor branches on
`InstalledVersionsGuard::satisfies('phpstan/phpstan', …)`; none does on the 2.4.0 floor.
The `nikic/php-parser` floor (require-dev) follows the php-parser the lowest PHPStan phar bundles, as PHPUnit loads the
vendor copy first.

The primary set, `latte2-nette32` and `latte30` install kdyby/forms-replicator 3. The Latte 2 sets cap at PHP 8.3
(Latte 2.11.7, nette/forms 3.1.15 and nette/utils 3.2 do): their `php-ceiling` is 8.3, and `tools/profile.php --flags`
adds `--ignore-platform-req=php` only when the running PHP is above it, so they install on PHP 8.4 locally while CI on
8.3 resolves what Composer would really install there. `make profile PROFILE=<name>` writes the git-ignored
`composer.<name>.json` (`tools/profile.php`) and runs `composer update` into `vendor-<name>/`; every other target takes
the same `PROFILE=` and runs against that vendor directory (`COMPOSER` and `COMPOSER_VENDOR_DIR` set).

Version groups gate tests at runtime (`VersionGroupGate`, `InstalledVersionsGuard::GROUPS`): `latte2`, `latte3`,
`latte30`, `latte31`, `nette32`, `nette33`, `componentModel3`, `componentModel4`. A test carrying a group is skipped,
visibly, when the installed versions do not match it, so each suite runs everything its versions support — the primary
set skips about 760 tests. An unknown group name throws.

Coverage (`make coverage`) records every PHP process of the tests, the PHPStan processes they spawn included, and
reads the executable lines of `src/` from the sources, never loading them (which would include the other Latte line's
classes) ([testing.md](testing.md#coverage)).

### Static analysis

PHPStan analyses for one fixed PHP version per config, the highest the analysed set supports, so it sees every feature
the code and the vendor it calls use; PHP 7.4 compatibility is covered by the `lowest` tests, not by PHPStan, and
`make phpstan PROFILE=lowest` refuses to run.

- `tools/phpstan.neon` (primary, `phpVersion` 8.4, `make phpstan` and `make phpstan PROFILE=latte30`) analyses
  `src tests tools/corpus` and the smoke scripts against Latte 3. It excludes from analysis (still scanned)
  `src/Latte/Version/Latte2/` and the `tests/**/Latte2/` directories. Everything built on Latte 2 internals (the
  Latte 2 compiler and its macros, `DeclarationScanner`, `TemplateFactExtractor`, `MacroPairing`,
  `CaseMismatchScanner`) lives in `src/Latte/Version/Latte2/`; what both lines share (`BlockBodyTracker`,
  `PairedTags`) stays outside it and is analysed by both configs.
- `tools/phpstan.latte2.neon` (`phpVersion` 8.3, `make phpstan PROFILE=latte2|latte2-nette32|php74`; CI analyses
  `latte2` and `latte2-nette32` only) analyses the same paths against Latte 2 and excludes `src/Latte/Version/Latte3/`
  and the `tests/**/Latte3/` directories.
- Both analyse the benchmarks and Tally's two scripts (`tools/tally/tally.php`, `tools/tally/compare.php`) and scan
  Tally's sources in `tools/tally/vendor` (`scanDirectories`), so `make update-tally` must have run in every profile;
  CI's profile jobs run it next to `make profile`.
- Both include `tools/phpstan.common.neon` (level, excluded fixtures, shared ignores) and their own baseline
  (`phpstan.baseline.neon`, `phpstan.latte2.baseline.neon`; `make phpstan-baseline [PROFILE=…]` writes the matching
  one). A finding only one set of a config reports (e.g. a deprecation only nette/forms 3.3 declares) is an ignore with
  `reportUnmatched: false` in the config, not a baseline entry. The `(string) substr()` casts PHP 7.4 needs are
  ignored per file with a count.
- The `tmpDir` and the result cache are kept per vendor directory (`var/tools/PHPStan/<vendor-dir>/`, set by
  `tools/phpstan.cache.php` from `COMPOSER_VENDOR_DIR`, `vendor` without it), so the sets do not evict each other.
  shipmonk/dead-code-detector 1.x keeps its usage data in `<tmpDir>/dcd/` and deletes the files a run did not read, so
  a shared `tmpDir` broke the next warm run of every other set.

CI runs cs, phpstan and the tests on the primary set, phpstan on `latte2`, `latte2-nette32` and `latte30`, the tests on
every profile row above (`php74` is the one row running the newest PHPStan on PHP 7.4, where
`MetaPhaseStubReflectionSpawnTest` pins the runtime-stub guard; elsewhere it skips visibly), the corpus gate per profile
(see [latte-versions.md](latte-versions.md#upstream-template-corpus)) and `make lint`.

### PHP 7.4 syntax

`src/` must parse on PHP 7.4, except `src/Latte/Version/Latte3/`, which is loaded only with Latte 3 installed and so
only on PHP 8. PHPStan and phpcs cannot tell — they accept PHP 8 syntax which is a fatal error on 7.4 — so
`make lint` runs `php -l` over the rest of `src/` with `LINT_PHP` (default `php7.4`; the CI `lint` job runs it on
PHP 7.4). Test code runs on PHP 7.4 in the `lowest` suite, which is what catches a test loading PHP 8-only code
there.

### Running the gates

`make gates` runs all of them on the committed code and records the results; a reviewer reads `make gates-check`
([gates.md](gates.md)). Single gates by hand:

The primary set and `latte30` develop on PHP 8.4; the `lowest` and `php74` profiles on PHP 7.4; the Latte 2 profiles on
PHP 8.3, or on PHP 8.4, above their ceiling, with the php platform requirement ignored. Coverage runs with pcov on the
`php` of `PRE_PHP`: `make coverage ARGS=<test>`, then `make coverage-report` from the same data.

```
make update PRE_PHP="php8.4"
make PRE_PHP="XDEBUG_MODE=off php8.4" cs
make PRE_PHP="XDEBUG_MODE=off php8.4" phpstan
make lint LINT_PHP=php7.4
make PRE_PHP="XDEBUG_MODE=off php8.4" tests

make profile PROFILE=lowest PRE_PHP="php7.4"
make tests PROFILE=lowest PRE_PHP="XDEBUG_MODE=off php7.4"
make profile PROFILE=php74 PRE_PHP="php7.4"
make tests PROFILE=php74 PRE_PHP="XDEBUG_MODE=off php7.4"

make profile PROFILE=latte2 PRE_PHP="php8.4"
make phpstan PROFILE=latte2 PRE_PHP="XDEBUG_MODE=off php8.4"
make tests PROFILE=latte2 PRE_PHP="XDEBUG_MODE=off php8.4"

make corpus-harvest PROFILE=latte2 PRE_PHP="php8.4"
make corpus-manifest PROFILE=latte2 PRE_PHP="XDEBUG_MODE=off php8.4"
make smoke-app APP=<dir> PRE_PHP="XDEBUG_MODE=off php8.4"
```

### Benchmarks

`tests/Benchmark/` holds [Tally](https://github.com/phpstan/tally) benchmarks, which count instructions instead of
measuring time. Tally lives in a Composer project of its own, `tools/tally` (`make update-tally`, part of
`make update`), and runs on PHP 8.4 against the primary vendor only. `make bench` runs them, `make bench-compare`
compares two runs, and the `Benchmarks` workflow checks them on every push. The cases, the local A/B workflow and how
the expected counts get committed are in [performance.md](performance.md#benchmarks).

Run a single test class through make, e.g. `make tests ARGS=tests/Unit/Toolkit/ScratchProjectVendorTest.php`, or
`make tests PROFILE=latte2 ARGS=tests/Unit/Toolkit/ScratchProjectVendorTest.php` for a profile: the target sets
`COMPOSER` and `COMPOSER_VENDOR_DIR` for the profile. `tests/autoload.php` stops a PHPUnit started
from a `vendor-<profile>/` directory without `COMPOSER_VENDOR_DIR`, which would otherwise load `vendor/`, and
`ScratchProject` hands spawned analyses the profile's `composer.<profile>.json` (`VendorDirectory::composerFile()`), so
PHPStan reflects vendor classes from the profile's vendor directory.

PHPStan changes its raw output inside a coding agent (it adds error identifiers when `CLAUDECODE`, `AI_AGENT` or
another variable of `PHPStan\Internal\AgentDetector` is set), and the snapshot tests (e.g.
`tests/Integration/Latte/Integration/expected/integration.txt`) compare that raw output. `tests/bootstrap.php` unsets
those variables, so the tests and the analyses they spawn run alike everywhere.

