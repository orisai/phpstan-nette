Maintainer documentation; the user-facing guide is ../../README.md.

# Branch notes: `wip/trace-extract` (2026-11-29)

The in-repository preparation of the extraction of the tracing core ([trace-extraction.md](../trace-extraction.md)):
step 2 (the neutral `Support` classes pulled into the core) and step 3 (the core's public API made explicit), from
`v1.x` at `9ee97060`. Step 1 (the renames) is only listed below, with the order of the coordinated change. Steps 5–6
were tried on a throw-away clone; the findings are the cut-over checklist below. No finding changed: the primary suite
is green, and the profiling app (`tools/profiling`, size `120 200 60 120 2000`) gives byte-identical output on a first,
a cold (result cache cleared, stores kept) and a warm run before and after (51,071 lines each, one md5 for all six).

## Commits

1. `Move the file facts, the token digests and the configuration salt into the tracing core's support`:
   `FileHashes`, `SourceTokenDigest`, `ClassLikeDeclarations`, `TokenFactsStore`, `SourceTreeDigest`,
   `PhpstanConfigSalt`, `RuntimeOnlySymbols`, `RerunValueExtension` (with their tests and `token-facts-wiring.neon`).
2. `Move the project's installed versions, package type and test paths into the tracing core's support`:
   `ProjectInstalledVersions`, `PackageType`, `TestCode`.
3. `Move the bootstrap files loader, PHPStan's runtime stubs and the runtime class guard into the tracing core's
   support`: `BootstrapFilesLoader`, `PhpstanRuntimeStubs`, `RuntimeClasses`.
4. `Move the first-party file reader contract into the tracing core's support`: `FirstPartyFileReader`.
5. `Mark the tracing core's internals @internal`.
6. `Pin that the areas use only the tracing core's public API` (`tests/Architecture/TracingApiTest.php`).

Each move is `src/Support/X.php` → `src/Tracing/Support/X.php` (namespace `OriPhpstan\Nette\Support` →
`OriPhpstan\Nette\Tracing\Support`) and `tests/Unit/Support/XTest.php` → `tests/Unit/Tracing/Support/XTest.php`, with
only the namespace line, the imports (sorted by `make csf`) and fully qualified names in configuration and strings
changed. Groups are the connected sets of same-namespace references, so no commit needs a temporary import. Besides the
moved files, the commits touch:
- `ComponentModelPackages` (stays in `Support`): one added import of `ProjectInstalledVersions`;
- `tests/Unit/Tracing/Support/token-facts-wiring.neon`: `../../../extension.neon` → `../../../../extension.neon`;
- `tests/Architecture/LayeringTest.php`: the core may use `Composer\InstalledVersions` and (a leak, see follow-ups)
  `Nette\Utils\Finder`; the rules forbidding the tracing to `Support`, `Dic`, `Forms`, the attachment-free part of
  `Component`, `LatteForms` and `LatteComponent` now exclude `Tracing\Support` as a whole (it replaced the two
  exclusions `OpenQuestions`, `QuestionMemo`);
- `tests/Unit/Architecture/AnswerMemoPropertiesTest.php`: the moved files now fall under its `Tracing` directory:
  `FileHashes::$hashes`, `TokenFactsStore::$computed`/`$memo`, `TestCode::$paths`/`$tests`, all input-only;
- `tools/profiling/sampler.php`: the `Support/FileHashes` region regex;
- `tools/phpstan.common.neon`: the core's own tests may read its internals; the two baselined reaches (below); the
  `TracingApiTest` service.

Hot shared files touched: `extension.neon`, `config/component.neon`, `config/dic.neon`, `config/forms.neon`,
`config/latte.neon` (class names of moved services only). No `FORMAT_VERSION` bump. **Store identities change once**:
every `*CodeVersion` digest hashes the files under `Support` and `Tracing` by their relative paths, so the moves and the
`@internal` docblocks change `LatteCodeVersion`, `FormsCodeVersion`, `LatteFormsCodeVersion` and
`ComponentTracingCodeVersion`; their `SALTED_PACKAGES` needed no change (both `Support` and `Tracing` stay listed, and
`CodeVersionSaltReachTest` passes).

Rename detection: every moved file is a pure rename (`git show -M` lists each as `src/{ => Tracing}/Support/X.php`,
1–2 changed lines). A merge of `v1.x` with an edit of a moved file follows the rename.

Not moved (needs content changes that collide with the parallel branches, see "Remaining"):
`Latte\Bridge\Tracing\ScopeValueTyper` (split needed: it uses `LatteAnalysisCache` and `PhpDocTypeQualifier`;
`wip/template-props` changes the Latte render contexts), the read-ahead driver `PreAnalysisIndexBuilder::readAhead()`
(a private method, extraction needed), and the three hand-rolled validated stores.

## The boundary, re-measured (replacement text for trace-extraction.md, section 1)

Replace the first table ("Inventory of `src/Tracing/`") with:

> Measured at `wip/trace-extract` after step 2 (`find src/Tracing -name '*.php' | xargs cat | wc -l`): 79 files,
> 15,125 lines.
>
> | Namespace | Files (lines) | Role | Visibility |
> |---|---|---|---|
> | `Compose` | 19 (6,981) | composing paths over programs; `Composer` 3,356, `CallableComposition` 1,330 | public but `CallableComposition`, `ArrayLocals` (`@internal`) |
> | `Debug` | 6 (1,511) | `dumpTrace()`: `TraceDump`, `TraceDumpRule`, `TraceRecording`, `TraceHistory`, `ShortNamePrinter`, contract `TraceLabeller` | only `TraceLabeller` public |
> | `Dispatch` | 3 (651) | `CallResolver`, `DeclaredClasses`, `DeclarationMemo` | public |
> | `Includes` | 6 (363) | `IncludeResolver` contract with `IncludeSite`, `IncludeAnswer`, `IncludeReach`; `IncludeResolvers`, its meta extension | the contract public, the registry and meta extension internal |
> | `Ir` | 11 (696) | the summarised program | `Leaf`, `CallSite`, `CallableCreation` public, the rest internal |
> | `Model` | 6 (251) | body models | public but `BodyModelsMetaExtension` |
> | `Parse` | 2 (246) | `SharedRichParser`, `RetainingParser` | public |
> | `Summary` | 6 (1,702) | summaries per body | public but `SummaryBuilder`, `ScopeAccess` |
> | `Support` | 18 (2,640) | the stores' bookkeeping (`OpenQuestions`, `QuestionMemo`), `ForkedRunner`, and the 15 classes moved by step 2 | public but `ClassLikeDeclarations`, `SourceTokenDigest`, `RuntimeOnlySymbols` |
> | `Testing` | 1 (11) | `dumpTrace()` | user-facing |
> | root | `VendorBoundary` (73) | first-party paths | public |

Replace the table "Neutral code outside `src/Tracing/` that must move" with:

> | Class (lines) | State | Leak to fix |
> |---|---|---|
> | the 15 classes of `Support` that are neither Nette's nor the component model's (1,646 lines) | **moved** to `Tracing\Support` | `ProjectInstalledVersions::PACKAGE = 'orisai/phpstan-nette'` (take the package name as an argument); `PhpstanConfigSalt` lists the analysed paths with `Nette\Utils\Finder` (replace by a `RecursiveDirectoryIterator`; allowed in `LayeringTest` until then); `PackageType`/`TestCode` read `orisai.nette.packageType`/`testPaths` |
> | `Latte\Bridge\Tracing\ScopeValueTyper` (749), `Latte\Bridge\ValueDependencyLog` (112) | not moved | the split of the plan: a core typer with a cache interface, Latte's describing part (`PhpDocTypeQualifier`) |
> | `PreAnalysisIndexBuilder::readAhead()` | not moved; its contract `FirstPartyFileReader` moved | a neutral `ReadAhead` pass in the core, called by Latte's build |
> | `Forms\Cache\DependencyRecorder` (280), `FingerprintValidator` (21), `RecordingParser` (47), `ExpressionDependencies` (171); `Component\Tracing\ChildAnswerStore`, `Events\ResolvedAppendStore`; `Latte\Bridge\AbsentClassLog` (41) | not moved | one core validated store (unchanged proposal) |
> | value extensions `ComponentTreeValueExtension`, `FormsValueExtension`, `NetteTracing\EventHandlerValues` | not moved | unchanged proposal (`FileTokensValueExtension`); they now share `Tracing\Support\TokenFactsStore` |
> | `Latte\Bridge\Tracing\AssignedValueTyper` (1,285) | not moved | unchanged |
> | `Configuration\Configuration` | not moved | the core's services read options through `@orisai.nette.configuration::get(...)` (`tracing.buildWorkers`, `tracing.traceModelledBodies`, `latte.firstPartyPaths`, `packageType`): the trace package needs its own options object or plain parameters |
> | `tools/gates/` | unchanged | open question 6 |
>
> What stays in phpstan-nette: `NetteTracing`, `DicTracing`, the domains, and of `Support` only `MagicProperties`,
> `ComponentModelPackages` and `ConfiguredCalls`.

Replace "What inside the core knows a domain" with the same table plus these rows (measured by the grep of the
appendix and `grep -rn "orisai\.\(nette\|trace\)" src/Tracing`):

> | Leak | Where | Fix |
> |---|---|---|
> | the dump function's name | `TraceDumpRule::FUNCTION = 'oriphpstan\nette\tracing\testing\dumptrace'`, `Composer.php:114` (the debug functions a trace skips) | `OriPhpstan\Trace\Testing\dumpTrace` |
> | the library's own testing namespace | `TraceRecording::isDebugFunction()` (`TraceRecording.php:937`) skips every `oriphpstan\nette\…\testing\…` function: it knows the Nette package's testing functions (`dumpComponent()`, …) | a list of debug-function prefixes the domains contribute (a tag or a parameter) |
> | rule identifier | `orisai.nette.tracing.traceDump` (`TraceDumpRule.php:49`) | `orisai.trace.traceDump` |
> | result-cache meta keys | `orisai.nette.tracing.bodyModels`, `orisai.nette.tracing.includeResolvers` | `orisai.trace.*` |
> | store directories and labels | `%tmpDir%/orisai-nette/workers` and label `orisai/phpstan-nette` (`ForkedRunner`), `%tmpDir%/orisai-nette/token-facts` | `orisai-trace/…`, the label of the package building |
> | a Nette dependency | `PhpstanConfigSalt` uses `Nette\Utils\Finder` | a plain iterator |

Replace "Dependency graph today" counts with: 95 source files outside the core import 48 core types (was 37 files and
22 types; the difference is the moved support, now imported by `Latte` 38 files, `Component` 18, `Forms` 16,
`NetteTracing` 12, `Dic` 6, `LatteForms` 3, `DicTracing` 1, `Support` 1).

## The public API (replacement text for "The public API the core commits to")

The API is now pinned by `tests/Architecture/TracingApiTest.php`: no class outside `OriPhpstan\Nette\Tracing` may
depend on a core class it does not list. The list is every core class without `@internal` (54 types). A new core class
is internal for the domains until it is added there, so a widening is always a deliberate edit of that file.

Additions to the plan's list, each deliberate:
- `CallableTarget`: the `HandlerArguments` contract hands it (`HandlerArguments::of(CallableTarget $handler, …)`),
  and `Forms\Tracing\FiredHandlerArguments` implements it. The plan had it internal.
- `HandlerArguments`, `TraceRecorder`: contracts added since the study.
- `Includes\IncludeResolver`, `IncludeSite`, `IncludeAnswer`, `IncludeReach`: the include contract (planned in the
  study, now built); `Component\Tracing\AttachmentTraceHooks` and phpstan-spaghetti's seam use them.
- `Debug\TraceLabeller`: the dump's label contract, implemented by `ComponentTreeTraceLabeller` and
  `FormsTraceLabeller`.
- `Model\BodyModelRegistry`: kept public (the plan wanted it replaced); `Component\Tracing\ModelledMembers` asks it
  which members are modelled, which is the registry's purpose.
- `Model\FileBodyModels`, `Model\ModelVocabulary`, `Parse\*`, `VendorBoundary`: services and user-facing names.
- the whole of `Support` but its three helpers: `OpenQuestions`, `QuestionMemo`, `ForkedRunner` and the moved support.

Internal (`@internal`): `Ir\{Arm, Branch, Jump, Loop, MagicCall, Node, PropertyAccess, TryNode}`,
`Summary\{SummaryBuilder, ScopeAccess}`, `Compose\{CallableComposition, ArrayLocals}`,
`Debug\{TraceDump, TraceDumpRule, TraceHistory, TraceRecording, ShortNamePrinter}`,
`Includes\{IncludeResolvers, IncludeResolversMetaExtension}`, `Model\BodyModelsMetaExtension`,
`Support\{ClassLikeDeclarations, SourceTokenDigest, RuntimeOnlySymbols}`. PHPStan's own internal-usage rules report a
use from another root namespace only, so within `OriPhpstan\` the tag is documentation and the phpat rule is the
enforcement; the core's unit tests (root namespace `Tests`) are allowed to read internals in `phpstan.common.neon`.

Baselined reaches (in `tools/phpstan.common.neon`, with counts), left because removing them changes code other branches
edit:
- `NetteTracing\ComponentTree\ComponentTreeTraceHooks` → `ArrayLocals::literal()`, `targets()`, `isKept()` (3);
- `Component\Tracing\StatementMentions` → `ScopeAccess::of()` and its constants (4).

The rule was proven to bite: a probe class in `Forms` taking `SummaryBuilder` and `ClassLikeDeclarations` was reported
by `testTheAreasUseOnlyTheTracingCoresPublicApi`, its `MethodSummaries` parameter was not.

## Step 1: every name that changes (not done on this branch)

| Old | New | Kind | Used by |
|---|---|---|---|
| `orisai.nette.tracing.sharedRichParser` | `orisai.trace.sharedRichParser` | service | `extension.neon`; `config/{component,dic,forms,latte}.neon`; `tests/Toolkit/TracedShapesForTests.php` |
| `orisai.nette.tracing.methodSummaries` | `orisai.trace.methodSummaries` | service | `extension.neon`; `config/{component,forms,latte}.neon`; 7 test files and `tests/Integration/Forms/Narrowing/counting.neon` |
| `orisai.nette.tracing.includeResolvers` | `orisai.trace.includeResolvers` | service and meta key | `extension.neon`; `config/forms.neon`; `IncludeResolversMetaExtension::getKey()` |
| `orisai.nette.tracing.includeResolver` | `orisai.trace.includeResolver` | **tag** | `extension.neon`; `IncludeResolver.php` comment; `tests/Integration/Tracing/Includes/*`; **phpstan-spaghetti `extension.neon:85`** and `tests/Unit/Seam/IncludeResolverTest.php:36,81` |
| `orisai.nette.tracing.bodyModels` | `orisai.trace.bodyModels` | service, **tag** and meta key | `extension.neon`; `config/{component,forms}.neon`; `BodyModelsMetaExtension::getKey()`; `BodyModels.php` comment; `tests/Integration/Component/Invalidation/BodyModelSpawnTest.php`, `tests/Integration/Forms/Vocabulary/Fixtures/vocabulary.neon`; a project's own model service tag (user guide) |
| `orisai.nette.tracing.openQuestions` | `orisai.trace.openQuestions` | service | `extension.neon`; `config/{component,forms,latteForms,latte}.neon`; 2 test neon files |
| `orisai.nette.tracing.forkedRunner` | `orisai.trace.forkedRunner` | service | `extension.neon`; `config/latte.neon`; `tests/Unit/Latte/Bridge/Discovery/discovery-build.php` |
| `orisai.nette.tracing.traceDump` | `orisai.trace.traceDump` | service and **rule identifier** | `extension.neon`; `TraceDumpRule.php:49`; 2 test files; a user's `ignoreErrors` |
| `orisai.nette.tracing.traceLabeller` | `orisai.trace.traceLabeller` | tag | `extension.neon`; `config/{component,forms}.neon`; `TraceLabeller.php` comment |
| `orisai.nette.installedVersions`, `.bootstrapFilesLoader`, `.phpstanConfigSalt`, `.fileHashes`, `.tokenFacts`, `.packageType` | `orisai.trace.*` | services | `extension.neon`; `config/{component,dic,forms,latte}.neon`; `tests/Integration/Configuration/LatteVersionSelectionTest.php`, `tests/Integration/Component/Adds/ComponentAddsInvalidationTest.php`, `tests/Unit/Tracing/Support/TokenFactsWiringTest.php`; `tools/smoke/dmonitor.php` |
| parameter `orisai.nette.tracing.traceModelledBodies` | `orisai.trace.traceModelledBodies` | **option** | `extension.neon` (default and `get(tracing.traceModelledBodies)`), `Configuration` schema; `BodyModels.php` comment; `BodyModelSpawnTest` |
| parameter `orisai.nette.tracing.buildWorkers` | `orisai.trace.buildWorkers` | **option** | `extension.neon` (default, `parametersNotInvalidatingCache` path `[parameters, orisai, nette, tracing, buildWorkers]`, `get()`); 3 tests |
| parameters `orisai.nette.packageType`, `orisai.nette.testPaths` | `orisai.trace.packageType`, `orisai.trace.testPaths` | **options** | `extension.neon`; `config/{component,dic}.neon` (`get(testPaths)`); `PackageType.php` comment |
| `orisai.nette.latte.firstPartyPaths` (as the core's first-party paths) | new `orisai.trace.firstPartyPaths`; Latte's option removed (unreleased) or read from it | **option** | `extension.neon:57,186`; `config/{component,dead-code,dic,forms,latte}.neon`; `src/Latte/Bridge/PhpFactsCache.php`; ~30 integration tests set `latte.firstPartyPaths` |
| `OriPhpstan\Nette\Tracing\Model\{maybe, anyName, unread}` | `OriPhpstan\Trace\Model\…` | **user-facing functions** | `ModelVocabulary` constants, `Model/functions.php`; `models/KdybyReplicatorContainer.php`, `models/NetteFormsBaseControl.php`; a project's model files |
| `OriPhpstan\Nette\Tracing\Testing\dumpTrace` | `OriPhpstan\Trace\Testing\dumpTrace` | **user-facing function** | `Testing/dumpTrace.php`, `TraceDumpRule::FUNCTION`, `Composer.php:114`, `config/component.neon` `scanFiles` |
| `TraceRecording::isDebugFunction()` prefix `oriphpstan\nette\` | a contributed list | code | `TraceRecording.php:937` |
| `ProjectInstalledVersions::PACKAGE` | an argument | code | `ProjectInstalledVersions`, `ComponentModelPackages` |
| `%tmpDir%/orisai-nette/{workers,token-facts}`, label `orisai/phpstan-nette` | `orisai-trace/…` | store paths | `extension.neon` |
| `orisai.nette.tracing.eventHandlerSource` | stays (Nette's tag, read by `NetteTracing\EventHandlerValues`) | tag | — |

The consumer application sets none of these options and names no tag; it is affected by the class moves only (below).
The benchmark app sets none either.

**Order of the coordinated change** (each step green in both libraries):
1. phpstan-nette renames everything in one commit on `v1.x` (unreleased: no aliases). In the same window
   phpstan-spaghetti changes `extension.neon:85` and `IncludeResolverTest.php:36,81` and pins that phpstan-nette
   reference. Until the sibling's commit lands, its resolver is silently unregistered (a tag nobody reads), which its
   `IncludeResolverTest` catches.
2. The CHANGELOG entry lists the renamed options and the rule identifier; the consumer changes nothing (it sets none).
3. Every salt and the result cache invalidate once (meta keys, digests).

Already caused by step 2 (this branch), to land with its merge:
- **phpstan-spaghetti**: `src/Seam/AnalysisRuntime.php:5-6` (`OriPhpstan\Nette\Support\{BootstrapFilesLoader,
  PhpstanRuntimeStubs}` → `OriPhpstan\Nette\Tracing\Support\…`) and `extension.neon:68`
  (`OriPhpstan\Nette\Support\BootstrapFilesLoader::create` → `…\Tracing\Support\…`). Its `SiblingTracingTest` uses
  `SummaryBuilder`, `Ir\Leaf` and `Ir\Node`, of which `SummaryBuilder` and `Node` are now `@internal`: its PHPStan
  run reports `*.internalClass` from the root namespace `Tests` unless it ignores them there.
- **consumer** (`spring-slot3`, read-only here): `tests/PHPStanTests/Latte/Includes/ProviderAvailabilityDomainTest.php:31-32`
  (`Support\PhpstanConfigSalt`, `Support\ProjectInstalledVersions`) and
  `tests/PHPStanTests/LatteForms/LatteFormsReachFloorTest.php:12` (`Support\PhpstanRuntimeStubs`) break at its next lock
  update.

## Cut-over checklist (steps 5–7, from the dry run)

The dry run: a clone of this branch in scratch, `git mv src/Tracing trace/src`, `git mv tests/Unit/Tracing trace/tests`,
the namespace `OriPhpstan\Nette\Tracing` → `OriPhpstan\Trace` (and `Tests\…\Unit\Tracing` → `Tests\OriPhpstan\Trace`,
lowercase `oriphpstan\nette\tracing` → `oriphpstan\trace`) by `sed` over 313 files, a hand-patched Composer autoloader.
**`git filter-repo` is not installed** (the owner installs it on request); the split was emulated with
`git filter-branch --index-filter`.

What broke, in order, and what the cut-over must do:
- [ ] **Autoload**: root `composer.json` `"OriPhpstan\\Trace\\": "trace/src"`, autoload-dev
      `"Tests\\OriPhpstan\\Trace\\": "trace/tests"`; every profile's vendor directory needs `composer dump-autoload`
      (the worktrees' hard-linked vendors too). PHPStan's phar loads the autoloader by its real path: a vendor directory
      shared by symlink loads the wrong project.
- [ ] **Code-version salts**: `SourceTreeDigest::of()` throws on a missing root, so every `*CodeVersion::SALTED_PACKAGES`
      entry `'Tracing'` must become the trace sources (`../trace/src` worked in the dry run). After step 7 the core is in
      `vendor/`: salt it by the installed package's reference (`ProjectInstalledVersions`) instead of hashing files.
- [ ] **`CodeVersionSaltReachTest`**: `SourceReach::of(src)` scans only `src/`, so the reach into `trace/src` is
      silently not checked (it passed in the dry run for that reason). Extend the reach to `trace/src`, later to the
      package's reference.
- [ ] **`AnswerMemoPropertiesTest`**: its `DIRECTORIES` has `'Tracing'` under `src/` (fails: directory does not exist);
      the core's entries move to a twin test in the trace package.
- [ ] **phpat**: `LayeringTest` and `TracingApiTest` build namespaces as `self::ROOT . '\Tracing'`, which no `sed` of the
      namespace catches: the rules then select nothing and stay green silently. Rewrite them to `'OriPhpstan\Trace'`
      (done in the dry run); the core's own rule moves to the trace package (its `BoundaryTest`).
- [ ] **PHPStan configuration**: `tools/phpstan.common.neon` names `../tests/Unit/Tracing/Fixtures`,
      `SoundnessPhp85Test.php`, `../src/Tracing/Includes/IncludeSite.php`, `IncludeAnswer.php`,
      `Model/BodyModelRegistry.php`, `Parse/SharedRichParser.php` and its test, and the internal-use ignore
      `../tests/Unit/Tracing/*`; an `excludePaths` entry without `(?)` aborts the analysis. `tools/phpcs.xml:28`
      excludes `tests/Unit/Tracing/Fixtures/*`.
- [ ] **Paths of `make`**: `cs`, `csf`, `lint`, `phpstan` and the phpunit suites (`tools/phpunit.xml`: `../tests/Unit`,
      `../src` for coverage) do not include `trace/`: add it, or the moved code is unchecked.
- [ ] **`config/component.neon` `scanFiles`**: `../src/Tracing/Model/functions.php` and `../src/Tracing/Testing/dumpTrace.php`
      belong to `trace/extension.neon`.
- [ ] **`trace/extension.neon`**: the core's services read options through `@orisai.nette.configuration::get(...)`
      (Nette's `Configuration`): the trace package needs its own option schema (step 1's names). The core's services
      to move: `forkedRunner`, `installedVersions`, `bootstrapFilesLoader`, `sharedRichParser`, `methodSummaries`,
      `includeResolvers` and its meta extension, `bodyModels` and its meta extension, `phpstanConfigSalt`,
      `fileHashes`, `openQuestions`, `tokenFacts`, `packageType`, `traceDump`, `TraceDumpRule`, `RerunValueExtension`.
      `NetteBodyModels` and `EventHandlerValues` stay. Unnamed tagged services (`*MetaExtension`, `TraceDumpRule`,
      `RerunValueExtension`) register twice if two dependents include the file (open question 4).
- [ ] **Tests that need the domains stay in phpstan-nette** (all 24 core test classes use phpstan-nette's
      `BaseTestCase` and `VersionGroupGate`; the trace package needs its own small toolkit). Domain-driven, keep as
      integration tests of phpstan-nette, add core twins over `TracedValueHooks` where the plan says so:
      `Debug/TraceDumpRuleTest`, `Debug/TraceDumpNeutralityTest` (fixtures `tests/Fixtures/Tracing/Debug/phpstan.neon`
      with forms and components), `SharedMethodSummariesTest`, `Summary/SharedParseParityTest` (Latte's
      `RenderFactsAssembler`, `DiscoveryResolver`), `Parse/OneParsePerFileTest` (forms and tracing together),
      `Parse/SharedRichParserTest` (`CountingParser` of the toolkit), `Support/TokenFactsWiringTest` (the forms, tree and
      discovery value extensions), `Support/TestCodeTest` (`ComponentAddsValueExtension`, `ComponentModelPackages`),
      `Support/RuntimeClassesTest` (a Latte fixture class). The neon fixtures `sharedSummaries.neon`,
      `sharedParseParity.neon`, `parse-count.neon`, `token-facts-wiring.neon` include phpstan-nette's whole
      `extension.neon` and `tests/autoload.php`.
- [ ] **Neutral as is** (run in the dry run with only the namespace changed): `ComposerTest`, `SoundnessTest`,
      `SoundnessPhp85Test`, `SummaryBuilderTest`, `FlowPartitionTest`, `DeclaredClassesTest`, `ForkedRunnerTest`,
      `OpenQuestionsTest`, `QuestionMemoTest`, `BootstrapFilesLoaderTest`, `PackageTypeTest`, `PhpstanConfigSaltTest`,
      `ProjectInstalledVersionsTest`, `RerunValueExtensionTest`, `TokenFactsStoreTest` with `TracedValueHooks`,
      `MarkState`, `PartitionState` and `Fixtures/` (but for the base class and the gate).
- [ ] **Literal-length code**: `TraceRecording::isDebugFunction()` compares a 17-character prefix
      `'oriphpstan\\nette\\'`; a `sed` of the namespace leaves the length wrong. Change it by hand (or with step 1).
- [ ] **Tools**: `tools/profiling/sampler.php` and `instrumentation-lean.patch` (9 hunks) name `src/Tracing`
      regions; the benchmark app's `tools/autoload.php` maps only `OriPhpstan\Nette\` and `OriPhpstan\Spaghetti\` to
      the libraries under test, its `tools/profile/sampler.php` matches `Tracing/…` paths.
- [ ] **History split**: `--subdirectory-filter trace` keeps only the history after the move. With path renames the
      older history follows. Emulated with filter-branch, the result on this branch: 136 of 881 commits, 148 files,
      6.3 MiB pack, 13 s; `PhpstanConfigSalt` keeps its 7 commits from 2026-11-19, `ProjectInstalledVersions` from
      2026-09-29, `Composer` 61 from 2026-11-15. The filter-repo equivalent:

      ```sh
      git filter-repo --path src/Tracing/ --path tests/Unit/Tracing/ \
        --paths-from-file moved-support.txt \
        --path-rename src/Tracing/:src/ --path-rename tests/Unit/Tracing/:tests/ \
        --path-rename tests/Unit/Support/:tests/Support/
      ```

      where `moved-support.txt` lists `src/Support/<class>.php` and `tests/Unit/Support/<class>Test.php` of the 15 moved
      classes (and `tests/Unit/Support/token-facts-wiring.neon`, `TokenFactsWiringTest.php`). If the cut happens after
      step 5 (`trace/`), add `--path trace/ --path-rename trace/:` too. A class that lived elsewhere before
      `src/Tracing` needs its old path listed as well (`git log --follow --name-only` of each file lists them).
- [ ] **phpstan-spaghetti and the consumer**: see "Already caused by step 2"; at step 5 also the sibling's
      `src/Seam/IncludeResolver.php`, `tests/Unit/Seam/IncludeResolverTest.php`, `tests/Unit/Typing/SiblingTracingTest.php`
      and its `SeamTest` (it pins that only `Seam\` names `OriPhpstan\Nette\`; `OriPhpstan\Trace\` needs the same pin),
      and the consumer's `ProviderAvailabilityDomainTest` (`Tracing\Summary\MethodSummaries`).
- [ ] **The target skeleton** `../phpstan-trace` has `tests/Unit/Architecture/BoundaryTest.php` and no `src/`; the split's
      `tests/` layout (`tests/Compose`, `tests/Support`, …) must match its phpunit and phpat configuration, or the split
      renames `tests/Unit/Tracing/` to `tests/Unit/` instead.

## Decisions for the owner before the cut

1. **Multi-domain contracts before or after the split?** Recommendation: before (step 4), as the study says. Example:
   the tree's ids `cmp:` → `tree:cmp:` bump `ChildAnswerStore::FORMAT_VERSION` once inside one repository instead of a
   core release plus two dependent releases.
2. **More precise answers from a merged walk?** Not needed for the cut; decide at step 9. Recommendation: allow per
   domain pair with a differential test ("at least as precise"), as already ruled for tree answers projected from forms.
3. **Non-object values in the core?** Recommendation: decide before step 4 freezes `TraceHooks::value()`; if a query
   domain is planned, reserve a per-domain abstract value in the locals now (a `null` default keeps today's answers).
4. **Who includes `phpstan-trace/extension.neon`?** Recommendation: the dependents include it and the trace package's
   unnamed services get names, so a double include merges instead of registering twice (the dry run found 4 unnamed
   tagged services: the two meta extensions, `TraceDumpRule`, `RerunValueExtension`). The consumer then adds no line.
5. **`Lifecycle::external()` as a core entry point?** Recommendation: not for the cut; move it when the query domain
   needs it.
6. **Gates and profiling tools?** Recommendation: a copy in phpstan-trace at the split (they are 683 identical lines),
   a dev package later if a third repository needs them. The dry run shows `tools/profiling` names core paths, so it
   changes with the cut anyway.
7. **Shared store format?** Recommendation: the core offers the validation (hashes, absent classes, fingerprints) and
   the atomic write; each package keeps its value type.
8. **New: the option names** of step 1 (`orisai.trace.*`, `orisai.trace.firstPartyPaths` replacing
   `orisai.nette.latte.firstPartyPaths`). Example: a project that set `orisai.nette.latte.firstPartyPaths` must set
   `orisai.trace.firstPartyPaths`; does Latte keep its own option defaulting to it, or is it removed (the study: removed)?
   Recommendation: removed, Latte reads the core's.
9. **New: `@internal` tests across root namespaces.** Example: phpstan-spaghetti's `SiblingTracingTest` reads
   `SummaryBuilder`, now `@internal`. Recommendation: the core's internals stay readable for tests by an ignore in each
   dependent, or `SummaryBuilder` gets a public test seam; prefer the ignore (tests of internals are pins, not API).

## Remaining

- Step 2's content changes: the `ScopeValueTyper` split, a neutral read-ahead pass, `PhpstanConfigSalt` without
  `Nette\Utils\Finder` (behaviour-preserving: the files only feed an any-file mention check), the two baselined reaches
  (`ArrayLocals` helpers, `ScopeAccess`) replaced by public calls. Best done after `wip/perf` and `wip/template-props`
  are merged.
- Step 1 in a quiet window, together with phpstan-spaghetti.
- CI: the push of `wip/trace-extract` was refused by the permission system in this session; local results only.

## CHANGELOG

Under `### Internal`: The tracing core's neutral support (file hashes, token digests and facts, the configuration salt,
installed versions, package type, test paths, the bootstrap files loader, PHPStan's runtime stubs, the runtime class
guard, the first-party reader contract) moved from `OriPhpstan\Nette\Support` to `OriPhpstan\Nette\Tracing\Support`; the
core's public API is pinned by an architecture rule, its internals are `@internal`. Stores of every area are rebuilt
once.

## follow-ups

- Replace `Nette\Utils\Finder` in `Tracing\Support\PhpstanConfigSalt::mentionedRuntimeOnlySymbols()`; then drop
  `Finder` from `LayeringTest::testTheTracingCoreDependsOnlyOnItselfPhpstanAndPhpParser`.
- Offer the array-locals helpers and a statement's scope access through public core calls; drop the two baselined
  `phpat.testTheAreasUseOnlyTheTracingCoresPublicApi` entries of `tools/phpstan.common.neon`.
- `ProjectInstalledVersions::PACKAGE` as an argument (step 1).
- `TraceRecording::isDebugFunction()`: a contributed list of debug-function prefixes instead of the package prefix.

## rulings to record

None new. (The branch applies "the neutral tracing core stays free of Nette/forms/Latte knowledge" to the moved support:
the core rule now covers it, with `Composer\InstalledVersions` allowed and `Nette\Utils\Finder` as a recorded leak.)

## user guide

Nothing changes for users on this branch (no option, tag or function renamed).

## internals docs

`docs/internals/testing.md`, section "Architecture rules", replace the first and third bullets and add one:

> - the tracing core (`Tracing`) depends only on itself, PHPStan, PhpParser, PHP's own classes (the global namespace)
>   and `Composer\InstalledVersions` (and, until a follow-up, `Nette\Utils\Finder`);
> - `Support` depends on no area but the core's support (`Tracing\Support`);
> - no class outside the core depends on a core class `tests/Architecture/TracingApiTest.php` does not list as the
>   core's public API; the listed classes are those without `@internal`, and a new reach is a deliberate addition
>   there;

and in the bullets of `Dic`, `Forms`, `Component`, `LatteForms` and `LatteComponent`, "the tracing" reads "the tracing
(but the core's support, `Tracing\Support`)".

`docs/internals/tracing.md` (shared, for the coordinator): every mention of `Support\FileHashes`,
`SourceTokenDigest`, `SourceTreeDigest`, `TokenFactsStore`, `PhpstanConfigSalt`, `ProjectInstalledVersions`,
`BootstrapFilesLoader`, `PhpstanRuntimeStubs`, `RuntimeClasses`, `TestCode`, `PackageType`, `FirstPartyFileReader`
names `Tracing\Support\…` now (`grep -rn 'Support\\\(FileHashes\|SourceT\|TokenFacts\|PhpstanConfig\|ProjectInstalled\|BootstrapFiles\|PhpstanRuntime\|RuntimeClasses\|TestCode\|PackageType\|FirstPartyFileReader\)\|src/Support/' docs`).
