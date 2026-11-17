Maintainer documentation; the user-facing guide is ../README.md.

# Performance and debugging

How to measure and profile the extensions without fooling yourself, and how to debug a crash. The benchmarks are
described in the [library-wide notes](README.md#benchmarks).

## Measuring

- Measure cold. A warm result cache skips the code under test, so a warm ratio is trivially 1. Before every timed
  pass clear PHPStan's result cache (`clear-result-cache -c <config>`, failing loudly when it fails), and with Forms
  involved also `%tmpDir%/form-shape-cache`. Take the median of three.
- Prove the spawn is real: a wall time well above 0.4 s and output that differs between the compared runs. A config
  including phpstan-nette twice ("included multiple times") exits in about 0.35 s without analysing anything.
- Absolute cold numbers swing with host load (one baseline measured 173, 221 and 231 s on different days). Trust only
  back-to-back A/B runs on the same machine.
- The first cold run after any edit under `src/Forms/`, `src/Component/Attachment/` or `src/Component/Shape/` is
  slower, deterministically: `FormsCodeVersion` rotates the shape store and thousands of entries are recomputed (about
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

## The class-wide walk beside the path trace

Latte's class-wide walk (`PhpRenderWalk::walkMethod()`) still runs beside the path trace for the facts only it
produces ([tracing](tracing.md#known-limitations)). Taking the class-wide variables, filters, functions, their openings
and the render sites from the trace removed their extraction from the walk, not the walk: it still visits every body
it visited (in one process over the `App`, `Fleet` and `LatteForms` fixture corpora, 449 bodies walked 501 times
before, the same bodies 1.12 times each after, at most 7 for an ancestor body), and cold wall time did not move
measurably. Measured cold with `--debug`, PHP 8.4 with OPcache, load average below 1.1, A (before) and B (after)
interleaved, 5 runs each, median and range; findings byte-identical:

| corpus | wall ms A | wall ms B |
|---|---:|---:|
| F: Forms `DumpType` | 5047 (4821–5334) | 4930 (4477–5409) |
| L: Latte `App` + `Fleet` | 3078 (3031–3234) | 3152 (3093–3452) |
| LF: `LatteForms` | 2681 (2531–2725) | 2593 (2566–2739) |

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
