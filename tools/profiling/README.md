# Profiling scripts

The scripts behind [the profile of 2026-11-27](../../docs/internals/profile-2026-11-27.md). They are not part of any
gate, static analysis or coding standard run.

- `generate.php <out dir> <lib dir> [presenters] [formControls] [grids] [scripts] [models]` writes a Nette application
  shaped like the reference consumer (proportions, not code; `mt_srand(42)`, so the same sizes give the same app) with
  its `phpstan.neon` and a compiled DI container; `vendor` is a symlink to `<lib dir>/vendor`. The profiled size is
  `120 200 60 120 2000` (2,795 PHP files, 622 templates; since 2026-11-27 also `max(2, formControls / 10)` controls
  whose form a factory service in a private property of an abstract base creates, `Coop*Control`, 2,836 PHP files and
  642 templates; since 2026-11-28 also a vendor-like data grid in `lib/datagrid` (scanned, outside the analysed paths)
  building its inner form in branches and loops, and `max(2, grids / 2)` controls registering twelve columns on it and
  reading its form in a local, `DataGrid*Control`, 2,869 PHP files; since 2026-11-28, second, also `max(2, scripts / 4)`
  legacy scripts including a bootstrap that defines the DI container, reading a form a control's method builds, the
  control from a generated factory the container gives, `scripts/service*.php` and `Edit*Control`, 2,960 PHP files).
- `run.sh <app dir> <out prefix> <plain|tp|tpc|sample|spx> [phpstan args]` runs `phpstan analyse --debug` in one
  process with the settings PHPStan's restart applies (OPcache, turbo extension, `PHPSTAN_RESTART=manual`,
  `zend.assertions=-1`) and writes wall time, CPU, peak memory and the load before and after to `<out prefix>.meta`.
  `DEBUG=` (empty) runs without `--debug`, which a warm run needs (debug mode never uses the result cache); pass
  `--memory-limit`, parallel settings or `-c` through the arguments.
- `sampler.php` (mode `sample`, loaded as `--autoload-file`) is a sampling profiler: a forked child sends SIGPROF
  every `SAMPLER_US` microseconds and the handler attributes a `debug_backtrace()`; `smp.neon` registers its
  `SamplerFileRule` (from the patch). `smpreport.php` prints the attribution.
- `instrumentation-lean.patch` (modes `tp`/`tpc`, `TPC=1` for counters) adds counters to a copy of the library:
  traces per domain and subject, body entries, memo keys, summary builds, store hits and misses. Apply it to a
  snapshot, never to the working tree; `tpreport.php` and `memoreport.php` print its output.
- `instrument.php` adds region timing to methods of a snapshot (counts only, +43 % overhead); `store-stats.php` and
  `store-detail.php` summarise the stores under the app's `tmpDir`.

Measure on a snapshot of the library (`git worktree` is not needed: `git archive <commit> | tar -x -C <dir>` plus a
`vendor` symlink), state the load (`uptime`), and compare variants interleaved A, B, A, B, as
[performance.md](../../docs/internals/performance.md) describes.
