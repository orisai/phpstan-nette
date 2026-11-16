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
- The first cold run after any edit under `src/Forms/` or `src/Component/Attachment/` is slower, deterministically:
  `FormsCodeVersion` rotates the shape store and thousands of entries are recomputed (about 25 s and 4854 entries
  against a steady 325 on a large application). Take the second run, or clear the shape store on both sides.
- A single-file run reports phantom errors a whole-project run does not (another analysed set, another store). Use
  single files for timing only, never as a correctness gate.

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
