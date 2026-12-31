Maintainer documentation; the user-facing guide is ../README.md.

# Invalidation

How a warm run stays equal to a cold one ([principles](principles.md#caching)): where each cross-file input is
recorded, the persisted stores and their keys, and the tests pinning every kind of edit.

The recurring defect of these extensions is cross-file state consumed during per-file analysis, where a change, an
addition or a removal in another file does not invalidate the consumer (the template factory default, a discovery
configuration salt, orphan aggregation, configuration-dependent cached facts).

## Where an input goes

- A **per-file** input — what one analysed file read from another — is a dependency edge of that file: a file
  dependency, or a `trackValueDependency()` key a `ResultCacheValueExtension` values. Edges must be complete and
  direct: PHPStan computes the dependent set once at the start of a run, so a dependency of a dependency does not
  cascade within the run ([engine behaviour](phpstan-workarounds.md#result-cache-behaviour)).
- An **analysis-wide** input (an option, a vendor version, a harvest salt) is a value key every consumer tracks, as
  the `harvest` and `templateFactory` values of `LatteTemplateValueExtension` are. No input discards the whole result
  cache; config parameters are part of PHPStan's own result-cache metadata.
- A **whole-project** property computed per file is the smell. The fix is usually the aggregate stage: a
  `Rule<CollectedDataNode>`, which `AnalyserResultFinalizer` runs after the result cache is restored and saved, as
  shipmonk's `DeadCodeRule` and `LatteTemplateGraphRule` do. Such a rule tracks `RerunValueExtension`
  ([workarounds](phpstan-workarounds.md#collecteddatanode-rules-must-never-be-reused)).
- A **persisted fact** carries in its key or envelope every option it depends on and a salt over every file the code
  computing it can load ([persisted stores](#persisted-stores)).

## Result-cache dependency tracking

Each consumer declares what the analysed file read besides its own code through PHPStan's `DependencyTracker` (the
scope rules, collectors and type extensions receive), and a `ResultCacheValueExtension` (tag
`phpstan.resultCacheValueExtension`) values each key, so that only the files whose recorded value moved are analysed
again:

| Input | Granularity | Value extension / key |
|---|---|---|
| DI: what a lookup reads off the compiled containers | per registry query and its arguments | `ContainerValueExtension`, valued by the answer |
| DI dead code: the classes the containers construct | per class | `DicUsageValueExtension`, the called method names |
| Forms: the files a shape read | per shape source | `FormsValueExtension` `source`: the normalised token digest of every file (`DependencyRecorder::track()`) |
| Forms: contributor sets of external component mutations and of an abstract owner's subclasses | per key | `FormsValueExtension` `contributors`: `RegistrationIndex::fingerprint()` |
| Forms: the catalog classes | per shape source | the catalog class files, recorded by `ControlAnnotationValueTypeReader` |
| Latte: edge topology, the discovery store's template set and content | per connected component | `LatteTemplateValueExtension` `neighbourhood`: `TemplateNeighbourhood::digest()`, folding every member's records, discovery edges and auto-layout ancestors |
| Latte: harvest salt | every template | `LatteTemplateValueExtension` `harvest` |
| Latte: template factory default and wiring | every template | `LatteTemplateValueExtension` `templateFactory` |
| Latte: the template hosting the harvest problems | per template | `LatteTemplateValueExtension` `harvestHost` |
| Latte: PHP-side render facts | per class | `LatteRenderFactsValueExtension`, `PhpRenderFacts::getCanonicalHash()`; templates track the facts without sites, render-time filters included |
| Latte: narrowing slices outside `%paths%` | per template | file dependencies on the template's own slice and the slices of every transitive includer (`LatteDependencyRule`) |
| Latte: include arguments past the first hop | per template | file dependencies on every transitive includer (`LatteDependencyRule`) |

The pre-analysis runs in meta extensions with a constant hash
([workarounds](phpstan-workarounds.md#the-pre-analysis-seam-is-a-deprecated-meta-extension)), so it never discards
the cache. Every `Rule<CollectedDataNode>` of the library (`LatteTemplateGraphRule`, `LatteFormsRule`,
`LatteSiteScopeWriterRule`) reads stores, indexes or files besides its collected data, and the writer writes the
narrowing store; each tracks `RerunValueExtension`, so `reuseCollectedDataRuleErrors` never replays their errors or
skips the writer.

Value extensions are asked for their values in the main process before bootstrap files run and in the workers while a
file is analysed; both must answer alike, or the file is analysed on every run. A value read off a service a container
loader creates is the trap, so the readers of the loaders and the Forms configuration check of the catalog classes run
`%bootstrapFiles%` first ([workarounds](phpstan-workarounds.md#value-extensions-run-before-bootstrapfiles)). Forked
workers inherit what the main process memoised and hide such a disagreement, so a spawn test of it spawns its workers
(`InvalidationScenario::spawnWorkers()`; `singleProcess()` runs PHPStan's debug mode, its only in-process analysis, for
the other side of such a comparison). Spawn tests record which files a warm run analysed (`AnalysedFileLog`,
`AnalysisRun::getAnalysedFiles()`, the `reanalysed` step key of the invalidation matrices).

A persisted answer is only as fresh as what it records, by the tracing core's rule on
[what is outside the file](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/declaration-dependencies.md#what-is-outside-the-file),
whose kinds a new store is checked against. Besides the files it read, two kinds of input reflect in no file content
and are recorded explicitly: a class, function or constant a read file names that does **not exist** (the core's
`AbsentSymbols`: a value dependency on PHPStan's own value of an absent symbol, which every store compares and hands to
PHPStan as any other value), and what an expression the scope types means in other files (`ExpressionDependencies`,
[forms.md](forms.md); the core's `DeclarationReads` for a scope pass). Deleting `resultCache.php` alone
does not show a stale persisted answer, so an invalidation test states the settled error set and does not rely on
cold == warm.

## Persisted stores

| Store | Key or envelope | Validated against |
| --- | --- | --- |
| `FormShapeCache` (`%tmpDir%/form-shape-cache`) | `FormsCodeVersion` (code, default container class, `paths`, PHPStan version), traced first-party paths, early terminating calls, body models, include resolvers, catalogs, the scope typer (its code, `PhpstanConfigSalt`) | recorded files and values per entry |
| `PhpFactsCache`, `ScopeValueTyper` passes (`LatteAnalysisCache`) | `LatteCodeVersion`, format, `PhpstanConfigSalt` | recorded files (of a pass: by what they declare; of the facts: by their code where the facts name no line of them), values (`ValueDependencyLog`, `EventHandlerValues`), absent symbols |
| Latte compile results (`LatteAnalysisCache`) | `LatteCodeVersion`, source, class, harvest and discovery salts, family | — |
| Template facts, Latte-forms sites (`LatteAnalysisCache`) | `LatteCodeVersion` (and `LatteFormsCodeVersion`), source, family, harvested engine | — |
| `ChildAnswerStore`, `ResolvedAppendStore` (PHPStan's cache) | format, `ComponentTracingCodeVersion`, `PhpstanConfigSalt` | file hashes, absent symbols |
| `ComponentAddIndex`, `TypedAddsCollector`, `EventAppendIndex` (PHPStan's cache) | format, `ComponentTracingCodeVersion`, PHP version and PHP's by-reference functions, body models | file content |
| `CallInjectsIndex` (PHPStan's cache) | format, code of `Dic/Inject`, PHP version | file content |
| `TokenFactsStore` (`%tmpDir%/orisai-trace/token-facts`, tracing core) | format, running PHP version, code of the core's `Support` | file content |

- A fact computed with PHPStan's scope (the template value types of `ScopeValueTyper`) also carries
  `PhpstanConfigSalt`, the files PHPStan's dependency resolution records for the pass and the values extensions
  declared through `DependencyTracker` (`ValueDependencyLog`, re-asked through `ValueDependencyCollector::getExtension()`).
  The files are compared by what they declare (the core's `Support\FileRecords`), the body's own by content: an edited
  body or comment of a class the pass only reflected keeps the pass. `ScopeTypedValueInvalidationTest`.
- The render facts rest on the bodies of their read set, so a file of it is compared by its code
  (`FileRecords::ofCode()`): a comment in a script many pages include, or in a base class, traces none of them again.
  `PositionedFiles` tells the files this does not hold for, compared by content: one the facts name, every one where
  the facts hold a line without its file (a mutation, an opaque discovery) or several creations, which are in the order of
  their identities; and the one file of facts that read no other, which a digest would cost more than the facts. A new
  line in the facts needs its file beside it. `SharedScriptInvalidationTest`.
- `CodeVersionSaltReachTest` derives the areas each code-version salt (`LatteCodeVersion`, `FormsCodeVersion`,
  `LatteFormsCodeVersion`) can reach from the class references in `src/` and fails on one the salt leaves out; a new
  `*CodeVersion` class joins it. A collaborator the DI configuration hands in is reached by no class reference: its
  identity joins the store's key itself (the scope typer of the forms trace, `ScopeValueTyper::codeVersion()` and
  `PhpstanConfigSalt`; the harvested engine of the template facts, `LatteVersionAdapter::factsSalt()`).
- A loaded PHP extension changes a stored answer only through a reflection, and PHPStan reflects an internal symbol
  from phpstorm-stubs where they have it and from the running PHP otherwise. So `PhpstanConfigSalt` holds the running
  PHP version, the stub extension versions (`ExtensionVersionProvider::getCacheKey()`) and the internal symbols the
  running PHP defines, the stubs lack and the analysed paths' files mention (by token, case-insensitively, a
  namespaced one by its last segment; `RuntimeOnlySymbols`, the scoped `PhpStormStubsMap`), never the list of loaded
  extensions (`PhpstanConfigSaltTest`).
- Vendor files are not scanned for such symbols: a vendor body naming an unstubbed extension symbol is a limitation
  the user guide documents, not a salt input.
- Token facts are kept per file path under the content hash they were read from, never under (size, mtime), so a
  content change keeping both is seen (`TokenFactsStoreTest::testAContentChangeKeepingSizeAndMtimeIsSeen`). One file
  per PHP version and digest of the core's `Support` (token ids differ between versions), written atomically by any
  process that tokenised something, merged over what is on disk, dropping the paths that do not exist; the files of
  another digest of the same PHP version are deleted. A lost update between two workers only costs a later
  tokenisation.

The discovery store and the narrowing store are outputs a run writes, not memos: the discovery store is rebuilt from
`PhpFactsCache`'s facts, the narrowing store converges to its fixpoint ([latte.md](latte.md)).

## Editor mode

PHPStan's editor mode analyses a temporary copy instead of a file
([rules](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/editor-mode.md)). Here:

- `LatteUniverse` is where a template's names meet: its relative path is the project's for the copy too, its absolute
  path is the one whose content is read. A file list, `__DIR__` of a locator, a path of a finding and a key of an index
  go through `FileReplacement` the same way. A template is read at `LatteUniverse::absolutePath()`, never at the project
  root joined with its relative path.
- A finding or a tip names a file by its project path or name, the copy may be named otherwise.
- A value of the result cache made of a file's text is `FileHashes::ofContent()`.
- A store keyed by the configured paths takes `ProjectPaths::configured()`, a comparison of a file with them
  `ProjectPaths::firstParty()`, which holds the copy.
- `LatteRenderFactsValueExtension` hashes the facts with the project's names, so an edit has only the readers of what it
  changed analysed again.
- `LatteSiteScopeWriterRule` compares the narrowing store with the captures and writes nothing.
- A copy of a template not named `*.latte` is refused: PHPStan would parse it as PHP.
- Runtime reflection (containers, `class_exists()`, the engine loader) sees the saved classes.

`EditorModeTest` compares each kind of edited file with the same edit saved, and the runs after with the ones before.

## Scenario template

For every cross-file input, add, change and **remove** a definition in file X, then check that every consumer in
file Y is analysed again on a warm run and reports what a cold run reports. Removal is the least tested direction: a
vanishing entry often leaves a stale artifact behind instead of changing a hash.

- Probe in a scratch project (`ScratchProject` in the tests). A probe on a real project's tree runs in a copy whose
  vendor directory is hardlinked, never symlinked.
- Compare the full `file :: identifier` error sets, not exit codes, and state which files the warm run analysed
  (`AnalysisRun::getAnalysedFiles()`).
- State the settled error set; a deleted `resultCache.php` does not show a stale persisted answer.

The component attachment rule reads the bodies of other files through the tracing core and records each first-party
file it read as a file dependency; nothing of it is persisted. `AttachmentInvalidationTest` edits a callee's body in
another file, adds and deletes a helper method and deletes and restores a helper file, and checks that the edited file and
the caller alone are re-analysed and report what a cold run reports.

## Edit and invalidation matrix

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
| write on another object's template `$child->template->x = …` | php (other file) | `OutsideTemplateWritesInvalidationTest::testAWriteAddedRenamedAndRemoved` (re-analyses the writer and the class's templates) | same | renamed: same |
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
| class, function, constant, parent, trait, template or layout named before it exists | both | `Tracing/AbsentSymbolsInvalidationTest` (`tests/Integration/Tracing/`), `AbsentClassInvalidationTest`; a presenter linked to: `Link/Invalidation/LinkInvalidationTest` | same | same |
| `{link}`/`{control}` target | php | not covered: no finding checks a link or component name in templates (forms: the bridge's `unknownForm`, above) | | |
| extension option (neon) | neon | – | – | `InvalidationControlsTest::testLatteParameterChangeReachesTheConsumer` (latte2), `Forms/InvalidationControlsTest::testFormsParameterChangeReachesTheConsumers`, `FirstPartyPathsInvalidationTest` (latte2, no cold run) |
| DI container content | neon (DI) | `Dic/ContainerContentInvalidationTest::testServiceAddedToEveryContainer` | `::testSetupCallRemovedFromEveryContainer` | `::testParameterRetypedInEveryContainer`; profiles: `Dic/ProfileIdentityInvalidationTest` |
| Latte, library version | vendor | not covered by a spawn (the vendor set is fixed per run): `LatteAnalysisCacheTest::testCombineChangesWhenAnyTrackedPackageVersionInputChanges`, `ExtensionSourceSaltTest::testInstalledPackageIsSaltedByItsVersion` | | |

Known over-invalidation, pinned as bounds: creating a `.latte` file re-analyses the other templates whose discovery
store files are rewritten (`DeclarationInvalidationTest::testIncludedFileDeletedAndCreatedAgain`,
`RendererEditInvalidationTest::testAutoLayoutCreatedItsBlocksEditedAndDeleted`), and creating or deleting an
auto-layout re-analyses every presenter class of the hierarchy.
