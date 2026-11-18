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
`IndexShapeResolverTest` probes were migrated, nine rows turned out to resolve open where no probe looked — one of them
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
- A spawned analysis writes its scratch files under `var/tmp/`, never under `tests/`: PHPStan 2.3.6 hashes the
  files of the Composer autoload paths in every spawn, so a probe written and deleted there aborts the analyses
  running meanwhile. A probe class the analysis loads at runtime comes with its own autoloader as a bootstrap file
  (`TemplateTypeCustomsInvalidationTest`).
- The supported PHPStan releases differ in behaviour a test may pin (an exact re-analysed set, a phar service
  definition). Such an expectation branches on `InstalledVersionsGuard::satisfies('phpstan/phpstan', '>=X')` and
  states both answers, so the `lowest` profile keeps checking the old one. `SupportedVersionsTest` fails on a release
  newer than the newest one checked ([supported-versions.md](supported-versions.md)) and on a floor differing from
  `composer.json`'s.
- At level 8 with bleeding edge, an `object{count: int}` PHPDoc shape is read-only (`assign.propertyReadOnly`); use
  `stdClass` for a mutable holder in tests.

## Coding standard

`make cs` and `make csf` run phpcs and phpcbf with the ruleset prepared from `tools/phpcs.xml`. Never run them without
`--standard`: they then fall back to PSR's four spaces, rewrite tab indentation and turn indented heredocs and nowdocs
into mixed tabs and spaces, which no longer parse.

With the right ruleset, `csf` still corrupts a docblock with a double-quoted phrase wrapped across two prose lines
(Slevomat `DocCommentSpacing`). Remove the quotes. This matters in Forms, where prose docblocks are the local style.

## Architecture rules

`tests/Architecture/LayeringTest.php` holds [phpat](https://github.com/carlosas/phpat) rules (0.11, the line running on
PHP 7.4 and PHPStan 2), registered in `tools/phpstan.common.neon` as services tagged `phpat.test`: `make phpstan` reports
a violation like any other error, in every profile with static analysis. The rules pin the directions of the
[architecture overview](README.md#architecture):

- the tracing core (`Tracing`) depends only on itself, PHPStan, PhpParser and PHP's own classes (the global namespace);
- `NetteTracing` depends on no area but the core: not on `Latte`, `LatteForms`, `Forms`, `Component`, `Dic`,
  `Configuration` or `Support`;
- `Support` depends on no area;
- the `Configuration` base depends on no area, `Support` included;
- `Dic` depends on no other feature (`Component`, `Forms`, `Latte`, `LatteForms`, the tracing);
- `Component` depends on no other feature (`Dic`, `Forms`, `Latte`, `LatteForms`), and of it only `Component\Tracing`,
  the attachment domain, extends the tracing (`Tracing`, `NetteTracing`);
- `Forms` does not reach `Component\Tracing`;
- `Forms` depends neither on `Latte`, `LatteForms`, `Dic` nor the tracing (`Component` is allowed);
- `Latte` depends neither on `Forms`, `LatteForms` nor `Dic`, and of `Component` only on `Component\Shape`;
- no `Latte` class outside `Latte\Version` and `Latte\Forms` reads the form-macro sites (`Latte\Forms`);
- `LatteForms` depends neither on `Dic` nor the tracing, and of `Latte` and `Forms` only on the classes listed as
  their extension points in [latte-forms.md](latte-forms.md#for-maintainers);
- no library class depends on `Tests\`.

Each rule was proven to bite by a class adding a forbidden reference in the area, and the allowed directions
(`Forms` to `Component`, `Latte` to `Component\Shape`, the bridge to an extension point) by a reference staying silent.
A new reach of the bridge into Latte or Forms is a new extension point: add it to the rule's exclusions deliberately.
