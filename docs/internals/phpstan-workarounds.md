Maintainer documentation; the user-facing guide is ../README.md.

# PHPStan workarounds

Every place where the library works around a limitation of PHPStan (or of another extension), and the PHPStan
behaviour the code relies on that PHPStan's documentation does not make obvious. When PHPStan changes, this is the
list of what to re-check and what to delete. Checked against PHPStan 2.4; `SupportedVersionsTest` fails on a release
newer than the newest one checked in [supported-versions.md](supported-versions.md#phpstanphpstan), which lists what to
diff before the number is raised. A statement checked by reading code only, not by running it, is marked *(inferred)*.

Each workaround states:

- **Does** – what the library does, and where;
- **Because** – the PHPStan behaviour it answers, with the PHPStan class or method;
- **Needs** – what PHPStan would have to offer for the workaround to go;
- **Cost** – what users see meanwhile;
- **Gone when** – how to tell the workaround became unnecessary.

Add an entry with every new workaround, and remove it with the code. Test-harness traps are in
[testing.md](testing.md#phpstan-test-harnesses).

## Analysis model

### Narrowing needs several runs to settle

- **Does.** Call-site captures are collected during analysis, written by `LatteSiteScopeWriterRule` (a
  `Rule<CollectedDataNode>`) into the committed slice directory (`SiteScopeStore`), and read by the *next* run's parse
  (`ContextResolver`, `DeclarationInjector`). A run which rewrote or removed a slice reports the non-ignorable
  `orisai.nette.latte.narrowingStoreChanged`. See [latte.md](latte.md).
- **Because.** A template is a file of its own to PHPStan, typed at parse time from what the previous run proved. The
  types proven at an include site exist only after `NodeScopeResolver` walked the includer, and PHPStan has no second
  pass: `AnalyserResultFinalizer` runs the `CollectedDataNode` rules once and never re-analyses a file afterwards.
  Only traits are analysed in a borrowing scope with errors bound to their own file
  (`MutatingScope::enterTrait()`, `ScopeContext::enterTrait()`), and that binding is derived from a `ClassReflection`,
  so no extension can reach it. The bleeding-edge two-pass body walk
  (`StatementsHandler::processBodyStmtNodesTwoPass()`, behind `unresolvedTemplateArguments`) re-walks a single function
  body for template-argument resolution; it is private and does not cross files.
- **Needs.** Either a re-analysis pass after the `CollectedDataNode` phase until nothing moves (a fixpoint in the
  engine), or a way to have provider-supplied ("inlined") statements analysed in the borrowing scope with errors bound
  to their origin file. The second is prototyped on a phpstan-src fork, branch `inlined-statements-provider` on
  `2.3.x`: an `InlinedStatementsProvider` extension point, `InlinedStatementsProcessor`, and an `InlinedFile` on
  `ScopeContext` (trait analysis reimplemented on top of it). Its limits: no turbo parity (no `turbo-ext/` file
  changed); variables the inlined statements assign do not flow back (`InlinedStatementsProcessor::applyToResult()`);
  PHPDoc, `__FILE__` *(inferred)* and a `return` *(inferred)* resolve against the borrower (`enterInlinedFile()` keeps
  the borrower's `ScopeContext::$file` and `getFunction()`, rebinding only the error file); inlined files get no parser
  nodes (`FileAnalyserCallback` passes `[]`), so a fix on inlined code needs the veto of
  [fixes on template files](#fixes-on-template-files). There is no upstream discussion of inlined statements. TwigStan
  (0.2.6) solves the same problem outside PHPStan: `twigstan analyze` spawns a collect and an analyse process per pass
  (`PHPStanRunner::run()`) while includes reveal new contexts.
- **Cost.** A store which moves needs another plain run, and CI fails until the committed store matches: an include
  chain of depth D settles within D + 1 runs. On `NarrowingStoreRunsTest`'s three-template chain two runs write and the
  third is the first clean one, from an existing store and from an absent store directory alike. The store is
  committed and merged by regenerating it (user guide, narrowing store lifecycle).
- **Gone when.** PHPStan can analyse an include target in the includer's scope. Then the store, the writer rule, the
  slice file dependencies in `LatteDependencyRule`, `LatteReflectionCacheBypass` (below) and the
  `narrowingStoreChanged` identifier all go.

### The pre-analysis seam is a deprecated meta extension

- **Does.** `LatteResultCacheMeta`, `DicUsageMetaExtension` and `InjectionsMetaExtension` (and the tracing core's own)
  implement `ResultCacheMetaExtension`, deprecated, with the constant hash `pre-analysis build`, and carry
  `@phpstan-ignore class.implementsDeprecatedInterface`. Their `getHash()` runs the pre-analysis once: the discovery
  build (`PreAnalysisIndexBuilder::build()`), the DI usages, the inject sites. See
  [invalidation.md](invalidation.md#result-cache-dependency-tracking).
- **Because.** `ResultCacheManager::restore()` calls `getMetaFromPhpStanExtensions()` once, in the main process,
  before any file is parsed or handed to a worker. The discovery store must exist before the first template is parsed,
  and PHPStan has no other hook at that moment.
- **Needs.** A non-deprecated extension point run once in the main process before `restore()` hashes and parses the
  analysed files – ideally after `bootstrapFiles` ([below](#value-extensions-run-before-bootstrapfiles)).
- **Cost.** None visible: the hash never moves, so the cache is never discarded. A deprecation ignore in the source.
- **Gone when.** `ResultCacheMetaExtension` is removed (the classes stop compiling) or a pre-analysis hook appears.
  Move the builds there and delete the classes and their `phpstan.resultCacheMetaExtension` tags in `config/*.neon`.

### Workers lose bytes that are not valid UTF-8

- **Does.** Every collector returns its data through the core's `SentText::encode()` and every rule reads them through
  `SentText::decode()`, as do the keys of the library's own value dependencies that name a class, a service, a link or
  an action; `CollectedDataTest` checks every collector, emitted data and read in the source. `LatteProvenanceTipRule`
  drops such bytes from what a rule reports at the end of the run (`SentText::printable()`).
- **Because.** `WorkerRunner` and `ParallelAnalyser` encode everything a worker sends as JSON with
  `JSON_INVALID_UTF8_IGNORE`: a class `Caf\xE9` arrives as `Caf`, which the main process then reflects, or keeps the
  value of. Findings of the main process keep the bytes, on which the JSON formatter throws.
- **Needs.** A transport that keeps the bytes, and a formatter that takes them.
- **Cost.** A printed name lacks the bytes. PHPStan's own values stay cut: a dependency on a class so named does not
  re-analyse its readers, and a file whose path is not valid UTF-8 is not found by a worker.
- **Gone when.** `UnprintableNamesSpawnTest` passes without the encoding.

## Result cache

### `CollectedDataNode` rules must never be reused

- **Does.** `LatteTemplateGraphRule`, `LatteFormsRule` and `LatteSiteScopeWriterRule` track `RerunValueExtension` (the
  tracing core's `Support`), whose value is a random token per process. The writer also tracks the slice directory
  before writing and one written or removed slice file after ([latte.md](latte.md)).
- **Because.** With `featureToggles.reuseCollectedDataRuleErrors` (bleeding edge) `AnalyserResultFinalizer` replays a
  `CollectedDataNode` rule's errors without running it when `canReuse()` finds the collector hashes and tracked values
  unchanged ([how it decides](#result-cache-behaviour)). These rules read stores, indexes and files beyond their
  collected data, and the writer has a side effect.
- **Needs.** A way to mark such a rule volatile ("never reuse"), or a reuse check covering what the rule read.
- **Cost.** The rules always run, as they do without the toggle. PHPStan still computes the value of every symbol
  such a rule looked up after it ran, which nothing reads back (0.3 s of a 1.9 s warm run on the benchmark
  application, [performance.md](performance.md#expression-type-resolvers)).
- **Gone when.** PHPStan offers the marker. Drop `RerunValueExtension` and the `trackValueDependency()` calls; keep the
  writer's directory tracking only if reuse should ever skip a run that would have written nothing.

### Value extensions run before `bootstrapFiles`

- **Does.** `BootstrapFilesLoader` (the tracing core's `Support`, service `orisai.trace.bootstrapFilesLoader`) runs
  `%bootstrapFiles%` itself before the first `.latte` parse and before the readers of the container loaders
  (`TemplateFactoryDefaultResolver`, `DiscoveryResolver`, `EngineSource`, `MultiContainerRegistry`) and the Forms
  catalog classes (`CatalogIdentity`, `FormsConfigurationCheck`), then publishes the new autoloaders through
  `BootstrapFilesRunner::mergeNewAutoloadFunctions()` (`phpstanApi.classConstant` ignore, capability-checked with
  `method_exists()`). See [invalidation.md](invalidation.md#result-cache-dependency-tracking).
- **Because.** `CommandHelper` defers `bootstrapFiles` to right before the analysis, but `ResultCacheManager::restore()`
  asks every `ResultCacheValueExtension::getValue()` and re-parses changed files in the main process first, while the
  workers answer after the bootstrap. Two answers for one key re-analyse the file on every run; a container class only
  the bootstrap autoloader loads makes every DI answer `unavailable:*` in the main process, and a catalog class it
  loads fails the configuration check there, which fails a run with spawned workers outright.
- **Needs.** `bootstrapFiles` run before `restore()`, or value extensions asked only after it.
- **Cost.** Resources a bootstrap file opens are inherited by forked workers again. Without the runner's publishing
  hook the loader does nothing. Forked workers inherit what the main process memoised and hide a disagreement, so the
  test of it spawns its workers (`InvalidationScenario::spawnWorkers()`, `BootstrapDependentWarmRunTest`).
- **Gone when.** A spawned-worker warm run with a bootstrap-only container class reports no re-analysed files with the
  loader turned into a no-op.

### Parsers get no `DependencyTracker`

- **Does.** `LatteDependencyRule`, a `Rule<FileNode>` for `.latte` files, re-derives at analysis time what the parse
  read: the `harvest`, `templateFactory`, `neighbourhood` and `harvestHost` values, the renderers' render facts, the
  files of every transitive includer and the slices it and they read.
- **Because.** `Parser::parseFile(string $file)` receives nothing to record dependencies on; only rules, collectors
  and type extensions get a scope implementing `DependencyTracker`.
- **Needs.** A tracker handed to the parser (or a per-file dependency provider asked after parsing).
- **Cost.** The parse and the rule must agree on the keys; a key the parse reads and the rule forgets is a stale cache
  no test sees unless it covers that input.
- **Gone when.** The parser can record its own dependencies; `LatteDependencyRule` then goes.

### Store-derived values read the store, not the files

- **Does.** The discovery records a template depends on are folded into the `neighbourhood` value
  (`TemplateNeighbourhood::digest()` reads `DiscoveryStore::recordsForTemplate()`), never tracked as file dependencies
  on the store files.
- **Because.** File dependencies are valued through `FileContentHasher`, which memoises a hash per process and
  revalidates it by `mtime` and size only: a same-second, same-size rewrite keeps the old hash. The discovery store
  is rewritten by the pre-analysis build in the main process, inside `restore()`, so when a store file in `%paths%` is
  hashed relative to that rewrite depends on timing.
- **Needs.** Content-exact file values for files rewritten during the run, or a defined moment for the hashing.
- **Cost.** None visible; the digest costs one store read per component.
- **Gone when.** Not applicable while the store is built inside `restore()`. Narrowing slices are plain file
  dependencies: only the main process writes them, after the analysis, and the next process hashes them fresh.

### Persistent reflection caches keyed by the template's raw bytes

- **Does.** `LatteReflectionCacheBypass` replaces `cacheStorage!` (delegating through `SimplifiedAstNameScopeCache`
  to `latteInnerCacheStorage`, the phar's `FileCacheStorage(%tmpDir%/cache/PHPStan)` definition) and answers `load()`
  with `null` and `save()` with nothing for every key containing `.latte`, except `osfsl-<path>-presentSymbols`, which
  it answers with the template's one class. Two persistent caches reach such keys:

  | Cache | Key | Valid while | Reached for a template by |
  |---|---|---|---|
  | `FileTypeMapper::getNameScopeMap()` | `ftm-[simplified-]<path>` | the variable key, and for every file the map was built from, `FileContentHasher::hash()` (sha256 of the bytes on disk, memoised per process by mtime and size) and its simplified-AST flag | every PHPDoc lookup in the compiled AST (the `@var`/`@param` of `latteMain` and so on) |
  | `OptimizedSingleFileSourceLocator` | `osfsl-<path>-presentSymbols`, `osfsl-<path>-<type>-<name>` | variable key `v2-<sha256 of the bytes on disk>-<PHP version>` (from 2.4.1 through `FileContentHasher::hash()`), plus the BetterReflection version for reflections | `LatteTemplateSourceLocator` resolving every `LatteTpl_*` class through `OptimizedSingleFileSourceLocatorRepository::getOrCreate(<.latte path>)`, and a `.latte` named on the command line |

  `OptimizedDirectorySourceLocator`'s `odsl-<file>-*` keys never name a template: its class map comes from the raw
  file, and raw Latte declares no class *(inferred)*. The in-memory caches (`CachedParser`, `FileTypeMapper`'s memory
  cache, reflection memoisation) need no bypass: within one process `LatteRoutingParser`'s per-path memo fixes the AST
  of a path. The test is `strpos($key, '.latte')`, not the `TemplatePath::is()` suffix test used everywhere else,
  because the path sits inside the key; it also bypasses keys of PHP files whose path contains `.latte` (a
  `foo.latte.php` file, a `x.latte/` directory), which are then only uncached.
- **Because.** PHPStan decides whether such an entry is valid from the path and the hash of the *raw* file on disk;
  it never sees the compiled PHP. Identical compiled content gives identical reflection (`FileTypeMapper` and
  BetterReflection are deterministic functions of the AST), but identical raw `.latte` bytes do not give identical
  compiled content: `LatteRoutingParser::parseLatteFile()` also folds in the includers' contexts (`ContextResolver`,
  the per-edge clones of `DeclarationInjector`), the narrowing slices (`SiteScopeStore::sliceHash()`), the edge index
  (the `EDGE` fingerprint constant, neighbour class references), the `{templateType}` classes reachable through
  includes, discovery references, the harvested filters, functions and tags, the configuration (`narrowing.enabled`,
  `includeIsolation`, `discovery.enabled`, …), and the installed Latte and this library's code. None of them is in a
  variable key. Cases which would serve a stale entry:
  - an includer edits its `{include … x: $y}` arguments: the included template's bytes are unchanged, so
    `LatteDependencyRule` re-queues it, it compiles with new contexts, and `ftm-<path>`/`osfsl-<path>-*` still
    validate. The same holds for every settle run of the narrowing store, a `{templateType}` class edit, a filter or
    extension edit, a configuration change and an upgrade of this library or Latte (the result cache is discarded
    on a lock-file change, `%tmpDir%/cache/PHPStan` is not). Effect: new clones get no PHPDoc and fall back to
    implicit `mixed`, and files reflecting a neighbour template class see its old methods and `EDGE` value
    *(inferred)*; `MultiContextClonesReachTheEngineTest::testWarmSecondRunWithANewlyAddedContextStillHonorsItsOwnType`
    (`latte2`) pins the clone case;
  - a `.latte` named on the command line: the re-entrant answer of `LatteRoutingParser` (the compiled class alone) is
    what `OptimizedSingleFileSourceLocator` latches and `save()`s as `presentSymbols` and class reflection, which would
    persist into the next process under a valid key.

  A template re-analysed because a dependency changed has unchanged bytes by definition, so the bypass matters
  exactly when a hit would be wrong. Keys hold the path, so nothing is shared across paths.
- **Needs.** A cache-key contribution from the parser for a file (the parser knows the compile inputs), or a
  parser-declared "not cacheable".
- **Alternative, not implemented.** Salt instead of bypass: rewrite the variable key of `.latte` keys to
  `<variableKey>-<salt(path)>`, the salt covering every compile input (`LatteCodeVersion::get()`, the Latte version,
  the harvest salt, the `neighbourhood`/`templateFactory`/`harvestHost` values `LatteDependencyRule` already
  re-derives, the slice hash), and skip `save()` while `LatteRoutingParser` is inside the re-entrant parse of that
  path. Hits are correct only while the salt is complete: a forgotten input is a silent stale cache, the failure
  mode of [parsers get no `DependencyTracker`](#parsers-get-no-dependencytracker). Salting with the hash of the final
  compiled source is complete but needs the compile, which is the cost the salt would save; it would save only the
  `FileTypeMapper` and BetterReflection work.
- **Cost.** `.latte` name scopes and reflection are rebuilt per process; reflecting a template class compiles the
  template (`FileNodesFetcher` parses through `defaultAnalysisParser`), also on warm runs where the template itself is
  not re-analysed. Dependency edges do not reflect template classes (`LatteEdge_*`), so a process compiles the
  templates it analyses and those another reflection asks for, not their neighbours. Measured on a real-world
  application (about 3,400 analysed files, 450 templates, parallel workers, three interleaved repetitions at a load
  below 4): cold with the whole `tmpDir` deleted 69–72 s with and without the bypass, with only the result cache
  deleted 33 s, warm 10 s, findings identical; the cache files mentioning `.latte` drop from 1,372 to 466. The bypass
  has no measurable cost, so salting the key would buy nothing.
- **Gone when.** PHPStan lets a parser salt these keys; or the narrowing fixpoint goes *and* compilation becomes a
  function of the file's bytes.

To measure it again: variants A (as is), B (`LatteReflectionCacheBypass::isLatteDerived()` returning `false`) and
optionally C (the variable key salted with `LatteCodeVersion::get()` and `sha1()` of the compiled source), each in its
own checkout and `tmpDir`, interleaved. Per variant run cold, warm, warm after editing only one includer's `{include …
arg: …}` arguments, until `narrowingStoreChanged` stops, warm after a compile input changed, and warm after analysing a
renderer-linked template alone; the oracle of each step is a cold run on the same tree and narrowing store. Count
compiles with a static counter in `LatteRoutingParser::parseLatteFile()` summed over the processes. A and C equal the
oracle at every step; B diverges from the include edit on, and of the tests only the clone pin above catches it.

## Hosting templates in PHPStan

### Service replacements

- **Does.** `config/latte.neon` replaces four phar services and keeps each original under a delegate-able name:

  | Replaced | By | Delegating to |
  |---|---|---|
  | `defaultAnalysisParser!` | `LatteRoutingParser` | `latteInnerAnalysisParser`, defined as the phar defines `defaultAnalysisParser`: `factory: @pathRoutingParser` (the phar's `PathRoutingParser`, holding one `CachedParser` per routed parser: `cachedRichParser`, `cachedSimpleParser` and `cachedPhp8Parser` for stubs) |
  | `betterReflectionSourceLocator!` | `AggregateSourceLocator([LatteTemplateSourceLocator, …])` | `latteInnerBetterReflectionSourceLocator`, built by `InnerSourceLocatorFactory` from the phar's `BetterReflectionSourceLocatorFactory`, or PHPStan's `TestCaseSourceLocatorFactory` under `TestCase.neon` |
  | `cacheStorage!` | `LatteReflectionCacheBypass` ([above](#persistent-reflection-caches-keyed-by-the-templates-raw-bytes)) | `latteInnerCacheStorage`, the phar's `FileCacheStorage(%tmpDir%/cache/PHPStan)` |
  | `registry!` | `LatteProvenanceTipRegistry` ([below](#fixes-on-template-files)) | `latteInnerRuleRegistry`, the phar's `LazyRegistry` |

  `.latte` files enter `%paths%` through `fileExtensions: [php, latte]`. `LatteRoutingParser::parseFile()` compiles a
  template path (`TemplatePath::is()`) to a PHP AST with template lines, memoised per path, and hands every other
  path to the delegate. Errors are therefore native PHPStan errors at the template's file and line: baselines,
  `ignoreErrors`, identifiers, the result cache, parallel workers and editor mode treat a template as an ordinary
  analysed file. `LatteTemplateSourceLocator` answers `LatteTpl_*`, `LatteSlice_*` and discovery classes by handing
  the template (or slice) path to `OptimizedSingleFileSourceLocatorRepository::getOrCreate()`, so their reflection
  comes from `FileNodesFetcher`, which parses through `defaultAnalysisParser`, i.e. the compiled AST. The
  `LatteEdge_*` class a template's dependency edge names for each neighbour is answered without the compile: an empty
  final class built by `NodeToReflection` over a `LocatedSource` whose file is the neighbour's `.latte`, which is all
  PHPStan's `DependencyResolver` needs to tie the template to that file. A `.latte` named directly on the command line
  gets an `OptimizedSingleFileSourceLocator`, which re-enters the parser for the file it is parsing;
  `LatteRoutingParser` guards that per file ([latte.md](latte.md)). The compile pipeline parses the generated PHP with
  `currentPhpVersionSimpleDirectParser`, not a `CachedParser` (which returns shared, mutated nodes for identical
  source) nor the `CleaningParser` behind `currentPhpVersionSimpleParser` (which empties method bodies); the tracing
  core and Forms read files through the shared rich parse (`orisai.trace.sharedRichParser`, [tracing](tracing.md)):
  `cachedRichParser` for a file PHPStan analyses, `currentPhpVersionRichParser` for any other.

  The routing parser sits *above* `pathRoutingParser`, not in its place, for two reasons. `CommandHelper` and
  `WorkerCommand` fetch the service named `pathRoutingParser` and call `setAnalysedFiles()` on it, which a
  replacement would have to forward. And `CachedParser` keys by the raw file content, so whatever sits below one must
  be a function of the bytes; a compiled template is not
  ([above](#persistent-reflection-caches-keyed-by-the-templates-raw-bytes)), and `LatteRoutingParser` never hands a
  template path to the delegate.
- **Because.** PHPStan has no extension point for non-PHP source files; replacing the parser is how a file it
  analyses gets an AST.
- **How the counterparts do it.**
  - *TwigStan 0.2.6*, a wrapper command: `twigstan analyze` compiles templates to `.php` files at stable paths and
    spawns `phpstan analyse` processes with a generated configuration, per pass one collecting contexts and one
    analysing, while includes reveal new contexts. Errors are mapped back to Twig lines afterwards, with a baseline and
    ignores of its own; `--fix` is dropped.
  - *Bladestan 0.11*, a nested analysis inside a rule: `BladeRule` compiles the rendered template to a temporary file
    and runs `FileAnalyser::analyseFile()` on it in a `DerivativeContainerFactory` container; errors move to the
    calling PHP line, the result cache is discarded on any Blade edit, fixes are lost. Its maintainer calls it slow,
    badly caching and false-positive-prone in phpstan/phpstan#15444.
  - *Bladestan `rewrite` branch* (unreleased), this library's design: a parser replacing `pathRoutingParser!` and
    forwarding `setAnalysedFiles()`, templates in `paths` compiled at parse time, a `Rule<FileNode>` tracking
    dependencies. Template types come from a signature docblock inside the template, so a compile is a function of the
    template's bytes and no reflection-cache bypass is needed; workers are told apart by backtrace class names
    (`WorkerRunner`, `FixerWorkerRunner`).
  - *efabrica/phpstan-latte 0.20*: a `Rule<CollectedDataNode>` in the main process walks the PHP files again with its
    own `NodeScopeResolver` passes, compiles each template per context and analyses it with a nested `FileAnalyser`;
    every error becomes `latte.error`, nothing joins the result cache, fixes are lost.

  The wrapper removes the multi-run settle and every service replacement, but is not plain `phpstan analyse` (editor
  mode, baselines and `ignoreErrors` need re-implementing); the nested analyses remove the narrowing store but go
  deeper into internals and lose identifiers or locations and the result cache. Parser replacement is the only approach
  keeping PHPStan-native errors, identifiers, baselines, ignores, result cache and parallelism.
- **Needs.** A supported "source file kind" extension: a parser for an extension, a locator for its classes, a cache
  identity – and a parser-level "returns a simplified AST for this file" query in place of `FileTypeMapper`'s
  `instanceof PathRoutingParser`. Discussed upstream in phpstan/phpstan#15444, which is about virtual and generated
  files: a supported file-content provider, provider-declared inputs for cache invalidation, and virtual files mapping
  back to source lines.
- **Cost.**
  - No supported seam: every replaced service is non-API (`phpstanApi.*` ignores in `tools/phpstan.common.neon`) and
    breaks on a constructor or tag change in a minor release.
  - The originals are hand-copied phar definitions (`latteInnerAnalysisParser`, `latteInnerCacheStorage`,
    `latteInnerRuleRegistry`, the parser service names the pipeline and Forms use) which must be re-synced with the
    phar's `conf/parsers.neon` and `conf/services.neon` on every PHPStan minor: a copy kept while the phar's
    definition moves silently changes the parser stack (an outer `CachedParser` the phar dropped stays in ours).
    `PharServiceWiringTest` pins the phar definitions mirrored and that the routing parser's delegate is the phar's
    `pathRoutingParser`, and names what to re-sync when either moves. Where a definition differs between the
    supported releases, it expects each release's own. Stub ASTs routed through `cachedPhp8Parser` are shared nodes
    too; nothing of ours mirrors that argument.
  - `FileTypeMapper::returnsSimplifiedAst()` is `$this->phpParser instanceof PathRoutingParser && …`, its parser
    being `defaultAnalysisParser`. With the replacement the check is always false, for every PHP file, Latte on or
    off, so PHPStan itself does not tell name-scope maps built from the simplified AST (function bodies stripped,
    files outside the analysed set) from the full ones. `SimplifiedAstNameScopeCache` restores the separation below
    it ([next section](#name-scope-maps-of-scanned-and-analysed-files)).
  - Templates are typed at parse time from what the previous run proved
    ([narrowing needs several runs to settle](#narrowing-needs-several-runs-to-settle)).
  - No fixes inside templates ([below](#fixes-on-template-files)).
- **Gone when.** Such an extension point exists.

### Name-scope maps of scanned and analysed files

- **Does.** `SimplifiedAstNameScopeCache` (service `latteSimplifiedAstNameScopeCache`, between
  `LatteReflectionCacheBypass` and `latteInnerCacheStorage`) does for `FileTypeMapper`'s `ftm-<path>` keys what
  PHPStan does when its parser is a `PathRoutingParser`: it asks the phar's `pathRoutingParser` service
  `returnsSimplifiedAst()` and stores a scanned file's map under `ftm-simplified-<path>`; it records the flag of every
  file the map was built from (the keys of the entry's `$filesWithHashes`) in an envelope around the entry and misses
  when one of them flipped. The envelope is saved under the variable key suffixed `-orisai-simplified-ast`, so a
  `FileTypeMapper` reading the same `%tmpDir%` without the extension misses it instead of unpacking it, and an entry it
  saved misses here. An `ftm-simplified-` key (`FileTypeMapper` with its own parser) is handled alike; other keys pass
  through.
- **Because.** `FileTypeMapper` checks `$this->phpParser instanceof PathRoutingParser`; `defaultAnalysisParser!` is
  `LatteRoutingParser`, and `PathRoutingParser` is `final`, so no wrapper satisfies the check (Bladestan's replacement
  has the same cost). Without the separation `phpstan analyse B.php` (B uses A, A only scanned) followed by
  `phpstan analyse A.php B.php` serves A's simplified map to the full analysis and loses the PHPDoc of the anonymous
  class in a method body of A (`SimplifiedAstNameScopeSpawnTest`, Latte off and on).
- **Needs.** A parser-level "returns a simplified AST for this file" query `FileTypeMapper` asks in place of the
  `instanceof` (wishlist item 2).
- **Cost.** It depends on the entry shape `[$nameScopeMap, $filesWithHashes]` and the key `ftm-[simplified-]<path>`;
  `PharServiceWiringTest::testFileTypeMapperStillAsksTheRoutingParserByClass()` pins the phar source it mirrors. The
  in-memory cache of `FileTypeMapper` is per process, where the analysed set does not change.
- **Gone when.** `FileTypeMapper` asks the parser instead of its class.

### Rich parser attributes on a synthetic AST

- **Does.** `RichAttributeDecorator` runs every `NodeVisitor` from
  `Container::getExtensionsCollection(NodeVisitor::class)` over the compiled template, as `RichParser::parseString()`
  does.
- **Because.** Core rules (`ContinueBreakInLoopRule`) read attributes only those visitors set, and the template AST
  never goes through `RichParser`.
- **Needs.** The visitor pass as API, or the parser seam above.
- **Cost.** `ExtensionsCollection::getAll()` is not `@api` (`phpstanApi.method` ignore).
- **Gone when.** With the parser seam.

### Fixes on template files

- **Does.** `LatteProvenanceTipRegistry` (`registry!`, wrapping the phar's `LazyRegistry`) routes every rule,
  `CollectedDataNode` rules included (the finalizer asks the same `registry`), through `LatteProvenanceTipRule`, which
  also appends the filter and tag provenance tips. It rebuilds an error
  without its fixes when the scope file, the error's reported file (`FileRuleError::getFile()`) or the file of any of
  its node fixes (`NodeFix::$file`) is a template path (`TemplatePath::is()`, the `.latte` suffix, independent of
  `orisai.nette.latte.enabled`); the error itself stays. Testing the scope file alone leaves a `CollectedDataNode`
  rule's error reported in a template, or a fix a PHP-scope rule aims at a template, unstripped
  (`LatteFixStrippingCollectedDataTest`, `LatteFixStrippingCrossFileTest`). It returns early when the inner rule
  returned no error. See the user guide's rules with fixes.
- **Because.** A rule's error carries `NodeFix{node, callback, file}`s (`RuleErrorBuilder::fixNode()`/`removeNode()`,
  the non-API `FixableNodeRuleError`). `RuleErrorTransformer::transform()` gets the analysed file's nodes from
  `FileAnalyser`'s `defaultAnalysisParser` (for a template, the compiled AST; `AnalyserResultFinalizer` passes none for
  `CollectedDataNode` rules and builds their fixes only with `--fix`), groups the fixes by
  `$nodeFix->file ?? <trait file> ?? <error file or scope file>` and fixes each file, one failure dropping them all.
  `fix()` re-parses a file without nodes with `defaultAnalysisParser` (the compiled AST again), while `getParsedFile()`
  reads the file from disk and tokenizes it with `currentPhpVersionPhpParser`, the raw nikic parser: for a template, the
  tokens of Latte text. `PhpPrinter::printFormatPreserving($newStmts, $fileNodes, $tokens)` then prints compiled-PHP
  node positions against Latte tokens into a diff against the raw file with its sha256, which `--fix`, `ErrorFixer`
  and the fixer worker splice with `Patcher`, checking only the hash. No configuration can make nodes and tokens agree:
  replacing `currentPhpVersionPhpParser!` would change every PHP file. Unstripped, a `CollectedDataNode` rule reporting
  a compiled node in its template with a fix makes the analysis emit `TokenStream` "Undefined array key" warnings, and
  `--fix` overwrites a four-line template with a mix of copies of it, NUL bytes and `false`; nothing aborts.

  Real fixes in templates are impossible. Of the core fixes, `#[\Override]` targets methods of the compiled
  `LatteTpl_*` class, which have no Latte source, Latte has no backtick syntax (`BacktickRule`) *(inferred)*, and only
  `argument.named` (`FunctionCallParametersCheck`) can target an expression the template's author wrote. Supporting it
  needs a Latte source span per compiled node (Latte 3 nodes have a `Position`, the compiled PHP keeps only
  `/* line N */`, Latte 2 has nothing), a printer writing Latte expression syntax (not filters, escaping wrappers or
  `$ʟ_*` internals), and a seam to hand PHPStan a precomputed diff: `RuleErrorTransformer::createFixedErrorDiff()` is
  public, but `transform()` derives diffs only from node fixes, and `IgnoreErrorExtension` can only drop errors.
- **Needs.** A veto per file consulted before the file is re-parsed. Prototyped on a phpstan-src fork, branch
  `skip-fixnode-for-virtual-files` (on `2.2.x`): an `@api` `FixableFileExtension::isFixable(string $file)` consulted in
  `RuleErrorTransformer::fix()` before `getParsedFile()`. On 2.3 and later it must also precede the
  `analysisParser->parseFile()` branch, or every vetoed fix of a collected-data rule still compiles the template. Real
  fixes would also need the precomputed-diff seam and source spans above.
- **Cost.** No fixes inside templates, and none a rule aims at a template from elsewhere. `Registry`, `LazyRegistry`,
  `FixableNodeRuleError::getNodeFixes()` and `NodeFix` are non-API. Every rule PHPStan runs is a
  `LatteProvenanceTipRule` instance, so `--debug` names it for every collected-data rule, and the finalizer's
  reuse keys (`<rule class>#<ordinal>`) carry the wrapper's class and the registry order. Its cost is in
  [performance.md](performance.md#expression-type-resolvers).
- **Gone when.** The veto exists; the decorator keeps only the provenance tips, which still need a way to decorate
  rule errors.

### Ported core rule logic

- **Does.** `VarTypeExpressionChecker` ports `WrongVariableNameInVarTagRule` and `VarTagTypeRuleHelper` for mid-file
  `{varType}` (`phpstanApi.instanceofType`, `phpstanApi.method` ignores).
- **Because.** Neither is API, and the check needs the inferred type of the anchor's assigned expression.
- **Needs.** The helper as API.
- **Cost.** A port drifts from upstream silently.
- **Gone when.** The helper is `@api`, or inlined statements let core's own rule see the declaration.

### Template values typed by a per-body scope

- **Does.** `ScopeValueTyper` types every value PHP code assigns to a template (`$template->x = …`, render
  parameters, `setParameters()`, `add()`, element writes of a parameter array) with `Scope::getType()` at the
  expression, from one scope pass over the method, function or script holding it, entered for the class declaring it
  ([latte.md](latte.md)). The descriptions are kept per body (`LatteAnalysisCache`) under a key of the body's source,
  its file, the class it is entered for and `PhpstanConfigSalt`. A miss inside template parsing (a worker computing
  facts the main process did not keep, discovery off) runs the pass there, nested in the file being analysed: the pass
  resets no per-file state and records the extensions' values into a frame of its own.
- **Because.** A scope-free typer re-implements PHPStan's inference for this slice of PHP and loses precision. No
  public API walks a body outside `FileAnalyser` with its dependencies, so the pass uses internals. The walk is the
  tracing core's (`Facts\ScopeWalks`, `NodeScopeWalk`, run through `ScopePass::stage()`): it holds
  `NodeScopeResolver::processStmtNodesInternal()` with `InternalStatementResult::getDependencies()` (the public
  `processStmtNodes()` drops them), `processFileNodes()` for a script, `suspendNodeGatherers()`/`restoreNodeGatherers()`,
  `MutatingScope::toWalkScope()`, `push`/`popExpressionResultStorage()` with a fresh `ExpressionResultStorage`,
  `enterTrait()` for a trait method (renamed by the using class's aliases as `TraitUseHandler` does), and
  `DependencyResolver::resolveFileDependencies()` with no analysed files (a first-party file is a file, an installed
  package's a package). Around it this library uses `ValueDependencyCollector::startFile()`/`noteClassDependency()`/
  `finishFile()` for the values extensions declare, its private state (`analysedFile`, `values`, `dependents`,
  `dependedOnClasses`, `collectedDataRuleValues`) saved before and restored after so a nested pass leaves the record
  alone, `getExtension()` to re-ask a kept value, and `TypeStringResolver::resolve()` to turn a kept description back
  into a type, so reading a kept entry and computing it agree byte for byte. Each is listed for the review of a release
  in [supported-versions.md](supported-versions.md#phpstanphpstan);
  `ScopeValueTyperTest::testThePhpstanInternalsThePassReachesExist` fails when one disappears.
- **Needs.** A public walk of a body outside `FileAnalyser` returning its dependencies, a value-dependency frame of
  its own, and a scope for an inherited body typed for a subclass (`$this`/`static` of the subclass, visibility and
  `self` of the declaring class, as `enterTrait()` gives a trait).
- **Cost.**
  - On a large real-world application the 1,459 sites typing a template variable lie in 265 bodies; the scope gives
    the scope-free type at 1,110, a narrower one at 342, a wider one at 7 (all leaked conditional return types of the
    scope-free typing), an incompatible one at none. The pass costs about 25 ms per method
    ([performance.md](performance.md#template-values-typed-by-the-scope)); a warm run reads the kept types of every
    body whose dependencies are unchanged without a pass (`ScopeValueTyperCacheTest`).
  - The types are byte-identical in a fresh process, after `setAnalysedFiles()`, nested in another file's
    `processNodes()`, on a cloned AST, twice on one AST, in reverse order and with the turbo extension.
  - An inherited body is typed for the class declaring it: `static::m()` and `$this->m()` are that class's methods,
    not the traced subclass's override (`SoundnessTest::testAnInheritedBodyIsTypedForTheClassDeclaringIt`). Entering
    the subclass instead makes every private member of the declaring class `*ERROR*`.
- **Gone when.** PHPStan offers the walk and the frame above as API; then the internal calls become public ones.

## Type inference

### `isset()` on a component offset skips `offsetGet()` extensions

- **Does.** `ComponentAccessTypeResolver::offsetGetType()` answers a read whose scope type is the bare `IComponent`
  with the type of the equivalent `offsetGet()` call. `FormShapeType::getOffsetValueType()` answers a form's own
  offset from its shape. See [forms.md](forms.md).
- **Because.** PHPStan prices the narrowing `isset($c['x'])` and `$c['x'] ?? …` leave through
  `Type::getOffsetValueType()` (`IssetabilityDescriptor`), never asking `offsetGet()`'s
  `DynamicMethodReturnTypeExtension`s, and later reads keep that answer.
- **Needs.** Offset narrowing that asks the dynamic return type extensions of `offsetGet()`.
- **Cost.** `$c['x'] ?? null` on a non-form container still types its left side as `IComponent` (a known limitation of
  [forms.md](forms.md)).
- **Gone when.** `ComponentTreeParityTest`, `ComponentReadNarrowingTest` and `InferenceReadPointRuleTest` pass with
  `offsetGetType()` removed; on 2.4 all three fail without it. `IssetOffsetControl` and `IssetOffsetPresenter`
  (`tests/Unit/Forms/Inference/Fixtures/Type/`) pass without it, so they do not tell.

### Nested `isset()` and `??` links skip expression type resolvers

- **Does.** `FormExistenceCheckTypeResolver` (`src/Forms/Inference/`, an `ExpressionTypeResolverExtension`) answers
  `$form['a']['b'] ?? …` with the left side's type and `isset($form['a']['b'])` with `true` when every link of the
  chain has the offset (`hasOffsetValueType()` yes) and is not nullable, each link typed through `Scope::getType()`,
  and some receiver on the way is a form or replicator shape type. Otherwise it answers nothing and core decides.
- **Because.** PHPStan types an untracked `ArrayDimFetch` receiver of an isset chain through
  `MutatingScope::getStateType()`, which is `$scope->getVariableType('form')->getOffsetValueType('a')` and skips the
  extension hooks. The variable holds the plain `new` type; its shape comes from `FormAccessExpressionTypeResolver`, so
  the second link is asked of a bare `ObjectType` and answered maybe (`CustomSendButton|null` and `bool` instead of
  `CustomSendButton` and `true`). A single link (`$form['a-b']`) reads its receiver through the stored expression
  result and is not affected.
- **Needs.** The scope state reading a variable's expression type resolvers, or a shape type in the variable's own
  state.
- **Cost.** The rule-facing verdict (`IssetabilityDescriptor` for core's `isset`/`??` rules) still sees maybe, so core
  does not report such a nested check as always set.
- **Gone when.** `ComponentTypesOnlyOffset::unconditionalSubmitInContainerIsDefinite()` and
  `::unconditionalReplicatorOwnChildIsDefinite()` (`tests/Unit/Forms/Inference/Fixtures/Type/`) pass with the
  resolver removed from `config/forms.neon`; on 2.4 they give `CustomSendButton|null` without it.

### Reads already passed

PHPStan has no extension that narrows the scope after an expression whether or not it is a condition: type-specifying
extensions run for method calls in a condition or a statement, never for an offset or a call nested in another
expression. `PassedReadHandler` is therefore an `ExprHandler` of its own delegating to `ArrayDimFetchHandler`,
`MethodCallHandler` and `StaticCallHandler` and changing only the scope of their result.

- `ExprHandlerRegistry::resolve()` takes the first tagged service supporting an expression and remembers it for the
  class of the expression, and services come in the order of their names, so the service is named to stand before
  PHPStan's (`PharServiceWiringTest::testTheHandlerOfPassedReadsStandsBeforeTheOnesItWraps()`). Another extension doing
  the same for these expressions would replace it, or be replaced.
- The fact is an entry of the scope's expression types (`MutatingScope::specifyExpressionType()`,
  `invalidateExpression()`) under `PassedRead`, an expression of its own: PHPStan resolves the receiver's type to write
  an offset. It carries its printed form in the attribute PHPStan's printer caches it in, as the printer does not know
  it, and has the printed receiver and name in it, by which PHPStan tells what to forget. It is no `VirtualNode`: PHPStan
  forgets those by a write of another offset of an array holding the receiver.
- The new scope takes over the types the old one resolved (`MutatingScope::$resolvedTypes`), as PHPStan does where its
  own change of a scope changes no type.
- Whether a receiver keeps its value between two reads is asked as PHPStan does for its own narrowing
  (`DefaultNarrowingHelper::isSubjectValueRemembered()`).

### The native type of a traced read

- **Does.** Asked for the native type of a component or form read, the resolvers (`ComponentReadTypeResolver`,
  `ComponentAccessTypeResolver`, `FormAccessExpressionTypeResolver`, `RendererReadTypeResolver`,
  `FormMacroTypeResolver`) answer PHPStan's own one (`Support\NativeRead`): `IComponent` of `offsetGet()`,
  `IComponent|null` of `getComponent()`, `mixed` of a read below another. `offsetExists()` narrows the read with it too
  (`ComponentOffsetExistsTypeSpecifyingExtension`), as PHPStan applies a specified type to both types.
- **Because.** PHP guarantees the native declarations only; a traced class answered as the native type is reported as
  `varTag.nativeType` and holds against `treatPhpDocTypesAsCertain: false`. An `ExpressionTypeResolverExtension` is
  asked for both types and told which by the scope alone (`MutatingScope::$nativeTypesPromoted`).
- **How.** The answer is asked for on a marked copy of the read, never declined: PHPStan keeps with an expression that
  every resolver declined it (`ExpressionResult::$extensionsDeclined`), whichever type it asked for, and would not ask
  for the traced type afterwards (`NativeReadTypesSpawnTest::testAReadAskedForItsNativeTypeKeepsItsTracedType()`).
  PHPStan computes the copy of a call with its return type extensions, on the scope of native types: the one of
  `getComponent()` (`ComponentModelAccessDynamicReturnTypeExtension`) declines there, as its receiver may be natively
  `IComponent|null`, which has no `createComponent()`.
  The resolvers of a control's value, of a handler's parameters, of `$button->getForm()` and of the container's
  `$parameters` decline a native type; what is declined (also a variable, `isset()`, `??`) is answered the same by the
  last resolver, `DeclinedNativeTypeResolver`. A form a body creates and its values keep their traced native type
  ([follow-ups](follow-ups.md#components)).
- **Needs.** The interface telling the types apart, or PHPStan remembering a decline per type.
- **Cost.** PHPStan's level 2 check of `@var` against the native type no longer sees the traced type: a wrong tag is
  reported by `reportWrongPhpDocTypeInVarTag` only.
- **Gone when.** PHPStan asks these extensions for the PHPDoc type alone.

### Re-entrant event-callback resolution

- **Does.** `ContainerModel` guards `eventAssignFormShape()` per closure (`OpenQuestions::guard()`; what is computed
  with the guard cut is provisional while it is open, [forms.md](forms.md)).
- **Because.** Walking the form-building method types the calls inside the callback, whose receiver is the parameter
  being resolved; PHPStan types a call's receiver from the walk's `ExpressionResult` (`MethodCallHandler`), so the
  scope's expression-string cache (`MutatingScope::$resolvedTypes`) does not end the loop.
- **Keep it**: the guard is cheap and correct regardless; a change of PHPStan's typing model is checked against
  `MEventParamCallOnLocalFormTerminates`.

### Several return type extensions are unioned

- **Does.** Form values and component offsets are typed by `ExpressionTypeResolverExtension`s
  (`FormAccessExpressionTypeResolver`, `ComponentReadTypeResolver`, …), not `DynamicMethodReturnTypeExtension`s, and
  re-enter `$scope->getType()` under a guard to see what the others answer.
- **Because.** PHPStan unions the non-null results of every matching `DynamicMethodReturnTypeExtension`, so a
  competing phpstan-nette extension (`ArrayHash`, `IComponent`) would pollute the answer; an
  `ExpressionTypeResolverExtension` is asked first and wins with the first non-null.
- **Needs.** A precedence among dynamic return type extensions.
- **Cost.** A resolver per expression kind instead of per method; the guards; every resolver is asked about every
  expression, so it exits early ([performance.md](performance.md#expression-type-resolvers)).
- **Gone when.** Unlikely to change; the [phpstan-nette](#phpstan-nette) switches remove the competition at its
  source.

### A values crate cannot be writable

- **Does.** `FormValuesWriteIgnoreExtension` (`phpstan.ignoreErrorExtension`) drops `assign.propertyReadOnly` on a
  `PropertyAssignNode` whose fetch is a field the receiver's `FormValuesObjectShapeType` lists (`$values->name = 'x'`).
  Every other read-only write still reports.
- **Because.** The projection is an object shape, whose properties are read-only; a writable wrapper would implement
  `ExtendedPropertyReflection`, which is `@api-do-not-implement`.
- **Needs.** A writable object-shape property, or permission to implement the reflection.
- **Cost.** The written value is not checked against the field's type, and reads after the write keep the form's type
  (a known limitation of [forms.md](forms.md)). `PropertyAssignNode` is not `@api` (table below).
- **Gone when.** PHPStan offers either; then the extension goes and a write is type-checked.

### One stub per class

- **Does.** Vendor control facts live in catalog classes read by reflection (`FormValueTypeCatalog` and the other
  `src/Forms/Catalog/Stub/` catalogs), not in a `Nette\Forms\Container` stub. See [forms.md](forms.md).
- **Because.** phpstan-nette already stubs `Container`; a second stub of one class is a non-ignorable `class.duplicate`,
  and `StubPhpDocProvider` replaces a class's whole member map per stub file.
- **Needs.** Stub merging per member.
- **Cost.** A second mechanism beside stubs, kept fresh by `VendorCatalogFreshnessTest`.
- **Gone when.** Two stubs of one class merge.

## Runtime and platform

### Runtime polyfills on PHP 7.4

- **Does.** `PhpstanRuntimeStubs::ensureLoaded()` (the tracing core's `Support`) requires PHPStan's `stubs/runtime/`
  `ReflectionUnionType`, `ReflectionIntersectionType`, `ReflectionAttribute` and `Attribute85` on PHP < 8, first thing
  in every meta extension (`LatteResultCacheMeta`, `DicUsageMetaExtension`, `InjectionsMetaExtension`), every value
  extension (`ContainerValueExtension`, `DicUsageValueExtension`, `InjectionValueExtension`, `FormsValueExtension`,
  `LatteTemplateValueExtension`, `LatteRenderFactsValueExtension`) and the pre-analysis jobs (`PreAnalysisFactsJob`).
- **Because.** PHPStan loads those polyfills as bootstrap files, after the meta and value extensions ran; the
  discovery build reflects attributed methods there.
- **Needs.** The polyfills before the meta phase. Fixed on a phpstan-src fork, branch
  `result-cache-meta-after-bootstrap` (`CommandHelper` loads the runtime polyfills before the meta extensions compute
  their hash), not filed upstream.
- **Cost.** None.
- **Gone when.** That fix is in the lowest supported PHPStan, or PHP 7.4 support is dropped.
  `MetaPhaseStubReflectionSpawnTest` (the `php74` profile) pins it.

### Platform constraints

- Type extensions call `ConfigurationGuard::validate()` on first use, after their node filter, never in the
  constructor: PHPStan builds extensions in the stub-validator container too, before the analysed classes exist, so a
  validation in a constructor fails there.
- Every service is registered in `config/*.neon`, not by `#[AutowiredService]`: `src/` must parse and run on PHP 7.4,
  where `#[…]` is a comment to the runtime, and attribute registration (composer-attribute-collector) is untried there.
  It goes with PHP 7.4 support.

## phpstan-nette

- **Does.** A project using phpstan/phpstan-nette applies the shipped patch
  (`patches/phpstan-nette-conditional-dynamic-return-types.patch`) and sets `netteComponentModelDynamicReturnType`,
  `netteFormContainerValuesDynamicReturnType` and `netteServiceLocatorDynamicReturnType` to `false` (user guide, patch
  phpstan-nette). The `mixed` (non-null) fallback of `ComponentModelAccessDynamicReturnTypeExtension` for an unknown
  `offsetGet()` name is copied from phpstan-nette's `ComponentModelArrayAccessDynamicReturnTypeExtension` on purpose,
  so turning phpstan-nette's extension off changes nothing for a name neither knows.
- **Because.** phpstan-nette's extensions answer first and always (`IComponent`, `ArrayHash`, `mixed`) and cannot be
  switched off without the patch; `conditionalTags` only adds tags and never removes a hard-coded one.
- **Needs.** The switches upstream in phpstan-nette.
- **Cost.** A patch step for users, verified against the phpstan-nette range of
  [supported-versions.md](supported-versions.md#versions).
- **Gone when.** phpstan-nette ships the parameters; the patch and its docs go.

## Other non-API uses

Each is ignored by path in `tools/phpstan.common.neon` (or inline, or in the baselines), with the reason there. The
phpstanApi rules skip `PHPStan\BetterReflection\` and `PHPStan\PhpDocParser\` symbols, `catch` clauses, neon and
assumptions about argv or command names, so the rows for those are kept by hand. The last column records the `@api`
alternative looked for.

| Where | What | Why | API alternative |
|---|---|---|---|
| `BootstrapFilesLoader` | `BootstrapFilesRunner::mergeNewAutoloadFunctions()` | publish bootstrap autoloaders ([above](#value-extensions-run-before-bootstrapfiles)) | none: class and method untagged |
| `RegistrationIndex` | `FileFinder` | the analysed-paths universe walk reuses PHPStan's file finder | none; near-miss: rebuilding it from `%paths%`, `%fileExtensions%` and `%excludePaths%` would replicate the exclusion semantics |
| `PreAnalysisIndexBuilder` | `FileExcluder` | the discovery build reuses PHPStan's analyse excluder | none: `FileExcluderFactory` and `@fileExcluderAnalyse` are untagged too |
| `LatteTemplateSourceLocator`, `InnerSourceLocatorFactory` | BetterReflection `SourceLocator`, `NodeToReflection`, `LocatedSource`, `OptimizedSingleFileSourceLocatorRepository`, `BetterReflectionSourceLocatorFactory`, `TestCaseSourceLocatorFactory` | answer template classes ([above](#service-replacements)) | none: BetterReflection is outside PHPStan's BC promise |
| `LatteReflectionCacheBypass` | `CacheStorage` | [above](#persistent-reflection-caches-keyed-by-the-templates-raw-bytes) | none |
| `LatteProvenanceTipRegistry`, `LatteProvenanceTipRule` | `Registry`, `LazyRegistry`, `FixableNodeRuleError::getNodeFixes()`, `NodeFix`, rule-error interfaces | [above](#fixes-on-template-files) | none; near-miss: `IgnoreErrorExtension` (`@api`) can drop an error, not decorate it or remove its fix; `FixableFileExtension` exists only on the fork |
| `RichAttributeDecorator` | `ExtensionsCollection::getAll()` | [above](#rich-parser-attributes-on-a-synthetic-ast) | near-miss: `Container::getServicesByTag('phpstan.parser.richParserNodeVisitor')` uses only an `@api` method, but the tag string is not promised either (PHPStan dropped its constant `RichParser::VISITOR_SERVICE_TAG`); `ExtensionsCollection` is the return type of the `@api` `getExtensionsCollection()` |
| `VarTypeExpressionChecker` | `VarTagTypeRuleHelper` internals, `TypeNodeResolver`, `FileTypeMapper`, `catch NameScopeAlreadyBeingCreatedException` | [above](#ported-core-rule-logic) | none: the helper and the exception are untagged |
| `DicUsageProvider` | `instanceof InClassNode` | `InClassNode` is `@api`; the `instanceof` assumption on a node is not (`phpstanApi.instanceofAssumption`) | none: shipmonk's usage provider receives every node, so there is no node-typed callback |
| `TypeCanonicalizer` | `instanceof AccessoryType` | accessory types are skipped when compound types are flattened | near-miss: `in_array($type, TypeUtils::getAccessoryTypes($type), true)` uses `@api` symbols only, but is obscure; the guard is needed because many accessory types expose `getTypes()` |
| `FormShapeType` | `VerbosityLevel::isPrecise()` | the precise describe of a shape | near-miss: `$level == VerbosityLevel::precise()` uses `@api` factories only, but relies on the same internal state by loose comparison |
| `FormValuesWriteIgnoreExtension` | `instanceof PropertyAssignNode`, `getPropertyFetch()` | the node `WritingToReadOnlyPropertiesRule` reports on ([above](#a-values-crate-cannot-be-writable)) | none |
| `FormExistenceCheckIgnoreExtension` | `instanceof CoalesceExpressionNode` and `IssetExpressionNode`, `getOriginalExpr()`, `getVarResults()` | the nodes `NullCoalesceRule` and `IssetRule` report on ([forms](forms.md#existence-checks-whose-answer-is-already-known)) | none |
| `LatteResultCacheMeta`, `DicUsageMetaExtension`, `InjectionsMetaExtension` | `ResultCacheMetaExtension` (deprecated, still `@api`) | [above](#the-pre-analysis-seam-is-a-deprecated-meta-extension) | near-miss: `ResultCacheValueExtension` and `DependencyTracker` (`@api`) do not run once in the main process before `restore()` |
| `NativeRead` | `instanceof MutatingScope`, `$nativeTypesPromoted` | whether a native type is asked for ([above](#the-native-type-of-a-traced-read)) | near-miss: `Scope::doNotTreatPhpDocTypesAsCertain()` returns the same scope then, but creates one otherwise |
| `PassedReadHandler`, `PassedReads` | `ExprHandler` with the handlers it wraps, `ExpressionResult`, `ExpressionResultStorage`, `DefaultNarrowingHelper`, `MutatingScope::specifyExpressionType()`, `invalidateExpression()`, `getExprPrinter()`, `$resolvedTypes`, `ExprPrinter::ATTRIBUTE_CACHE_KEY`, the tag `phpstan.exprHandler` and the order of its services | the scope after a throwing read ([above](#reads-already-passed)) | near-miss: `MethodTypeSpecifyingExtension` (`@api`) does not run for an offset or a nested call |
| `SimplifiedAstNameScopeCache` | `PathRoutingParser::returnsSimplifiedAst()`, `FileTypeMapper`'s `ftm-` key and entry shape | [above](#name-scope-maps-of-scanned-and-analysed-files) | none: the routing parser and the cache entry are internal |
| `SharedRichParser` (tracing core) | `PathRoutingParser::returnsSimplifiedAst()`, `cachedRichParser`'s content-keyed node sharing | which files PHPStan analyses, so their AST is the one PHPStan cached ([tracing](tracing.md)) | none: the routing parser and `CachedParser` are internal |
| tracing core's `extension.neon` | service name `pathRoutingParser` and its argument `currentPhpVersionRichParser`, set to a parser serving the living tree of a file around `cachedRichParser` | PHPStan's analysis and the shared parse have one tree of a file though the AST cache evicted it | none: service names and definitions are not part of the BC promise |
| `config/latte.neon`, `config/forms.neon` | the four replaced services and hand-copied phar definitions of [service replacements](#service-replacements); service names `pathRoutingParser`, `cachedRichParser`, `php8Parser`, `currentPhpVersionSimpleDirectParser`, `currentPhpVersionRichParser`, parameters `cache.nodesByStringCountMax`, `cache.nodesByStringSourceBytesMax` | re-check against the phar's `conf/parsers.neon` and `conf/services.neon` on every PHPStan minor; `PharServiceWiringTest` fails when they move | none: service names and definitions are not part of the BC promise |
| `LatteAnalysisCache` | `($_SERVER['argv'][1] ?? null) === 'worker'` | prune old code versions only in the main process | none: PHPStan's `worker` command name is internal (Bladestan's rewrite uses the internal `WorkerRunner` class names instead); near-miss: moving the pruning into `LatteResultCacheMeta::getHash()`, which runs only in the main process, would drop the assumption |
| tests (`TrackingScope`, rule tests, `TestFileFinder`, `PharServiceWiringTest`, …) | constructors of `CollectedDataNode`, `InClassNode`, `CleaningParser`, `PathRoutingParser::class`, …; `RecordingDependencyTracker` implements `DependencyTracker` (`@api-do-not-implement`) | build or pin PHPStan internals by hand | not applicable |

## PHPStan engine behaviour

Behaviour the code relies on without working around it.

### Parsing a file other than the scope's

- `defaultAnalysisParser` (`PathRoutingParser`) returns a body-less AST for a file outside the analysed paths. Read
  full bodies with the `phpstan.parser.richParserNodeVisitor` attributes through the shared rich parse
  (`orisai.trace.sharedRichParser`, [tracing](tracing.md)), never `currentPhpVersionRichParser` itself, which parses
  again on every call; `currentPhpVersionSimpleParser` strips bodies. The Latte pipeline uses
  `currentPhpVersionSimpleDirectParser` (uncached, names resolved, bodies kept).
- `CachedParser` returns shared nodes for byte-identical source, from `parseFile()` of two files as from
  `parseString()`. Never mutate a cached AST in place.
- Never hand a `phar://…phpstan.phar/…` stub path to a parser pinned to a PHP version or to `FileSystem::read()`:
  modern stub syntax yields "Result is incomplete because of severe errors", and `realpath()` is false for `phar://`.
  Every read or parse site guards with `strncmp($f, 'phar://', 7) !== 0 && is_file($f)`.
- No rich parse, `$scope->getType()` or reflection re-entered from inside an analyzer walk: it destabilises the parser
  (a single-file `.latte` segfault of this class is why `LatteRoutingParser` keeps a visited set). Interprocedural
  parsing happens at the extension layer, between resolution steps.
- A cache key identifies the AST's own file, never the scope's file; otherwise one method's result poisons another's.
- `$scope->getType($node)` on a node of a foreign AST is garbage, because its variables are not in that scope. Derive
  such types scope-free (declared types through reflection), and never cache a result
  computed under a foreign scope under a scope-independent key.
- An "is this file analysed?" check answers differently for `analyse <file>` and for a whole-project run. Judge a
  change on the whole project.

### Result cache behaviour

- `ResultCacheManager::restore()` compares file content hashes before it looks at exported nodes. Data produced during
  analysis reaches a warm run only as real file content inside the analysed paths or as a tracked value; that is why
  the narrowing store is slice files.
- Invalidation is single-hop per run: the dependent set is computed when the run starts, so a change of exported nodes
  during the run does not cascade. Transitive dependencies need direct edges.
- Changing extension source inside the analysed project, or changing `ignoreErrors`, does not invalidate the result
  cache (errors are cached unfiltered). Clear it before every before/after comparison.
- An analysed file written to after `restore()` took its `stat()` (size, mtime, ctime, inode) is saved as "changed
  during the analysis": the next run re-analyses it and the files depending on it. The `stat()` is the first thing
  `restore()` does, before the meta extensions run, so every file the pre-analysis build rewrites in `%paths%` costs
  one more run. Keep generated files the main process rewrites outside `%paths%` (the discovery store's default is
  under `%tmpDir%`).
- The files of the project's Composer autoload entries are tracked like scanned files, in every analysis run from the
  project root: `tests/` of this repository too. A file vanishing between being listed and being hashed aborts the run
  with `CouldNotReadFileException`.
- A file appearing re-analyses only the files whose class, function or constant lookups it may answer.
- With `reuseCollectedDataRuleErrors` (on in `bleedingEdge.neon`) a rule on `CollectedDataNode` that reads collected
  data (`get()`, `iterate()`) is stored with the hashes of the collectors it read and every value dependency recorded
  while it ran (`ValueDependencyCollector::getCollectedDataRuleValues()`, computed right after it ran, cold runs
  included); before running it again, `AnalyserResultFinalizer::canReuse()` compares the hashes and then computes each
  recorded value in its recorded order, stopping at the first that differs. Besides `trackValueDependency()`, every
  class, function and constant the reflection provider is asked about, found or not, is recorded
  (`MemoizingReflectionProvider` → `recordFoundSymbol()`), `ObjectType` operations included, and every value
  `DeclarationDependencyTracker` recorded for any class of the process is added to every such rule. A found class's
  value is the exported nodes of it and its ancestors (`ClassResultCacheValueExtension`): reflecting, locating and
  parsing their files. What a rule on collected data may track: nothing where it reads only collected data (the hashes
  decide); `RerunValueExtension` first where it reads anything else (stores, files, reflection), so `canReuse()` stops
  at it before reaching the lookups. A rule that never reads collected data always runs and records nothing. A value
  dependency's key is always read back; collected data is spooled to a file.
- A `ResultCacheValueExtension::getValue()` runs in the main process's `restore()` on every warm run, before anything
  is reflected there: each class it reflects is located and parsed then. A value over a set of classes reflects only
  the candidates the stored facts already narrow to (`SubclassUniverse` reflecting every first-party class costs a
  warm run 0.5 s and 170 MB on 3,000 classes). A `getValue()` that needs a file's tokens reads them from the tracing
  core's `TokenFactsStore` ([invalidation.md](invalidation.md#persisted-stores)) and never tokenises an unchanged file
  again; `FileHashes` is the per-process hash memo they share.
- The pre-analysis build forks inside `ResultCacheManager::restore()` (the meta extension), before PHPStan starts its
  own workers; no event loop or server socket exists yet. A forked child ends with SIGKILL to itself after writing its
  result, so the main process's shutdown functions and destructors never run twice.
- What a process records as value dependencies of an entry (`ValueDependencyCollector`) depends on what the process
  looked up before: PHPStan answers a repeated lookup from its own caches and records nothing. An entry computed in a
  fresh worker therefore records a superset of what the same entry records when computed after other units in one
  process (`ClassResultCacheValueExtension` `Nette\Application\UI\never` `missing`). Stub file paths and the stat in
  PHPStan's own source-locator cache entries vary the same way.
- `Composer\InstalledVersions` can answer with the phar's bundled packages once a container boots in-process. Versions
  are read from the project's own install data (`ProjectInstalledVersions`).

### Rules and extensions

- A collector's `processNode()` scope is `Scope&CollectedDataEmitter&DependencyTracker`, and `DependencyTracker` and
  `CollectedDataEmitter` are `@api-do-not-implement`. A test double is built from `TrackingScope`, which extends all
  of them.
- `Foo::class` goes through the restricted class constant usage extensions, so phpstan-deprecation-rules reports it on
  a deprecated class (`classConstant.deprecatedClass`), and `RestrictedClassConstantUsageRule` reflects the class of
  every `::class` it sees.
- A `fixNode()` fix is rendered eagerly when the error is created, with the format-preserving printer over the real
  token stream ([fixes on template files](#fixes-on-template-files)).
- Core marks `continue.outOfLoop`, `break.outOfLoop`, `parameter.this` and `parameter.duplicate` as non-ignorable, so
  they cannot be baselined. A required parameter injected into `main()` or `prepare()` would be a non-ignorable
  `parameter.notOptional`, hence the `latteMain`/`lattePrepare` methods.
- Compiled templates have no namespace, so a rule matching a helper function matches the fully qualified and the
  short name. Vendor-generated shell code leaking findings is reduced to a typed `Helpers` call, never ignored as a
  family.
- Dynamic return types are the union of every applicable extension's result
  ([several return type extensions are unioned](#several-return-type-extensions-are-unioned)); `TypeCombinator::union()`
  keeps, of two answers each the other's supertype, the other one, so where phpstan-nette's component-model extension
  is left on, a form's shape wins over its plain class at `$this['form']`.
- The `offsetGet()` call PHPStan synthesises for `$x['k']` has no source position, and its `var` may be a `TypeExpr`;
  nothing may rely on node positions there.
- A type that must short-circuit instead of joining phpstan-nette's union is an `ExpressionTypeResolverExtension`.
- Registering a `TypeSpecifyingExtension` makes the method a check method for the impossible-check rule; checking a
  receiver that is already narrowed then reports `alreadyNarrowedType`.
- An `ObjectType` subclass used as a marker (`ContainerMissingServicesType`) needs its own `describe()`, because the
  static `isSuperTypeOf` cache of `ObjectType` is keyed by the description (`VerbosityLevel::cache()`). The Forms
  carriers describe there with their class (`parent::describe()`, which adds the declaration line and the type's
  class) and a digest of their shape and validation (`FormShapeType`, `FormReplicatorType` also with its row and own
  children); the other levels keep what users read (`FormReplicatorTypeTest`).
- shipmonk's `ReflectionBasedMemberUsageProvider::getUsages()` is public, so a subclass names its helpers differently.
- A docblock tag regex is anchored to the start of a docblock line; otherwise the extension's own prose docblocks
  match it (the `@orisai-nette-form-*` tags are prone to it).
- `Type::isDecimalIntegerString()` is used yes-only (`ShapePath::isRowKeyType()`). Offset existence is never answered
  `No`: core would report it a second time beside `FormShapeUnknownAccessRule`.
- A clone expression has no throw-type extension point: `ExprHandler\CloneHandler` passes on only the throw points of
  the cloned expression, and the dynamic throw-type extensions are asked for calls only (PHP 8.5's `clone($form, [...])`
  is a function call, `clone $form` is not), so `catch (NotImplementedException $e)` around `clone $form` reports
  `catch.neverThrown` (wishlist 13).

### Type traversals and recursive types

Every method of `src/` walking a type into itself or its values terminates on a recursive type (PHPStan's
`RecursiveType`, `__recursive<…>`/`__recursion<N>`, recursive aliases), whose value methods unfold to the body. A new
type walk joins this list with its bound:

- `ComponentTypes::contains()`: a seen-set by cache description and 16 levels, answering "may" past the cap
  (`ComponentTypesTest::testARecursiveTypeEnds`); `VarTypeExpressionChecker::isValidSuperType()`: `MAX_DEPTH` and an
  equality stop; `AssignedValueTyper::resolve()`: a depth and a read set.
- `ClassProfiles::atoms()` recurses only through late-resolvable types and template bounds;
  `TypeCanonicalizer::canonicalize()` only on union, intersection and `ArrayType` members (a `RecursiveType` is a
  `CompoundType` without `getTypes()`, returned as is); `FormWriteAccessRule::checkShape()` only on the form shape's
  containers.
- `ComponentAdds::handedTo()` goes one level; `ComponentAdds::typeOfOrigin()` (`dim`, `iter`, `dims`) is bounded by the
  origin's length and a depth, `dims` joined at most 8 times until it stops growing (a recursive type's element is
  itself, so it converges at once).
- `TypeTraverser::map()` users (`ScopeValueTyper`, `FieldValues`, `VarTypeExpressionChecker`) stay on a recursive
  type's body by PHPStan's design; single-level reads (`ComponentRemovalCollector::receiver()`,
  `ComponentArgumentCollector::elementComponents()`, `ChoicePartKeyRule`, `ChoiceItemKeyResolver`, `Lifecycle`,
  `FormValuesObjectShapeType`) do not recurse.
- `LatteEdgeScopeCollector::describeCapped()` describes and reads back once (a recursive type's description is
  `__recursive<…>`, `LatteEdgeScopeCollectorTest`).

`RecursiveTypesSpawnTest` passes a recursive alias through `setDefaults()`, `setDefaultValue()`, `{varType}` and
`@orisai-nette-form-read-type`, warm equal to cold.

## Seen, not worked around in code

- **Undefined-variable narrowing.** A check on a maybe-undefined variable is reported "always true" and narrows it,
  which cascades into further findings in templates no renderer reaches (orphans), whose variables are all
  undeclared. Nothing in the source handles it and no test pins it; declaring the template's variables
  ([latte.md](latte.md)) is the remedy.
- **`ErrorType` at level max.** A proven-absent component is answered with `ErrorType` (`FormShapeProjector::offsetPath()`,
  `FormAccessExpressionTypeResolver`) so that `orisai.nette.component.noSuchComponent` is the only report. `ErrorType`
  is an implicit `MixedType`, and at level 10 (`checkImplicitMixed`) `RuleLevelHelper::findTypeToCheck()` checks it as
  strict `mixed`, so every use of the access reports again. The projector mints it only where the rule reports the
  same expression, which keeps the cascade to those sites.
- **A parse error is a severe error.** `FileAnalyser` reports a `ParserErrorsException` as `phpstan.parse` with the
  exception as its `canBeIgnored`; `AnalyseCommand` then prints only such errors and "Result is incomplete because of
  severe errors", dropping every other finding of the run. Compiled templates are parsed for the analysed PHP version,
  and Latte prints a template's expressions as written (3.1.10's `|>`), so one template below PHP 8.5 would hide all
  the others' findings. `AnalysisPipeline` catches the parse error and reports it as the template's own
  `orisai.nette.latte.parseError` (`GeneratedSyntaxCheck::newerSyntax()`), materialized on a stand-in class.
- **nextras/orm-phpstan 1.1.0** loses the entity type through `->toCollection()` (the collection types as a bare
  `ICollection`) in a real-world analysis; the cause is unverified and nothing here works around it.

## Upstream wishlist

Ordered by value to this library.

| # | Ask | Removes |
|---|---|---|
| 1 | Analyse provider-supplied statements in a borrowing scope with origin-file errors (or a post-collect re-analysis pass) | the narrowing store and its multi-run lifecycle, `narrowingStoreChanged`, the slice dependencies, `LatteReflectionCacheBypass` |
| 2 | A supported source-file-kind seam (parser + class locator + cache identity, a parser-level simplified-AST query for `FileTypeMapper`); discussed in phpstan/phpstan#15444 (file-content provider, provider-declared cache inputs, virtual files mapped to source lines) | the four service replacements and their hand-copied definitions, `RichAttributeDecorator`, `SimplifiedAstNameScopeCache`, most `phpstanApi.*` ignores |
| 3 | A non-deprecated pre-analysis hook, run once in the main process after `bootstrapFiles`, before `restore()` | the meta extensions, `BootstrapFilesLoader`, `PhpstanRuntimeStubs` |
| 4 | A per-file fix veto (`FixableFileExtension`), consulted before the file is re-parsed | the fix-stripping registry and rule |
| 5 | A `DependencyTracker` for parsers | `LatteDependencyRule` |
| 6 | Offset narrowing that asks `offsetGet()` return type extensions | `ComponentAccessTypeResolver::offsetGetType()`, the `??` limitation |
| 7 | A volatile marker for `CollectedDataNode` rules | `RerunValueExtension`, the class values computed after the rerun rules |
| 8 | Writable object-shape properties | `FormValuesWriteIgnoreExtension` and its unchecked write types |
| 9 | Per-member stub merging | the reflection-read catalogs (in part) |
| 10 | The dependencies of a statement walk outside `FileAnalyser` as API (file dependencies and the values extensions declare through `DependencyTracker`), and a subclass-context scope for an inherited body | the internal calls of `ScopeValueTyper`, its detached `ValueDependencyCollector` record, the inherited-body limitation |
| 11 | `@api` on `VarTagTypeRuleHelper`, `FileFinder`, `FileExcluder`, `BootstrapFilesRunner`, `ExtensionsCollection` | the remaining `phpstanApi.*` ignores |
| 12 | Scope state (`getStateType()`) that honours expression type resolvers for a variable | `FormExistenceCheckTypeResolver` |
| 13 | A throw-type extension point for a `clone` expression (a `DynamicCloneThrowTypeExtension`, or reading the `@throws` of the class's `__clone()`) | the `catch.neverThrown` report beside a clone `FormCloneRule` already reports or a catch it respects |
| 14 | `MutatingScope::trackValueDependency()` resolving its `ValueDependencyCollector` once instead of `getByType()` on every call | about 0.5 s of a cold run of the benchmark application |
