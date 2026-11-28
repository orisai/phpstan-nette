# Branch notes: parallel-build

Step 1 of the two-step parallel build ([profile of 2026-11-27](../profile-2026-11-27.md), design 3(iii)): the
pre-analysis build computes the facts of the units its stores do not answer in forked workers, then runs as before and
reads them.

## CHANGELOG

### Added

- `orisai.nette.tracing.buildWorkers` (`null`): how many processes the pre-analysis build forks on a first run; `null`
  takes as many as PHPStan's own parallel analysis (CPU cores, at most `parallel.maximumNumberOfProcesses`, at most
  20). Changing it invalidates nothing. Without `pcntl`/`posix` (or with `pcntl_fork` disabled) the build stays in one
  process.

### Changed

- The pre-analysis build of a first run computes the Latte facts in forked workers: on the profiling application
  (`120 200 60 120 2000`, 8 processes) see the numbers below.

### Internal

- `Tracing\Support\ForkedRunner`: jobs in forked workers taking the next job of a shared queue, results through
  files, a failed worker's jobs run again in the main process, OPcache off in every worker, workers end with SIGKILL
  to themselves (no shutdown functions, no destructors), every worker reaped.
- `LatteAnalysisCache` and `FormShapeCache` replace an entry with `rename()`: `FileSystem::rename()` deletes the target
  first, so two processes writing one entry at once left a `.tmp` file behind and, for a moment, no entry. Temporary
  names carry the process id (forked siblings share the state `uniqid()` draws from).

## user guide

The README edit is in the branch (hot-file touch, needed by `ConfigReferenceCoverageTest`): `buildWorkers: null` in
the tracing options' neon block and this item after `traceModelledBodies`:

```
- `buildWorkers` – how many processes the build before the analysis forks on a first run; `null` takes as many as
  PHPStan's own parallel analysis would
```

## internals docs

For latte.md (discovery / pre-analysis build):

- `PreAnalysisIndexBuilder::computeAhead()` runs twice when a `ForkedRunner` is wired: before the read-ahead (units: the
  render-side classes and scripts of every file, `nonRenderingFactsFor()`), and between the read-ahead and the walks
  (units: render-side classes and scripts, `factsFor()`). A unit is pending when `PhpFactsCache::cached()` (in-process
  memo or a fresh envelope, nothing computed) has no facts. Below 16 pending units per worker nothing forks, so a cold
  or warm run with kept stores forks nothing and walks nothing (`PreAnalysisParallelBuildTest`).
- The read-ahead's workers fork before the `FirstPartyFileReader`s run; this process runs the readers meanwhile, in
  the serial order (RegistrationIndex primes the prefix of its own universe, so it cannot be split per file without
  per-file priming). The facts found without a walk read nothing of the readers. The walks' workers fork after the
  read-ahead, so they inherit the primed registration index exactly as the serial walks see it.
- The serial build then runs unchanged and reads every unit from the in-process memo or the store; a unit a dead worker
  left uncomputed (or one with an empty read set, never stored) is computed there. The discovery store is written by
  this process only (`replaceWith()`), as before.
- Workers inherit no per-unit state that changes a result beyond what the serial build already carries from one unit to
  the next (the walk's summaries, reflection, the probe memo): a unit's facts are a function of the files they read,
  checked by the cold-run invariant and by the differential test.

For phpstan-engine.md:

- The pre-analysis build forks inside `ResultCacheManager::restore()` (the meta extension), before PHPStan starts its
  own workers; no event loop or server socket exists yet. A forked child ends with SIGKILL to itself after writing its
  result, so the coordinator's shutdown functions and destructors never run twice.
- What a process records as value dependencies of an entry (`ValueDependencyCollector`) depends on what the process
  looked up before: PHPStan answers a repeated lookup from its own caches and records nothing. An entry computed in a
  fresh worker therefore records a superset of what the same entry records when computed after other units in one
  process (seen: `ClassResultCacheValueExtension` `Nette\Application\UI\never` `missing`). Stub file paths and the
  stat in PHPStan's own source-locator cache entries vary the same way. The serial build had this order dependence
  already (a first run against a cold run).

## follow-ups

- The sibling `orisai/phpstan-spaghetti`'s `Summary\WalkRunner` should be replaced by `Tracing\Support\ForkedRunner`
  once it moves to `phpstan-trace` (same design: queue, results through files, redo in the main process, OPcache off,
  SIGKILL; neutral: jobs are strings, results any serializable value, the worker count injected).
- The readers of the read-ahead (Forms registration facts, event appends, ≈3.2 s on the profiling app) still run in
  the main process, overlapped with the read-ahead's workers. Splitting them needs `RegistrationIndex` to prime one file
  instead of its universe's prefix, and the first of two files with equal content to be the one recording the shared
  entry's dependencies in every partition.
- Value dependencies recorded per entry depend on the process's history (see internals); recording every lookup made
  while an entry is computed, memoised or not, would make them exact and byte-identical across worker counts.
- `ResolvedAppendStore` stores a stub's path as reflection names it (`…/SourceStubber/../../…` or normalised); storing
  `realpath`-normalised paths would make its entries byte-identical across processes.

## rulings to record

- "Step 1 of a two-step build may compute answers nobody asks" (owner, 2026-11-27) is used for the read-ahead units:
  workers compute the facts of every render-side class and script, also those no template pairs.
- A parallel build's stores equal the serial build's byte for byte except the recorded value dependencies, where the
  parallel entry may record more (never fewer); see internals.
