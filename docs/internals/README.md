Maintainer documentation; the user guide is [../README.md](../README.md).

# Internals

Design rules, invariants and known limitations for someone changing the code. Every doc applies the rules of
[principles.md](principles.md): read it first.

## What to read before touching what

| You change | Read |
|---|---|
| anything that decides a finding (certain or possible, open or closed project) | [principles.md](principles.md) |
| form shapes, values, Forms rules, catalogs, cloning | [forms.md](forms.md), [tracing.md](tracing.md) |
| component attachment, the component tree, `orisai.nette.component.*` rules | [component.md](component.md), [tracing.md](tracing.md) |
| Latte compile, cross-file model, customs, discovery, template variables and properties | [latte.md](latte.md) |
| the Latte 2/3 version seam, a new Latte release | [latte-versions.md](latte-versions.md), [supported-versions.md](supported-versions.md) |
| control names in templates (Latte–Forms bridge) | [latte-forms.md](latte-forms.md) |
| component reads in templates (Latte–component bridge) | [component.md](component.md#reads-in-templates) |
| DI registry, receivers, inject members, dead-code usages | [dic.md](dic.md) |
| link destinations, presenter mapping, link arguments, `orisai.nette.link.*` rules | [links.md](links.md) |
| method summaries, call resolution, vendor bodies, the Nette lifecycle on the tracing core | [tracing.md](tracing.md) |
| a `spl_object_id()` call | [object-identity.md](object-identity.md) |
| a store, a cache, a `ResultCacheValueExtension`, anything a warm run reads | [invalidation.md](invalidation.md), [phpstan-workarounds.md](phpstan-workarounds.md) |
| a class whose comment was moved out of the code | [implementation-notes.md](implementation-notes.md) |
| a PHPStan internal the code relies on, a replaced service | [phpstan-workarounds.md](phpstan-workarounds.md) |
| a dependency version, the version guard | [supported-versions.md](supported-versions.md) |
| tests, fixtures, profiles, static analysis, coverage, `make gates` | [testing.md](testing.md) |
| comments and docs, `make text` | [text-rules.md](text-rules.md) |
| something that may be slow | [performance.md](performance.md) |
| open work | [follow-ups.md](follow-ups.md) |
| a draft of a report for another project | [upstream-reports/](upstream-reports/nette-application-presenter-name.md) |

## Architecture

The areas are namespaces under `OriPhpstan\Nette` (`src/<Area>/`). The phpat rules in
`tests/Architecture/LayeringTest.php` pin every direction ([testing.md](testing.md#architecture-rules)); the reasons are
in [principles.md](principles.md#architecture).

| Area | May depend on | Never on |
|---|---|---|
| `Tracing` (core) | itself, PHPStan, PhpParser, PHP | any area |
| `NetteTracing` | `Tracing`, `Component\Model`, `Component\Shape` | any other area (an `EventHandlerSource` is how another area adds handlers), the rest of `Component` |
| `Support` | – | any area |
| `Configuration` (base) | – | any area, `Support` included |
| `Component` | `Configuration`, `Support`; `Component\Tracing` also `Tracing`, `NetteTracing` | `Forms`, `Latte`, `LatteForms`, `LatteComponent`, `Dic`; outside `Component\Tracing` the tracing but its support, facts, class hierarchy and `VendorBoundary`; `Component\Tracing\Events` (the handlers other classes append) the rest of `Component\Tracing`; `Component\Adds` (the adds first-party code makes) `Component\Tracing` |
| `Dic` | `Configuration`, `Support` | `Component`, `Forms`, `Latte`, `LatteForms`, `LatteComponent`, the tracing |
| `Forms` | `Component`, `Configuration`, `Support`; `Forms\Tracing` (the forms domain) also `Tracing`, `NetteTracing` | `Latte`, `LatteForms`, `LatteComponent`, `Dic`, `Component\Tracing`, `Component\Tree` (it plugs into component types through `Component\Type`); outside `Forms\Tracing` the tracing but its support, facts, class hierarchy and `VendorBoundary`, and `Forms\Tracing` itself (its answers are `Forms\Shapes`) |
| `Latte` | `Tracing`, `NetteTracing`, `Component\Shape`, `Configuration`, `Support` | `Forms`, `LatteForms`, `LatteComponent`, `Dic`, the rest of `Component` |
| `LatteForms` (bridge) | the extension points of `Latte` and `Forms`, `Component\Shape`, `Configuration`, `Support` | `Dic`, the tracing, `LatteComponent`, any other class of `Latte` or `Forms` |
| `LatteComponent` (bridge) | the extension points of `Latte` (`FactoryProvidedVars`, `LatteUniverse`, `TemplatePath`, `Helpers`), the answers of `Component` (`Component\Tree`, `Component\Shape`, `Component\Type`), `Configuration`, `Support` | `Dic`, `DicTracing`, `Forms`, `LatteForms`, the tracing, the rest of `Component` and `Latte`; nothing depends on it |
| `Link` | the class hierarchy of `Tracing` (`Hierarchy`), `Configuration`, `Support` | `Component`, `Dic`, `DicTracing`, `Forms`, `Latte`, `LatteForms`, `LatteComponent`, `NetteTracing`, the rest of the tracing |
| `DicTracing` (bridge) | `Dic`, `NetteTracing`, `Tracing`, `Support` | `Component`, `Configuration`, `Forms`, `Latte`, `LatteForms`, `LatteComponent`; nothing depends on it but the configuration wiring it as an `EventHandlerSource` |

- What Forms and Latte share with components lives in `Component\Shape`: `Certainty` and the name syntax of
  `ComponentPath`. The vendor facts of nette/component-model (`Component\Model`: the lazy read, the attachment
  transitions) depend on `Component\Shape` only, so the Nette tracing's component tree reads them without reaching a
  component feature.
- The Latte–Forms bridge's extension points are listed in [latte-forms.md](latte-forms.md#for-maintainers). The
  form-macro sites it reads (`Latte\Forms`) are extracted by the Latte version adapters and read by no other Latte
  class.
- The Latte–component bridge (`LatteComponent`) types and judges a template's reads of its renderers' children per
  renderer: it reads the renderers Latte resolves for a template and asks the component area's answers
  (`Component\Tree\ComponentChildren`, `ChildExistence`).
- No library class depends on `Tests\`.

## Configuration

`extension.neon` declares only the loose `orisai: arrayOf(array(), string())` schema every orisai extension shares, so
PHPStan does not check the `orisai.nette` subtree. `Configuration` (service `orisai.nette.configuration`) validates it
against `Configuration::schema()` with nette/schema, as PHPStan validates `parametersSchema`. Services read options
through it (`@orisai.nette.configuration::get(latte.enabled)`), never through `%orisai.nette.…%`, so the first service
built rejects an invalid subtree before any value is used. Defaults stay in the `parameters:` blocks of `config/*.neon`.
`tests/Integration/Configuration/ConfigReferenceCoverageTest.php` pins that the user guide's Configuration section
documents every schema leaf and names no unknown key.

### Configuration guard

`ConfigurationGuard` (service `orisai.nette.configurationGuard`) runs the cross-field checks the schema cannot express;
the user guide lists their messages. The base knows no area: each area contributes a `ConfigurationCheck` service
tagged `orisai.nette.configurationCheck`, run in definition order — `FormsConfigurationCheck` (catalog classes and
their methods), `DicConfigurationCheck` (the container loader), `LatteConfigurationCheck` (file extension, narrowing,
Latte version rows, loaders, discovery formulas). The guard is the one place services ask whether an area is on
(`isFormsEnabled()`, `isLatteDiscoveryEnabled()`, `isBridgeEnabled()`, …): a new switch belongs there, not in a service
argument.

- `validate()` runs in rule constructors (`ConfigurationGuardRule` exists only for that). PHPStan builds rules when the
  analysis starts, so an invalid config is an internal error on the first analysed file, and a run answered entirely
  from the result cache does not re-check.
- Type extensions validate on first use, after their node-kind filter, never in the constructor: PHPStan builds them
  in the stub-validator container too, before the analysed classes exist, where a catalog class check would fail. If
  a stub ever trips `validate()` there, move the call further behind the filter.
- Collectors take the guard but do not validate: they are built before rules, and the guard rule reports.
- The Latte version rows run only with `orisai.nette.latte.enabled` on and read the installed versions through
  `ProjectInstalledVersions` (service `orisai.trace.installedVersions`), which tests override with
  `ProjectInstalledVersions::fromRawData()`; `TestGuard` builds a guard with the three area checks.
- The routing parser and the template source locator take plain `orisai.nette.latte.*` options instead of the guard:
  injecting the guard there creates a DI cycle through the reflection provider.
