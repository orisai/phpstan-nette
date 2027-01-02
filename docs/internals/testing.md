Maintainer documentation; the user-facing guide is ../README.md.

# Testing

How to write tests that do not lie, how the suite is laid out and run, and the gates a change passes. What every
change must come with is in [principles](principles.md#acceptance).

## Fixtures

- A new positive resolution has a fixture asserting the resolved type (`assertType()`/`dumpType()`, or
  `assertComponent()`/`dumpComponent()` for shapes) and an example in the user guide.
- A deliberate bail-out has a fixture asserting that `IComponent`, `mixed` or `*ERROR*` stays.
- A soundness fix comes with invalid code the analysis must still report: a wrong `@var` still reports
  `varTag.type`, a genuinely absent field still reports that it does not exist.
- A behaviour change of an existing fixture updates its expectation; the fixture is not deleted and recreated.
- A mechanism with no effect on an application yet (latent infrastructure) has fixtures too; they are what it ships.

## Shape snapshots

A test asserting a form or component shape compares the whole rendered block (`assertComponent($x, <<<'OUTPUT' …
OUTPUT)`, `describe()`, `ShapeSnapshotAssertions`), as the `MatrixAssert` fixtures do: a piecemeal probe of one member
misses the members nobody probed and a shape resolving open where it should be closed.

- Write the heredoc empty first, fill it from the real analysis output, then prove it by mutation: revert the source
  change and see the assertion fail.
- When migrating a piecemeal test, a full shape that differs from what the probes implied is a finding to decide, not
  output to paste.
- The renderer shows members, control classes, value types, `?` markers and open or closed. It does not show which
  `UnknownReason` applies, nor the name axis of `UnknownInfo`, so a reason assertion may sit beside a snapshot, with a
  comment saying why.

## PHPStan test harnesses

- Collectors never run in `TypeInferenceTestCase`: `assertType()`/`dumpType()` there exercise expression type resolvers
  only. Anything backed by a collector or the aggregate stage needs a spawned `phpstan analyse` (parsing `Dumped type:`
  and the raw errors) or a `RuleTestCase` analysing the whole set.
- In `TypeInferenceTestCase`, `%currentWorkingDirectory%` resolves inside phpstan.phar, so test configs use
  `expandRelativePaths` with relative paths. The library's `extension.neon` is not loaded automatically; include it.
- Some PHPStan interfaces exist only inside the phar. Check them through
  `require 'phar://…/phpstan.phar/vendor/autoload.php'`; `interface_exists()` or searching the phar gives false
  negatives.
- `RuleTestCase` sets `reportUnmatchedIgnoredErrors` to `true`, so an inline `@phpstan-ignore` in an analysed fixture
  breaks the test; use path-scoped ignores. It names anonymous classes `AnonymousClass<hash>`, while real runs use
  `Parent@anonymous/file:line`. Its container loads the extension's services only when the test config includes them.
- A test process analyses a file several times with one container (a subclass's test runs the parent's too, paratest
  runs test classes sharing a configuration in one process). What a collector or rule sends once per file is kept per
  analysis of the file (`TypedAddSites::expect()` resets it), never per process: a per-process memo leaves the second
  analysis to a fallback (`ComponentExistenceResolvedTest`).
- The services a test process keeps across its tests are the ones a worker keeps across its files, so a decision that
  depends on the tests run before depends on the files a worker analysed before. A trace's decisions read only the path
  state, the frame, the hooks made per trace, configuration and reflection, never a static; a process-wide memo keys
  by every input (`AttachmentTracer::$traces`: class, file, position, project type). `AttachmentOrderSpawnTest` pins
  the attachment trace in both file orders, one process and workers, cold and warm.
- An analysis of a few files does not show what a project's size changes: PHPStan's AST cache keeps 256 files, so only
  a larger set evicts a tree somebody still uses. A test of order or of workers sets `cache.nodesByStringCountMax` to 1,
  as `WorkerAndOrderParitySpawnTest` does: every finding, dumped type and typed read of the fixtures, in one process
  and by workers starting with other files, over no stores and over those of an earlier run. `Toolkit\SplitRuns` runs
  any set of files so: a seed decides which worker gets a file and in which order.
  `InferenceDynamicFormSnapshotTest` pins one evicted file with no worker involved.
- The fix pipeline deduplicates fixes of one node by their printed hash, so an "attach once" invariant cannot be
  tested through `fix()`.
- Type extensions never receive first-class-callable nodes: the scope short-circuits them to a `Closure` type. Pin
  first-class-callable handling with hand-built nodes (`new MethodCall(…, [new VariadicPlaceholder()])`).
- `fix()` and single-file analysis never reach trait method bodies, and inside a trait
  `Scope::isDeclareStrictTypes()` reports the using class's file while PHP's runtime follows the trait's own file
  (an upstream bug). Pin trait-body behaviour with `analyse([traitFile, classFile])`.
- Spawned analyses need a `tmpDir` per process (`IsolatedPhpstanConfig`), or paratest flakes. Repeated spawns over the
  same tree share a result cache and contaminate spawn-based invalidation tests; a clean re-run decides.
- A batched dump harness (`BatchedDumpTypeTestCase`, one PHPStan process for many fixtures) fails entirely on one parse
  error. Fixtures sharing a namespace keep their top-level type names unique, or they leak into each other through the
  shape store.
- A fixture inside the analysed paths cannot prove vendor behaviour: its base class is analysed. Only a spawn over a
  real target or a `ScratchProject` with the class outside the paths proves the vendor arm.
- A spawned analysis writes its scratch files under `TempDirectory::inProject()`, never under `tests/`: PHPStan hashes
  the files of the Composer autoload paths in every spawn, so a probe written and deleted there aborts the analyses
  running meanwhile. A probe class the analysis loads at runtime comes with its own autoloader as a bootstrap file
  (`TemplateTypeCustomsInvalidationTest`).
- The supported PHPStan releases may differ in behaviour a test pins (an exact re-analysed set, a phar service
  definition). Such an expectation branches on `InstalledVersionsGuard::satisfies('phpstan/phpstan', '>=X')` and
  states both answers, so the `lowest` profile keeps checking the old one. The constraints allow no PHPStan minor past
  the checked one ([supported-versions.md](supported-versions.md)), but PHPStan changes behaviour in patch releases too,
  which install: such a change fails the suite like any upstream change, and `make tests-releases` names the unreviewed
  release.
- At level 8 with bleeding edge, an `object{count: int}` PHPDoc shape is read-only (`assign.propertyReadOnly`); use
  `stdClass` for a mutable holder in tests.
- PHPStan adds error identifiers to its raw output when it detects an AI coding tool (`CLAUDECODE`, `AI_AGENT` or
  another variable of `PHPStan\Internal\AgentDetector`), and the snapshot tests (`tests/Integration/Latte/Integration/expected/`)
  compare raw output. `tests/bootstrap.php` unsets those variables, so the tests and their spawns run alike
  everywhere.

PHPStan behaviour outside the harnesses is in [phpstan-workarounds.md](phpstan-workarounds.md#phpstan-engine-behaviour).

## Test layout

- `tests/Unit/<Area>/` and `tests/Integration/<Area>/`, one directory per area of `src/`.
- Fixtures are colocated in a `Fixtures/` directory next to the tests using them, and every such directory is listed in
  `excludePaths` of `tools/phpstan.common.neon`.
- Test code that needs Latte 3 (or nette/application 3.3) at class-load time lives in a `Latte3/` directory
  (`tests/**/Latte3/`), test code built on Latte-2-only symbols (`Latte\Parser`, `Latte\MacroTokens`,
  `Latte\Macros\*`, …) in a `Latte2/` directory. Each config scans the other line's directories but does not analyse
  them ([static analysis](#static-analysis)); callers reach them only behind an `InstalledVersionsGuard` check.
- A test which loads `src/Latte/Version/Latte3/` without Latte 3 installed (the adapter factory tests construct the
  Latte 3 adapter by class name) requires PHP 8 (`@requires PHP >= 8.0`): those sources need not parse on PHP 7.4.
- `tests/Doubles/` holds only doubles shared across areas (the `AppForm`/`FormContainer` family the Forms and bridge
  tests build on); `tests/Fixtures/<Area>/` holds shared fixture configs.
- `tests/Toolkit/` is the shared harness: `AnalysisRun`, `InvalidationScenario`, `ScratchProject`,
  `IsolatedPhpstanConfig`, `LattePhpstanConfig`, `FormShapeTestCase`, `ShapeSnapshotAssertions`, `TestGuard`,
  `TempDirectory`.
- The vendor-drift tests (`VendorCatalogFreshnessTest`, `ComponentModelApiFreshnessTest`, the Latte parity probes under
  `tests/Integration/Latte/Parity/`) are ordinary tests: run the suite against the newest allowed dependencies to catch
  an upstream change.
- `tests/Releases/` is left out of the suite (`tools/phpunit.xml`): it fails on a release
  newer than the newest one checked, not on a fault of the change. `make tests-releases [PROFILE=<name>]` runs it, and
  so does the `Newest releases` workflow on every push and on Mondays, which no status check requires; no gate runs
  it.

## Dependency profiles

The primary set is the newest one `composer.json` allows: `make update` (a plain `composer update`) installs it into
`vendor/`; the CI `coding-standard`, `static-analysis` and `tests` jobs install it the same way. The other supported
sets are profiles in `tools/profiles/<name>.json`, each a set of constraint overrides (`require`, `require-dev`),
Composer update flags (`update-flags`), ignored platform requirements (`ignore-platform-req`), ignored security
advisories (`audit-ignore`, [supported-versions.md](supported-versions.md#versions)), a PHP ceiling
(`php-ceiling`) and the PHPUnit suite its tests are limited to (`testsuite`). Each profile runs in CI on its highest
compatible PHP:

| Profile          | Installs                                                                   | component-model | dead-code-detector | PHP (CI) |
|------------------|----------------------------------------------------------------------------|-----------------|--------------------|----------|
| (primary)        | Latte 3.1, nette/application and nette/forms 3.3, nette/caching 4.0        | 4.0             | 1.x                | 8.3, 8.4 |
| `lowest`         | the lowest dependencies (`--prefer-lowest --prefer-stable`)                | 3.0             | 0.15               | 7.4      |
| `php74`          | the newest set PHP 7.4 resolves: Latte 2.11, nette 3.1, the newest PHPStan | 3.0             | 0.15               | 7.4      |
| `latte2`         | Latte 2.11, nette/application and nette/forms 3.1, forms-replicator 2      | 3.0             | 1.x                | 8.3      |
| `latte2-nette32` | Latte 2.11, nette/application 3.2, nette/forms 3.2                         | 3.2             | 1.x                | 8.3      |
| `latte30`        | Latte 3.0, nette/application 3.2, nette/forms 3.2                          | 3.2             | 1.x                | 8.4      |
| `latte31-lowest` | Latte 3.1.4 (the lowest of the line), nette/application and forms 3.3.0    | 4.0             | 1.x                | 8.4      |
| `php-next`       | the primary set on the PHPs above orisai/coding-standard's 8.4 ceiling     | 4.0             | 1.x                | 8.5, 8.6 |
| `default-8.3`    | the primary set resolved on PHP 8.3, for the coverage record only          | 4.0             | 1.x                | 8.3      |

- nette/component-model 4 needs nette/application and nette/forms 3.3 and PHP 8.3, so only the primary set and
  `latte31-lowest` install it; shipmonk/dead-code-detector 1.x needs PHP 8.1, so `lowest` and `php74` keep 0.15. Code which differs between the
  component-model majors reads the installed declaration (`ComponentModelAccessDynamicReturnTypeExtension`);
  `DicUsageProvider` uses only API both detector majors share.
- `latte31-lowest` pins Latte by `update-flags` (`--with=latte/latte:3.1.4`), as a profile's constraint is always
  `~<line>.<patch>`; the later releases of nette/application and nette/forms 3.3 refuse that Latte, so Composer picks
  3.3.0. A release generating other code than the newest of its line has its snapshots in `latte<release>/` beside
  those of the line, only the files that differ.
- Latte 3.0 with nette/application and nette/forms 3.1 is allowed by the guard but not covered by CI.
- `lowest` resolves the floors `composer.json` declares, which are the lowest versions the suite passes on: raise a
  floor rather than let the `lowest` suite fail. The `nikic/php-parser` floor (require-dev) follows the php-parser the
  lowest PHPStan phar bundles, as PHPUnit loads the vendor copy first.
- The floors of the development tools (PHPUnit, paratest, the coding standard, phpat, the PHPStan extensions that
  analyse this repository, the Composer plugins) follow the newest version every profile's PHP installs, as a tool's
  floor promises nothing to users; the supported libraries keep their real floors.
- The primary set, `latte2-nette32`, `latte30` and `latte31-lowest` install kdyby/forms-replicator 3.
- ublaboo/datagrid 7 needs nette/application 3.2 and PHP 8.1, so `lowest`, `php74` and `latte2` install 6.10, the
  other sets 7.
- The Latte 2 sets cap at PHP 8.3 (Latte 2.11.7, nette/forms 3.1.15 and nette/utils 3.2 do): their `php-ceiling` is
  8.3, and `tools/profile.php --flags` adds `--ignore-platform-req=php` only when the running PHP is above it, so they
  install on PHP 8.4 locally while CI on 8.3 resolves what Composer would really install there.
- `make profile PROFILE=<name>` writes the git-ignored `composer.<name>.json` (`tools/profile.php`) and runs
  `composer update` into `vendor-<name>/`; every other target takes the same `PROFILE=` and runs against that vendor
  directory (`COMPOSER` and `COMPOSER_VENDOR_DIR` set).
- `tests/autoload.php` stops a PHPUnit started from a `vendor-<profile>/` directory without `COMPOSER_VENDOR_DIR`,
  which would otherwise load `vendor/`, and `ScratchProject` hands spawned analyses the profile's
  `composer.<profile>.json` (`VendorDirectory::composerFile()`), so PHPStan reflects vendor classes from the profile's
  vendor directory.

### What each profile runs

Version profiles run the version-relevant tests; the full suite runs on the newest versions. A profile that exists for
an older line or release of one dependency (`latte2`, `latte2-nette32`, `latte30`, `latte31-lowest`) names the suite
`versions` of `tools/phpunit.xml`; the primary set, `lowest`, `php74` and `php-next` run everything. In the suite are:

- the tests of the code that reads the installed version or its generated code: templates (compilation,
  post-processing, bridge, snapshots, corpus), their forms, components and links, links and the configuration guard;
- the parity and freshness tests comparing a model with the installed nette packages;
- every other test which reads an installed version or carries a version group (`VersionSuiteTest` fails on one
  missing in the suite), and those asserting findings in templates.

A test of another area whose outcome depends on an installed version belongs to the suite: add its file.
`make tests PROFILE=<name>` runs the suite, `ARGS=<path>` that path whatever its suite, `ARGS=--testsuite=all`
everything.

Version groups gate tests at runtime (`VersionGroupGate`, `InstalledVersionsGuard::GROUPS`): `latte2`, `latte3`,
`latte30`, `latte31`, `nette32`, `nette33`, `componentModel3`, `componentModel4`. A test carrying a group is skipped,
visibly, when the installed versions do not match it, so each suite runs everything its versions support; a test
exercising the Latte 2 path carries `@group latte2`. An unknown group name throws.

## Windows and line endings

CI runs the tests of the group `windows` on Windows, with the newest versions: one small application
(`PortabilitySpawnTest`) with a presenter, a layout, includes, a control, a form and links, analysed cold, warm, after an
edit and in the editor mode. The same application runs on Linux, and with CRLF line endings on both.

- A path PHPStan gives has backslashes on Windows, one the analysed code builds has both separators. Compare, shorten and
  store paths through the core's `Support\FilePaths`; only paths that both come from `realpath()` may be compared with
  `DIRECTORY_SEPARATOR`.
- Latte turns CRLF into LF before it reads a template, so its offsets count in the changed source: Latte 3's adapter
  cuts words out of `SourceText::normalized()`, never out of the file. `LineEndingsTest` compiles every facts fixture
  with both endings.

## Static analysis

PHPStan analyses for one fixed PHP version per config, the highest the analysed set supports, so it sees every feature
the code and the vendor it calls use; PHP 7.4 compatibility is covered by `make lint` and the `lowest` tests, not by
PHPStan, and `make phpstan PROFILE=lowest` refuses to run.

- `tools/phpstan.neon` (primary, `phpVersion` 8.4, `make phpstan` and `make phpstan PROFILE=latte30`) analyses
  `src tests tools/corpus` and the smoke scripts against Latte 3. It excludes from analysis (still scanned)
  `src/Latte/Version/Latte2/` and the `tests/**/Latte2/` directories. Everything built on Latte 2 internals lives in
  `src/Latte/Version/Latte2/`; what both lines share (`BlockBodyTracker`, `PairedTags`) stays outside it and is
  analysed by both configs.
- `tools/phpstan.latte2.neon` (`phpVersion` 8.3, `make phpstan PROFILE=latte2|latte2-nette32|php74`; CI analyses
  `latte2` and `latte2-nette32` only) analyses the same paths against Latte 2 and excludes `src/Latte/Version/Latte3/`
  and the `tests/**/Latte3/` directories.
- Both analyse the benchmarks and Tally's scripts (`tools/tally/tally.php`, `accept.php`, `compare.php`) and scan
  Tally's sources in `tools/tally/vendor` (`scanDirectories`), so `make update-tally` must have run in every profile;
  CI's profile jobs run it next to `make profile`.
- Both include `tools/phpstan.common.neon` (level, excluded fixtures, shared ignores, the [architecture
  rules](#architecture-rules)) and their own baseline (`phpstan.baseline.neon`, `phpstan.latte2.baseline.neon`;
  `make phpstan-baseline [PROFILE=…]` writes the matching one). A finding only one set of a config reports (a
  deprecation only nette/forms 3.3 declares) is an ignore with `reportUnmatched: false` in the config, not a baseline
  entry. The `(string) substr()` casts PHP 7.4 needs are ignored per file with a count.
- The `tmpDir` and the result cache are kept per vendor directory (`var/tools/PHPStan/<vendor-dir>/`, set by
  `tools/phpstan.cache.php` from `COMPOSER_VENDOR_DIR`, `vendor` without it), so the sets do not evict each other:
  shipmonk/dead-code-detector 1.x keeps its usage data in `<tmpDir>/dcd/` and deletes the files a run did not read, so
  a shared `tmpDir` breaks the next warm run of every other set.

CI runs cs, phpstan and the tests on the primary set, phpstan on `latte2`, `latte2-nette32` and `latte30`, the tests on
every profile ([limited](#what-each-profile-runs) on the version profiles; `php74` is the one profile running the newest PHPStan on PHP 7.4, where
`MetaPhaseStubReflectionSpawnTest` pins the runtime-stub guard; elsewhere it skips visibly), the corpus gate per profile
([latte-versions.md](latte-versions.md)) and `make lint`.

## PHP 7.4 syntax

`src/` must parse on PHP 7.4, except `src/Latte/Version/Latte3/`, which is loaded only with Latte 3 installed and so
only on PHP 8. PHPStan and phpcs accept PHP 8 syntax which is a fatal error on 7.4, so `make lint` runs `php -l` over
the rest of `src/` with `LINT_PHP` (default `php7.4`; the CI `lint` job runs it on PHP 7.4, 8.5 and 8.6). Test code runs
on PHP 7.4 in the `lowest` suite, which is what catches a test loading PHP 8-only code there.

## Test runs

Run a single test class through make, `make tests ARGS=tests/Unit/Toolkit/ScratchProjectVendorTest.php`, with
`PROFILE=<name>` for a profile. By hand, per profile:

```
make update PRE_PHP="php8.4"
make PRE_PHP="XDEBUG_MODE=off php8.4" cs
make PRE_PHP="XDEBUG_MODE=off php8.4" phpstan
make lint LINT_PHP=php7.4
make PRE_PHP="XDEBUG_MODE=off php8.4" tests

make profile PROFILE=lowest PRE_PHP="php7.4"
make tests PROFILE=lowest PRE_PHP="XDEBUG_MODE=off php7.4"
make profile PROFILE=php74 PRE_PHP="php7.4"
make tests PROFILE=php74 PRE_PHP="XDEBUG_MODE=off php7.4"

make profile PROFILE=latte2 PRE_PHP="php8.4"
make phpstan PROFILE=latte2 PRE_PHP="XDEBUG_MODE=off php8.4"
make tests PROFILE=latte2 PRE_PHP="XDEBUG_MODE=off php8.4"

make corpus-harvest PROFILE=latte2 PRE_PHP="php8.4"
make corpus-manifest PROFILE=latte2 PRE_PHP="XDEBUG_MODE=off php8.4"
make smoke-app APP=<dir> PRE_PHP="XDEBUG_MODE=off php8.4"
```

The primary set, `latte30` and `latte31-lowest` run on PHP 8.4, `lowest` and `php74` on PHP 7.4, the Latte 2 profiles on PHP 8.3 or on
8.4 with the php platform requirement ignored, `php-next` on 8.5.

Most of a run's time is the start of the spawned PHPStan processes: loading the phar, compiling the container, reading
the result cache. `make tests` (`tools/tests/run.php`) cuts it with an ini it writes into the directory of the run,
passed through `PHP_INI_SCAN_DIR` to every process of the run:

- an OPcache file cache shared by all of them (`opcache.file_cache_only`, timestamps validated, so a scratch file a
  test rewrites is compiled again), which PHPStan's restart leaves alone;
- where PHPStan ships one for the running PHP, its turbo extension and `phpstan.restarted=1`: PHPStan then neither
  restarts nor sets up an OPcache of its own per process. PHP 7.4 has no turbo extension, so the `php74` and `lowest`
  profiles run without it.

A process started with `pcntl_fork` disabled (`InvalidationScenario::spawnWorkers()`) must stay out of the file cache:
scripts compiled where the function exists crash it.

Wall-clock assertions get close to their budget under coverage at `-p$(nproc)` on a large machine
(`RenderContextTracerTest`'s 10 s at 32 workers); `LOGICAL_CORES=16` keeps the full run green.

## Temporary files

- A test creates temporary paths only through `Toolkit\TempDirectory`: `path()` under the system temp directory,
  `inProject()` under the project root, for a spawned analysis (a template outside the working directory is refused). Both
  are removed when the process that asked for them ends, not by a forked child of it.
- `make tests` points the temp directory of every process of the run (`sys_temp_dir`, `TMPDIR`) into the directory
  of the run, removed when the run ends, and fails when anything but PHPStan's own directories is left there.
- A failed run keeps its complete output as plain text in `var/tests/failed/<UTC time>-<pid>.log`, named by its last
  line; read the failure there instead of running the tests again. The ten newest logs are kept, a passing run leaves
  none.
- PHPStan keys a test container by its `tmpDir` and the whole environment. The run therefore passes
  `--no-test-tokens` to paratest (its tokens differ per worker and run), and one run per checkout at a time gets the
  fixed directory `var/tests/run`, whose compiled containers are kept in `var/tests/containers` (emptied past 1000
  files); a concurrent run of the same checkout gets a random `var/tests/run-*` and compiles its own.
- A configuration file a test container includes has a fixed path (`var/tests/<name>.neon`), or every run compiles
  the container again.
- A run first removes this repository's leftovers older than six hours: `var/tests/run-*` and the `TempDirectory`
  roots of direct PHPUnit runs.

## Coverage

Every uncovered line of `src/` is tested, deleted, marked untestable at the code, or in the backlog
`tools/coverage/gaps.json`, which only shrinks.

### The weekly run

`.github/workflows/coverage.yaml` runs on Thursdays on `v1.x` and on demand (`workflow_dispatch`, also on another
branch): it records the coverage of each profile, checks their merge against the backlog, uploads the clover report to
Coveralls and lists the result in the run's summary, the uncovered code by file and method. The backlog is held to the
commit of the last green run on `v1.x`. Pushes and pull requests run no coverage.

When it is red:

- **A recording job failed**: a new release of a dependency broke a profile. The job names the profile; it installs
  the newest versions its PHP allows, so compare the versions its `Composer` step lists with the last green run's and
  with [supported-versions.md](supported-versions.md), and reproduce with `make profile PROFILE=<name>` and
  `make tests PROFILE=<name>`. Add the support where the library models that package's version: the
  [version seam](latte-versions.md) for Latte, the per-version tables of the modelled packages for the others, with a
  test; then the new release in `supported-versions.md`.
- **The check failed**: the summary lists the uncovered code by file and method. Write the test that executes it;
  delete the code when nothing can reach it, with the proof (no caller, no registration, no extension interface, no
  reflection; for a guard, why the excluded input cannot arrive); or mark it untestable with the reason. A stale entry
  is removed.

### Untestable code

Code no test can execute (a guard of an IO failure, of a corrupt cache, of malformed external data, of PHPStan's
internals; code only a spawned process with `zend.assertions` off runs; code whose coverage depends on how PHPStan
splits files between workers) is marked where it is, with the reason in a few words on the same comment:

- `return null; // @codeCoverageIgnore <reason>` ignores the line the comment ends.
- `// @codeCoverageIgnoreStart <reason>` … `// @codeCoverageIgnoreEnd` ignores the lines from the one to the other.
- `@codeCoverageIgnore <reason>` in the doc comment of a function, method, class or trait ignores all of it.
- A mark without a reason fails the check.
- The gap tool, the clover report and Coveralls count the same lines: the executable lines without the marked ones.
  The tool reads every form itself and writes the reports from its own lines: php-code-coverage reads the line forms
  only without a reason, and after a `// @codeCoverageIgnoreEnd` whose `Start` it did not recognise it ignores
  everything up to the file's next `End`.

### Running it

- `make coverage [PROFILE=<name>]` runs the whole suite with pcov and writes `var/coverage/executed-<id>.json`;
  `make coverage ARGS=<test>` runs a part of it. `COVERAGE_TURBOCOV=<path to turbocov.so>` records with turbocov
  instead of pcov.
- `make coverage-check` runs `make coverage` on every profile of `tools/coverage/config.json` and then the check;
  `COVERAGE_RUN=0` checks the last runs without running the tests again. Each profile needs `make profile` and pcov
  for its PHP; the profile `default-8.3` is the primary dependencies resolved on PHP 8.3.
- `make coverage-gaps [COVERAGE_RUNS="<executed.json> ..."] [BASE=<rev>] [COVERAGE_SUMMARY=<file>]` runs the check
  alone; the summary appends the result as Markdown.
- `make coverage-shrink [BASE=<rev>]` checks in seconds, without coverage data, that the backlog adds no entry and
  weakens no class against the base revision; the `Coverage backlog` job of CI runs it on every push and pull request.
- `make coverage-report [DEPENDENTS=<executed.json>,...]` prints the coverage per namespace and writes
  `var/coverage/gaps.json` (every gap with its class), `clover.xml` and `html/`. With `DEPENDENTS`, the report also
  names the gaps the dependent packages' suites execute.
- `make coverage-baseline` rewrites the backlog to the gaps of the runs: classifications kept, new gaps
  `unclassified`, stale entries dropped.
- `make tests-coverage-tool` runs the tests of the tool.
- `make coverage ARGS=tests/Integration/Latte/Latte3/ArrayAttributeSpawnTest.php` checks the mechanism: the test runs
  no rule in its own process, so only its PHPStan processes (the main one and its forked worker) cover
  `LatteVarTypeExpressionRule::processNode()` past its early returns.

### The backlog

- An entry is `{"key": "<key>", "class": "missing-test|unclassified", "reason": "<the test it is owed>"}`.
- An entry's class changes only to one that says as much of its gap: `unclassified` to `missing-test`. Code no test can
  reach is not listed: delete it, or mark it untestable at the code.
- `at` is the gap's position, informative only; an entry may carry `effort` (S, M, L) and `priority` (1 certainty and
  soundness, 2 behaviour, 3 diagnostics).
- A gap's key is `<Class>::<method>#<hash>`, the hash of the method's name and the code of the gap's lines; comments,
  whitespace and lines elsewhere in the file do not change it, an edit of the gap's code does. A second identical gap
  of one method gets `~2`.
- A gap is a maximal run of uncovered executable lines of one method (closures belong to their method).

### The check

- It merges the coverage of every profile of `tools/coverage/config.json`: version-gated code runs only on its profile.
  The listed profiles are the fewest whose merge executes every line all profiles execute.
- It fails on an uncovered gap the backlog does not hold, on an entry no gap matches, on an entry the base revision's
  backlog does not hold, on an unknown class and on a mark without a reason.
- The base is `BASE`, by default the merge base with `origin/v1.x`.

### How it records

- Most integration tests spawn `phpstan analyse`, so coverage records every PHP process of the tests, not only
  PHPUnit's. `tools/coverage/ini.php` writes an ini that enables pcov for `src/` and the orisai PHPStan packages in
  vendor directories and prepends `tools/coverage/prepend.php`; `make coverage` runs the tests through
  `tools/tests/run.php` with `COVERAGE_INI_DIR` naming that ini's directory, which the run adds to `PHP_INI_SCAN_DIR`.
- A coverage run stops PHPStan's restart even without the turbo extension (`phpstan.restarted=1`), as the restarted
  process would not record. The marker is internal to PHPStan, not an option; if an upgrade drops it, the collection
  fails on PHPStan processes without data.
- A coverage run shares no OPcache file cache: OPcache's optimizer drops and moves the lines pcov records.
- The PHPStan test containers of coverage runs are kept like those of `make tests`, under keys of their own, as the
  environment differs.
- `prepend.php` records in every process where `COVERAGE_PARTS_DIR` names a directory: PHPUnit's workers, spawned
  PHPStan processes, their workers, the core's `SpawnedRunner` subprocesses and fixture scripts. Each process writes one
  part, `<pid>-<random>.part`, from a shutdown function registered before any other code runs; `var/coverage/parts` is
  removed at the start of every run.
- A worker of the core's `ForkedRunner` ends with `SIGKILL`, without shutdown functions; right before the kill it calls
  `orisai_trace_before_forked_exit()` when that function exists, and `prepend.php` defines it to write the worker's
  part. The function is a seam of the test tooling, no API: nothing else defines it, and without it the kill is
  unchanged. Its name is the core's, as the dependents' copies of the tool define the same function.
- A process that ends without running shutdown functions otherwise records nothing: a process killed from outside, one
  started with `-n` or with a cleared environment.
- `tools/coverage/collect.php` unites the parts of a run and fails on an unreadable part or when no PHPStan process
  recorded a line.
- PHPUnit's own coverage driver is not used, as it clears pcov's data between tests.
- The executable lines are php-code-coverage's, read from the sources, never by loading them (which would include the
  other Latte line's classes). A line is covered when its statement ran: a line of the statement outside its nested
  statements executed. A function, `case`, `catch`, `finally` and `else` is covered when any of its lines executed; a
  function with an empty body has no executable line. With these rules pcov and turbocov give the same answer.
- turbocov refuses an OPcache with the optimizer on, which PHPStan's workers and `SpawnedRunner` subprocesses enable,
  so those processes fail under it.

### The tool

`tools/coverage/` is the same in orisai/phpstan-trace, orisai/phpstan-nette and orisai/phpstan-spaghetti, except
`config.json` and `gaps.json`; a change goes to all three. It needs PHP, pcov or turbocov, php-code-coverage and
php-parser.

## Coding standard

`make cs` and `make csf` run phpcs and phpcbf with the ruleset prepared from `tools/phpcs.xml`. Never run them without
`--standard`: they then fall back to PSR's four spaces, rewrite tab indentation and turn indented heredocs and nowdocs
into mixed tabs and spaces, which do not parse.

With the right ruleset, `csf` still corrupts a docblock with a double-quoted phrase wrapped across two prose lines
(Slevomat `DocCommentSpacing`). Remove the quotes. This matters in Forms, where prose docblocks are the local style.

## Architecture rules

`tests/Architecture/LayeringTest.php` and `tests/Architecture/TracingApiTest.php` hold
[phpat](https://github.com/carlosas/phpat) rules (0.11, the line running on PHP 7.4 and PHPStan 2), registered in
`tools/phpstan.common.neon` as services tagged `phpat.test`: `make phpstan` reports a violation like any other error,
in every profile with static analysis. They pin the directions of the [architecture](README.md); each rule's
`because()` states its reason. The tracing core is `OriPhpstan\Trace` (orisai/phpstan-trace); "the core's support" is
`OriPhpstan\Trace\Support`.

- `NetteTracing` depends on no area (`Latte`, `LatteComponent`, `LatteForms`, `Forms`, `Dic`, `DicTracing`,
  `Configuration`, `Support`) and of `Component` reads only the vendor tables (`Component\Model`, `Component\Shape`);
  `Component\Model` depends on nothing of the library but `Component\Shape` and `Support`.
- `Support` depends on no area and on the core only through its support.
- `Dic` depends on no other feature and not on the core (but its support); `DicTracing` joins only `Dic` and
  `NetteTracing`.
- `Forms` outside `Forms\Tracing` depends neither on `Latte`, `LatteForms`, `Dic` nor the core (but its support,
  `Facts`, `Hierarchy` and `VendorBoundary`); `Component` is allowed. `Forms\Tracing` depends neither on Latte nor on the bridges, and
  the rest of `Forms` reads it only through `Forms\Shapes\FormShapes`.
- `Component` depends on no other feature; of it only `Component\Tracing`, the attachment domain, extends the core and
  `NetteTracing` (others: the core's support, `Facts`, `Hierarchy` and `VendorBoundary`). `Component\Tracing\Events`
  and `Component\Adds` read the tree only through its answers (`Component\Tree\ComponentChildren`).
- `Forms` does not reach `Component\Tracing`, and plugs into component types only through their narrowing
  (`Component\Type`, `ChildExistence`, `ChildAdds`, `ClonedChildren`, `PendingJudgement`).
- `Latte` depends neither on `Forms`, `LatteForms` nor `Dic`, and of `Component` only on `Component\Shape`; no `Latte`
  class outside `Latte\Version` and `Latte\Forms` reads the form-macro sites (`Latte\Forms`).
- `LatteForms`, the Latte–Forms bridge, depends neither on `Dic` nor the core (but its support), and of `Latte` and
  `Forms` only on the classes listed as their extension points
  (`testTheBridgeReachesLatteOnlyThroughItsExtensionPoints`, `testTheBridgeReachesFormsOnlyThroughItsExtensionPoints`).
- `LatteComponent`, the component–Latte bridge, joins only Latte and the component model, reads components only
  through their answers and Latte only through its extension points; no other area depends on it.
- The `Configuration` base depends on no area.
- No class outside the core depends on a core class `TracingApiTest` does not list as the core's public API: the
  classes without `@internal` plus the listed exclusions; a new reach is a deliberate addition there.
- No library class depends on `Tests\`.

A new rule is proven to bite by a class adding a forbidden reference in the area, and an allowed direction by a
reference staying silent. A new reach of a bridge into Latte or Forms is a new extension point: add it to the rule's
exclusions deliberately.

## Gates

`make gates` runs every check CI would run on the committed state of the code and records the results;
`make gates-check` says whether a commit has a complete green record, so a review checks the record instead of
running everything again.

```sh
make gates                 # run the gates on HEAD and record them (refuses a dirty working tree)
make gates-check           # is the record of HEAD complete and green? exit 0 only then
make gates-check REV=<rev>
make gates-missing         # run only the gates the record of HEAD lacks, failed or that are stale
make gates SET=local       # only the gates of one set; also gates-missing and gates-check
make gates REUSE=0         # distrust the records and run everything
```

- `make gates` prints one line per gate, `name exit=N duration`, with `(recorded)` for a result the record of the tree
  has and `(reused from <tree>)` for a result taken from another tree. It runs every gate even after one fails and
  exits non-zero if any failed. One call stops starting gates when the next one, by its last recorded duration, would
  end past 540 s (`GATES_BUDGET`) and exits 2; `make gates` again continues where it stopped.
- `make gates-check` prints per gate `ok`, `FAILED (exit N, <log>)`, `MISSING`, `STALE (inputs changed: <what>)` or
  `DIRTY`, and exits 0 only if every gate is `ok` and, for HEAD, the working tree is clean. Before a review run it; on a
  non-zero exit `make gates-missing` runs what it named, then `make gates-check` again.
- A full run takes about 30 minutes: the tests about 3.5 minutes on each PHP 8.4 and 8.5 profile and 5.5–6.5 minutes
  on each PHP 7.4 profile.

### Sets

A gate can be in named sets: `sets <name>...` after its `gate` line in `tools/gates/config.sh`. `SET=<name>`
(`GATES_SET` of `gates.sh`) restricts `make gates`, `make gates-missing` and `make gates-check` to the gates of that
set; an unknown set exits 64. The first line then says `set <name> only (N of M gates)`, so a green check of a set is
never read as a full one; a full `make gates-check` still reports the other gates `MISSING`. A set run adds its gates
to the record of the tree, and a later full run reuses them.

The one set is `local`: `tooling`, `shellcheck`, `cs`, `lint`, `lint-8.5`, `phpstan`, `tests` and `tests-lowest` — the
highest and the lowest dependency sets, about 9 minutes. `make gates SET=local` is the local routine; the other
profiles are verified on CI after a push and run locally only to investigate a failure or when a change is specific to
them (the Latte 2 or 3.0 directories, nette/application 3.1/3.2 behaviour, PHP 7.4 syntax beyond what `lint` covers).

### The gates

In order (`tools/gates/config.sh`), each a `make` target with `LOGICAL_CORES=16`, with the AI coding tool
variables unset (`CLAUDECODE`, `AI_AGENT`):

- `tooling` (`make tests-tooling`, the shell tests of this tooling) and `shellcheck`;
- `cs` on PHP 8.4, `lint` (`php7.4 -l` over `src/`) and `lint-8.5`;
- `phpstan` and `phpstan-<profile>` for `latte2`, `latte2-nette32`, `latte30`, on PHP 8.4;
- `tests` and `tests-<profile>` for `latte2`, `latte2-nette32`, `latte30`, `latte31-lowest` on PHP 8.4, `php74` and
  `lowest` on PHP 7.4, `php-next` on PHP 8.5.

The profiles must be installed (`make profile`). CI runs more: lint and `php-next` on PHP 8.6, the primary tests on PHP
8.3, the Latte 2 profiles' static analysis on PHP 8.3, the [text rules](text-rules.md) and the corpus jobs, which
install the versions the corpus manifests record (`make corpus-install`). Locally the corpus test runs inside `tests`
over the harvested corpus in `var/corpus`. The primary `vendor/` is resolved for PHP 8.4, so its tests on PHP 8.3 end in
hundreds of errors (spawned analyses that cannot run): a local 8.3 gate needs a profile of its own.

### The record

`var/gates/<tree>/`, keyed by `git rev-parse HEAD^{tree}`: a record is valid for exactly that content, whatever commit
carries it. `summary` lists the commits and runs (mode, load, CPUs); `<gate>.rec` holds the command, exit code, start,
end, duration, the inputs hash and the `in=` lines it is computed from; `<gate>.log` the full output. The records of the
last 20 trees are kept.

### Inputs and reuse

Each gate declares what its result depends on (`inputs`, `untracked`, `tool` in `tools/gates/config.sh`): tracked
paths, files Git does not track (the composer files and locks of the profile, `tools/tally/composer.lock` for PHPStan,
the harvested corpus's `manifest-source.json` for the tests) and tool versions (`php -v`, the profile's PHPStan, the
installed orisai/phpstan-trace). The hash is content-addressed, so it does not depend on mtimes.

- `docs/README.md` is an input of every tests gate: `ConfigReferenceCoverageTest` reads its Configuration section and
  checks the configuration reference against `Configuration::schema()`.
- [supported-versions.md](supported-versions.md) is an input of every tests gate: `SupportedVersionsTest` reads its
  version table, and checks it against `composer.json` and the profiles.
- The other user guide pages (`docs/di.md`, `docs/forms.md`, `docs/components.md`, `docs/latte.md`), the rest of
  `docs/internals/` and `CHANGELOG.md` are inputs of no gate.

On a tree without a result for a gate, `make gates` reuses a green, clean result of the same gate with the same inputs
hash from any kept record, so a docs-only commit costs seconds. `STALE` in `make gates-check` means an untracked input
or a tool version changed since the run.

### Cold results

Before each gate it runs, `make gates` deletes `var/tools` (the PHPStan, PHPUnit and PHP_CodeSniffer caches, the test
containers' fixtures), `var/tmp` and `var/tests/containers` (the PHPStan test containers `make tests` keeps), and runs
the gate with `TMPDIR` set to the emptied `var/tmp/gates`, so the test containers start cold. The shared
`/tmp/phpstan-tests` is neither used nor cleared: other checkouts' tests may be using it.

### Dirty trees

`make gates` refuses a working tree with changes or untracked files that are not ignored. With `ALLOW_DIRTY=1` it runs
everything without reuse and marks the results dirty; they are never reused or accepted.

### Porting

`tools/gates/gates.sh` and `tools/gates/tests.sh` are generic and identical to those of orisai/phpstan-spaghetti; only
`tools/gates/config.sh` is this library's.

## Benchmarks

`tests/Benchmark/` holds [Tally](https://github.com/phpstan/tally) benchmarks, which count instructions instead of
measuring time. Tally lives in a Composer project of its own, `tools/tally` (`make update-tally`, part of
`make update`), and runs on PHP 8.4 against the primary vendor only. `make bench` runs them, `make bench-compare`
compares two runs, and the `Benchmarks` workflow checks them on every push. The cases, the local A/B workflow and how
the expected counts get committed are in [performance.md](performance.md#benchmarks).
