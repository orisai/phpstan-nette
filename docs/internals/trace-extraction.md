Maintainer documentation; the user-facing guide is ../README.md.

# Extracting the tracing core into `orisai/phpstan-trace` (study)

A read-only study of 2026-11-28 at `31ff0ca0` (branch `wip/trace-design`), with orisai/phpstan-spaghetti at `ec2c26d`.
Status 2026-11-29: step 2 (the neutral `Support` classes, not the scope typer nor the read-ahead driver) and step 3 (the
public API, with two baselined reaches) are done on `v1.x` (the merge of `wip/trace-extract`); section 1 holds the
re-measured tables, section 5 the names of step 1 and the cut-over checklist found by a dry run of steps 5–7. Step 1
(the names) is done on `v1.x` (2026-11-29): the table below is the applied rename. Step 5 (the subpackage directory) is done
too: the core is `trace/src` (`OriPhpstan\Trace\`), its configuration `trace/extension.neon`, its tests
`trace/tests/Unit` (`Tests\OriPhpstan\Trace\Unit\`) with a toolkit of its own (`trace/tests/Toolkit`: `BaseTestCase`,
`FileSystem`, `CountingParser`); the domain-driven tests of the checklist stay in `tests/Unit/Tracing`. The salts hash
the core through `SourceTreeDigest::traceSources()` under the label `Tracing`, `CodeVersionSaltReachTest` and
`AnswerMemoPropertiesTest` read `trace/src` too, the phpat rules name `OriPhpstan\Trace` (both proven to bite again),
and `PhpstanConfigSalt` lists files with SPL iterators instead of `Nette\Utils\Finder`. Steps 6 and 7 are done as well: `git filter-repo` of
a clone (the paths `git log --follow` lists for every file of `trace/`, renamed `src/Tracing/` → `src/`,
`tests/Unit/Tracing/` → `tests/Unit/`, `config/trace.neon` → `extension.neon`, `trace/` → root; the five old paths still
used by phpstan-nette left out) was merged with `--allow-unrelated-histories` into the skeleton of orisai/phpstan-trace,
whose `v1.x` holds both histories; this package requires `orisai/phpstan-trace: 1.x-dev`. Open question 4 is decided by
PHPStan: it rejects a configuration file included twice (`DuplicateIncludedFilesException`), so no dependent includes the
core's `extension.neon`; phpstan/extension-installer includes it (it is a `phpstan-extension`), an application without the
installer adds it, and this package's own installs ignore it in the installer (`composer.json`) and include it through
`tests/extension.neon`. Step 8 (the core's runner, salt and validated store replacing phpstan-spaghetti's and the three
stores here) is the next step. The owner's direction (2026-11-28): "When we are completely done with phpstan-nette and
phpstan-spaghetti, it will become time to separate tracing into new repository phpstan-trace so both can depend on the
shared core." Later domains are expected to overlap with today's walks (see
[query-tracing-study.md](query-tracing-study.md)). The core's contracts must therefore allow several domains on one
walk, although each domain runs its own walk today. The merged walk itself is the last step of the build order, but it
is expected.

Measured means: counted by a script in the [appendix](#appendix-scripts) or read in the named file. Inferred means: my
reading, marked as such.

## Summary

**Findings**

1. **The core is already clean of framework code where phpat can see it.**
   - `src/Tracing/` has 46 files and 10,396 lines (measured). phpat already pins that it depends only on itself, PHPStan,
     PhpParser and the global namespace (`tests/Architecture/LayeringTest.php::testTheTracingCoreDependsOnlyOnItselfPhpstanAndPhpParser`).
   - A grep for Nette, forms, Latte, template, component and signal names, and for node attributes, finds no
     framework class, string or method special case in the code.
   - It finds these leaks instead, all of which are names and wiring:
     - the model vocabulary's function names spell `oriphpstan\nette\…` (`src/Tracing/Model/ModelVocabulary.php:15-19`);
     - every service, tag and parameter is named `orisai.nette.tracing.*` (`extension.neon:39-82`,
       `src/Tracing/Model/BodyModelsMetaExtension.php:22`);
     - the core's first-party paths are Latte's option `latte.firstPartyPaths` (`extension.neon:57`,
       `config/forms.neon:482`, `config/component.neon:59,69`);
     - one comment names `@form-adds` (`src/Tracing/Compose/TraceHooks.php:145`).
2. **The neutral code that must move with the core lives outside `src/Tracing/`.** It is about 3,000 lines:
   - 12 classes of `Support` (948 lines). One of them hard-codes the package name:
     `ProjectInstalledVersions::PACKAGE = 'orisai/phpstan-nette'`.
   - The core's only `ExpressionTypes` implementation, `Latte\Bridge\Tracing\ScopeValueTyper` (749 lines). It is tied to
     `LatteAnalysisCache`.
   - The first-party read-ahead driver, `PreAnalysisIndexBuilder::readAhead()` in Latte's discovery.
   - Three hand-rolled stores with validated read sets: Forms' `DependencyRecorder`, `ChildAnswerStore` and
     `ResolvedAppendStore`.
   - The gates tooling: `tools/gates/gates.sh` and `tests.sh` are byte-identical in both repositories (683 lines).
3. **Domains reach deep into the core, beyond its interfaces.** 37 source files in five domain namespaces import 22
   core types (measured, [Dependency graph](#dependency-graph-today)). They use:
   - `Composer`, `PathState`, `Values`, `ValueId`, `Flow` and `Frame` as plain classes;
   - `Dispatch\CallResolver`, `DeclaredClasses`, `DeclarationMemo`, `Summary\BodyNodes`, `ArrayLocals` and
     `VendorBoundary` as utilities.

   The public API the core must commit to is about 30 types. Only `Ir`, most of `Summary` and the composition traits
   can become internal.
4. **phpstan-spaghetti uses almost nothing of the core today.** Its seam uses two `Support` classes
   (`src/Seam/AnalysisRuntime.php`), and one test reads `SummaryBuilder` (`tests/Unit/Typing/SiblingTracingTest.php`).
   It duplicates what the core package should own:
   - a forked runner (`Summary\WalkRunner`, 425 lines);
   - a better config salt (`Summary\SummarySalt`, 461 lines; its follow-up 17 asks phpstan-nette to adopt its rules);
   - read-set validation (`WalkDependencies`, `InstalledPackages`);
   - its own rich parse (`Includes\SourceFiles`);
   - the gates.
5. **"Several domains on one walk" already exists, in one hand-made form.** The component tree is a sub-state that
   three domains carry inside their own state:
   - `FormsTraceState` holds a `ComponentTreeState` (`src/Forms/Tracing/FormsTraceState.php:19`);
   - `TemplateTraceState` and `AttachmentTraceState` implement `ComponentTreeHolder`.

   The hooks compose either by delegation (`FormsTraceHooks` forwards 23 of the 24 hook methods, all but `replaces()`, to
   `ComponentTreeTraceHooks`, `src/Forms/Tracing/FormsTraceHooks.php:569-971`) or by a helper
   (`ComponentTreeModel`, used by `LatteTraceHooks` and `AttachmentTraceHooks`).

   The core's contract assumes one domain per walk in six places: one `DomainState` per path, one `TraceHooks`, one
   observer, one budget, one set of boolean answers per call, and one program.

**Recommendations**

1. **Make the boundary real inside this repository first.**
   - Move the core and its neutral helpers into a subpackage directory `trace/` with namespace `OriPhpstan\Trace`, its
     own `composer.json`, tests and phpunit configuration, autoloaded by this repository.
   - Rename the services and options to `orisai.trace.*`.
   - Add a phpat "public API" rule: domains may use only the listed core types.

   Only then split the history with `git filter-repo --subdirectory-filter trace`. Every step keeps both libraries
   green ([Migration sequence](#5-migration-sequence)).
2. **Before the split, change the cheap contracts that decide whether a merged walk is possible later.** Adding them
   after the split costs coordinated changes in three repositories.
   - a keyed set of domain states per path;
   - per-domain hooks and opacity routing;
   - a per-domain budget;
   - a list of observers;
   - domain-namespaced value ids.

   Each has a single-domain adapter, so today's walks change no answer ([Contract](#3-several-domains-on-one-walk)).
3. **Do not build the merged walk itself as part of the extraction.** Its conflicts are named below. At least two of
   them (programs and identical answers) cannot be merged cheaply.
4. **Before the core's contracts are fixed, the owner decides** whether the core carries non-object values (string
   templates) and which entry points it offers beyond component owners and scripts. Study 2 shows that a query domain
   needs both ([Open questions](#6-open-questions-for-the-owner)).

Size estimate (from the inventory):
- **src:** about 12,600 lines move (core 10,396; neutral support about 950; typing about 860; read-ahead driver about
  100; a generic validated store about 350).
- **Tests:** about 6,000 lines move (core unit tests 4,122; support tests about 900; ported core-in-disguise tests about
  800; fixtures).
- **Imports rewritten:** 37 src files and about 36 test files in phpstan-nette; 1 seam file, 1 test and
  `extension.neon` in phpstan-spaghetti.

## 1. The boundary

### Inventory of `src/Tracing/`

Re-measured at the merge of `wip/trace-extract` into `v1.x` (2026-11-29, after step 2:
`find src/Tracing -name '*.php' | xargs cat | wc -l`): 79 files, 15,185 lines. The study's table of 2026-11-28
(46 files, 10,396 lines) is superseded.

| Namespace | Files (lines) | Role | Visibility |
|---|---|---|---|
| `Compose` | 19 (6,981) | composing paths over programs; `Composer` 3,356, `CallableComposition` 1,333 | public but `CallableComposition`, `ArrayLocals` (`@internal`) |
| `Debug` | 6 (1,511) | `dumpTrace()`: `TraceDump`, `TraceDumpRule`, `TraceRecording`, `TraceHistory`, `ShortNamePrinter`, contract `TraceLabeller` | only `TraceLabeller` public |
| `Dispatch` | 3 (651) | `CallResolver`, `DeclaredClasses`, `DeclarationMemo` | public |
| `Includes` | 6 (363) | `IncludeResolver` contract with `IncludeSite`, `IncludeAnswer`, `IncludeReach`; `IncludeResolvers`, its meta extension | the contract public, the registry and meta extension internal |
| `Ir` | 11 (696) | the summarised program | `Leaf`, `CallSite`, `CallableCreation` public, the rest internal |
| `Model` | 6 (251) | body models | public but `BodyModelsMetaExtension` |
| `Parse` | 2 (246) | `SharedRichParser`, `RetainingParser` | public |
| `Summary` | 6 (1,702) | summaries per body | public but `SummaryBuilder`, `ScopeAccess` |
| `Support` | 18 (2,700) | the stores' bookkeeping (`OpenQuestions`, `QuestionMemo`), `ForkedRunner`, and the 15 classes moved by step 2 | public but `ClassLikeDeclarations`, `SourceTokenDigest`, `RuntimeOnlySymbols` |
| `Testing` | 1 (11) | `dumpTrace()` | user-facing |
| root | `VendorBoundary` (73) | first-party paths | public |

### Neutral code outside `src/Tracing/` that must move

| Class (lines) | State | Leak to fix |
|---|---|---|
| the 15 classes of `Support` that are neither Nette's nor the component model's (1,637 lines at the merge) | **moved** to `Tracing\Support` (step 2, 2026-11-29) | `ProjectInstalledVersions::PACKAGE = 'orisai/phpstan-nette'` (take the package name as an argument); `PhpstanConfigSalt` lists the analysed paths with `Nette\Utils\Finder` (replace by a `RecursiveDirectoryIterator`; allowed in `LayeringTest` until then); `PackageType`/`TestCode` read `orisai.nette.packageType`/`testPaths` |
| `Latte\Bridge\Tracing\ScopeValueTyper` (749), `Latte\Bridge\ValueDependencyLog` (112) | not moved | the split of the plan: a core typer with a cache interface, Latte's describing part (`PhpDocTypeQualifier`) |
| `PreAnalysisIndexBuilder::readAhead()` | not moved; its contract `FirstPartyFileReader` moved | a neutral `ReadAhead` pass in the core, called by Latte's build |
| `Forms\Cache\DependencyRecorder` (280), `FingerprintValidator` (21), `RecordingParser` (47), `ExpressionDependencies` (171); `Component\Tracing\ChildAnswerStore`, `Events\ResolvedAppendStore`; `Latte\Bridge\AbsentClassLog` (41) | not moved | one core validated store (key, salt, read set with hashes, absent classes, fingerprints; the domain keeps the value type) |
| value extensions `ComponentTreeValueExtension`, `FormsValueExtension`, `NetteTracing\EventHandlerValues` | not moved | a core `FileTokensValueExtension` plus a neutral "question → answer" value extension; they now share `Tracing\Support\TokenFactsStore` |
| `Latte\Bridge\Tracing\AssignedValueTyper` (1,285) | not moved | inferred: one scope-less typer in the core, the template part injected |
| `Configuration\Configuration` | not moved | the core's services read options through `@orisai.nette.configuration::get(...)` (`tracing.buildWorkers`, `tracing.traceModelledBodies`, `latte.firstPartyPaths`, `packageType`): the trace package needs its own options object or plain parameters |
| `tools/gates/` | unchanged | open question 6 |

What stays in phpstan-nette: `NetteTracing`, `DicTracing`, the domains, and of `Support` only `MagicProperties`,
`ComponentModelPackages` and `ConfiguredCalls`.

### What inside the core knows a domain

Measured by grepping `src/Tracing` for framework names, quoted method names and node attributes (the last six rows
re-measured on 2026-11-29 after step 2, also with `grep -rn "orisai\.\(nette\|trace\)" src/Tracing`). The quoted names are
all PHP's own: `__get`, `__invoke`, `getIterator`, `offsetGet`, `extract` and the like. The only attribute names are
the core's own: `orisai.trace.arrayLocals`, `orisaiPipedCall`.

| Leak | Where | Fix |
|---|---|---|
| model vocabulary functions in the package namespace | `ModelVocabulary::MAYBE = 'oriphpstan\nette\tracing\model\maybe'` (`src/Tracing/Model/ModelVocabulary.php:15-19`), `functions.php` | `OriPhpstan\Trace\Model\maybe()` etc.; user model files change their `use function` (unreleased: no alias) |
| service, tag, parameter names | `orisai.nette.tracing.sharedRichParser`, `.methodSummaries`, `.bodyModels` (service and tag), `.eventHandlerSource` tag, `orisai.nette.tracing.traceModelledBodies` (`extension.neon:18-82`), meta key `orisai.nette.tracing.bodyModels` (`BodyModelsMetaExtension.php:22`) | `orisai.trace.*`, defined in the trace package's own `extension.neon` |
| first-party paths owned by Latte | `MethodSummaries` `analysedPaths: @orisai.nette.configuration::get(latte.firstPartyPaths)` (`extension.neon:57`) and the domains' `VendorBoundary` (`config/forms.neon:482`, `config/component.neon:59,69`) | an `orisai.trace.firstPartyPaths` option; Latte reads it |
| domain vocabulary in a contract comment | `TraceHooks::replaces()` names `@form-adds`, `@form-replicator` (`TraceHooks.php:145`); `CallableComposition.php:733` names "its events, its signals" | wording only |
| framework-shaped but neutral vocabulary | `TraceHooks::eventHandlers()` and `Composer::fireEvent()` encode "a call naming no method runs an event property's handlers" (SmartObject's `__call()`, [tracing.md](tracing.md#opaque-calls)); `terminates()`/`mayTerminate()` mirror PHPStan's `earlyTerminatingMethodCalls` | none needed; documented as generic (an event is any property-held handler list) |
| not a leak, but a coupling to other extensions' visitors | `SharedRichParser` applies every `phpstan.parser.richParserNodeVisitor`: Forms' tagging visitors, the component visitors, and phpstan-spaghetti's `SeedVisitor` markers (pinned harmless by phpstan-spaghetti's `SiblingTracingTest`) | the core's stores must salt with the visitor classes (phpstan-spaghetti's parse salt does, [its caches table](../../../phpstan-spaghetti/docs/internals/architecture.md#caches-and-what-invalidates-them)) |
| the dump function's name | `TraceDumpRule::FUNCTION = 'oriphpstan\nette\tracing\testing\dumptrace'`, `Composer::ANALYSIS_ONLY_FUNCTIONS` (the debug functions a trace skips) | `OriPhpstan\Trace\Testing\dumpTrace` |
| the library's own testing namespace | `TraceRecording::isDebugFunction()` skips every `oriphpstan\nette\…\testing\…` function: it knows the Nette package's testing functions (`dumpComponent()`, …) | a list of debug-function prefixes the domains contribute (a tag or a parameter) |
| rule identifier | `orisai.nette.tracing.traceDump` (`TraceDumpRule`) | `orisai.trace.traceDump` |
| result-cache meta keys | `orisai.nette.tracing.bodyModels`, `orisai.nette.tracing.includeResolvers` | `orisai.trace.*` |
| store directories and labels | `%tmpDir%/orisai-nette/workers` and label `orisai/phpstan-nette` (`ForkedRunner`), `%tmpDir%/orisai-nette/token-facts` | `orisai-trace/…`, the label of the package building |
| a Nette dependency | `PhpstanConfigSalt` uses `Nette\Utils\Finder` | a plain iterator |

### Dependency graph today

Re-measured at the merge of `wip/trace-extract` (2026-11-29): 98 source files outside the core import 49 core types
(the study: 37 files and 22 types; the difference is mostly the moved support, now imported by `Latte` 39 files,
`Component` 18, `Forms` 17, `NetteTracing` 12, `Dic` 7, `LatteForms` 3, `DicTracing` 1, `Support` 1). The table below
is the study's measurement of 2026-11-28.

Measured with `coreuse.php`: imports of `OriPhpstan\Nette\Tracing\*` per area outside the core. The number after each
type is how many files import it.

| Area (files) | Interfaces | Core classes used directly (non-interface coupling) |
|---|---|---|
| `NetteTracing` (11) | `TraceHooks` 2, `DomainState` 2, `ExpressionTypes` 1, `Model\BodyModels` 1, `Summary\BodyCollector` 1 | `Composer` 1, `PathState` 5, `Flow` 4, `Frame` 4, `ValueId` 3, `Values` 2, `OpaqueCall` 1, **`ArrayLocals` 1**, **`Dispatch\DeclaredClasses` 1**, **`DeclarationMemo` 1**, `Ir\CallableCreation` 1, `Summary\BodyNodes` 2, `MethodSummaries` 2, `MethodSummary` 1, `VendorBoundary` 3 |
| `Forms\Tracing` (6) | `TraceHooks`, `DomainState`, `BudgetListener`, `PathObserver`, `ExpressionTypes` 2 | `Composer`, `PathState` 3, `Flow` 2, `Frame` 4, `ValueId` 3, `Values`, `OpaqueCall`, `CallResolver`, `Ir\CallSite`, `MethodSummaries`, `VendorBoundary` 2 |
| `Component\Tracing` (8) | `TraceHooks`, `DomainState`, `ConvergingState` | `Composer` 2, `PathState` 3, `Flow` 2, `Frame` 3, `ValueId` 4, `Values`, `OpaqueCall`, `CallResolver` 3, `DeclarationMemo`, `Ir\CallSite`, `Ir\CallableCreation` 2, `Ir\Leaf`, **`Model\BodyModelRegistry`**, `MethodSummaries` 3, **`Summary\ScopeAccess`**, `VendorBoundary` 4 |
| `Latte\Bridge\Tracing` (9) and `Latte\Bridge` (2) | `TraceHooks` 2, `DomainState`, `PartitionedState`, `ExpressionTypes`, `BodyCollector` | `Composer`, `PathState` 3, `Flow` 2, `Frame` 6, `ValueId` 2, `Values` 2, `OpaqueCall` 2, `CallResolver` 7, `Ir\CallSite`, `BodyNodes` 3, `MethodSummaries` 7, `MethodSummary`, `VendorBoundary` 4 |
| `DicTracing` (1) | — | `Frame` |

What the domains call on those classes (measured by grep over the domain directories):
- **`Values` and `ValueId`:** `Values::of` 42 times, `ValueId::ENTRY` 45, `ValueId::isAllocation` 33, `allocatedClass` 29,
  `result` 13, `Values::reachable` 11.
- **The boundary and dispatch:** `$this->boundary->isFirstParty` 26; `CallResolver::resolve`, `nativeMethodOn` and
  `receiverClass` 13 together.
- **`PathState`:** `getDomain`/`withDomain` 39 each, `getVar` 25, `local` 14, `withVar` 7, `field`, `withField`,
  `localsKey` and `withoutActivation`.

So the domains rely on the core's representations: the string ids with their `@` prefix rules, the heap layout, and
the path variables as strings. They are not hidden behind a facade.

Inside the domains, the component tree is a dependency of three other domains:
- `Forms\Tracing` depends on `NetteTracing\ComponentTree\ComponentTreeTraceHooks` and `ComponentTreeState`;
- `Latte\Bridge\Tracing` and `Component\Tracing` depend on `ComponentTreeModel` and `ComponentTreeHolder`.

All of that stays inside phpstan-nette.

### The public API the core commits to

The API is pinned by `tests/Architecture/TracingApiTest.php` (step 3, 2026-11-29): no class outside
`OriPhpstan\Nette\Tracing` may depend on a core class it does not list. The list is every core class without
`@internal` (54 types). A new core class is internal for the domains until it is added there, so a widening is always a
deliberate edit of that file.

Additions to the study's list, each deliberate:
- `CallableTarget`: the `HandlerArguments` contract hands it (`HandlerArguments::of(CallableTarget $handler, …)`),
  and `Forms\Tracing\FiredHandlerArguments` implements it. The study had it internal.
- `HandlerArguments`, `TraceRecorder`: contracts added since the study.
- `Includes\IncludeResolver`, `IncludeSite`, `IncludeAnswer`, `IncludeReach`: the include contract (planned in the
  study, now built); `Component\Tracing\AttachmentTraceHooks` and phpstan-spaghetti's seam use them.
- `Debug\TraceLabeller`: the dump's label contract, implemented by `ComponentTreeTraceLabeller` and
  `FormsTraceLabeller`.
- `Model\BodyModelRegistry`: kept public (the study wanted it replaced); `Component\Tracing\ModelledMembers` asks it
  which members are modelled, which is the registry's purpose.
- `Model\FileBodyModels`, `Model\ModelVocabulary`, `Parse\*`, `VendorBoundary`: services and user-facing names.
- the whole of `Support` but its three helpers: `OpenQuestions`, `QuestionMemo`, `ForkedRunner` and the moved support.

Internal (`@internal`): `Ir\{Arm, Branch, Jump, Loop, MagicCall, Node, PropertyAccess, TryNode}`,
`Summary\{SummaryBuilder, ScopeAccess}`, `Compose\{CallableComposition, ArrayLocals}`,
`Debug\{TraceDump, TraceDumpRule, TraceHistory, TraceRecording, ShortNamePrinter}`,
`Includes\{IncludeResolvers, IncludeResolversMetaExtension}`, `Model\BodyModelsMetaExtension`,
`Support\{ClassLikeDeclarations, SourceTokenDigest, RuntimeOnlySymbols}`. PHPStan's own internal-usage rules report a
use from another root namespace only, so within `OriPhpstan\` the tag is documentation and the phpat rule is the
enforcement; the core's unit tests (root namespace `Tests`) may read internals (`tools/phpstan.common.neon`), and so may
a dependent's tests through an ignore of their own ([design-rulings.md](design-rulings.md#the-tracing-cores-public-api-2026-11-29)).

Baselined reaches (in `tools/phpstan.common.neon`, with counts), left because removing them changes code other branches
edited ([follow-ups.md](follow-ups.md#architecture)):
- `NetteTracing\ComponentTree\ComponentTreeTraceHooks` → `ArrayLocals::literal()`, `targets()`, `isKept()` (3);
- `Component\Tracing\StatementMentions` → `ScopeAccess::of()` and its constants (4).

The rule was proven to bite: a probe class in `Forms` taking `SummaryBuilder` and `ClassLikeDeclarations` was reported
by `testTheAreasUseOnlyTheTracingCoresPublicApi`, its `MethodSummaries` parameter was not. The code merged on `v1.x`
since the branch's base (template properties, the perf round, the event senders) reaches no further: no addition to the
list was needed.

A public API that exposes `PathState`'s string ids is a real commitment, because every domain encodes them. The
alternative, a facade over ids, is a rewrite of every domain file. **I recommend committing to the ids as they are and
documenting the `@` prefix as the core's namespace.** Section 3 then adds a domain prefix.

## 2. phpstan-spaghetti

**What it uses today through `Seam\`.**
- The one seam class, `src/Seam/AnalysisRuntime.php`, calls `Tracing\Support\PhpstanRuntimeStubs::ensureLoaded()`
  and `Tracing\Support\BootstrapFilesLoader::load()` (`Support\…` before step 2).
- Its `extension.neon` creates `orisai.spaghetti.bootstrapFilesLoader` from
  `OriPhpstan\Nette\Tracing\Support\BootstrapFilesLoader::create`, which is a second reference outside the seam, in
  configuration.
- One test, `tests/Unit/Typing/SiblingTracingTest.php`, uses `Tracing\Summary\SummaryBuilder`, `Ir\Leaf` and
  `Ir\Node` to pin that its markers do not change the core's summaries; `SummaryBuilder` and `Node` are `@internal`
  since step 3, so its PHPStan configuration ignores the internal-class use for that test.
- `Architecture\SeamTest` pins that only `Seam\` names `OriPhpstan\Nette\`.
- Its summaries come from PHPStan's own `NodeScopeResolver` walks, not from the trace
  ([architecture.md](../../../phpstan-spaghetti/docs/internals/architecture.md#the-seam-to-orisaiphpstan-nette)).

**What it plans to use.**
- `Composer::invokeScript()` for context-sensitive summaries and includes reached through called functions;
- an `IncludeResolver` hook in the core, so that the trace inlines included files for the forms bridge;
- `MethodSummaries`, for functions containing includes.

All three are core API, not Nette API ([forms-bridge.md](../../../phpstan-spaghetti/docs/internals/forms-bridge.md#what-it-needs-from-the-sibling)).

**What it duplicates that the core package should own** (measured line counts):

| phpstan-spaghetti | phpstan-nette counterpart | Proposal |
|---|---|---|
| `Summary\WalkRunner` (425): fork, a lock-protected queue largest-first, `flock` per context key, a failed-worker redo, OPcache off in workers, `auto` workers resolved as PHPStan does | the forked runner of `wip/parallel-build` (in progress) | one core runner with a job interface; both builds submit jobs |
| `Summary\SummarySalt` (461): parameters minus `parametersNotInvalidatingCache` at any depth, configuration files without `includes`/`parameters`, type-affecting service classes with package versions, internal symbols the code mentions | `Tracing\Support\PhpstanConfigSalt` (292) | the core takes `SummarySalt`'s rules (its follow-up 17 lists them); both packages salt their stores with it plus their own code version |
| `Summary\WalkDependencies` (114), `InstalledPackages` (70): files PHPStan's `DependencyResolver` records, with hashes and package versions | `Forms\Cache\DependencyRecorder` (280), `Tracing\Support\FileHashes`, `ProjectInstalledVersions` | the core's validated store records files, packages, absent classes, fingerprints |
| `Includes\SourceFiles` (53): one rich parse per build | `Tracing\Parse\SharedRichParser` (not used: the main process analyses no files, so the share buys nothing there, architecture.md's seam table) | keep both; document why |
| `Summary\WalkCache` (203): per-file walk variants, written by rename, pruned to 64 | the three hand-rolled stores | the atomic write, lock and pruning become a core utility; variants stay phpstan-spaghetti's |
| `tools/gates/gates.sh`, `tests.sh` (identical) | `tools/gates/` | one copy (open question 6) |

Inferred: phpstan-spaghetti's `FileUniverse`, `ConstantTable` and include graph are include-specific and stay where
they are. They are the data behind its `IncludeResolver` implementation.

## 3. Several domains on one walk

### What today's contract assumes about a single domain

| Assumption | Where | Effect on a second domain |
|---|---|---|
| one domain state per path | `PathState::$domain`, `getDomain()`/`withDomain()` (`src/Tracing/Compose/PathState.php:19,86-94`); join, partition and cover read that one object (`key()`, `joinedWith()`, `joinedApart()`) | today composed by nesting: `FormsTraceState` holds the tree (`FormsTraceState.php:16-24`), `TemplateTraceState`/`AttachmentTraceState` implement `ComponentTreeHolder`; every combination is a hand-written class |
| one hooks object | `Composer::$hooks` (`Composer.php:131`), every call site asks `$this->hooks->…` | today composed by delegation (`FormsTraceHooks` forwards each method to `ComponentTreeTraceHooks`, `FormsTraceHooks.php:569-971`) or by a helper (`ComponentTreeModel`); the combined answer is decided ad hoc per method, e.g. `opaqueCall()` skipped for the tree inside Kdyby's replicator (`FormsTraceHooks.php:777`), `exposed()` skipped while firing (`:768`) |
| one boolean answer per call | `handsOver()`, `models()`, `skipsCall()`, `replaces()`, `mayOverride()`, `terminates()` decide whether *the* body is entered | the profile found them different per domain: the tree models `FormFactories`, Latte models `TemplateApi`; `handsOver()`/`opaqueCall()` differ ([profile](profile-2026-11-27.md#2-one-trace-per-owner-for-tree-forms-and-templates)) |
| one opening rule | each domain opens `$this` differently (the tree and forms `LATER`, Latte with the tree open from the start) | — |
| one budget per trace | `Composer::$vendorEntries`, `$bodyEntries`, `$spent`, `MAX_VENDOR_ENTRIES` 512, `MAX_BODY_ENTRIES` 4,096 (`Composer.php:82-88,141-147`); `BudgetListener` on the hooks | a body entered for one domain spends another's budget; "a memo hit is charged the vendor budget its first computation cost" (owner, 2026-11-27, [design-rulings.md](design-rulings.md)) already shows budgets are answer-relevant |
| one observer | `Composer::observe(?PathObserver)` (`Composer.php:213`) | Forms' `BodyPositions` is the only one; a second domain answering at program points needs a list |
| one program | the driver decides: `Lifecycle::presenter()` runs every action path; the tree and forms run the constructor and one lazy path read (`TracedComponentChildren`, `TracedFormShapes`), forms fires stored callbacks afterwards | the profile: "different programs (a lifecycle reads no component path nobody reads)" |
| value ids namespaced by convention only | core ids start with `@` (`ValueId::isCore()`), domain ids are free strings (the tree `cmp:<parent>/<name>`, Latte `own`, `created`) | two domains could name different objects with the same string |
| the core reads only objects | `TraceHooks::value()` "never asked for a value that cannot be an object (a scalar, an array, an operation's result)" (`TraceHooks.php:62-64`) | a domain over strings (SQL fragments, study 2) cannot use the core's locals |

### Proposed shape (contracts only)

1. **Keyed domain states.** `PathState` holds `array<string, DomainState>` keyed by a domain key:
   `getDomain(string $key)` and `withDomain(string $key, DomainState)`. Join, cover and partition act per key:
   - a path's partition is the concatenation of the partitioned keys;
   - `covers()` holds when every converging key covers its counterpart;
   - `MAX_PARTITIONS` applies to the combined partition.

   A single-domain walk uses one key, so its answers stay identical. Nesting, as forms holding the tree, stays
   possible during the transition. The target is the tree as its own key, read by the others through a view.
2. **Per-domain hooks with routing rules in the core.** A `TraceHooksSet` (keyed `TraceHooks`) implements today's
   interface by fixed rules per kind of question:
   - **Effects.** `leaf`, `escaped`, `exposed`, `opaqueCall`, `beforeCall`, `allocation`, `unreachable` and
     `boundaryCall` run per domain on its own key. A domain only ever sees `PathState` with its own state, through a
     view whose `getDomain()` takes no key.
   - **Following.** `handsOver`, `eventHandlers` and `callsBack` take the union. A body is entered when any domain
     follows it.
   - **Stopping.** For `models`, `skipsCall`, `replaces` and `mayOverride`, the body is entered unless every
     interested domain stops it. A domain that stops a body entered for another one gets its `boundaryCall()` or
     `opaqueCall()` at the call, and it is **muted** inside the body: its hooks are not asked there. This is the
     per-domain view of opacity the profile asked for.
   - **Termination.** `terminates` and `mayTerminate` take the union: a path ends for all domains, as PHP does.
   - **Typing.** `receiverClass`, `value`, `iterated`, `magicAccessor` and `holdsFields` take the first non-null
     answer, and the domains must agree. Contradicting answers are a bug pinned by a test.
   - **Conditions.** `condition` is decided when exactly one domain decides it, or all agree. A contradiction is
     undecided, which only loses precision.
3. **Domain-namespaced value ids.** A domain id is `<key>:…`. `ValueId::isCore()` stays `@`, and a domain filters
   locals to the core ids and its own.
4. **Per-domain budget.** Entries are charged to the set of active, not muted, domains. A domain that spends its
   budget is muted from then on and told once (`BudgetListener` per key), while the others go on. One trace's cap
   (`MAX_BODY_ENTRIES`) stays the guard of the whole walk.
5. **A list of observers and a domain-labelled event recorder.** Each event carries the key of the domain whose hook
   produced it, so a dump or a stored log can be split by domain.
6. **Programs stay the driver's.** The core offers a "run these entry programs on one walk" call. A domain registers
   the programs it needs, and the merged walk runs their union. That is the last step.

### The conflicts and what cannot be merged cheaply

- **Programs.** This is the profile's conflict. Latte runs every action path through the whole lifecycle, factories as
  signal arms included. The tree runs the constructor and then one child path's lazy read, five traces per presenter.
  A merged walk would run Latte's program and project the tree's per-path answers out of it. The tree then joins at
  different points.

  Inferred: a join later is at least as precise, so the projected answers are equal or more precise, but **not
  identical**. That breaks the differential test of
  [profile, Design](profile-2026-11-27.md#design) unless the owner accepts "at least as precise" for a merged walk.
- **Identical answers under muting.** A body entered only for domain A still changes the shared locals: the call's
  returned value, allocations, by-reference parameters. In a separate walk, domain B saw that call as not entered: the
  value is the hooks' `value()`, or `UNKNOWN` (`TraceHooks.php:62-70`, [tracing.md](tracing.md#identity)). For B to
  get today's answer, the locals would have to be kept per domain, and that removes most of the sharing. **Not cheap.**
  The cheap version gives B the more precise value, which needs a ruling like open question 1 of the profile, already
  answered yes for tree answers projected from forms ([design-rulings.md](design-rulings.md), "For later rounds").
- **The forms state's tree.** It is computed with the catalog's `ContainerFactories` and `undeclaredCall()`, so it is
  more precise than the tree's own ([profile](profile-2026-11-27.md#2-one-trace-per-owner-for-tree-forms-and-templates)).
  As a shared key it must be the more precise one. The owner already allowed this projection.
- **Path variables.** Latte keeps action and view apart, while forms and the tree join them. A merged walk keeps the
  finest variables, so the other domains walk more paths. Joining at the answer is equal or more precise. The cost
  grows with Latte's path count, and the profile measured that path variables cost 47 points of memo potential.
- **Budgets.** They are order-dependent. Per-domain charging keeps each domain's answers as today only if the walk
  enters bodies in the same order as the domain's own walk. A merged program runs a different order. This is the same
  question as the profile's open question 3, which the owner answered for memo hits.
- **Opening rules.** These are per domain and fit muting, because a domain opens `$this` on its own key's state.

**Honest statement:** the contracts above make a merged walk possible and cost little now, because a single-domain
walk is unchanged. Merging the existing domains with identical answers needs per-domain locals and is not cheap. The
realistic merged walk changes answers in the "more precise" direction and needs an owner ruling per pair of domains.

## 4. Packaging

- **Name and namespace:** `orisai/phpstan-trace`, `OriPhpstan\Trace\` (PSR-4 `src/`), type `phpstan-extension`,
  license MPL-2.0 as both packages.
- **Constraints**, taken from today's `composer.json` of both packages:
  - `"php": "7.4 - 8.6"` and `"phpstan/phpstan": "^2.3.6"`;
  - no Nette, Latte or forms requirement;
  - `nikic/php-parser` only in `require-dev` (PHPStan's phar ships it), as today.

  `src/` must parse and run on PHP 7.4.
- **Configuration:** its own `extension.neon` defines `orisai.trace.*`: `sharedRichParser`, `methodSummaries`,
  `bodyModels` (service and tag), `firstPartyPaths`, `traceModelledBodies`, the salt, file hashes and the read-ahead.
  - Inferred risk: both dependents and the consumer include extension files by path, and the consumer ignores
    `phpstan/extension-installer` for both orisai packages (`spring-slot3/composer.json:156-161`, `tests/phpstan.neon:3-6`).
  - Including `phpstan-trace/extension.neon` from both dependents loads it twice. Named services merge, but unnamed
    tagged services (`BodyModelsMetaExtension`, `RerunValueExtension`) would register twice.
  - So either the consumer includes it once itself, or the dependents do not include it and document it. To be tested
    (open question 4).
- **Installation during the transition:**
  - phpstan-spaghetti uses a path repository `../phpstan-nette` with symlink and `1.x-dev` (its `composer.json`). It
    adds `../phpstan-trace` the same way.
  - phpstan-nette gets the same path repository for local development, and CI requires `orisai/phpstan-trace:1.x-dev`
    from VCS.
  - The consumer installs both orisai packages from GitHub at `v1.x-dev` (`composer.lock`: phpstan-nette at reference
    `31ff0ca0`, phpstan-spaghetti at `3823db8`) with `minimum-stability: dev`. It gets the trace package transitively,
    and its lock pins three references.
- **Versioning while unreleased:** branch `v1.x`, alias `1.x-dev`, no tags, and no backward compatibility (the owner's
  rule for unreleased libraries). A change in the core that a dependent needs is pushed to the core first. The
  dependent's CI then resolves the new reference. phpstan-spaghetti already pins "the sibling of the combined test"
  (its `git log`); the same pin per dependent keeps CI reproducible.
- **Tests and fixtures:**
  - `tests/Unit/Tracing` (53 files, 4,122 lines) moves whole, with its probe domain `TracedValueHooks` (257 lines),
    `MarkState` and `PartitionState`.
  - **Core tests in disguise** are driven through a domain today (measured: test files outside `tests/Unit/Tracing`
    that import core types):
    - `Latte\Bridge\Tracing\PrecisionTest` (524 lines: never-returning calls, terminating arms, trait aliases);
    - `OpaqueCallTracingTest` (163 lines, the `Fixtures/Outside` replicas);
    - `ForeignParserTest` (133 lines);
    - `Integration\Forms\Vocabulary\ModelVocabularyTest`;
    - `Integration\Component\Invalidation\BodyModelSpawnTest` (the model salt);
    - `Tracing\Summary\SharedParseParityTest` and `SharedMethodSummariesTest`, which assert through Latte's
      `RenderFactsAssembler`.
  - Each gets a core twin over `TracedValueHooks`, and the domain version stays in phpstan-nette as the domain's
    integration test.
  - `Integration\Forms\Tracing\TraceBoundsTest` is a cost guard and stays as it is, untouched (standing rule). The
    core adds its own bound test.
  - `SmartObjectEventsParityTest` and `NetteModelTest` are Nette's and stay.
  - The core's tests must not depend on Nette. The core's phpat rule already forbids that for `src`, and the new
    repository's phpunit configuration has no Nette in `require-dev`.
- **CI:** the trace package gets one profile per PHP floor and ceiling: 7.4 lowest, 8.4, 8.5, next. The matrix of
  Latte, Nette and corpus profiles stays in phpstan-nette. Gates (open question 6).

## 5. Migration sequence

Each step is one or a few commits, and both libraries are green after each.
"phpstan-nette green" means `make cs lint phpstan` and the full CI matrix. "phpstan-spaghetti green" means its CI
against the new phpstan-nette reference.

1. **Name the leaks.** Rename the services, tags and options to `orisai.trace.*`. Rename the vocabulary namespace in
   the existing directory. Introduce `orisai.trace.firstPartyPaths`; `latte.firstPartyPaths` is removed (unreleased).
   Fix the `TraceHooks` comment. Parameterise `ProjectInstalledVersions::PACKAGE`.
   - The consumer's configuration changes and the CHANGELOG notes it.
   - Bumps every salt once (the model digest key).
   - About 25 files; every name below.
2. **Pull the neutral helpers into the core namespace inside this repository:**
   - the 12 `Support` classes;
   - the read-ahead driver;
   - the scope typer, split from `ScopeValueTyper`, with a cache interface Latte implements.

   - `LayeringTest` gets a rule that nothing in the core namespace depends on a domain, which is the existing rule,
     now covering the moved classes.
   - phpstan-spaghetti's seam switches from `OriPhpstan\Nette\Support\*` to the new names, in the same commit pair.
   - About 40 files.
   - **Done 2026-11-29 for the 15 `Support` classes** (`OriPhpstan\Nette\Support\X` → `OriPhpstan\Nette\Tracing\Support\X`,
     tests to `tests/Unit/Tracing/Support/`); the scope typer split and the read-ahead pass are left (they change code
     other areas edit). Store identities changed once: every `*CodeVersion` digest hashes the files under `Support`
     and `Tracing` by their relative paths; no `FORMAT_VERSION` changed.
3. **Make the public API explicit.** Mark the internals `@internal` and add a phpat rule per domain namespace:
   `shouldNotDependOn` the core namespace `excluding` the listed public types, like the bridges' rules
   (`LayeringTest::testTheBridgeReachesLatteOnlyThroughItsExtensionPoints`). Replace the three internal reaches (the
   `ArrayLocals` helpers, `ScopeAccess`, `BodyModelRegistry` in `Component\Tracing`) with public calls.
   - Prove that the rule bites with a forbidden reference, as `docs/internals/testing.md` requires.
   - **Done 2026-11-29** as one rule over every area (`TracingApiTest`); `BodyModelRegistry` stays public, the
     `ArrayLocals` helpers and `ScopeAccess` are baselined ([the public API](#the-public-api-the-core-commits-to)).
4. **The single-domain-preserving contracts of section 3:**
   - keyed domain states;
   - `TraceHooksSet` with one key;
   - id namespaces (the tree's `cmp:` becomes `tree:cmp:`, and the other domains likewise);
   - observer list;
   - per-domain budget.

   - Every answer stays identical: the cost guards and safety-net fixtures named in the standing rules stay green
     untouched.
   - The stores' `FORMAT_VERSION`s bump, because ids change in stored answers.
   - Medium size, about 1–2 k lines.
5. **Make a subpackage directory.** Move the core to `trace/src`, its tests to `trace/tests` and its configuration to
   `trace/extension.neon`, with `trace/composer.json`.
   - The root `composer.json` autoloads `OriPhpstan\Trace\` from `trace/src` and includes `trace/extension.neon`.
   - A CI job runs `trace/` alone with only PHPStan installed, which proves it needs nothing else.
   - The namespace changes from `OriPhpstan\Nette\Tracing` to `OriPhpstan\Trace`. This touches 37 src and about 36
     test files mechanically, and changes no answer.
6. **Split the history.** `git filter-repo --subdirectory-filter trace` on a clone gives `orisai/phpstan-trace`
   (history of the moved files only; `--path-rename` for files moved in step 2 keeps their older history if wanted).
   - Push `v1.x` there with its CI green.
7. **Switch the dependents.**
   - phpstan-nette: delete `trace/`, require `orisai/phpstan-trace: 1.x-dev`, add the path repository for local
     development, include the core's extension as open question 4 decides.
   - phpstan-spaghetti: require it, drop its dependency on phpstan-nette unless its combined tests need phpstan-nette
     (they do: `Integration\CombinedExtensionsTest` keeps it in `require-dev`). Its seam names `OriPhpstan\Trace\`.
   - The consumer: update the lock, and configure `orisai.trace.firstPartyPaths`.
8. **Deduplicate.** The core's forked runner, salt and validated store replace phpstan-spaghetti's `WalkRunner`,
   `SummarySalt` and `WalkDependencies`, and phpstan-nette's three stores. Each replacement is its own commit with its
   package's invalidation tests (phpstan-spaghetti's `SummaryInvalidationTest`, phpstan-nette's spawn tests).
9. **Last, the merged walk** (section 3), domain pair by domain pair, each with an owner ruling on "at least as
   precise".

### Step 1: every name that changes

| Old | New | Kind | Used by |
|---|---|---|---|
| `orisai.nette.tracing.sharedRichParser` | `orisai.trace.sharedRichParser` | service | `extension.neon`; `config/{component,dic,forms,latte}.neon`; `tests/Toolkit/TracedShapesForTests.php` |
| `orisai.nette.tracing.methodSummaries` | `orisai.trace.methodSummaries` | service | `extension.neon`; `config/{component,forms,latte}.neon`; 7 test files and `tests/Integration/Forms/Narrowing/counting.neon` |
| `orisai.nette.tracing.includeResolvers` | `orisai.trace.includeResolvers` | service and meta key | `extension.neon`; `config/forms.neon`; `IncludeResolversMetaExtension::getKey()` |
| `orisai.nette.tracing.includeResolver` | `orisai.trace.includeResolver` | **tag** | `extension.neon`; `IncludeResolver.php` comment; `tests/Integration/Tracing/Includes/*`; **phpstan-spaghetti `extension.neon:85`** and `tests/Unit/Seam/IncludeResolverTest.php:36,81` |
| `orisai.nette.tracing.bodyModels` | `orisai.trace.bodyModels` | service, **tag** and meta key | `extension.neon`; `config/{component,forms}.neon`; `BodyModelsMetaExtension::getKey()`; `BodyModels.php` comment; `tests/Integration/Component/Invalidation/BodyModelSpawnTest.php`, `tests/Integration/Forms/Vocabulary/Fixtures/vocabulary.neon`; a project's own model service tag (user guide) |
| `orisai.nette.tracing.openQuestions` | `orisai.trace.openQuestions` | service | `extension.neon`; `config/{component,forms,latteForms,latte}.neon`; 2 test neon files |
| `orisai.nette.tracing.forkedRunner` | `orisai.trace.forkedRunner` | service | `extension.neon`; `config/latte.neon`; `tests/Unit/Latte/Bridge/Discovery/discovery-build.php` |
| `orisai.nette.tracing.traceDump` | `orisai.trace.traceDump` | service and **rule identifier** | `extension.neon`; `TraceDumpRule::processNode()`; 2 test files; a user's `ignoreErrors` |
| `orisai.nette.tracing.traceLabeller` | `orisai.trace.traceLabeller` | tag | `extension.neon`; `config/{component,forms}.neon`; `TraceLabeller.php` comment |
| `orisai.nette.installedVersions`, `.bootstrapFilesLoader`, `.phpstanConfigSalt`, `.fileHashes`, `.tokenFacts`, `.packageType` | `orisai.trace.*` | services | `extension.neon`; `config/{component,dic,forms,latte}.neon`; `tests/Integration/Configuration/LatteVersionSelectionTest.php`, `tests/Integration/Component/Adds/ComponentAddsInvalidationTest.php`, `tests/Unit/Tracing/Support/TokenFactsWiringTest.php`; `tools/smoke/dmonitor.php` |
| parameter `orisai.nette.tracing.traceModelledBodies` | `orisai.trace.traceModelledBodies` | **option** | `extension.neon` (default and `get(tracing.traceModelledBodies)`), `Configuration` schema; `BodyModels.php` comment; `BodyModelSpawnTest` |
| parameter `orisai.nette.tracing.buildWorkers` | `orisai.trace.buildWorkers` | **option** | `extension.neon` (default, `parametersNotInvalidatingCache` path `[parameters, orisai, nette, tracing, buildWorkers]`, `get()`); 3 tests |
| parameters `orisai.nette.packageType`, `orisai.nette.testPaths` | `orisai.trace.packageType`, `orisai.trace.testPaths` | **options** | `extension.neon`; `config/{component,dic}.neon` (`get(testPaths)`); `PackageType.php` comment |
| `orisai.nette.latte.firstPartyPaths` (as the core's first-party paths) | **removed**, no option: the configured `paths` through the core service `orisai.trace.projectPaths` (`Tracing\ProjectPaths`), which tests override ([ruling](design-rulings.md#the-tracing-cores-names-and-options-2026-11-29)) | **option** | `config/{trace,component,dead-code,dic,forms,latte}.neon`; the spawn tests whose analysed paths equal it dropped it, the rest override the service (`Tests\…\Toolkit\FirstPartyPaths`) |
| `@orisai.nette.configuration::get(tracing.*, packageType, testPaths)` | `@orisai.trace.configuration::…()` (`Tracing\TraceConfiguration`, validating `%orisai.trace%`) | service | `config/{trace,component,dic}.neon` |
| unnamed `IncludeResolversMetaExtension`, `BodyModelsMetaExtension`, `TraceDumpRule`, `RerunValueExtension` | `orisai.trace.includeResolversMeta`, `.bodyModelsMeta`, `.traceDumpRule`, `.rerunValues` | services | `config/trace.neon` (a double include merges) |
| `OriPhpstan\Nette\Tracing\Model\{maybe, anyName, unread}` | `OriPhpstan\Trace\Model\…` | **user-facing functions** | `ModelVocabulary` constants, `Model/functions.php`; `models/KdybyReplicatorContainer.php`, `models/NetteFormsBaseControl.php`; a project's model files |
| `OriPhpstan\Nette\Tracing\Testing\dumpTrace` | `OriPhpstan\Trace\Testing\dumpTrace` | **user-facing function** | `Testing/dumpTrace.php`, `TraceDumpRule::FUNCTION`, `Composer::ANALYSIS_ONLY_FUNCTIONS`, `config/component.neon` `scanFiles` |
| `TraceRecording::isDebugFunction()` prefix `oriphpstan\nette\` (17 characters) | the vendor prefix `oriphpstan\` (`DEBUG_FUNCTION_VENDOR`, its length computed): the `Testing` functions of every orisai package | code | `TraceRecording::isDebugFunction()` |
| `ProjectInstalledVersions::PACKAGE`, `get()`, `fromRawData($raw)` | `get(string $package)`, `fromRawData($raw, $package)`; phpstan-nette's `Support\NetteInstalledVersions::{PACKAGE, get()}` | code | `ProjectInstalledVersions`, every phpstan-nette caller |
| `%tmpDir%/orisai-nette/{workers,token-facts}`, label `orisai/phpstan-nette` | `%tmpDir%/orisai-trace/{workers,token-facts}`, label `orisai/phpstan-trace` | store paths | `config/trace.neon` |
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

Caused by step 2, landed with its merge (2026-11-29):
- **phpstan-spaghetti**: `src/Seam/AnalysisRuntime.php:5-6` (`OriPhpstan\Nette\Support\{BootstrapFilesLoader,
  PhpstanRuntimeStubs}` → `OriPhpstan\Nette\Tracing\Support\…`) and `extension.neon:68`
  (`OriPhpstan\Nette\Support\BootstrapFilesLoader::create` → `…\Tracing\Support\…`). Its `SiblingTracingTest` uses
  `SummaryBuilder`, `Ir\Leaf` and `Ir\Node`, of which `SummaryBuilder` and `Node` are now `@internal`: its PHPStan
  run reports `*.internalClass` from the root namespace `Tests`, which its `tools/phpstan.neon` ignores for that test.
- **consumer**: `tests/PHPStanTests/Latte/Includes/ProviderAvailabilityDomainTest.php:31-32`
  (`Support\PhpstanConfigSalt`, `Support\ProjectInstalledVersions`) and
  `tests/PHPStanTests/LatteForms/LatteFormsReachFloorTest.php:12` (`Support\PhpstanRuntimeStubs`) break at its next lock
  update.

### Cut-over checklist (steps 5–7, from a dry run of 2026-11-29)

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
- [ ] **phpstan-spaghetti and the consumer**: see "Caused by step 2"; at step 5 also the sibling's
      `src/Seam/IncludeResolver.php`, `tests/Unit/Seam/IncludeResolverTest.php`, `tests/Unit/Typing/SiblingTracingTest.php`
      and its `SeamTest` (it pins that only `Seam\` names `OriPhpstan\Nette\`; `OriPhpstan\Trace\` needs the same pin),
      and the consumer's `ProviderAvailabilityDomainTest` (`Tracing\Summary\MethodSummaries`).
- [ ] **The target skeleton** `../phpstan-trace` has `tests/Unit/Architecture/BoundaryTest.php` and no `src/`; the split's
      `tests/` layout (`tests/Compose`, `tests/Support`, …) must match its phpunit and phpat configuration, or the split
      renames `tests/Unit/Tracing/` to `tests/Unit/` instead.

**Risks.**
- **Lockstep changes across three repositories during steps 6–8.** Mitigated by finishing steps 1–5 in one repository
  first, and by the dependents pinning core references in CI.
- **Duplicate service registration** from including the core's extension twice (step 7).
- **Salts.** Moving a class changes the file a code-version salt hashes. `CodeVersionSaltReachTest` derives the reach
  from `src/` class references, and it must follow the core into `vendor/` and salt by package version there (a salt
  covers every file the code can load; [design-rulings.md](design-rulings.md), "A salt covers every file…").
- **phpat rules over a vendor namespace.** Rules about domains' use of `OriPhpstan\Trace` run in phpstan-nette. The
  core's own rule runs in phpstan-trace.
- **History.** `filter-repo` rewrites commit ids of the new repository only. phpstan-nette's history keeps the files
  until the delete commit.

## 6. Open questions for the owner

1. **Do the cheap multi-domain contracts (section 3, items 1–5) go in before the split, or after?** Example: renaming
   the tree's ids from `cmp:` to `tree:cmp:` bumps `ChildAnswerStore::FORMAT_VERSION` and the forms store once. Doing it
   after the split means a core release and two dependent releases for one rename.
2. **May a merged walk give a domain more precise answers than its own walk?** Example: a presenter's form factory
   `createComponentSearch()` is entered for forms. The Latte domain today sees `$this['search']` as the tree's open
   child; in a merged walk it would see the form forms built. A `{input missing}` finding could turn from possible to
   certain.
3. **Does the core carry non-object values?** Example from the consumer: `$sql .= ' AND fk_user = ' . $id;` built in a
   script and executed later (study 2). Today `TraceHooks::value()` is never asked for a scalar. A query domain over
   strings needs either per-domain abstract values in the core's locals, or PHPStan's scope at each point
   (`ExpressionTypes`) only.
4. **Who includes `phpstan-trace/extension.neon`?** Example: the consumer includes phpstan-nette's and
   phpstan-spaghetti's extension files by hand (`tests/phpstan.neon:3-6`). Should the dependents include the core's
   file themselves (risk of registering it twice), or should the consumer add a fourth line?
5. **Is `Lifecycle::external()`'s idea, "every method nobody entered runs from outside", a core entry point?**
   Example: a query domain needs every facade method that creates a query builder as an entry
   ([query-tracing-study.md](query-tracing-study.md#d-the-overlap-argument-quantified)). Today `external()` lives in
   `NetteTracing\Lifecycle`.
6. **Where do the gates and the profiling tools live?** Example: `tools/gates/gates.sh` and `tests.sh` are identical
   in both repositories. Options are a third copy in phpstan-trace, a small dev package, or keeping copies.
7. **Is the store format shared?** Example: should phpstan-spaghetti's walk cache (variants per key, validated
   recursively) and phpstan-nette's answer stores (one entry per key with a read set) use one core store with two
   value types? Or does the core offer only the validation (hashes, absent classes, fingerprints)?

### Recommendations of 2026-11-29

From the dry run of the cut-over (the numbering continues the questions above; 1–7 restate them with a recommendation):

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

Question 9 is decided as recommended (coordinator's default, [design-rulings.md](design-rulings.md#the-tracing-cores-public-api-2026-11-29)):
phpstan-spaghetti's `tools/phpstan.neon` ignores the internal-class use of `SiblingTracingTest`.

## Appendix: scripts

Run with `php8.4` from the scratch directory. They read only.

`coreuse.php` gives the per-area imports of core types (`php8.4 coreuse.php <phpstan-nette>/src`):

```php
<?php
// Usage: php coreuse.php <src dir>; prints, per area namespace outside src/Tracing, which OriPhpstan\Nette\Tracing\* classes it imports, with file counts.
$src = rtrim($argv[1], '/');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src));
$uses = [];
foreach ($it as $f) {
	if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') continue;
	$rel = substr($f->getPathname(), strlen($src) + 1);
	if (strncmp($rel, 'Tracing/', 8) === 0) continue;
	$parts = explode('/', $rel);
	$area = count($parts) > 2 && in_array($parts[1], ['Tracing', 'Bridge'], true) ? $parts[0] . '\\' . $parts[1] . (($parts[1] === 'Bridge' && ($parts[2] ?? '') === 'Tracing') ? '\\Tracing' : '') : $parts[0];
	preg_match_all('~^use (?:function )?OriPhpstan\\\\Nette\\\\Tracing\\\\([A-Za-z\\\\]+)~m', file_get_contents($f->getPathname()), $m);
	foreach (array_unique($m[1]) as $c) { $uses[$area][$c] = ($uses[$area][$c] ?? 0) + 1; }
	if ($m[1] !== []) { $files[$area][$rel] = true; }
}
ksort($uses);
foreach ($uses as $area => $cs) {
	ksort($cs);
	printf("%s (%d files):\n", $area, count($files[$area]));
	foreach ($cs as $c => $n) printf("  %-40s %d\n", $c, $n);
}
```

The other counts are one-line commands run in the repository root:

```sh
find src/Tracing -name '*.php' | xargs wc -l                                   # inventory
grep -rn -i -E 'nette|latte|form|template|component|presenter|kdyby|smartobject|signal|render' src/Tracing   # leaks
grep -rhoE "getAttribute\('[^']+'|getAttribute\([A-Za-z:_]+" src/Tracing | sort | uniq -c                     # attributes
grep -rhoE '\$(state|path|s)->(with[A-Za-z]+|local[A-Za-z]*|field[A-Za-z]*|getVar|hasVar|getDomain|localsKey)\(' \
  src/NetteTracing src/Forms/Tracing src/Component/Tracing src/Latte/Bridge/Tracing | sort | uniq -c        # PathState use
grep -n 'this->tree->' src/Forms/Tracing/FormsTraceHooks.php                    # delegation to the tree
diff tools/gates/gates.sh ../phpstan-spaghetti/tools/gates/gates.sh             # identical gates
```
