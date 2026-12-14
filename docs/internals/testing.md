Maintainer documentation; the user-facing guide is ../README.md.

# Testing

How to write tests that do not lie. The test layout, the profiles and the gates are in the
[library-wide notes](README.md#test-layout); what every change must come with is in the
[design rulings](design-rulings.md#acceptance).

## Fixtures

- A new positive resolution has a fixture asserting the resolved type (`assertType()`/`dumpType()`, or
  `assertComponent()`/`dumpComponent()` for shapes) and an example in the user guide.
- A deliberate bail-out has a fixture asserting that `IComponent`, `mixed` or `*ERROR*` stays.
- A soundness fix comes with invalid code the analysis must still report: a wrong `@var` still reports
  `varTag.nativeType`, a genuinely absent field still reports that it does not exist.
- A behaviour change of an existing fixture updates its expectation; the fixture is not deleted and recreated.
- A mechanism with no effect on an application yet (latent infrastructure) has fixtures too; they are what it ships.

## Shape snapshots

A test asserting a form or component shape compares the whole rendered block (`assertComponent($x, <<<'OUTPUT' …
OUTPUT)`, `describe()`, `ShapeSnapshotAssertions`), as the `MatrixAssert` fixtures do. Piecemeal probes hid wrong
shapes for a long time: a receiver fixture asserted one control of a constructor that adds three more, and when the
probes of the old engine were migrated, nine rows turned out to resolve open where no probe looked — one of them
a test whose name claims the shape is closed.

- Write the heredoc empty first, fill it from the real analysis output, then prove it by mutation: revert the source
  change and see the assertion fail. A snapshot is easy to update blindly; the mutation proof keeps it honest.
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
  `expandRelativePaths` with relative paths. phpstan-nette's `extension.neon` is not loaded automatically; include it.
- Some PHPStan interfaces exist only inside the phar. Check them through
  `require 'phar://…/phpstan.phar/vendor/autoload.php'`; `interface_exists()` or searching the phar gives false
  negatives.
- `RuleTestCase` sets `reportUnmatchedIgnoredErrors` to `true`, so an inline `@phpstan-ignore` in an analysed fixture
  breaks the test; use path-scoped ignores. It names anonymous classes `AnonymousClass<hash>`, while real runs use
  `Parent@anonymous/file:line`. Its container loads the extension's services only when the test config includes them.
- A test process analyses a file several times with one container (a subclass's test runs the parent's too, paratest
  runs test classes sharing a configuration in one process). What a collector or rule sends once per file is kept per
  analysis of the file (`TypedAddSites::expect()` resets it), never per process; a container's pending profile kept
  per process left the second analysis to the reflection fallback (`ComponentExistenceResolvedTest`).
  The services a test process keeps across its tests are the ones a worker keeps across its files, so a decision
  depending on the tests run before would depend on the files a worker analysed before. Checked for the attachment
  trace's branch decisions (`AttachmentTraceHooks::condition()`, `exactOf()`, suspected 2026-12-12): they read the path
  state, the frame and the hooks made per trace (`AttachmentTracer::compute()`), the per-trace component tree model
  (its memos keyed by a node it keeps and compares), `NetteModel` (configuration only) and reflection, no static; the
  process-wide `AttachmentTracer::$traces` keys a trace by class, file, position and project type over the configured
  universe. The clone and attachment tests pass alone, in declaration, reverse and random order, the inference and the
  component tracing fixtures (182 and 89 files) analysed in one process in opposite orders and by workers report the
  same, and `AttachmentOrderSpawnTest` pins two controls cloning themselves and each other behind such checks in both
  file orders, one process and workers, cold and warm.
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
- A spawned analysis writes its scratch files under `TempDirectory::inProject()`, never under `tests/`: PHPStan 2.3.6
  hashes the files of the Composer autoload paths in every spawn, so a probe written and deleted there aborts the
  analyses running meanwhile. A probe class the analysis loads at runtime comes with its own autoloader as a bootstrap file
  (`TemplateTypeCustomsInvalidationTest`).
- The supported PHPStan releases differ in behaviour a test may pin (an exact re-analysed set, a phar service
  definition). Such an expectation branches on `InstalledVersionsGuard::satisfies('phpstan/phpstan', '>=X')` and
  states both answers, so the `lowest` profile keeps checking the old one. `SupportedVersionsTest` fails on a release
  newer than the newest one checked ([supported-versions.md](supported-versions.md)) and on a floor differing from
  `composer.json`'s.
- At level 8 with bleeding edge, an `object{count: int}` PHPDoc shape is read-only (`assign.propertyReadOnly`); use
  `stdClass` for a mutable holder in tests.

## Test runs

Most of a run's time is the start of the spawned PHPStan processes: loading the phar, compiling the container, reading
the result cache. `make tests` (`tools/tests/run.php`) cuts it with an ini it writes into the directory of the run,
passed through `PHP_INI_SCAN_DIR` to every process of the run:

- an OPcache file cache shared by all of them (`opcache.file_cache_only`, timestamps validated, so a scratch file a
  test rewrites is compiled again), which PHPStan's restart leaves alone;
- where PHPStan ships one for the running PHP, its turbo extension and `phpstan.restarted=1`: PHPStan then neither
  restarts nor sets up an OPcache of its own per process. PHP 7.4 has no turbo extension, so the `php74` and `lowest`
  profiles run without it.

A process started with `pcntl_fork` disabled (`InvalidationScenario::spawnWorkers()`) must stay out of the file cache:
scripts compiled where the function exists crash it. `make coverage-clover` has an ini of its own and uses neither.

## Temporary files

- A test creates temporary paths only through `Toolkit\TempDirectory`: `path()` under the system temp directory,
  `inProject()` under the project root, for a spawned analysis (`ProjectRelativePath` relativizes by a bare prefix, a
  path outside the root never matches). Both are removed when the process that asked for them ends, not by a forked
  child of it.
- `make tests` points the temp directory of every process of the run (`sys_temp_dir`, `TMPDIR`) into the directory
  of the run, removed when the run ends, and fails when anything but PHPStan's own directories is left there.
- PHPStan keys a test container by its `tmpDir` and the whole environment. The run therefore passes
  `--no-test-tokens` to paratest (its tokens differ per worker and run), and one run per checkout at a time gets the
  fixed directory `var/tests/run`, whose compiled containers are kept in `var/tests/containers` (emptied past 1000
  files); a concurrent run of the same checkout gets a random `var/tests/run-*` and compiles its own.
- A configuration file a test container includes has a fixed path (`var/tests/<name>.neon`), or every run compiles
  the container again.
- A run first removes this repository's leftovers older than six hours: `var/tests/run-*` and the `TempDirectory`
  roots of direct PHPUnit runs.

## Coverage

Most integration tests spawn `phpstan analyse`, and PHPUnit alone sees only its own processes: 78 % of the lines of
`src/` against 89 % with the spawned analyses (primary set, PHP 8.4). `make coverage-clover` measures both and needs
pcov in the running PHP; without it the target stops instead of reporting PHPUnit's figure alone.

- `tools/coverage/ini.php` writes `var/coverage/ini/coverage.ini` (`pcov.enabled`, `pcov.directory` = the absolute
  `src/`, `auto_prepend_file` = `tools/coverage/prepend.php`, `phpstan.restarted=1` and, where PHPStan ships one for the
  running PHP, its turbo extension). PHPUnit runs with `PHP_INI_SCAN_DIR=":var/coverage/ini"` (the leading `:` keeps the
  compiled-in scan dir), which every process inherits: paratest's workers, the spawned PHPStan and its workers.
- `phpstan.restarted=1` stops PHPStan's restart, which would turn pcov off. It is an internal marker of PHPStan, not
  an option; if an upgrade drops it, the merge fails on parts without data. The restart also loads the turbo extension
  that gives PHPStan its forked workers; the ini loads it instead. With it, coverage costs the spawning tests about
  +5 % (`tests/Integration/Latte/Latte3`, plain PHPUnit, A/B twice: 34.2 and 33.0 s without, 35.2 and 35.2 s with);
  without it, +57 %.
- The prepend file acts only in a process started as `phpstan` with `COVERAGE_PARTS_DIR` set: it starts pcov and, on
  shutdown, writes the raw data with the current test's id to `var/coverage/parts/<pid>-<random>.raw`, forked workers
  included; a killed or crashed process writes none. `Toolkit\CoverageTestIdExtension`, which only the target passes to
  PHPUnit (`--passthru`), puts the test id in the environment. `make tests` loads neither.
- `tools/coverage/merge.php` appends every part to PHPUnit's `--coverage-php` data, prints both figures, fails when a
  part is unreadable or holds no data, and writes `var/coverage/clover.xml` (hit counts per covering test) and
  `var/coverage/merged.cov`, the same lines with the tests collapsed into one: the per-test lists made a 1.2 GB HTML
  report.
- `make coverage-html` renders `merged.cov` into `var/coverage/html` without running the tests again (it runs
  `coverage-clover` first only when there is no `merged.cov`), so it shows the last `coverage-clover` run, `ARGS`
  included.
- The full suite writes about 1700 parts, 450 MB; `var/coverage` is removed at the start of every run.
- `make coverage-clover ARGS=tests/Integration/Latte/Latte3/ArrayAttributeSpawnTest.php` checks the mechanism: the
  test runs no rule in its own process, so the PHPUnit figure stays near 0 % while its two PHPStan processes (the main
  one and its forked worker) bring it to about 10 %. `LatteVarTypeExpressionRule::processNode()` past its early returns
  is covered only through them.
- Wall-clock assertions get close to their budget under coverage at `-p$(nproc)` on a large machine
  (`RenderContextTracerTest`'s 10 s, at 32 workers); `LOGICAL_CORES=16` keeps the full run green.

## Coding standard

`make cs` and `make csf` run phpcs and phpcbf with the ruleset prepared from `tools/phpcs.xml`. Never run them without
`--standard`: they then fall back to PSR's four spaces, rewrite tab indentation and turn indented heredocs and nowdocs
into mixed tabs and spaces, which no longer parse.

With the right ruleset, `csf` still corrupts a docblock with a double-quoted phrase wrapped across two prose lines
(Slevomat `DocCommentSpacing`). Remove the quotes. This matters in Forms, where prose docblocks are the local style.

## Architecture rules

`tests/Architecture/LayeringTest.php` and `tests/Architecture/TracingApiTest.php` hold [phpat](https://github.com/carlosas/phpat) rules (0.11, the line running on
PHP 7.4 and PHPStan 2), registered in `tools/phpstan.common.neon` as services tagged `phpat.test`: `make phpstan` reports
a violation like any other error, in every profile with static analysis. The rules pin the directions of the
[architecture overview](README.md#architecture):

- the tracing core (`Tracing`) depends only on itself, PHPStan, PhpParser, PHP's own classes (the global namespace)
  and `Composer\InstalledVersions` (and, until a follow-up, `Nette\Utils\Finder`);
- `NetteTracing` depends on no area but the core: not on `Latte`, `LatteForms`, `Forms`, `Component`, `Dic`,
  `Configuration` or `Support`;
- `Support` depends on no area but the core's support (`Tracing\Support`);
- no class outside the core depends on a core class `tests/Architecture/TracingApiTest.php` does not list as the
  core's public API; the listed classes are those without `@internal`, and a new reach is a deliberate addition
  there;
- the `Configuration` base depends on no area, `Support` included;
- `Dic` depends on no other feature (`Component`, `Forms`, `Latte`, `LatteForms`, the tracing (but the core's support,
  `Tracing\Support`));
- `Component` depends on no other feature (`Dic`, `Forms`, `Latte`, `LatteForms`), and of it only `Component\Tracing`,
  the attachment domain, extends the tracing (`Tracing`, `NetteTracing`; but the core's support, `Tracing\Support`);
- `Forms` does not reach `Component\Tracing`;
- `Forms` depends neither on `Latte`, `LatteForms`, `Dic` nor the tracing (but the core's support, `Tracing\Support`;
  `Component` is allowed);
- `Latte` depends neither on `Forms`, `LatteForms` nor `Dic`, and of `Component` only on `Component\Shape`;
- no `Latte` class outside `Latte\Version` and `Latte\Forms` reads the form-macro sites (`Latte\Forms`);
- `LatteForms` depends neither on `Dic` nor the tracing (but the core's support, `Tracing\Support`), and of `Latte` and `Forms` only on the classes listed as
  their extension points in [latte-forms.md](latte-forms.md#for-maintainers);
- `LatteComponent`, the component–Latte bridge, depends neither on `Dic`, `DicTracing`, `Forms`, `LatteForms` nor the
  tracing (but the core's support, `Tracing\Support`), of `Component` only on its answers (`Component\Tree`, `Component\Shape`, `Component\Type`), and of
  `Latte` only on `FactoryProvidedVars`, `LatteUniverse`, `TemplatePath` and `Helpers`; no other area depends on it;
- no library class depends on `Tests\`.

Each rule was proven to bite by a class adding a forbidden reference in the area, and the allowed directions
(`Forms` to `Component`, `Latte` to `Component\Shape`, the bridge to an extension point) by a reference staying silent.
A new reach of the bridge into Latte or Forms is a new extension point: add it to the rule's exclusions deliberately.
