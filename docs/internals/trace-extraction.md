Maintainer documentation; the user-facing guide is ../README.md.

# Extracting the tracing core into `orisai/phpstan-trace` (study)

A read-only study of 2026-11-28 at `31ff0ca0` (branch `wip/trace-design`), with orisai/phpstan-spaghetti at `ec2c26d`.
Nothing is implemented. The owner's direction (2026-11-28): "When we are completely done with phpstan-nette and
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

### Inventory of `src/Tracing/` (measured: `find src/Tracing -name '*.php' | xargs wc -l`)

| Namespace | Classes (lines) | Role | Proposed visibility |
|---|---|---|---|
| `Compose` | `Composer` (3,272), `CallableComposition` trait (1,325), `ArrayLocals` (365), `CallableTarget` (177), `Flow` (158), `Frame` (266), `PathState` (249), `Values` (603), `ValueId` (91), `OpaqueCall` (81), interfaces `TraceHooks` (161, 24 methods), `DomainState`, `ConvergingState`, `PartitionedState`, `PathObserver`, `BudgetListener`, `ExpressionTypes` | composing paths over programs | **public:** `Composer` (its `invoke*()`, `program()`, `fireEvent()`, getters), `Flow`, `Frame`, `PathState`, `ValueId`, `OpaqueCall`, `Values` (its static `of()`, `reachable()`, `thisOf()`), all interfaces; **internal:** `CallableComposition`, `CallableTarget`, `ArrayLocals` (but `NetteTracing` uses `ArrayLocals::targets()/literal()/isKept()`; promote or replace) |
| `Dispatch` | `CallResolver` (97), `DeclaredClasses` (519), `DeclarationMemo` (35) | binding calls, typing receivers without a scope | **public** (5 domain files use `CallResolver::resolve()/nativeMethodOn()/receiverClass()`, `DeclaredClasses` is the tree's receiver typer) |
| `Ir` | `Arm`, `Branch`, `CallSite`, `CallableCreation`, `Jump`, `Leaf`, `Loop`, `MagicCall`, `Node`, `PropertyAccess`, `TryNode` (672 together) | the summarised program | internal except `Leaf`, `CallSite`, `CallableCreation` (domains read them) |
| `Summary` | `SummaryBuilder` (920), `MethodSummaries` (444), `MethodSummary` (158), `BodyNodes` (68), `ScopeAccess` (53), `BodyCollector` (21) | summaries per body, one service per process | **public:** `MethodSummaries`, `MethodSummary`, `BodyCollector`, `BodyNodes`; internal: `SummaryBuilder`, `ScopeAccess` (but `Component\Tracing` imports `ScopeAccess`; phpstan-spaghetti's test imports `SummaryBuilder`) |
| `Parse` | `SharedRichParser` (205), `RetainingParser` (41) | one rich parse per file per process | public (Forms, Latte, component stores parse through it) |
| `Model` | `BodyModels`, `FileBodyModels`, `BodyModelRegistry` (101), `BodyModelsMetaExtension`, `ModelVocabulary`, `functions.php` | body models (owner's ruling of 2026-11-27) | public contract (`BodyModels`, the vocabulary functions are **user-facing**: a project's model files call them) |
| root | `VendorBoundary` (73) | first-party paths | public |

### Neutral code outside `src/Tracing/` that must move

| Class (lines) | Why it is neutral | Leak to fix |
|---|---|---|
| `Support\FileHashes` (21), `SourceTokenDigest` (59), `SourceTreeDigest` (55) | content hashes and token digests of files a kept answer depends on | none |
| `Support\PhpstanConfigSalt` (231) | the salt of every store from PHPStan's result-cache meta | phpstan-spaghetti's follow-up 17 (`phpstan-spaghetti/docs/internals/follow-ups.md`) is met here: `parametersNotInvalidatingCache` at any depth, and of the loaded extensions only the stub extension versions and the internal symbols the stubs lack that the analysed paths mention (`RuntimeOnlySymbols`, 2026-11-28); merge with `Summary\SummarySalt` into one core salt |
| `Support\BootstrapFilesLoader` (97), `PhpstanRuntimeStubs` (51) | running `bootstrapFiles` and PHPStan's runtime stubs before a pre-analysis build; phpstan-spaghetti already uses both (`src/Seam/AnalysisRuntime.php`) | none |
| `Support\ProjectInstalledVersions` (166) | which install of a package is the project's | `PACKAGE = 'orisai/phpstan-nette'` (`src/Support/ProjectInstalledVersions.php:18`): take the package name as an argument |
| `Support\RuntimeClasses` (66), `RerunValueExtension` (32), `PackageType` (33), `TestCode` (122) | runtime class loading guard, a value no two runs share, project or library, test paths | `PackageType` and `TestCode` read `orisai.nette.packageType`/`testPaths`: core options |
| `Support\FirstPartyFileReader` (15) and the driver `Latte\Bridge\Discovery\PreAnalysisIndexBuilder::readAhead()` | every area reading every first-party file once ([tracing.md](tracing.md#parses)) | the driver lives in Latte's discovery: move a neutral `ReadAhead` pass to the core, Latte's build calls it |
| `Latte\Bridge\Tracing\ScopeValueTyper` (749) with `Latte\Bridge\ValueDependencyLog` (112) | the core's only `ExpressionTypes` implementation (`src/Latte/Bridge/Tracing/ScopeValueTyper.php:76`): PHPStan's scope at a body's expression, per-body cache, dependencies; Forms and the tree get it injected | uses `LatteAnalysisCache` and `PhpDocTypeQualifier` (the template's PHPDoc spelling): split into a core typer with a cache interface, and Latte's describing part |
| `Forms\Cache\DependencyRecorder` (280), `FingerprintValidator` (21), `RecordingParser` (47); `Component\Tracing\ChildAnswerStore` (185), `Component\Tracing\Events\ResolvedAppendStore` (113) | three stores of traced answers valid while every read file keeps its hash, every absent class stays absent, every contributor fingerprint matches; each written separately | one core "validated store" (key, salt, read set with hashes, absent classes, fingerprints); the domain keeps the value type. Not a prerequisite of the split, but it is the second consumer's first need (phpstan-spaghetti's `WalkCache` validates the same kinds of inputs) |
| result-cache value extensions: `Component\Tree\ComponentTreeValueExtension` (54), `Forms\Cache\FormsValueExtension` (100), `NetteTracing\EventHandlerValues` (66), `Model\BodyModelsMetaExtension` | the plumbing (project-root relative keys, token digests) is repeated; `ComponentTreeValueExtension` is a token digest keyed by file | a core `FileTokensValueExtension` plus a neutral "question → answer" value extension (as `Dic\Cache\ContainerValueExtension` is for the DI container); see study 2 for the schema as such an input |
| `Latte\Bridge\Tracing\AssignedValueTyper` (1,285) | types an expression without a scope (literals, `new`, properties, locals), duplicating `Dispatch\DeclaredClasses` (519) which the tree uses | depends on `TemplateRecognizer`; inferred: one scope-less typer in the core, the template part injected |
| the forked runner of the `wip/parallel-build` branch (not read: another agent's working copy) and phpstan-spaghetti's `WalkRunner` | fork, queue, locks, failed-worker redo, OPcache switch-off ([phpstan-spaghetti architecture](../../../phpstan-spaghetti/docs/internals/architecture.md#overview), "Workers") | one runner in the core; the two-step parallel build of the [profile](profile-2026-11-27.md#design) needs it too |
| `tools/gates/` (`gates.sh` 419, `tests.sh` 264 identical in both repositories, `config.sh` per repository) | the gate recorder | belongs to a dev-tools home, not to the runtime package (open question 6) |

What stays in phpstan-nette, although it extends the core: `NetteTracing` (4,231 lines: the lifecycle, the Nette model,
SmartObject events, signal wiring, the component tree), `DicTracing`, the domains, `Support\MagicProperties`,
`ComponentModelPackages` and `ConfiguredCalls` (Nette-specific).

### What inside the core knows a domain

Measured by grepping `src/Tracing` for framework names, quoted method names and node attributes. The quoted names are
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

### Dependency graph today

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

The types a domain needs, from the table above, the hooks in use and the planned hooks:

- **Contracts.** These are implemented by domains:
  - `TraceHooks`, the interfaces `DomainState`, `ConvergingState` and `PartitionedState`, `PathObserver`,
    `BudgetListener`, `ExpressionTypes` and `BodyCollector`;
  - `BodyModels` and the model vocabulary;
  - the planned `IncludeResolver` ([phpstan-spaghetti forms-bridge.md](../../../phpstan-spaghetti/docs/internals/forms-bridge.md#what-it-needs-from-the-sibling));
  - the planned recorder of trace events (another agent is working on `wip/dump-trace`; its interface should be
    domain-labelled, see section 3);
  - a store value contract once the validated store exists.
- **Values handed to domains.** These are called by domains:
  - `Composer`, with its entry points `invoke()`, `invokeNamed()`, `invokeWith()`, `invokeBound()`,
    `invokeClosure()`, `invokeFunction()`, `invokeScript()`, `program()`, `fireEvent()`, `observe()`, `getReadFiles()`,
    `getEntered()`, `getCalled()`, `getSpent()` and `getBodiesEntered()`;
  - `Flow` and its bucket constants;
  - `Frame` (read-only accessors);
  - `PathState` (vars, domain state, locals, fields);
  - `ValueId` (ids and predicates);
  - `Values::of()`, `reachable()` and `thisOf()`;
  - `OpaqueCall` and its reasons.
- **Services.** These are injected into domains:
  - `MethodSummaries`, `MethodSummary`, `BodyNodes`;
  - `SharedRichParser`, `RetainingParser`;
  - `CallResolver`, `DeclaredClasses`, `DeclarationMemo`;
  - `VendorBoundary`, `BodyModelRegistry`;
  - the moved support (`FileHashes`, salt, digests, `BootstrapFilesLoader`, `PhpstanRuntimeStubs`, read-ahead,
    forked runner).
- **Internal.** These would carry `@internal` and be excluded by the phpat rule below:
  - `Ir\*` except `Leaf`, `CallSite` and `CallableCreation`;
  - `SummaryBuilder`, `CallableComposition`, `CallableTarget`;
  - `ArrayLocals`, after its three static helpers move to a public `Values`-like API;
  - `ScopeAccess`, which `Component\Tracing` should get through a hook instead.

A public API that exposes `PathState`'s string ids is a real commitment, because every domain encodes them. The
alternative, a facade over ids, is a rewrite of 37 files. **I recommend committing to the ids as they are and
documenting the `@` prefix as the core's namespace.** Section 3 then adds a domain prefix.

## 2. phpstan-spaghetti

**What it uses today through `Seam\`.**
- The one seam class, `src/Seam/AnalysisRuntime.php`, calls `Support\PhpstanRuntimeStubs::ensureLoaded()` and
  `Support\BootstrapFilesLoader::load()`.
- Its `extension.neon` creates `orisai.spaghetti.bootstrapFilesLoader` from
  `OriPhpstan\Nette\Support\BootstrapFilesLoader::create`, which is a second reference outside the seam, in
  configuration.
- One test, `tests/Unit/Typing/SiblingTracingTest.php`, uses `Tracing\Summary\SummaryBuilder` and `Ir\Leaf` to pin
  that its markers do not change the core's summaries.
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
| `Summary\SummarySalt` (461): parameters minus `parametersNotInvalidatingCache` at any depth, configuration files without `includes`/`parameters`, type-affecting service classes with package versions, internal symbols the code mentions | `Support\PhpstanConfigSalt` (231) | the core takes `SummarySalt`'s rules (its follow-up 17 lists them); both packages salt their stores with it plus their own code version |
| `Summary\WalkDependencies` (114), `InstalledPackages` (70): files PHPStan's `DependencyResolver` records, with hashes and package versions | `Forms\Cache\DependencyRecorder` (280), `Support\FileHashes`, `ProjectInstalledVersions` | the core's validated store records files, packages, absent classes, fingerprints |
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
   - About 25 files.
2. **Pull the neutral helpers into the core namespace inside this repository:**
   - the 12 `Support` classes;
   - the read-ahead driver;
   - the scope typer, split from `ScopeValueTyper`, with a cache interface Latte implements.

   - `LayeringTest` gets a rule that nothing in the core namespace depends on a domain, which is the existing rule,
     now covering the moved classes.
   - phpstan-spaghetti's seam switches from `OriPhpstan\Nette\Support\*` to the new names, in the same commit pair.
   - About 40 files.
3. **Make the public API explicit.** Mark the internals `@internal` and add a phpat rule per domain namespace:
   `shouldNotDependOn` the core namespace `excluding` the listed public types, like the bridges' rules
   (`LayeringTest::testTheBridgeReachesLatteOnlyThroughItsExtensionPoints`). Replace the three internal reaches (the
   `ArrayLocals` helpers, `ScopeAccess`, `BodyModelRegistry` in `Component\Tracing`) with public calls.
   - Prove that the rule bites with a forbidden reference, as `docs/internals/testing.md` requires.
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
