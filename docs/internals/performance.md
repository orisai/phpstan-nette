Maintainer documentation; the user-facing guide is ../README.md.

# Performance and debugging

How to measure and profile the extensions without fooling yourself, what the measurements showed, and how to debug a
crash. Numbers are of one machine and one state of the code; re-measure before relying on a share.

## Benchmarks

`tests/Benchmark/` holds [Tally](https://github.com/phpstan/tally) benchmarks. Tally runs each case once under
CodSpeed's CPU simulation (a Valgrind build bundled in its releases, with its `tally_hooks` PHP extension for PHP 8.2
to 8.6) and counts instructions, estimated cycles and memory instead of measuring time. The counts do not move with
the load of the machine, so they can be compared between commits and checked in CI.

Tally needs PHP 8.2 or newer with POSIX on Linux x86_64 or aarch64, so it is not a `require-dev` of the library (which
installs on PHP 7.4). It is a Composer project of its own in `tools/tally` (`make update-tally`, also run by
`make update`; its `vendor/` and lock are not committed), and its configuration, `tools/tally/tally.php`, loads the
cases from the primary `vendor/`. It runs on PHP 8.4 only, against the primary dependency set; the profiles have no
benchmarks. The cases run with PHPStan's OPcache settings, without the garbage collector, as `bin/phpstan` does, and
without Xdebug and PCOV, which Tally strips.

### The cases

| Case | What is counted |
|---|---|
| `RenderWalkBench::benchWalk@App`, `@Fleet` | the render walk of the tracing core (`RenderFactsAssembler` over `RenderContextTracer`, Latte's composition per class) over every class of the `App` (without `StressPresenter`) and `Fleet` fixture sets, without scope analysis; the warm-up call walks the same classes with a walk of its own, so files are parsed and classes reflected before the counted call |
| `RenderWalkBench::benchWalk@StressPresenter` | the same for `StressPresenter` alone: forty actions sharing a deep `beforeRender()` |
| `FormShapeBench::benchShapes@cold`, `@warm` | the scope analysis of the Forms `DumpType` corpus with every `dumpType()` argument resolved, without rules and collectors: the shapes Forms infers, with an empty shape store and with the store the same pass wrote |
| `AnalysisBench::benchAnalyse@L`, `@F1`, `@F2`, `@LF` | a whole in-process analysis of a corpus as `phpstan analyse --debug` runs it, with the configs in `tools/tally/analysis` (`L`: Latte `App` + `Fleet`, `F1` and `F2`: the two halves of Forms `DumpType`, `LF`: `LatteForms`): the pre-analysis hooks (Latte's discovery build), every file, the rules on collected data and the ignored errors; it reports the same errors the CLI does over the same config |
| `AnalysisBench::benchAnalyse@F2-forms-off` | `F2` with Forms off: the cost of Forms reads off `F2` minus this |
| `SharedStoreBench::benchOutsideAdds` | four containers over one shape store, as the workers of a run, each asking for the form of an abstract base with 24 subclasses and of one of them (`O`: `tests/Benchmark/Outside`), which two actions of a presenter write into through a deep call tree, with `component.scopes.traceOutside` on: what one computes the others read |

Every case runs in one process: `base.neon` sets `parallel.maximumNumberOfProcesses: 1`, so the pre-analysis build runs in
the process Tally counts. The work of forked workers would run under the simulation without being counted, and a
regression in what they compute would not show.

`DumpType` is analysed in two halves, as a whole it does not fit the time limit of one case: `F1` holds the files
whose name starts with `M` or `m`, `F2` every other file, the subdirectories included (`excludePaths` in both
configs). Each half reads the classes of the other as code outside its analysed paths, so their errors add up to
a few more than one analysis of the whole directory. `FormShapeBench` passes over the whole of it (`F`).

A corpus is a fixture directory, so a fixture added to it moves the counts of its cases. A fixture only its own test
needs goes to a sibling directory outside the corpora, such as Forms' `Fixtures/DumpTypeBailouts` beside
`Fixtures/DumpType` or Latte's `Fixtures/Edges` and `Fixtures/LegacyPaths` beside `Fixtures/App`. A fixture enters
a corpus only as a deliberate change of the benchmark, accepted with its reason: `BenchmarkCorporaTest` holds the list
of the files of every corpus, and `UPDATE_SNAPSHOTS=1` rewrites it.

Each case treats its corpus as test code: its test paths (`orisai.trace.testPaths`) are the corpus and, for the Forms
corpora, the directories of `tests/Doubles` their fixtures build on, which the list holds as well. The root package's
`autoload-dev` (all of `tests/`) and the rest of `tests/Doubles` stay out: the class hierarchy tokenises every file of
the test paths, so the counts would grow with every test added anywhere.

The analysis cases load the extensions `phpstan/extension-installer` registers, like the CLI. Before the counted call,
an analysis of another project (`tests/Benchmark/Warmup`, `tools/tally/analysis/warmup.neon`) in a container of its
own loads and compiles the code every analysis goes through, so no memo of the corpus is warm, and everything the
extension and PHPStan persisted in the case's scratch directory is removed except the compiled container: the counted
analysis is cold. A parse count is not a Tally metric: `OneParsePerFileTest` keeps one parse per file, and a second
parse shows up in the instructions of the analysis cases. The warm half of a `phpstan analyse` spawn is not counted;
its correctness, that a warm run reports what the cold one did, is `ColdWarmSpawnAgreementTest`.

### Running and comparing locally

```
make bench                                         # all cases, results in var/tally/current
make bench ARGS="--filter=AnalysisBench"           # a subset; ARGS goes to tally run
make bench ARGS="--jobs=4"                         # Valgrind runs each case on one CPU, Tally as many as there are CPUs
```

The counts depend on the PHP build and the system libraries, so the numbers of one machine are compared only with
numbers of the same machine. To compare two commits, run both and compare the result directories:

```
make bench BENCH_OUT=var/tally/before              # on the base commit
make bench BENCH_OUT=var/tally/after               # on the change
make bench-compare BASE=var/tally/before HEAD=var/tally/after
```

To choose between changes while working, compare them natively, without Valgrind, in seconds instead of minutes:

```
make bench-native BASE=v1.x                         # the working tree against a commit
make bench-native BASE=v1.x HEAD=". ../candidate"   # several checkouts against one
make bench-native BASE=v1.x ARGS="--filter=F1 --runs=3 --jobs=8"
```

`tools/tally/native.php` runs each case in a process of its own and reads the processor's counter of the instructions
the process itself executes (`perf_event_open`, so Linux with `kernel.perf_event_paranoid` at most 2, and PHP's FFI),
keeping the fewest of the runs. A commit is checked out with a copy of this checkout's dependencies, so both sides run
on one set. The counts hold under load and repeat to about 0.3 %; they are not Tally's (no cycles, and
nothing of the processes a case forks), so an expectation never comes from them.

`make bench` fails only when a case is slower than a committed expectation or is not measured; without expectations
every case is new and passes. Run it at low load anyway: the counts do not care, but the suite takes every CPU. On a
32-CPU machine with PHP 8.4 the suite takes about 8.5 minutes wall-clock, 37 CPU minutes; each case runs natively first
and then under the simulation, about 50 times slower. One run's counts there (local, not expectations):

| Case | Instructions | Cycles | Memory |
|---|---:|---:|---:|
| `AnalysisBench@L` | 20.08 B | 24.44 B | 99.90 MiB |
| `AnalysisBench@LF` | 11.38 B | 13.63 B | 84.09 MiB |
| `FormShapeBench@cold` | 20.98 B | 25.29 B | 74.51 MiB |
| `FormShapeBench@warm` | 8.027 B | 10.19 B | 57.59 MiB |
| `RenderWalkBench@App` | 1.642 B | 2.009 B | 8.516 MiB |
| `RenderWalkBench@Fleet` | 295.7 M | 363.5 M | 1.739 MiB |
| `RenderWalkBench@StressPresenter` | 1.145 B | 1.470 B | 6.943 MiB |

### Expected counts and CI

The `Benchmarks` workflow (`.github/workflows/benchmarks.yaml`) runs `make bench` in two shards
(`ARGS=--shard=N/2`) on `ubuntu-24.04` with `shivammathur/setup-php` PHP 8.4; a compare job merges the shards'
results with `tally compare`, prints Tally's report in the job summary and uploads them as the `tally-results`
artifact. A case slower than its expectation by more than Tally's default tolerance (±2 % instructions, ±5 %
cycles but at least 2,000, ±5 % memory) fails the job; a faster or a new case passes and asks for its numbers to be
accepted.

Expectations are `#[ExpectedFor]` attributes on the benchmark methods, written by `tally accept`. They come from CI
only, never from a laptop. To commit them, or to accept a deliberate change:

1. Push the branch and let the `Benchmarks` workflow finish.
2. Download its `tally-results` artifact, e.g. `gh run download <run id> -n tally-results -D var/tally/ci`.
3. `make bench-accept RESULTS=var/tally/ci`, which rewrites the attributes in `tests/Benchmark/`.
4. Review the diff and commit it.

`make bench-accept` writes every measured case, whatever its difference: `tools/tally/accept.php` is `tally.php`
without a tolerance. Plain `tally accept`, the command Tally's report names, skips the cases within the tolerance, so a
case drifting there keeps its old base and later fails for a change that did not cause it.

The tolerance hides steps smaller than it. The compare job therefore also compares each run with the last successful
push run of `v1.x` before it (its `tally-results` artifact, by `make bench-compare ARGS=--markdown`), and the job
summary warns of every case differing by more than ±0.3 % instructions, slower or faster. The warning fails nothing:
explain the step in the change that brings it, or remove it. Without an earlier run or its artifact (artifacts expire)
the summary says that nothing was compared. A branch behind `v1.x` is compared with commits it does not hold; rebase it
before reading its steps. `make tests-tally`, run by the same job, tests the comparison and the accepting.

Re-accept every case when the runner image, the PHP minor or patch release `setup-php` installs, or the dependency
set changes enough to move the counts: the primary set is resolved at every run (`composer.lock` is not committed),
so a release of PHPStan or Latte can move them too. The report names the slower and faster cases and prints the
accept command.

## Measuring wall-clock time

The benchmarks decide whether a change costs work. Wall-clock time on a whole project is measured for what
instruction counts cannot show (I/O, memory pressure, the parallel workers): at low load only, the before and after
runs interleaved (A, B, A, B), never back to back in blocks.

- Measure cold. A warm result cache skips the code under test, so a warm ratio is trivially 1. Before every timed
  pass clear PHPStan's result cache (`clear-result-cache -c <config>`, failing loudly when it fails), and with Forms
  involved also `%tmpDir%/form-shape-cache`. Take the median of three.
- Prove the spawn is real: a wall time well above 0.4 s and output that differs between the compared runs. A config
  including the extension twice ("included multiple times") exits in about 0.35 s without analysing anything.
- Absolute cold numbers swing with host load (one baseline measured 173, 221 and 231 s on different days). Trust only
  interleaved A/B runs on the same machine. A load column that includes the previous run's own processes compares
  only within a pair.
- The first cold run after any edit under an area `FormsCodeVersion::SALTED_PACKAGES` lists is slower,
  deterministically: `FormsCodeVersion` rotates the shape store and every entry is recomputed (about 25 s and 4854
  entries against a steady 325 on a large application). Take the second run, or clear the shape store on both sides.
- A single-file run reports phantom errors a whole-project run does not (another analysed set, another store). Use
  single files for timing only, never as a correctness gate.
- The turbo extension's path is read from `phpstan.turboExtensionPath`; a measurement passing it under another ini
  name runs without it, which shifts every number.
- `--debug` never uses the result cache, so a warm run is measurable only without it, and with `--debug` a run with
  stores kept and a warm run are the same run.

The benchmark application used below is generated by `tools/profiling/generate.php` with
`120 200 60 120 2000` (120 presenters, 200 form controls, 60 grids, 120 scripts, 2,000 model classes: about 2,800 PHP
files and 620 templates); its analysis reports 666 findings. [Its profile](#cold-and-warm-profile) gives the method.

## Counting parses

Count real parses by replacing `currentPhpVersionRichParser!` and `php8Parser!` with a counting decorator over a fresh
`RichParser`/`SimpleParser` (`tests/Unit/Tracing/Parse/parse-count.neon`, `CountingParser`): PHPStan's
`cachedRichParser` wraps the same service, so its misses are counted too and a hit is not. `OneParsePerFileTest` keeps
the result: one parse per file and parser in one process across PHPStan, Forms and the tracing core.

The shared rich parse ([tracing](tracing.md)), measured cold with `--debug` (one process), PHP 8.4 with OPcache, A
(separate parses) and B (shared) interleaved, 7 runs each, median and range; findings byte-identical, cold equal to
warm:

| corpus | rich parses of a corpus file, A → B (max) | wall ms A | wall ms B | peak MB A | peak MB B |
|---|---|---:|---:|---:|---:|
| F: Forms `DumpType`, 243 files | 6.28 → 1.00 (17 → 1) | 5477 (5435–5773) | 4827 (4563–5057) | 180 | 150 |
| L: Latte `App` + `Fleet`, 255 files | 2.00 → 1.00 (3 → 1) | 3185 (3035–3243) | 2999 (2853–3328) | 142 | 134 |
| LF: `LatteForms`, 94 files | 2.82 → 1.00 (15 → 1) | 2637 (2503–2749) | 2619 (2392–2784) | 146 | 142 |

On a corpus larger than PHPStan's AST cache (`src` + `tests/Unit/Forms`, 986 files) the shared parse takes rich parses
from 4812 to 2010 and wall time from 39.6 s to 33.4 s at the same peak memory; the remaining second parses are
PHPStan's own (reflection and analysis after its cache evicted the file). The shared parse's own limit changes neither
them nor the peak (64, 256, 1024 files or unbounded measure the same), so it keeps PHPStan's limits.

## Work done once per run

PHPStan forks its workers from the main process (`ForkParallelChecker`: the phar's turbo extension, JIT off) and spawns
them otherwise (PHP 7.4, JIT on, no `pcntl_fork`; tests force it with `InvalidationScenario::spawnWorkers()`). What
the main process computes before the workers start is inherited by a forked worker for free; a spawned one reads it
from a store keyed by its inputs. The pre-analysis seam is a `ResultCacheMetaExtension`, which
`ResultCacheManager::restore()` calls once in the main process on every run
([phpstan-workarounds.md](phpstan-workarounds.md#the-pre-analysis-seam-is-a-deprecated-meta-extension)).

Every computation shared by the workers therefore runs in the main process's pre-analysis, once, and the tests pin it
by counts, never by time (`OpenQuestions::computing()` read through `ComputationCountRule` in the main process and
`ComputationLogRule` per worker): `DicPreAnalysisSpawnTest`, `RegistrationIndexSpawnTest`, `FunctionNodesTest`. On the
benchmark application, first run, 8 workers:

| computation | main process | forked workers | spawned workers |
|---|---|---|---|
| DI dead-code usages, container read | 1 | inherit | read the cache |
| DI inject sites + `callInjects()` scan | 1 | inherit | sites from the cache, the `callInjects()` scan 1 each |
| container metadata load (`MultiContainerRegistry`) | 1 | inherit | 1 each |
| Forms registration index fold | 1 | inherit | hash the universe, read the fold |
| Forms registration facts | one walk per function body and one per file (`FunctionNodes`), 2.8 M nodes | inherit | inherit |

The registration facts walk 2.8 M nodes where separate `NodeFinder` searches per call site walked 12.8 M. User CPU of
the whole run does not move measurably with it: the benchmark's compiled container is small and the walks run in the
pre-analysis, which overlaps nothing.

### Template compiles

A compiled template names each neighbour (includer, include target, layout ancestor) by a `LatteEdge_*` class the
source locator declares, empty, in the neighbour's file, never by the neighbour's `LatteTpl_*` class:
`RestrictedClassConstantUsageRule` reflects the class of every `::class` it sees, and reflecting a `LatteTpl_*` class
compiles that template in the process. With `LatteTpl_*` names the benchmark compiled 972 templates for 644 (one
worker 345 times the layout every page extends); with `LatteEdge_*` it compiles 644, none through reflection, in both
worker modes, with the same 720 dependency edges between templates. `TemplateCompiledOncePerProcessSpawnTest` pins it:
no process compiles more templates than it analysed. It saves 1–5 % of the user CPU of a cold run and about 45 MB of
its peak memory, forked and spawned alike.

### What a spawned worker repeats

Spawned workers repeat what forked ones inherit, each from a store keyed by its inputs (the registration fold, the
inject sites, the edge index): the `callInjects()` scan, the container metadata load, the template file list, the
universe hashes that key the stores, and the edge index's hydration. On the benchmark that is 0.56 s of user CPU over
8 spawned workers (registration universe hash 0.21 s, `callInjects()` 0.15 s, template file list 0.07 s, container
0.03 s, the edge index 0.06 s) against 270 s for the run, so they are kept: a snapshot the main process writes and
spawned workers read would save the hashing only. Forked workers each build the edge index once, read from the store
one of them folds (0.6 s, the others wait on its lock).

On a large application with 16 spawned workers the digests keying the stores take 4 s of CPU, 0.5 % of a first run:
constructing the extensions whose files are part of the configuration's salt (1.3 s, which the worker needs anyway),
the symbols the running PHP lacks stubs for looked up in the analysed files (1.6 s) and the sources of this library and
the core (1.0 s). Handing the last two over from the main process would save at most 0.3 % of a first run, about 0.15 s
of each worker's start and of the run after an edit of one file, and the workers would trust a digest they did not
compute.

### Dependency recording

`DependencyRecorder` turns what a Forms answer read into the file's result-cache dependencies. PHPStan records a value
dependency for the analysed file and, outside its walk, for the scope's file as well
(`ValueDependencyCollector::record()`), and the collector's context changes whenever that target does. So `track()`
hands a key over once per context and side of the walk, as a repeat records nothing new, and decodes each key once per
process; `record()` writes the innermost frame only, which `endFrame()` merges into the frame around it.
`FormsDependencyTrackingTest` pins that a key handed over again records nothing that a fresh recorder would not. A file
also hands over its own source key inside the walk, redundant as a change of the file analyses it again; skipping it
saves nothing measurable (`AnalysisBench@F` 54.93 B and 54.94 B instructions, together with the shared file hashes),
so it is handed over.

On the benchmark (forked, first run) the workers call `track()` about 2 M times on 4.3 k files; the tracker is handed
157 k keys where one per call would be 4.1 M, and the recorder's time falls from about 7 s to under 4 s summed over 8
workers. The result cache of a single-process run keeps the same dependency graph (4,311 files, 16,793 edges) and the
same value dependencies either way; two runs of the same code differ only in how two phpstorm stub paths are spelled
(through `SourceStubber/../../`), whichever reads them first.

### Parallel pre-analysis build

The Latte discovery build (`PreAnalysisIndexBuilder`) computes ahead in workers: forked where PHP can fork
(`ForkedRunner`), spawned otherwise ([below](#pre-analysis-without-forks)).
`computeAhead()` runs before the read-ahead (units: the render-side classes and scripts of every file,
`nonRenderingFactsFor()`) and between the read-ahead and the walks (`factsFor()`). A unit is pending when
`PhpFactsCache::cached()` has no facts for it; below 16 pending units per worker (`UNITS_PER_WORKER`) nothing forks, so
a run with kept stores forks and walks nothing (`PreAnalysisParallelBuildTest`).

- Read-ahead workers fork before the `FirstPartyFileReader`s run. A reader that is a `StoringFileReader` has its work
  on each file (and on each template, where a lookup reads it) done by the workers too, queued before the units: they
  store it (in batches of files, each with the units it declares, so one worker parses a file once), and the main
  process then runs the readers in serial order over the stored entries
  (`RegistrationIndex::prime()` reads the prefix of its universe, so only its per-file entries are split; of two files
  of one source the worker stores the first, as the priming would). Any other reader runs in the main process while
  the workers do. Walk workers fork after the read-ahead and inherit the primed index and
  `MethodCallIndex`'s calls by name, arranged by its reader's `finish()`: no worker arranges them, and none holds the
  facts per file beside them.
- The walks' queue starts with the questions of the `AheadAnswers` services: stored answers many units ask for, each a
  job of its own, so they are computed side by side and no worker waits for a peer tracing one after another. Forms
  name what methods add to a form from outside its builder (`TracedFormShapes::outsideQuestions()`): to forms of other
  objects no scope closes to them, and to their own where the class builds one. Only component names some class has a factory of are asked
  (`RegistrationIndex::mutatedComponents()`): syntax alone also takes an offset write on a plain array or into a
  container nested in a form for a write into a component. A question left out is answered by the unit asking it.
  The forms factories return (`FactoryFormsAhead`) are questions too: of an abstract class before the units, since many
  units ask for it and wait for the one joining its subclasses' forms; of the other classes after the units, where a
  worker would end, since no template may ask for them but the rules do. Those run only in a build that found no
  unit's facts stored: later the analysis asks for the forms of the changed files alone.
- The serial build then runs unchanged and reads every unit from the memo or the store; a unit a dead worker left
  uncomputed, or one with an empty read set (never stored), is computed there. Only the main process writes the store
  (`replaceWith()`).
- The workers write the first entries of a store together, before its directory exists. The core's `StoreDirectory`
  creates it level by level: PHP 7.4's recursive `mkdir()` fails at a level another process creates first and leaves the
  levels below missing, so the entry would be lost without an error and computed again.
- Workers inherit no per-unit state that changes a result beyond what the serial build carries between units (the
  walk's summaries, reflection, the probe memo): a unit's facts are a function of the files they read, checked by the
  cold-run invariant and the differential test.
- The runner: workers take the next job of a shared queue, results go through files, a dead worker's jobs run once
  more in a quarter of the workers and then in the main process, OPcache is off in every worker, a worker ends with
  SIGKILL to itself (no shutdown functions, no destructors), and every worker is reaped.

Measured on `tools/profiling/generate.php 120 200 60 120 2000`, 8 processes: the first-run build falls from
14.8–21.5 s to 7.4–9.4 s wall, main-process CPU from 14.0–20.4 s to 5.9–7.4 s, peak from 1,229 to 961 MB; cold and
warm runs and findings are unchanged. Forking halves the first-run build without changing results.

Before the readers' work went to the workers, the main process's serial pass was the read-ahead's critical path: on
the benchmark application (8 processes, first run) the workers finished their units
after 1.8 s and the pass after 7.3 s (`RegistrationFactsReader` 4.9 s, `MethodCallsReader` 2.1 s,
`EventAppendsReader` 0.4 s; load 42). With the readers' work in the workers the read-ahead takes 2.6 s instead of
7.2 s, the main process's CPU in it 0.2 s instead of 7.1 s, the workers' 17.3 s instead of 8.6 s (load 24 and 34,
interleaved), peak memory 947 instead of 1,062 MB; findings are unchanged.

Memory, as the summed proportional set size (Pss) of every process, on the benchmark application (2,810 PHP files),
first run:

| processes | build phase | whole run | largest build worker | largest PHPStan worker |
|---:|---:|---:|---:|---:|
| 8 | 2.2 GB | 4.9 GB | 273 MB | 710 MB |
| 16 | 2.4 GB | 5.9 GB | 165 MB | – |
| 32 | 3.8–3.9 GB | 7.2–7.3 GB | 142–169 MB | 318 MB |

- PHPStan's own workers hold most of the whole run's peak; the main process peaks at about 0.7 GB.
- The build's workers are as many as PHPStan's own: the fewest of the usable CPU cores (`parallel.loadLimit` applied)
  and `parallel.maximumNumberOfProcesses` (for `auto` the `AUTO_PROCESSES_LIMIT` of PHPStan's `Scheduler`).
- With the file count (generated applications, 8 processes): 768 files 1.9 GB whole run, 1,500 files 3.0 GB, 2,810
  files 4.9 GB.
- The readers' work in the workers lowered the build phase (8 processes 2.5 → 2.2 GB, 32 processes 5.0–6.5 →
  3.8–3.9 GB) and the main process (0.8–0.9 → 0.7 GB).
- When every worker dies, the main process runs the whole build: on 1,500 files it grew from 0.5 to 0.8 GB and the
  whole run from 3.0 to 4.2 GB.

### Pre-analysis without forks

Without `pcntl`/`posix`, or with `pcntl_fork` disabled, the same two steps run `PreAnalysisFactsJob`
(`latteDiscoveryPreAnalysisFactsJob`) in subprocesses (`Trace\Support\SpawnedRunner`): PHPStan's main script with the
`diagnose` command and this command line's configuration, level and autoload file, the PHP binary and settings
PHPStan's own workers get, and the environment the main process built its container in. Each subprocess boots that
container (rebuilding it where the command line names paths, generates a baseline or is in editor mode, refusing
another), and the core's `SpawnedJobs` diagnose extension runs its share: every n-th pending unit. Facts reach the main
process through `PhpFactsCache`'s store, jobs and read-ahead answers through files named by a digest of the share; a
failed subprocess leaves its units to the main process. The class hierarchy's snapshot is named on the command line,
or each walk subprocess builds the hierarchy again (3,681 files tokenised on the benchmark). `PreAnalysisSpawnTest`
pins both modes, with paths in the configuration and on the command line: every unit a worker takes is computed once,
there, findings the same; a warm run and a project below the thresholds spawn nothing. The build's subprocesses
compute the facts of every render-side class and script, also those no template pairs. A parallel build's stores equal
the serial build's byte for byte except the recorded value dependencies, where a parallel entry may record more, never
fewer ([value dependencies depend on the process's history](phpstan-workarounds.md#result-cache-behaviour)).

The thresholds are 128 units found without a walk and 32 walked ones per subprocess (`PreAnalysisIndexBuilder`'s
`nonRenderingUnitsPerSpawnedWorker`, `walkedUnitsPerSpawnedWorker`). Measured on the benchmark,
`pcntl_fork` disabled, the turbo extension on, 8 processes: a subprocess's boot costs 0.52 s of CPU; a unit found
without a walk 3.0–3.1 ms in the main process and 3.8–4.0 ms in a subprocess, a walked unit 10.8 ms and 23–25 ms, as
each subprocess warms its own reflection. The boot is worth 173 units found without a walk and 48 walked ones computed
in the main process; counting what a unit costs more in a subprocess, 254 and never for the walks. On the benchmark the
thresholds only cap the workers at 8; 64 walked units per subprocess instead of 32 win no wall time and lose CPU.
The read-ahead's 2,709 units go to 8 subprocesses, the walks' 472 to 8 more; every unit is computed once, none fails.

Serial build in the main process (A), spawned subprocesses each compiling their own container (B0) and subprocesses
booting the main process's container (B1), interleaved, two runs each, findings identical (666):

| pcntl | run | | A | B0 | B1 |
|---|---|---|---|---|---|
| disabled | first | wall | 56.8 / 56.9 s | 44.0 / 41.8 s | 39.9 / 40.0 s |
| | | user | 219.1 / 218.1 s | 252.5 / 249.7 s | 235.4 / 236.5 s |
| | | peak | 3,390 / 3,389 MB | 938 / 942 MB | 935 / 943 MB |
| | cold | wall | 22.0 / 23.0 s | 22.9 / 22.6 s | 22.4 / 22.1 s |
| | | user | 146.9 / 153.5 s | 150.0 / 151.5 s | 145.3 / 144.3 s |
| forked | first | wall | 39.2 / 37.1 s | 36.4 / 36.2 s | 37.3 / 35.6 s |
| | | user | 227.6 / 223.3 s | 212.8 / 215.9 s | 218.6 / 212.2 s |
| | cold | wall | 18.9 / 18.7 s | 18.2 / 18.0 s | 18.3 / 18.2 s |

The first run's wall time falls by the build's share and its peak by the syntax trees the main process does not hold;
a cold run reads the stores and spawns nothing. B1 spends 13–17 s of user CPU less than B0: the container each of 28
subprocesses compiled (0.43 s each), as PHPStan folds the environment into the container's key.

What is left of the gap to forks (first run: 4.2 s wall, 20.6 s user between a spawned and a forked run) is mostly
PHPStan's own workers: each of the 8 spawned workers spends 0.72 s of CPU before its first file against 0.01 s in a
forked one, parses 1,205–1,240 files against 1,003–1,006 and spends 21.7–22.8 s of user CPU against 19.5–21.2 s, 17.6 s
of the 20.6 s. The main process parses 4,609 files either way (12,222 when the build runs in it); the build's
subprocesses cost about 2 s more than its forks. Counted with a counting php-parser `Parser` behind PHPStan's parser
services, a rule on `FileNode` and `getrusage()` per process.

### PHPStan's spawned workers

Read in PHPStan 2.4's source. A forked worker (`ParallelAnalyser` with `ForkParallelChecker`) inherits the main
process's booted container, everything it parsed and reflected before forking, and the directory symbol maps
`PreForkDirectorySymbolScanner` builds just before the fork. A spawned worker runs the `worker` command:
`CommandHelper::begin()` boots the container again (its compiled class is cached in `tmpDir`, reused while the static
parameters, the environment among them, are equal), runs the bootstrap files and, without the turbo extension's arena,
walks the analysed paths again.

What a spawned worker can read from disk is `FileCacheStorage` (`tmpDir/cache/PHPStan`, through `Cache`): the
directory symbol maps (`OptimizedDirectorySourceLocatorFactory`), BetterReflection's exported classes, functions and
constants per file (`OptimizedDirectorySourceLocator`, `OptimizedSingleFileSourceLocator`, `exportToCache()` /
`importFromCache()`), PHP's internal symbols (`CachedPhpInternalSourceLocator`) and `FileTypeMapper`'s name scope maps
(checked against the hashes of their files). There is no syntax tree cache on disk: `CachedParser` is an LRU in the
process's memory (`cache.nodesByStringCountMax`, `cache.nodesByStringSourceBytesMax`); PHPStan's own reflection
(`ClassReflection`, resolved PHPDoc types, method and property reflections) and the container are in memory only.

The turbo extension replaces about 360 classes with native ones (types, the analyser's handlers, parser visitors, the
LRU), which makes every process faster, and adds `ArenaCache`, a shared memory arena the main process creates for a run
with more than one worker (unless `PHPSTAN_ARENA=0`) and spawned workers attach to (`--arena`). It shares the analysed
file list (the worker skips the walk), the signature map's rows and every `Cache` entry, so a worker skips reading and
unserializing the cache files; its values are data-only trees (scalars, arrays, at most plain value objects), so
syntax trees and reflection objects stay per worker.

Not verified: sharing the parses would take a syntax tree format a spawned worker reads faster than it parses (a
serialized php-parser tree, keyed by the file's contents, the parser and its visitors); sharing PHPStan's reflection
would take an exportable form of it, which its objects (services, closures, lazy state) do not have. Either could be
added behind the existing keys without changing results, as `Cache` entries are; the cost is the format's upkeep and
its staleness checks.

## Render facts without a class-wide walk

The render facts come from the trace alone: the signal wiring is a per-body pass reading first-party ancestors only
(23 ms per pass on the fixture corpora where reading every vendor ancestor's methods costs 72 ms), and no class-wide
walk of the template class runs beside the trace. Measured on the fixture corpora (`App`, `Fleet`, `LatteForms`) with
a fresh `RenderFactsAssembler` computing every class's facts, 7 passes per process, PHP 8.4, assertions off, the
variants interleaved, three processes each: neither step changes the time beyond the spread (1064–1237 ms per pass),
nor do whole cold analyses of the F, L and LF corpora (within 4 % either way).

## Template values typed by the scope

`ScopeValueTyper` ([phpstan-workarounds.md](phpstan-workarounds.md#template-values-typed-by-a-per-body-scope)) costs
about as much as the scope-free typing on the analysis-bench corpora (`tools/tally/analysis`), which assign few values
per body: `phpstan analyse --debug`, PHP 8.4 with OPcache, no turbo, interleaved, each a cold run in a fresh `tmpDir`
and a run after `clear-result-cache` keeping the Latte analysis cache, findings byte-identical:

| corpus | cold ms, scope-free | cold ms, scope | facts kept ms, scope-free | facts kept ms, scope |
|---|---:|---:|---:|---:|
| L: Latte `App` + `Fleet` | 4610 (4227–4962) | 4662 (4577–4821) | 2501 (2440–2532) | 2472 (2460–2622) |
| LF: `LatteForms` | 2936 (2842–2957) | 3080 (2941–3165) | 1556 (1517–1726) | 1535 (1505–1659) |

On a large real-world application the 265 bodies holding a template value cost 11–13 s cold and 7–9 s warm in one
process without turbo, 5 s and 2.5 s with it, about 25 ms per method, six whole legacy scripts 5 s of it. A project
pays that once, on the first run, and afterwards only for the bodies whose source, own file outside other bodies,
dependencies or declared values changed. A kept entry costs a hash of each file it depends on (about 23 per body
there) and one read of each declared value per run. PHP 7.4 runs it too, without the turbo extension (the `php74`
profile).

Loops cost the typer what they cost PHPStan: its pass is one more walk of the body by PHPStan's scope resolution,
which converges each loop as the analysis does. Measured on 40 presenters whose `renderDefault()` assigns template
values inside four nested loops (`foreach`, `foreach`, `for`, `while`) and 40 assigning the same values without loops:
PHPStan's rules see 7,040 and 8,160 nodes of the files, the typer's callback 6,200 and 7,320 nodes of the bodies (0.88
and 0.90 of them), so a loop body is visited no more often by the typer than by the analysis. A whole analysis
(`AnalysisBench`'s method) counts 32.31 B instructions on the loops and 12.81 B on the flat bodies; with every typed
value `mixed` instead, 32.72 B and 13.20 B, as the untyped template values cost the template's analysis more than the
pass costs.

What the typer keeps, and until when:

- The places of a file's methods and functions (byte ranges, class, body range) are listed once per file content; a kept
  body is found and its context hashed by them, so a file is parsed only for a body no store answers.
- A description read back to a type depends on the string alone and is kept for the process.

## The forms trace

The trace's answers are kept in the shape store, so a warm run, an ordinary cold run (result cache deleted, store
kept) and the main process's end-of-run `LatteFormsRule` read them instead of tracing. `TracedShapeCostTest` counts it
on every test run: each read path asks the trace once per process, and a second analysis with the stores kept and the
result cache gone computes no answer.

Generated application A: 150 presenters and 150 grid controls, 450 templates paired with their forms through
`{form}`/`{input}`, forms from generated factories, traits, static factories and parent helpers, conditional fields
read guarded in handlers; 16 processes, variants interleaved three times. Without stored traced answers, with them as
a separate layer, and with the store answering (the switch on, and off):

| | not stored | separate layer | stored | stored, off |
|---|---|---|---|---|
| ordinary cold run | 3.36–3.42 s | 5.03–5.33 s | 3.32–3.42 s | 3.39–3.43 s |
| warm run | 1.87–1.95 s | 3.37–3.44 s | 1.88–2.00 s | 1.87–1.97 s |
| traces, ordinary cold (main / workers) | — | 750 / 1340 | 0 / 0 | — |
| traces, warm (main) | — | 750 | 0 | — |
| main-process peak, warm | 140 MB | 230 MB | 144 MB | 140 MB |

The store is asked 300 times in the main process and 600 in the workers on an ordinary cold run, 300 on a warm one;
450 of the 750 component answers the pairing asks are closed and ask nothing. A cold run with an empty store traces
each answer once (the main process before the fork, for the values `ScopeValueTyper` types, then the workers read what
it wrote): 10.1–10.9 s. With the store answering, the traced engine costs nothing measurable on warm and ordinary cold
runs.

Generated application B: 300 presenters, 300 controls with a form and 300 form controls under an abstract base with a
constructor, 3,000 model classes of 25 methods, 16 processes. As built, with `SubclassUniverse` reflecting every
class and other reads taking the abstract class's answer, and as built again: warm 5.67–5.88 s, 6.18–6.34 s, 5.65–5.86 s
(main-process peak 950 MB, 1.12 GB, 970 MB); with 900 small model classes ordinary cold 4.76–4.82 s, 5.70–5.81 s,
4.81–4.87 s, empty store 9.1–9.3 s, 12.6–12.7 s, 11.6–11.8 s (the abstract class's join traces its 300 subclasses in
the one worker reading it). So `SubclassUniverse` reflects only classes that may derive from the abstract class
(`DeclaredHierarchy::mayDerive()`), and no read but the abstract class's own takes its answer ([forms.md](forms.md)).

Two bounds of the forms rules, measured with the test named:

- `InferenceDynamicFormSnapshotTest` on nette/forms 3.1 runs 6 s with the guard rule of [forms.md](forms.md) and 62 s
  when a guard re-entered through a question is cut instead.
- A builder of 200 controls each read by `addConditionOn($form['x'], …)` analyses in 15.5 s without and 4.5 s with
  `FieldValues::remembering()` (load 28; `FieldValuesMemoTest`).

## Expression type resolvers

PHPStan asks every `ExpressionTypeResolverExtension` about every expression, about 2.1 million times per extension in
one cold run of the benchmark application. A resolver therefore exits on the cheapest test first, and a lookup it
repeats per expression is kept per class and method of the current file:

| early exit | counter | without | with |
|---|---|---:|---:|
| `HandlerSenders::compute()` checks that the variable is a parameter before it reads the class node | `classNode()` calls | 569 | 499 |
| `ContainerModel::ownerAndEnclosing()` keeps its answer per class and method of the current file | `ownerClassNode()`, `enclosingMethod()` calls | 1,346,181, 1,345,771 | 53,360, 52,950 |
| `FormAccessExpressionTypeResolver` and `FormReadJudge` judge only `getComponent()` and `offsetGet()` among method calls | `certainlyMissing()`, `judge()` calls; `DependencyRecorder::capture()` | 223,534, 357,651; 2,216,094 | 16,625, 150,742; 2,009,185 |
| `FormReadJudge` looks for an existence guard only on a receiver it has a shape for | `FormReadJudge::guarded()`, `ExistenceGuard::guarded()` calls | 14,025, 17,641 | 9,997, 13,613 |

The dependency frame of a lookup (`DependencyRecorder::track()`) costs more than most tests, so what only the scope
decides is tested before it: the parameter of a form callback is looked for in an anonymous function only, a handler's
form only for a variable whose type names a container (`Forms\Component\Subtypes`). A test that reads a file stays
inside the frame, which records it.

A resolver that asked `$scope->getType($expr)` and then declines by `null` makes PHPStan compute the type a second time:
it returns the type it was given instead (`ComponentAccessTypeResolver`).

`ReflectionClass::getMethods()` of PHPStan's adapters wraps every method, and `getFileName()` of an adapter normalises
the path on each call. A caller wanting some methods selects them by name, declaring class or file before they are
wrapped (`Component\Model\NamedMethods`, `NetteTracing\WrittenMethods`).

Counts come from one process (a counter per call, the same in every run); times from the benchmark's own runner, 8
processes, interleaved, three pairs per kind: the early exits save 1–9 % of user time in every first and cold pair
(first runs about 245 → 233 s, cold 144 → 137 s on average), warm runs (≈2.1 s wall) are equal. The findings and the
result cache's value dependencies are identical, except that the last exit drops two scripts' redundant dependency on
their own Forms source key (the guard search on a non-form receiver recorded it; a file's own change
re-analyses it anyway).

The cold profile of the benchmark (one process, ≈129 s of samples): PHPStan alone 65 %, Latte's template files and
compilation 9.5 % and 4.1 % (the template files' share is mostly PHPStan parsing PHP files under
`LatteRoutingParser::parseFile()`, 5.3 of its 5.9 s inclusive), the Forms model 5.7 %, the two rule decorators 3.2 %
of their own, Latte's component reads 2.7 %, the component tree's and the Forms' expression resolvers 2.5 % and 2.4 %,
attachment 1.4 %, phpstan-spaghetti 1.0 %, the adds 0.9 %, DI 0.7 %. The finalizer is 0.7 s cold, of which the
collected-data rules' class values are 0.5 s and the Latte rules' own processing 0.2 s; on a warm run (≈1.7 s of
samples) it is 0.4 s, of which the class values computed by PHPStan's `ClassResultCacheValueExtension` are 0.3 s.

### PHPStan 2.4 against 2.3

PHPStan 2.4.0 costs about 18 s more cold user time than 2.3.6 on the benchmark with the libraries (8 processes,
125 against 107 s) and 16 s without them (77 against 62 s); about 2–4 s of the difference, within the spread of the
runs, is library code being slower on 2.4, the rest is PHPStan's own. One cause is visible in its sources: 2.3.6
shadows the whole `TypeCombinator` with the turbo extension (`#[ShadowedByTurboExtension]`), 2.4.0 only its cache, and
`TypeCombinator::union()` runs in PHP (13.6 s inclusive of a sampled single-process run). Sampled profiles do not
compare across the two versions: the sampler's cost grows with the userland frames, and 2.3.6 runs the PHPDoc parser in
PHP where 2.4.0 does not.

## Cold and warm profile

A profile of the benchmark application attributing every run to the library's domains. How to repeat it:
[`tools/profiling/`](../../tools/profiling/README.md) (`generate.php`, `run.sh`, `sampler.php`,
`instrumentation-lean.patch`), on a snapshot of the library, PHP 8.4 with the settings PHPStan's restart applies
(OPcache, turbo extension, `PHPSTAN_RESTART=manual`) and `zend.assertions=-1`, the load stated; conclusions rest on
ratios within one profile and on counters.

### Method

- **The application** (`generate.php`, `120 200 60 120 2000`): 120 presenters, each with five factories (a grid from a
  generated factory with an `onReload` closure, two form controls from generated factories, a local search form built
  through a helper, a menu), signal handlers, actions, renders and typed template values, a layout and templates with
  `{form}`, `{input}`, `{control}` and snippets; 200 form controls over five abstract base builders (a hook with a
  method handler; two hooks with a closure handler; a container with `onValidate`; `setDefaults` with an `onError`
  closure; a replicator with a row closure and `onClick`); 20 helpers; `AppForm`, `AppContainer` and `AppReplicator`
  with a first-party trait overriding `addContainer`, `addEmail`, `addDynamic`, `addSubmit` and `setDisabled`; 60 grids
  with an event, a signal and a filter form; 120 scripts, two thirds building a form; 2,000 model classes with 25
  methods each; a compiled nette/di container (mapping, `inject: true` presenters, generated factories, Latte DI).
  `phpVersion` is 80400: with 70400 PHPStan cannot reflect nette 3.3 (`Nette\Forms\Container` becomes unknown).
- **The sampler** (`sampler.php`, loaded as `--autoload-file`) carries all attributions: a forked child sends SIGPROF
  every 2 ms and the handler takes `debug_backtrace()`, recording the innermost and outermost domain marker class, the
  innermost library frame, the leaf outside the library, the body running and the kind of file analysed. Its overhead
  is negligible (164 s against 171 s plain). Limits: the Latte rule decorator is transparent unless it is the
  leaf; samples taken while a `.latte` file is analysed are counted but not unwound (unwinding there crashed PHP 8.4 in
  the engine); interrupt skid inflates tiny per-expression extensions (`RendererReadTypeResolver` 3.7 s sampled, under
  10 ms in SPX), so domain totals are robust and single leaf functions at a PHPStan → library boundary are not.
- **Counters** (`instrumentation-lean.patch`, `TPC=1`): traces per domain and subject, body entries and entering paths,
  memo keys, summary builds, store hits and misses per question kind.
- **Region timing** (`instrument.php`) adds 43 % overhead: counts only. **SPX** inflates call-dense code (the forms
  trace is 22 % inclusive under SPX and 13 % under the sampler on the same application): a cross-check on a small
  application only.

| run | wall | CPU |
|---|---:|---:|
| first, empty stores, `--debug` | 171 s | 169 s |
| stores kept, result cache deleted, `--debug` | 104 s | 102 s |
| first, 8 processes | 47.3 s | 226 s |
| cold, steady state, 8 processes | 19.5 s | 119 s |
| warm, 8 processes | 4.3 s | 3.9 s |

All runs produce identical findings.

### Attribution

By domain, sampled (the innermost marker on the stack):

| domain | first run | cold run | runs in |
|---|---:|---:|---|
| PHPStan itself (no library frame) | 47 % (the model files 40 points) | 59 % | workers |
| template files (compile, PHPStan on compiled code, library rules there) | 10 % | 9.9 s | workers |
| forms trace | 7.5 % | 1.9 s (one-run lag) | workers |
| Latte, PHP side | 4.6 % (5.2 s of it PHPStan's own parse through `LatteRoutingParser`) | 4.5 s | both |
| forms extension layer | 4.4 % | 2.6 s | workers |
| rule decorators | 3.6 % (SPX ≈2 %) | 4.6 % | workers |
| outside adds | 3.5 % | 0.9 s | workers, judgement in the main process |
| Latte render-path trace | 3.1 % | 0 | main process (pre-analysis build) |
| component tree | 2.1 % | 3.3 % | every process |
| component extension layer | 2.6 s | 1.1 s | workers |
| DI | 1.4 s | 1.2 s | both |

- All traces together are about 11 % of a first run (forms trace 15 s, component tree 4 s, Latte render path 2 s) and
  5 % of a cold run; there the component tree is the trace that recurs, as each worker rebuilds the answers it needs.
- A warm run (4.3 s wall) runs no trace. About 1.6 s is library code in the main process: `SourceTokenDigest::of`
  0.4 s, `FileClassScanner` 0.2 s, `LatteRoutingParser` 0.2 s, store reads and unserialisation; the rest is PHPStan's
  result-cache restore.
- Sampled in a warm run of one process (2.8 s wall, load 12): `LatteFormsRule` 0.1 s (122 ms timed, 57 ms of it the
  pairing's first answers, 23 ms its macro sites), `LatteTemplateGraphRule` 11 ms, the discovery scan 0.1 s, nearly
  all store reads. A stored copy of what the two rules reflect would be one more store to read and validate, saving
  the pairing's logic, about 40 ms (1.4 %). The largest library leaf is `LatteRoutingParser::parseFile`, 0.3 s.
- Of the store reads, the warm main process reads 2,709 `PhpFactsCache` entries; reading them and their validation
  took 1.33 s and 0.81 s at load 126 (the run 13.9 s wall). An index of the entries' digests would save neither: a
  fresh entry's facts are read anyway, and an index would be validated by the same inputs. The DI
  bridge (`ContainerEventHandlers`) reads each compiled container once per process, 0.12 ms for the benchmark's
  container, which appends no handler; keeping it across runs would save less than its own store costs.
- Inside the tracing core (22 s of a first run): composing and walking 38 %, hooks 19 % (tree 2.5 s, forms 1.3 s,
  Latte 0.3 s), dispatch (`CallResolver`, `DeclaredClasses`) 10 %, value typing inside traces 9 %, building summaries
  5 %, joins 4 %, stores and dependencies 3 %. Leaves outside the library: reflection 3.1 s, php-parser 1.8 s (files
  parsed again after eviction from the shared parse). Serialising and storing answers about 1.6 s; `PhpFactsCache`
  validation about 0.9 s per run.
- Vendor bodies take 43 % of the sampled trace time and 65 % of the entries; kdyby/forms-replicator's
  `attached → loadHttpData → createDefault → createOne → getContainers` chain is the largest, nette/forms control
  constructors and `setValidationScope()` next. A tested model of such a body replaces its trace
  ([body models](tracing.md)).
- Timed per vendor body a first-party body enters (inclusive, summed over the 8 processes of a first run, 363 s user):
  3.7 s in all, 2.8 s of it in forms traces (`Form::isSuccess()` 0.8 s, `BaseControl::getControlPart()` 0.7 s) and
  0.9 s in tree traces (`UI\Form::__construct()`). Vendor constructors entered by forms traces take 0.46 s (0.13 %),
  `SubmitButton::__construct()` 0.31 s of it: too little for a memo of their effects, which a wrong key would make
  answer wrongly.

### Counters

First run, one process:

| | tree | forms | Latte | all |
|---|---:|---:|---:|---:|
| traces / distinct subject classes | 763 / 201 | 1,306 / 385 | 389 / 389 | 2,500 / 393 |
| body entries / distinct bodies | 21,583 / 1,013 | 59,916 / 1,501 | 8,516 / 2,429 | 90,057 / 2,653 |
| memo hit rate: (body, entry class) / + bound parameters / exact state / exact state without path variables | 72 / 67 / 11 / 41 % | 86 / 70 / 19 / 46 % | 45 / 45 / 3 / 26 % | 85 / – / 16 / 43 % |
| per single entering path: without / with path variables | 55 / 8 % | 60 / 17 % | 26 / 3 % | |
| sampled time per 1,000 entries | 0.18 s | 0.25 s | 0.27 s | |

- A presenter is traced five times by the tree (once per child path), four times by forms and once by Latte; `AppForm`
  83 times by the tree and 82 by forms. 721 first-party bodies are entered by all three domains, 517 more by forms and
  Latte; the 51 bodies forms and the tree share (the vendor bodies) take 66,772 entries.
- Path variables (lifecycle and request state, thrown class) are what split otherwise equal states:
  `Lifecycle::presenter()` runs the constructor, inject, `startup()`, every signal arm and `shutdown()` once per action.
  Joins themselves are only 4 %.
- The only reuse below an answer is `TracedFormShapes`' traces, `DeclarationMemo` and the summaries; helper bodies run
  once per calling form. Summaries (4,083 in one process) are keyed by node identity, so a re-parsed file is summarised
  again, at a small total cost.
- On an empty store 200 of 283 local and script answers are computed while a re-entering question is cut short, so
  they are not stored: the second run stores them and the third reads them all (a one-run lag, not a recurring cost).
- 0.73 traces per analysed file, about 4.8 per file holding a component.

The generated application is within 2× of a large real-world application in every store size, but forms- and
factory-heavier (1.6–2.8×), so its forms and trace shares probably overstate such an application's by up to 1.5×; the
real application's answers reach about 5× more vendor files, so its vendor share inside traces is probably higher.

### Reuse of traced bodies

Not built: the gain is within the benchmarks' tolerance and needs core changes. Measured on the benchmark application,
first run, 8 processes: of the tree's root body entries 2,694 of 7,145 (37.7 %) repeat an exact earlier state (body,
entry class, serialised entering states) in the same process; forms and Latte repeat none by that digest, as activation
names and value ids differ per trace (the core's normalised count: forms 19 %, Latte 20 %, [tracing.md of
phpstan-trace](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/tracing.md#per-process-reuse-of-traces)).
Everything under a trace is 9.5 % of a sampled first run (forms 7.3 %, tree 1.8 %), so a memo of root bodies saves at
most about 2 % of a first run (tree 0.7 %, forms 1.4 %) and nothing of a cold or warm run. A merged walk of one owner
for every domain saves at most 12 % of the body walks, at most 1.1 % of a first run.

A memo would be built as follows:

- **Key**: the hooks and the path variables they declare to read, the body, the entry class, and a canonical digest of
  the entering states (activations and the trace's value ids renamed in order of first use, the domain state through a
  digest its hooks give).
- **Value and replay**: the returned flow and everything the body records into its `Composer` besides it (read files,
  entered and called bodies, callbacks and their calls, environments, tries, iterated, scope accesses, include reaches,
  magic accesses, hook calls, the observers' positions), and the body and vendor budget it spent; a hit replays them
  and is charged that budget. A value computed with a question cut or provisional is kept only under the core's
  `QuestionMemo` rules. The memo lives in a container service, never in a static.
- **Verify mode**: a parameter, on in the tests and the benchmark differential, computes every hit again and requires
  the same flow and records.
- **From the core**: (1) hooks declaring the path variables they read and giving a canonical digest of their
  `DomainState`; (2) canonicalisation of `PathState` (activations and value ids); (3) a log of a root entry's records
  with replay, budgets included; (4) the memo and its verify mode as configuration; (5) for the constructor prefix
  (≈7 % of tree and forms entries), `Composer::fork()` with a copy of the hooks.

### Scope passes that ask no question

Not built: made right, it saves nothing. A body that fills a form and reads it back is typed by a scope pass inside
itself. A pass whose reads of forms and components get no answer would end that, but its types may be taken only for the
expressions no such read reaches; the others need the full pass too.

- **Taking all of its types is wrong.** It saves 7 % of a first run of a large application (two runs), and changes
  findings: a form built of another form's values loses its types, and an answer computed beneath such a pass and kept
  depends on what was asked first.
- **Taking only the unreached ones saves nothing** (three interleaved pairs, the same findings): about 600 such passes
  and 410 full ones replace 1,250 full ones, and the time stays the same.
- **What a read reaches is wide**: references, by-reference arguments, what a condition narrows directly or through
  another variable, what differs between merged branches, assertions, names chosen at runtime. A rule missing one gives a
  wrong type, not a slower run, so a finer one needs a comparison with full passes over generated bodies.

What is left is small. The passes run inside themselves are 243 of 955 and 1.8 % of the CPU of such a run, the upper
bound of asking for fewer types. The forms trace asks them mostly for variables, method calls and property reads, whose
types need the scope. Bodies asked only for `new` expressions, typed without one, are 0.06 %.

### Members of a cycle computed again

Not built: it saves 0.2 % of a first run of a large application (three interleaved pairs show no difference). The first
attempt at a cycle computes some members before the cycle is known, and they are computed again once it is
([forms.md](forms.md#no-answer-depends-on-which-ran-first), "Completing a cycle").

- **Which attempts are right**: one that met no provisional answer, and for which every question it asked, the frames
  beneath it that are no questions included, was cut exactly where it is one of the member's cycle as finally known.
  Kept so, no attempt differed from the member computed alone, over all graphs of three questions and a sample of
  graphs of four, asked in every order.
- **Why it saves little**: only the member closing the cycle meets the condition. The members above it asked the next
  one before the cycle was known, got its value where the answer has a cut, and have to be computed again. Of 59
  members computed to complete a cycle 33 were spared, a third of the time of all 59, which is 0.7 % of the run.
- **The first attempt itself** can only be spared by knowing the cycle before asking. Leaving it as soon as the cycle
  closes would throw through PHPStan's walk of a body.

## Profiling with php-spx

- `analyse <dir>` runs workers, so SPX sees only the idle main process. Add `--debug` for a single-process profile, and
  profile one heavy file or a small slice.
- Rank the extension's functions by inclusive time. The hot leaf is usually `NodeTraverser::traverseNode`; its driver
  has a large inclusive and a tiny exclusive time.
- The recurring cost is a whole-file `NodeFinder::findInstanceOf()` traversal per expression. The fix is a per-file
  memo with a safe key; `spl_object_id()` keys are safe only while the nodes are kept alive
  ([object-identity.md](object-identity.md)).
- When extracting such a helper, a replace-all of the expression also rewrites the helper's own body into infinite
  self-recursion.

## A segfault (exit 139, no output)

1. Sweep `ulimit -s` (8, 64, 256 MB). When the time to crash grows with the stack size, the recursion is unbounded
   rather than deep but finite, which also rules out PCRE and extension crashes. PHP before 8.3 has no
   `zend.max_allowed_stack_size`.
2. Sample backtraces with SIGALRM: pass PHPStan an `--autoload-file` enabling `pcntl_async_signals(true)` with a
   self-rearming `pcntl_alarm(1)` whose handler appends `debug_backtrace()` to a log. Handlers run between opcodes
   while the stack is deep, and `debug_backtrace()` costs heap, not stack.

The caps of `RecursionCtx` on the walk, `classHop` and vendor method shaping exist because cyclic vendor chains
segfault without them ([forms.md](forms.md)).
