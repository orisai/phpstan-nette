Maintainer documentation; the user-facing guide is ../README.md.

# Performance and debugging

How to measure and profile the extensions without fooling yourself, and how to debug a crash.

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
| `AnalysisBench::benchAnalyse@L`, `@F`, `@LF` | a whole in-process analysis of a corpus as `phpstan analyse --debug` runs it, with the configs in `tools/tally/analysis` (`L`: Latte `App` + `Fleet`, `F`: Forms `DumpType`, `LF`: `LatteForms`): the pre-analysis hooks (Latte's discovery build), every file, the rules on collected data and the ignored errors; it reports the same errors the CLI does over the same config |
| `AnalysisBench::benchAnalyse@F-forms-off` | `F` with Forms off: the cost of Forms reads off `F` minus this |

The analysis cases load the extensions `phpstan/extension-installer` registers, like the CLI. Before the counted call,
an analysis of another project (`tests/Benchmark/Warmup`, `tools/tally/analysis/warmup.neon`) in a container of its
own loads and compiles the code every analysis goes through, so no memo of the corpus is warm, and everything the
extension and PHPStan persisted in the case's scratch directory is removed except the compiled container: the counted
analysis is cold. The parse sharing has no case of its own, a parse count is not a Tally metric:
`OneParsePerFileTest` keeps one parse per file, and a second parse shows up in the instructions of the analysis cases.
The warm half of a `phpstan analyse` spawn is not counted either; its correctness, that a warm run reports what the
cold one did, is `ColdWarmSpawnAgreementTest`.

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

`make bench` fails only when a case is slower than a committed expectation or is not measured; without expectations
every case is new and passes. Run `make bench` at low load anyway: the counts do not care, but the suite takes every
CPU.

On this machine (PHP 8.4, 32 CPUs) the whole suite took 8.5 minutes wall-clock, 37 CPU minutes; each case runs
natively first and then under the simulation, about 50 times slower. One run's counts (local, not expectations):

| Case | Instructions | Cycles | Memory |
|---|---:|---:|---:|
| `AnalysisBench@L` | 20.08 B | 24.44 B | 99.90 MiB |
| `AnalysisBench@F` | 31.13 B | 37.84 B | 95.16 MiB |
| `AnalysisBench@F-forms-off` | 20.37 B | 24.73 B | 83.43 MiB |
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
only, never from a laptop. Until the first ones are committed every case is new. To commit them (and later, to accept
a deliberate change):

1. Push the branch and let the `Benchmarks` workflow finish.
2. Download its `tally-results` artifact, e.g. `gh run download <run id> -n tally-results -D var/tally/ci`.
3. `make bench-accept RESULTS=var/tally/ci`, which rewrites the attributes in `tests/Benchmark/`.
4. Review the diff and commit it.

Re-accept every case when the runner image, the PHP minor or patch release `setup-php` installs, or the dependency
set changes enough to move the counts: the primary set is resolved at every run (`composer.lock` is not committed),
so a release of PHPStan or Latte can move them too. The report names the slower and faster cases and prints the
accept command.

## Measuring wall-clock time

The benchmarks above decide whether a change costs work. Wall-clock time on a whole real project is still measured
occasionally, for what instruction counts cannot show (I/O, memory pressure, the parallel workers): at low load only,
the before and after runs interleaved (A, B, A, B), never back to back in blocks.


- Measure cold. A warm result cache skips the code under test, so a warm ratio is trivially 1. Before every timed
  pass clear PHPStan's result cache (`clear-result-cache -c <config>`, failing loudly when it fails), and with Forms
  involved also `%tmpDir%/form-shape-cache`. Take the median of three.
- Prove the spawn is real: a wall time well above 0.4 s and output that differs between the compared runs. A config
  including phpstan-nette twice ("included multiple times") exits in about 0.35 s without analysing anything.
- Absolute cold numbers swing with host load (one baseline measured 173, 221 and 231 s on different days). Trust only
  back-to-back A/B runs on the same machine.
- The first cold run after any edit under an area `FormsCodeVersion::SALTED_PACKAGES` lists is slower,
  deterministically: `FormsCodeVersion` rotates the shape store and thousands of entries are recomputed (about
  25 s and 4854 entries against a steady 325 on a large application). Take the second run, or clear the shape store on
  both sides.
- A single-file run reports phantom errors a whole-project run does not (another analysed set, another store). Use
  single files for timing only, never as a correctness gate.

## Counting parses

Count real parses by replacing `currentPhpVersionRichParser!` and `php8Parser!` with a counting decorator over a fresh
`RichParser`/`SimpleParser` (`tests/Unit/Tracing/Parse/parse-count.neon`, `CountingParser`): PHPStan's
`cachedRichParser` wraps the same service, so its misses are counted too and a hit is not. `OneParsePerFileTest` keeps
the result: one parse per file and parser in one process across PHPStan, Forms and the tracing core.

The shared rich parse ([tracing](tracing.md#parses)), measured cold with `--debug` (one process), PHP 8.4 with OPcache,
load average below 1.1, A (before) and B (after) interleaved, 7 runs each, median and range; findings byte-identical in
every run, cold equal to warm:

| corpus | rich parses of a corpus file, A → B (max) | wall ms A | wall ms B | peak MB A | peak MB B |
|---|---|---:|---:|---:|---:|
| F: Forms `DumpType`, 243 files | 6.28 → 1.00 (17 → 1) | 5477 (5435–5773) | 4827 (4563–5057) | 180 | 150 |
| L: Latte `App` + `Fleet`, 255 files | 2.00 → 1.00 (3 → 1) | 3185 (3035–3243) | 2999 (2853–3328) | 142 | 134 |
| LF: `LatteForms`, 94 files | 2.82 → 1.00 (15 → 1) | 2637 (2503–2749) | 2619 (2392–2784) | 146 | 142 |

Outside the corpus, Forms' rich parses of vendor files fell from 70 to 13 on F (one per file). On a corpus larger than
PHPStan's AST cache (`src` + `tests/Unit/Forms`, 986 files, single run) rich parses fell from 4812 to 2010 and wall time
from 39.6 s to 33.4 s, peak memory 730 → 738 MB; the remaining second parses are PHPStan's own (reflection and analysis
after its cache evicted the file), and the shared parse's own limit did not change them or the peak (64, 256, 1024 files
or unbounded all measured the same), which is why it keeps PHPStan's limits rather than a larger one.

## Work repeated per worker

PHPStan 2.4 forks its workers from the main process (`ForkParallelChecker`: the phar's turbo extension, JIT off) and
spawns them otherwise (PHP 7.4, JIT on, no `pcntl_fork`; tests force it with `InvalidationScenario::spawnWorkers()`).
What the main process computes before the workers start is inherited by a forked worker for free; a spawned one reads
it from a store keyed by its inputs. The pre-analysis seam is a `ResultCacheMetaExtension`, which
`ResultCacheManager::restore()` calls once in the main process on every run.

Counted by a scratch harness that is not committed: a counter per process (main, worker, a tracing fork) inserted at
the entry of each computation, and `NodeFinder` replaced by a subclass counting searches and visited nodes per call
site, on the benchmark application, first run, 8 workers. The tests pin the result by counts, never by time
(`OpenQuestions::computing()` read through `ComputationCountRule` in the main process and `ComputationLogRule` per
worker): `DicPreAnalysisSpawnTest`, `RegistrationIndexSpawnTest`, `FunctionNodesTest`.

| computation | forked before | forked after | spawned after |
|---|---|---|---|
| DI dead-code usages, container read | 1 per worker | main 1 | main 1, workers read the cache |
| DI inject sites + `callInjects()` scan | 1 per worker | main 1 | main 1; sites read from the cache, the `callInjects()` scan still 1 per worker |
| container metadata load (`MultiContainerRegistry`) | main 1 + 8 tracing forks | main 1 | main 1 + 1 per worker |
| Forms registration index fold | 1 worker, every worker hashes the universe | main 1 | main 1, every worker hashes the universe and reads the fold |
| Forms registration facts, walked nodes in main | 12.8 M (`NodeFinder`) | 1.65 M + 1.12 M (`FunctionNodes`) | same |

The walk counts: `ClosureScope::innerNodeIds()` 2.43 M nodes in 118 k calls, `FileFactIndex` two file walks of 1.57 M
each and the recognizer's walks of each method body (about 1.12 M per walk, ten walks) became one walk per function
body and one per file. User CPU of the whole run did not move measurably on the benchmark (first run 288.0 / 288.9 s
before, 289.8 / 287.5 s after; cold 172.6 / 167.7 before, 170.2 / 168.5 after; A, B, A, B at load 5–7): its compiled
container is small and the walks ran in the main process's pre-analysis, which overlaps nothing.

### Template compiles

A compiled template named each neighbour (includer, include target, layout ancestor) by its `LatteTpl_*` class, and
`RestrictedClassConstantUsageRule` reflects the class of every `::class` it sees, which compiled the neighbour in that
process too: 972 compiles for 644 templates on the benchmark (forked; 352 of them through reflection, one worker 345
for the layout every page extends), every one deterministic, so the duplicates were pure cost. The neighbour is now
named by a `LatteEdge_*` class the source locator declares, empty, in the neighbour's file, which is all the dependency
needs: 644 compiles, none through reflection, in both worker modes; the result cache's dependencies between templates
are the same 720 edges. `TemplateCompiledOncePerProcessSpawnTest` pins it: no process compiles more templates than it
analysed. User CPU, A (before) and B (after) interleaved, two runs each, 8 processes, load 1.5–6.8, findings identical:

| run | forked A | forked B | spawned A | spawned B |
|---|---|---|---|---|
| first | 218.6 / 219.8 s | 218.0 / 217.8 s | 277.5 / 273.8 s | 271.0 / 277.1 s |
| cold | 128.7 / 126.5 s | 127.0 / 123.9 s | 148.6 / 154.0 s | 141.1 / 145.7 s |

Peak memory of a cold run fell from 700 / 692 to 656 / 657 MB forked and 709 / 711 to 662 / 668 MB spawned. Spawned here
means PHPStan's workers without the turbo extension's fork while the tracing core still forks; without `pcntl_fork`
at all the pre-analysis ran in the main process alone (3181 render facts with 30,984 parses instead of 1,099 in the
main process and 4,799 in its forks), 113 s wall and 611 s user on the same benchmark with the counting harness; it
now spawns its workers ([Pre-analysis without forks](#pre-analysis-without-forks)). These numbers, the spawned columns
included, ran without the turbo extension: the benchmark passed its path under an ini name PHPStan 2.4.0 does not read
(fixed in the benchmark, `phpstan.turboExtensionPath`).

### What a worker still repeats

Spawned workers repeat what forked ones inherit, each from a store keyed by its inputs (the registration fold, the
inject sites, the edge index): the `callInjects()` scan, the container metadata load, the template file list, the
universe hashes that key the stores, and the edge index's hydration. On the benchmark that is 0.56 s of user CPU over
8 spawned workers (registration universe hash 0.21 s, `callInjects()` 0.15 s, template file list 0.07 s, container
0.03 s, the edge index's manifest, hydration and discovery edges 0.06 s) against 270 s for the run (without the turbo
extension, as above), so they are kept: a
snapshot the main process writes and spawned workers read would save the hashing only. Forked workers each still build
the edge index once, read from the store one of them folds (0.6 s, the others wait on its lock).

### Dependency recording

`DependencyRecorder` turns what a Forms answer read into the file's result-cache dependencies. On the benchmark
(forked, first run) the workers call `track()` 2.03 M times, 31 % with nothing recorded and 2.0 keys on average, almost
all at frame depth 0, and `record()` 3.65 M times into 1.56 frames on average. Measured with `hrtime()` around each call
(the counters inflate it): 6.3 s in `track()` beside the computation and 3.4 s in `record()`, together at most 4.5 % of the
run's user CPU. Most of a file's `track()` calls hand its `DependencyTracker` the same few keys again (2.03 M calls on
4.3 k files).

PHPStan records a value dependency for the analysed file and, outside its walk, for the scope's file as well
(`ValueDependencyCollector::record()`), and the collector's context changes whenever that target does. `track()` now
hands a key over once per context and side of the walk, as a repeat records nothing new, and decodes each key once per
process; `record()` writes the innermost frame only, which `endFrame()` merges into the frame around it. On the same
run the tracker is handed 156,749 keys instead of 4.12 M; the time in the recorder, A (before) and B (after)
interleaved, two runs each, summed over the 8 workers, load 4–10: `track()` 4.9 / 5.1 s to 3.2 / 1.5 s, `record()`
1.84 / 2.03 s to 0.38 / 0.07 s. The run's user CPU moves by more than that between two runs of the same code (235–316 s
for A), so it is not a measure of the change. The result cache of a single-process run (`--debug`) has the same
dependency graph (4,311 files, 16,793 edges) and the same value dependencies (22,167 values, 127,872 analysis and 6
declaration edges) before and after; two runs of the same code differ only in how two phpstorm stub paths are spelled
(through `SourceStubber/../../`), whichever reads them first. `FormsDependencyTrackingTest` pins that a key handed over
again records nothing that a fresh recorder would not.

### Pre-analysis without forks

The Latte build spawns its workers where it cannot fork (latte.md, `Trace\Support\SpawnedRunner`), with paths in the
configuration or on the command line alike. Counted on the benchmark (a scratch copy), first run, 8 processes,
`pcntl_fork` disabled, the turbo extension on: the read-ahead's 2,709 units go to 8 subprocesses (338–339 each), the
walks' 472 to 8 more (59 each); every unit is computed once, in a subprocess, none of them again in the main process,
none fails. A subprocess's boot, its start until its first job, costs 0.52 s of CPU (0.46–0.58 s, 28 subprocesses of
the run, phpstan-spaghetti's included, booting the container the main process compiled); a unit found without a walk
3.0–3.1 ms in the main process and 3.8–4.0 ms in a subprocess, a walked unit 10.8 ms and 23–25 ms, as each subprocess
warms its own reflection (the main process's costs measured by running the same jobs in it, two runs each, load
3.6–6.0). Without the class hierarchy's snapshot in their environment each walk subprocess built the hierarchy
again (3,681 files tokenised); `SpawnedRunner` names it before spawning.

The thresholds stay 128 units found without a walk and 32 walked ones per subprocess. Its boot is worth 173 units
found without a walk and 48 walked ones computed in the main process; counting what a unit costs more in a subprocess
(a subprocess pays its boot plus that, the main process saves the unit), 254 and never for the walks, which cost more
than twice as much in a subprocess. On the benchmark the thresholds only cap the workers at 8, so the walks' 64 per
subprocess (with phpstan-spaghetti's 256 facts and 16 pages) was measured against 32, B1 (the thresholds kept) and C
interleaved, two runs each, load 4.7–6.6: 39.9 / 40.2 s wall and 234.6 / 236.2 s user for B1, 40.0 / 42.6 s and
243.8 / 259.5 s for C, so no wall time is won and CPU is lost.

The benchmark, `pcntl_fork` disabled and forked, A (phpstan-nette `b3923b94`, phpstan-trace `c4d3373`,
phpstan-spaghetti `8ad28dc`: the Latte build serial without forks), B0 (`5ea92daa`, `14e7933`, `cbe4031`: the builds
spawn their workers, each subprocess compiling its own container) and B1 (B0 with the subprocesses booting the main
process's container, also for paths on the command line), interleaved A, B0, B1, two runs each, findings identical in
every run (666), load 3.3–11.1 (32 cores; most of it the previous run's processes):

| pcntl | run | | A | B0 | B1 |
|---|---|---|---|---|---|
| disabled | first | wall | 56.8 / 56.9 s | 44.0 / 41.8 s | 39.9 / 40.0 s |
| | | user | 219.1 / 218.1 s | 252.5 / 249.7 s | 235.4 / 236.5 s |
| | | peak | 3,390 / 3,389 MB | 938 / 942 MB | 935 / 943 MB |
| | cold | wall | 22.0 / 23.0 s | 22.9 / 22.6 s | 22.4 / 22.1 s |
| | | user | 146.9 / 153.5 s | 150.0 / 151.5 s | 145.3 / 144.3 s |
| | | peak | 726 / 729 MB | 732 / 729 MB | 724 / 719 MB |
| forked | first | wall | 39.2 / 37.1 s | 36.4 / 36.2 s | 37.3 / 35.6 s |
| | | user | 227.6 / 223.3 s | 212.8 / 215.9 s | 218.6 / 212.2 s |
| | | peak | 1,072 / 1,073 MB | 1,077 / 1,153 MB | 1,073 / 1,069 MB |
| | cold | wall | 18.9 / 18.7 s | 18.2 / 18.0 s | 18.3 / 18.2 s |
| | | user | 126.7 / 125.9 s | 121.7 / 120.5 s | 122.6 / 122.1 s |
| | | peak | 667 / 657 MB | 658 / 657 MB | 662 / 658 MB |

The first run's wall time falls by the builds' share and its peak by the syntax trees the main process no longer
holds; a cold run reads the stores and spawns nothing. B1's first run spends 13–17 s of user CPU less than B0's, the
container each of B0's 28 subprocesses compiled (0.43 s of CPU each; their environment named the share, and PHPStan
folds the environment into the container's key). The numbers measured here before 2026-12-13 (A 82.4 s wall and
433.7 s user without forks, a boot of 1.0–1.1 s, a unit 8.2 ms, a walked unit 32 ms) ran without the turbo extension:
the benchmark passed its path under an ini name PHPStan 2.4.0 does not read.

What is left of the gap to forks (B1, first run: 4.2 s wall, 20.6 s user in a spawned and a forked run interleaved at
load 2.9–4.4) is mostly PHPStan's own workers. Counted by a scratch harness (a counting php-parser `Parser` behind
PHPStan's parser services, a rule on `FileNode`, `getrusage()` per process), each of the 8 spawned workers spends 0.72 s
of CPU before its first file against 0.01 s in a forked one, parses 1,205–1,240 files against 1,003–1,006 and spends
21.7–22.8 s of user CPU against 19.5–21.2 s: 17.6 s of the run's 20.6 s. The main process parses 4,609 files either
way (12,222 when the builds run in it); by difference, the builds' subprocesses cost about 2 s more than their forks.
The upstream side of it is in [PHPStan's spawned workers](#phpstans-spawned-workers).

### PHPStan's spawned workers

Read in PHPStan 2.4.0's source (the phar). A forked worker (`ParallelAnalyser` with `ForkParallelChecker`) inherits
the main process's booted container, everything it parsed and reflected before forking, and the directory symbol maps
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

The turbo extension replaces about 360 classes with native ones (types, the analyser's handlers, parser visitors, the LRU),
which makes every process faster, and adds `ArenaCache`, a shared memory arena the main process creates for a run with
more than one worker (unless `PHPSTAN_ARENA=0`) and spawned workers attach to (`--arena`). It shares the analysed file
list (the worker skips the walk), the signature map's rows and every `Cache` entry, so a worker skips reading and
unserializing the cache files; its values are data-only trees (scalars, arrays, at most plain value objects), so
syntax trees and reflection objects stay per worker.

Speculation, not verified: sharing the parses would take a syntax tree format a spawned worker reads faster than it
parses (a serialized php-parser tree, keyed by the file's contents, the parser and its visitors; whether reading it
beats parsing is not measured); sharing PHPStan's reflection would take an exportable form of it, which its objects
(services, closures, lazy state) do not have. Either could be added behind the existing keys without changing
results, as `Cache` entries are; the cost is the format's upkeep and its staleness checks.

## The render facts without the class-wide walk

The render facts were taken from the trace in three steps, each measured on the fixture corpora (`App`, `Fleet`,
`LatteForms`): a fresh `RenderFactsAssembler` (formerly `PhpRenderWalk`) computing every class's facts, 7 passes per
process, PHP 8.4, assertions off, the version before and after interleaved, three processes each, median per pass.
Moving the signal wiring to a per-body pass: 1149, 1176, 1231 ms before and 1237, 1206, 1235 ms after (the pass cost
72 ms per pass reading every vendor ancestor's methods, 23 ms after reading the first-party ones only). Removing the
class-wide walk for the template class: 1107, 1104, 1064 ms before and 1083, 1086, 1094 ms after. An earlier step,
when the walk still visited every body beside the trace, measured cold wall time of whole analyses:

| corpus | wall ms A | wall ms B |
|---|---:|---:|
| F: Forms `DumpType` | 5047 (4821–5334) | 4930 (4477–5409) |
| L: Latte `App` + `Fleet` | 3078 (3031–3234) | 3152 (3093–3452) |
| LF: `LatteForms` | 2681 (2531–2725) | 2593 (2566–2739) |

## Template values typed by the scope

Measured when template values moved from `AssignedValueTyper` to `ScopeValueTyper` (PHP 8.4 with OPcache, no turbo,
load average below 1.1, 2026-11-19): `phpstan analyse --debug` over the analysis-bench corpora (`tools/tally/analysis`),
the commit before (A) and after (B) interleaved A, B three times, each a cold run in a fresh `tmpDir` and a run after
`clear-result-cache` that keeps the Latte analysis cache (facts and the kept body types); findings byte-identical
between A and B and between both runs of each:

| corpus | cold ms A | cold ms B | facts kept ms A | facts kept ms B |
|---|---:|---:|---:|---:|
| L: Latte `App` + `Fleet` | 4610 (4227–4962) | 4662 (4577–4821) | 2501 (2440–2532) | 2472 (2460–2622) |
| LF: `LatteForms` | 2936 (2842–2957) | 3080 (2941–3165) | 1556 (1517–1726) | 1535 (1505–1659) |

The corpora assign few values per body. On the reference application (measured before the change, [the
workaround's entry](phpstan-workarounds.md#template-values-typed-by-a-per-body-scope)) the 265 bodies holding a
template value cost 11–13 s cold and 7–9 s warm in one process without turbo, 5 s and 2.5 s with it, about 25 ms per
method, six whole legacy scripts 5 s of it; a large application pays that once, on the first run, and afterwards
only for the bodies whose source, own file outside other bodies, dependencies or declared values changed. A kept
entry costs a hash of each file it depends on (about 23 per body there) and one read of each declared value per run.
PHP 7.4 runs it too, without the turbo extension (the `php74` profile).

## Expression type resolvers on a cold run

PHPStan 2.4 asks every `ExpressionTypeResolverExtension` about every expression, about 2.1 million times per extension
in one cold run of the generated benchmark application (`120 200 60 120 2000`, one process, `--debug`). Four early
exits, measured on 2026-12-07 with PHP 8.4, OPcache and the turbo extension, phpstan-trace b88c01a and
phpstan-spaghetti 0b86098, the commit before (A, 51925ca6) and after them (B, b80abcda). Counts come from one process (a
counter per call, the same in every run), times from `tools/bench.sh` of the benchmark (8 processes, A and B
interleaved, started at a load average below 4):

| commit | counter | A | B |
|---|---|---:|---:|
| `HandlerSenders::compute()` checks that the variable is a parameter before it reads the class node | `classNode()` calls | 569 | 499 |
| `ContainerModel::ownerAndEnclosing()` keeps its answer per class and method of the current file | `ownerClassNode()`, `enclosingMethod()` calls | 1,346,181, 1,345,771 | 53,360, 52,950 |
| `FormAccessExpressionTypeResolver` and `FormReadJudge` judge only `getComponent()` and `offsetGet()` among method calls | `certainlyMissing()`, `judge()` calls; `DependencyRecorder::capture()` | 223,534, 357,651; 2,216,094 | 16,625, 150,742; 2,009,185 |
| `FormReadJudge` looks for an existence guard only on a receiver it has a shape for | `FormReadJudge::guarded()`, `ExistenceGuard::guarded()` calls | 14,025, 17,641 | 9,997, 13,613 |

| kind | run | wall s A | user s A | wall s B | user s B | load A | load B |
|---|---:|---:|---:|---:|---:|---:|---:|
| first | 1 | 41.80 | 256.16 | 38.37 | 233.61 | 3.60 | 7.81 |
| first | 2 | 38.66 | 236.65 | 38.09 | 233.28 | 7.91 | 7.59 |
| first | 3 | 40.31 | 241.44 | 37.97 | 231.42 | 6.76 | 7.99 |
| cold | 1 | 23.63 | 159.30 | 22.55 | 152.72 | 8.38 | 13.18 |
| cold | 2 | 20.81 | 141.50 | 19.85 | 133.91 | 14.19 | 13.96 |
| cold | 3 | 19.17 | 129.90 | 18.36 | 124.73 | 13.01 | 10.97 |
| warm | 1 | 2.14 | 1.97 | 2.17 | 1.89 | 10.46 | 9.71 |
| warm | 2 | 2.15 | 1.87 | 2.13 | 1.86 | 9.71 | 9.01 |
| warm | 3 | 2.17 | 1.90 | 2.19 | 1.92 | 9.01 | 9.01 |

The load column includes the previous run's own 8 processes and the machine is shared, so only the pairs compare: B
used 1–9 % less user time in every first and cold pair, warm runs are equal. The 666 findings are the benchmark's
expected ones in every run, and the findings of single-process first and cold runs are byte-identical between A and B.
So are the result cache's value dependencies with the first three commits; with the fourth, `scripts/bootstrap.php` and
`scripts/includes/router.php` no longer depend on their own Forms source key (one first and one cold run each side,
filled in one process, so the store's history is the same): an existence guard is no longer looked for on a receiver
that is no form container, and that search was what recorded the file (bisected: the first three commits leave the
dependencies identical). A self-dependency is redundant, the file's own change re-analyses it.

The rest of the cold profile (one process, ≈129 s of samples, after the four commits): PHPStan alone 65 %, Latte's
template files and compilation 9.5 % and 4.1 % (the template files' share is mostly PHPStan parsing PHP files under
`LatteRoutingParser::parseFile()`, 5.3 of its 5.9 s inclusive), the Forms model 5.7 %, the two rule decorators 3.2 %
of their own, Latte's component reads 2.7 %, the component tree's and the Forms' expression resolvers 2.5 % and 2.4 %,
attachment 1.4 %, phpstan-spaghetti 1.0 %, the adds 0.9 %, DI 0.7 %. The finalizer is 0.7 s cold, of which the collected-data
rules' class values are 0.5 s and the Latte rules' own processing 0.2 s; on a warm run (≈1.7 s of samples) it is 0.4 s
of which the class values computed by PHPStan's `ClassResultCacheValueExtension` are 0.3 s.

### PHPStan 2.4 against 2.3

The libraries' last commits that still install on PHPStan 2.3 (phpstan-trace 0a37355, phpstan-nette a0a5412b,
phpstan-spaghetti 04d25a3) over the same application on 2.4.0 (A) and 2.3.6 (B), and PHPStan alone over it (the same
configuration without the libraries), cold, user seconds, A and B interleaved at a load average below 4:

| run | trio, 8 processes A | B | trio, 1 process A | B | PHPStan alone, 8 processes A | B | PHPStan alone, 1 process A | B |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 1 | 125.75 | 107.97 | 149.63 | 130.69 | 76.52 | 61.20 | 99.73 | 77.69 |
| 2 | 124.20 | 104.73 | 157.56 | 128.99 | 77.81 | 61.62 | 95.14 | 76.75 |
| 3 | 123.21 | 107.33 | | | 77.79 | 61.95 | | |

2.4.0 costs 17.7 s more user time with the libraries and 15.8 s more without them on 8 processes (23.8 s and 20.2 s
in one process): about 2–4 s of the difference, within the spread of the runs, is the same library code being slower
on 2.4, the rest is PHPStan's own. One cause is visible in its sources: 2.3.6 shadows the whole `TypeCombinator` with
the turbo extension (`#[ShadowedByTurboExtension]`), 2.4.0 only its cache, and `TypeCombinator::union()` runs in PHP
(13.6 s inclusive of a sampled single-process run). Sampled profiles do not compare across the two versions: the
sampler's cost grows with the userland frames, and 2.3.6 runs the PHPDoc parser in PHP where 2.4.0 does not, so the
sampled 2.3.6 run came out slower (122.8 s against 109.2 s user). The cost of what only the current code does on 2.4,
the expression type resolvers PHPStan asks about every expression (5–7 % of a cold run above), has no 2.3 counterpart
to compare with.

## Profiling with php-spx

- `analyse <dir>` runs workers, so SPX sees only the idle main process. Add `--debug` for a single-process profile, and
  profile one heavy file or a small slice.
- Rank the extension's functions by inclusive time. The hot leaf is usually `NodeTraverser::traverseNode`; its driver
  has a large inclusive and a tiny exclusive time.
- The recurring cost is a whole-file `NodeFinder::findInstanceOf()` traversal per expression. The fix is a per-file
  memo with a safe key; `spl_object_id()` keys are safe only while the nodes are kept alive.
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
segfaulted without them ([Forms traps](forms.md#maintainer-traps)).
