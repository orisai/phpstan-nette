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
