# Coverage gaps

Every uncovered line of `src/` is either tested, deleted, or classified in `tools/coverage/gaps.json` with the reason
no test can execute it.
CI fails on uncovered code that is new and not justified there.

## Running it

- `make coverage [PROFILE=<name>]` runs the whole suite with pcov and writes `var/coverage/executed-<id>.json`.
- `make coverage-check` runs `make coverage` and then the check; `COVERAGE_RUN=0` checks the last run without running
  the tests again.
- `make coverage-gaps [COVERAGE_RUNS="<executed.json> ..."] [BASE=<rev>]` runs the check alone.
- `make coverage-report [DEPENDENTS=<executed.json>,...]` prints the coverage per namespace and writes
  `var/coverage/gaps.json` (every gap with its class), `clover.xml` and `html/`.
- With `DEPENDENTS`, the report also names the gaps the dependent packages' suites execute.
- `make coverage-baseline` rewrites the data file to the gaps of the run: classifications kept, new gaps
  `unclassified`, stale entries dropped.
- `make tests-coverage-tool` runs the tests of the tool.
- `make coverage COVERAGE_TURBOCOV=<path to turbocov.so>` records with turbocov instead of pcov.

## What a failure means

- `Uncovered new code at <file>:<lines> (<key>)`: write a test that executes it, or delete it when nothing can reach it.
- Only code no test can execute may be classified instead: add
  `{"key": "<key>", "class": "defensive|unreachable-in-tests|version-gated-uncovered", "reason": "<why>"}`.
- `missing-test` and `dead` are never accepted for new code.
- `... no longer an uncovered gap`: remove the entry.
- When a change only moved a gap, give its classification to the new key the same run reports.
- `... which only the baseline of the existing gaps may hold`: the entry is new in a baseline class; test or delete the
  code instead.
- `... covered on <profiles>`: add the `covered-on` entry the message gives, so the check of the primary profile alone
  accepts the gap.

## Classes

| class | accepted | meaning |
| --- | --- | --- |
| `defensive` | with a reason | a guard against external input: IO failure, malformed data, PHPStan internals |
| `unreachable-in-tests` | with a reason | real code no test can execute for a structural reason |
| `version-gated-uncovered` | with a reason | code that runs only on a version no profile installs |
| `covered-on` | while true | uncovered on the primary profile, covered on the listed profiles |
| `missing-test` | baseline only | testable code a test is owed for |
| `dead` | baseline only | unreachable code to delete |
| `unclassified` | baseline only | an existing gap not classified yet |

- An entry may carry `effort` (S, M, L) and `priority` (1 certainty and soundness, 2 behaviour, 3 diagnostics).
- `at` is the gap's position, informative only.
- An entry with `"nondeterministic": "<why>"` is exempt from the stale check: a gap some runs cover and others not.

## The check

- A gap is a maximal run of uncovered executable lines of one method (closures belong to their method).
- A gap's key is `<Class>::<method>#<hash>`, the hash of the method's name and the code of the gap's lines.
- Comments, whitespace and lines elsewhere in the file do not change a key; an edit of the gap's code does.
- A second identical gap of one method gets `~2`.
- The check fails on an uncovered gap without an entry.
- The check fails on a `missing-test`, `dead` or `unclassified` entry that the base revision's data file does not hold in
  one of those classes: the baseline only shrinks.
- The base is the pull request's base, the previous head on a push to `v1.x`, otherwise the merge base with
  `origin/v1.x`.
- The check fails on an entry no gap matches, on an unknown class and on a justified entry without a reason.
- Whether code is new is decided from the coverage of the same run; no coverage is stored between runs.

## Profiles

- Version-gated code runs only on its profile, so CI merges the coverage of every profile listed in
  `tools/coverage/config.json` before calling anything uncovered.
- The listed profiles are the fewest whose merge executes every line all profiles execute; the other test jobs run
  `make tests`.
- A profile goes back on the list when it alone executes a line, which a merge of every profile shows.
- Each coverage job uploads its `executed-<id>.json`; the job `Coverage gaps` checks their merge.
- Locally only the primary profile runs, and `covered-on` entries stand for the other profiles.
- With the primary profile alone, the check reports stale entries only of methods with no uncovered line left.

## How it records

- `tools/coverage/ini.php` writes an ini that enables pcov for `src/` and the orisai PHPStan packages in vendor
  directories and prepends `tools/coverage/prepend.php`.
- `make coverage` runs the tests through `tools/tests/run.php` as `make tests` does, with `COVERAGE_INI_DIR` naming
  that ini's directory: the run adds it to `PHP_INI_SCAN_DIR`, which every child process inherits.
- A coverage run stops PHPStan's restart even without the turbo extension, as the restarted process would not record.
- A coverage run shares no OPcache file cache: OPcache's optimizer drops and moves the lines pcov records.
- The PHPStan test containers of coverage runs are kept like those of `make tests`, under keys of their own, as the
  environment differs.
- `prepend.php` records in every process where `COVERAGE_PARTS_DIR` names a directory: PHPUnit's workers, spawned
  PHPStan processes, their workers, the core's `SpawnedRunner` subprocesses and fixture scripts.
- Each process writes one part, `<pid>-<random>.part`, from a shutdown function registered before any other code runs.
- A process that ends without running shutdown functions records nothing: `SIGKILL` (the core's `ForkedRunner`
  workers), a process started with `-n` or with a cleared environment.
- `tools/coverage/collect.php` unites the parts of a run and fails on an unreadable part or when no PHPStan process
  recorded a line.
- PHPUnit's own coverage driver is not used, as it clears pcov's data between tests.
- The executable lines are php-code-coverage's.
- A line is covered when its statement ran: a line of the statement outside its nested statements executed.
- A function, `case`, `catch`, `finally` and `else` is covered when any of its lines executed.
- A function with an empty body has no executable line.
- With these rules pcov and turbocov give the same answer.
- turbocov refuses an OPcache with the optimizer on, which PHPStan's workers and `SpawnedRunner` subprocesses enable, so
  those processes fail under it.

## The tool

- `tools/coverage/` is the same in orisai/phpstan-trace, orisai/phpstan-nette and orisai/phpstan-spaghetti, except
  `config.json` and `gaps.json`; a change goes to all three.
- It needs PHP, pcov or turbocov, php-code-coverage and php-parser.
