Maintainer documentation; the user-facing guide is ../README.md.

# Supported versions

The library models the behaviour of the packages below (the presenter lifecycle, the add methods of forms, the code
Latte generates, …) or calls their API. A release can change what is modelled, so every release of them is reviewed
before the library claims to support it. This page holds the one record of what was checked, what each version does
that the library follows, and the procedure to check a new release.

## Versions

One row per line of a package: the lowest release the library supports and the newest release whose changes were
reviewed against the library. A line is the `major.minor` series that receives releases on
its own. The support is bounded on the outside only: the lowest and the highest line of a package are checked, nothing
below the lowest supported release or past the highest line is allowed, so a new minor is not installed until it is
reviewed and added, while its patch releases are. A line between them is supported whether a profile installs it or not,
as every combination of the packages cannot be checked; one nobody reviewed has `–` as the newest checked
release. A release left out between them (a row's lowest release above its `.0`, a line with no row) is refused for a
reason, such as the Latte floors below. `composer.json` allows exactly the lines of the rows, each from its lowest
supported release (`~3.1.4` for the 3.1 line). CI installs the newest patch releases as a user does, not a lock of the
checked ones: a patch release that breaks the library shows as a failing job or a user's report, and users are not held
back from it meanwhile. A package the library does not require (the optional integrations) gets the same set through a
`conflict` with every other release, as `require-dev` does not reach a user's install; nikic/php-parser is the
exception, its runtime copy is the one the PHPStan phar bundles. PHP is checked per minor version: its patch releases
are not reviewed, so its rows name the minor as the newest checked and the check compares the minor only; CI runs every
checked minor (7.4, 8.3 – 8.6, `php-next` for 8.5 and 8.6).

| Package | Line | Lowest supported | Newest checked |
|---|---|---|---|
| `php` | 7.4 | 7.4.0 | 7.4 |
| `php` | 8.0 | 8.0.0 | – |
| `php` | 8.1 | 8.1.0 | – |
| `php` | 8.2 | 8.2.0 | – |
| `php` | 8.3 | 8.3.0 | 8.3 |
| `php` | 8.4 | 8.4.0 | 8.4 |
| `php` | 8.5 | 8.5.0 | 8.5 |
| `php` | 8.6 | 8.6.0 | 8.6 |
| `phpstan/phpstan` | 2.4 | 2.4.0 | 2.4.1 |
| `phpstan/phpstan-nette` | 2.0 | 2.0.15 | 2.0.16 |
| `nikic/php-parser` | 5.10 | 5.10.0 | 5.10.0 |
| `latte/latte` | 2.11 | 2.11.7 | 2.11.8 |
| `latte/latte` | 3.0 | 3.0.26 | 3.0.30 |
| `latte/latte` | 3.1 | 3.1.4 | 3.1.13 |
| `nette/application` | 3.1 | 3.1.15 | 3.1.15 |
| `nette/application` | 3.2 | 3.2.0 | 3.2.13 |
| `nette/application` | 3.3 | 3.3.0 | 3.3.1 |
| `nette/component-model` | 3.0 | 3.0.3 | 3.0.3 |
| `nette/component-model` | 3.1 | 3.1.0 | – |
| `nette/component-model` | 3.2 | 3.2.0 | 3.2.1 |
| `nette/component-model` | 4.0 | 4.0.1 | 4.0.2 |
| `nette/forms` | 3.1 | 3.1.15 | 3.1.15 |
| `nette/forms` | 3.2 | 3.2.0 | 3.2.10 |
| `nette/forms` | 3.3 | 3.3.0 | 3.3.2 |
| `nette/di` | 3.1 | 3.1.3 | 3.1.10 |
| `nette/di` | 3.2 | 3.2.0 | 3.2.9 |
| `nette/utils` | 3.2 | 3.2.5 | 3.2.11 |
| `nette/utils` | 4.0 | 4.0.0 | – |
| `nette/utils` | 4.1 | 4.1.0 | 4.1.7 |
| `nette/schema` | 1.2 | 1.2.0 | 1.2.5 |
| `nette/schema` | 1.3 | 1.3.0 | – |
| `nette/schema` | 1.4 | 1.4.0 | 1.4.0 |
| `nette/caching` | 3.1 | 3.1.4 | 3.1.4 |
| `nette/caching` | 3.2 | 3.2.2 | 3.2.3 |
| `nette/caching` | 3.3 | 3.3.0 | 3.3.1 |
| `nette/caching` | 3.4 | 3.4.0 | 3.4.3 |
| `nette/caching` | 4.0 | 4.0.0 | 4.0.0 |
| `kdyby/forms-replicator` | 2.0 | 2.0.0 | 2.0.0 |
| `kdyby/forms-replicator` | 3.0 | 3.0.0 | 3.0.1 |
| `shipmonk/dead-code-detector` | 0.15 | 0.15.0 | 0.15.1 |
| `shipmonk/dead-code-detector` | 1.4 | 1.4.2 | 1.4.2 |
| `shipmonk/dead-code-detector` | 1.5 | 1.5.0 | 1.5.0 |
| `shipmonk/dead-code-detector` | 1.6 | 1.6.0 | 1.6.1 |
| `ublaboo/datagrid` | 6.10 | 6.10.0 | 6.10.0 |
| `ublaboo/datagrid` | 7.0 | 7.0.0 | 7.0.0 |
| `ublaboo/datagrid` | 7.1 | 7.1.0 | 7.1.1 |
| `ublaboo/datagrid` | 7.2 | 7.2.0 | 7.2.0 |
| `ublaboo/datagrid` | 7.3 | 7.3.0 | 7.3.0 |

Not listed: `symfony/polyfill-php80` (a polyfill, nothing modelled), `orisai/phpstan-trace` (the tracing core, a
sibling library), `composer-runtime-api` (`InstalledVersions`, the install data), and the packages the library only
names in a type or a message: `nette/http` (`FileUpload` in the upload controls' value types), `nette/security` (`User`
of the template factory variables, read from the factory's own declaration), `tracy/tracy` (`Debugger::barDump()` in
Latte's generated code, part of the Latte shapes). nette/http and nette/security behaviour is reached only through
nette/application and nette/forms, whose rows cover it.

The full suite runs on the newest versions; a profile of an older line, or of the lowest release of the newest line
(`latte31-lowest`), runs the [version-relevant tests](testing.md#what-each-profile-runs).

A profile testing a release with a security advisory (the lowest supported one, or one of a line whose fixed releases
need a newer PHP or a newer line) names exactly that advisory with its reason in `audit-ignore`;
`tools/profile.php` writes it to `config.audit.ignore` of the profile's composer file, so Composer, which leaves out a
release with an advisory during an update, installs it for the tests. Blocking stays on for every other advisory, and
the user's own install is not affected.

The configuration guard narrows the Latte rows: Latte 3 needs nette/forms ≥ 3.1.7 and nette/application ≥ 3.1.6,
Latte 3.1 needs both ≥ 3.2.7 (`LatteConfigurationCheck`). The Latte 3 floors 3.0.26 and 3.1.4 are the releases that
added `Latte\Feature` and `Engine::$features`, which the compile, the harvest and `Latte3EngineReader` use
unconditionally (`ShapeFamily::supports()`).

nette/component-model 4.0.0 and shipmonk/dead-code-detector 1.0 – 1.4.1 are refused: those lines are supported from
the first release checked against the library (4.0.1, 1.4.2), and the releases below it never were.

## The checks

The tests read the table above with a regular expression (`Toolkit\SupportedVersionsTable`); there is no second list.
Keep its row format: a backticked package, the line, the lowest supported release, and the newest checked release or
`–` for a line without one.

`SupportedVersionsTest`, in the suite, cannot fail by a release alone. It fails when a constraint of `composer.json`
is not the `~<lowest>` of each line of a required package, when a constraint of `require-dev` or of a profile
(`tools/profiles/`) is no `~<line>.<patch>` of a line from its lowest release, when the `conflict` of an optional
package does not refuse exactly the releases outside its lines, when the PHP range does not hold the PHP lines, when the
lowest or the highest line of a package has no checked release, when lines of a package overlap, when a required package (PHP aside) has
no row or a row no package, and when the configuration guard's Latte floors (`ShapeFamily::supports()`) differ from
the `composer.json` constraint.

`Releases\NewestReleasesTest`, apart from the suite (`make tests-releases [PROFILE=<name>]`, the `Newest releases`
workflow on every push and on Mondays, which no status check requires), fails when an installed package belongs to no
line of the table, to the highest line with no checked release, or is newer than the newest checked release of its
checked line — a patch release included — and its message names the package, the installed release and the newest checked one. A red
run lists them in its summary. A package a profile does not install is skipped; a release of an unchecked line between
checked ones passes.

The table is parsed rather than generated from a PHP constant: one source, readable where the procedure is, and a
review ends with an edit of this page and of the constraints. This page is an input of the tests gates
([testing.md](testing.md#inputs-and-reuse)).

## Checking for new releases

List the releases newer than the installed ones, per profile (`COMPOSER` and `COMPOSER_VENDOR_DIR` as `make` sets
them for `PROFILE=<name>`):

```
composer outdated --direct --all --format=json
composer show --all <package>
```

`outdated` reports the newest patch release `composer.json` allows and, as `latest`, a newer minor or major; `show
--all` lists every release, so a patch release of an older line (latte/latte 3.0.x beside 3.1.x) is seen too. `make
tests-releases` in each profile names the patch releases not yet reviewed. A new minor or major is a support question:
once reviewed, it becomes a row and a `~<line>.0` alternative of the constraints (and of the `conflict` of an optional
package), which `SupportedVersionsTest` checks.

To review a release:

1. Read its release notes (GitHub releases of the package) and, for PHPStan, the phpstan.org blog post of the minor.
2. Read the package's documentation of what the library models (doc.nette.org, latte.nette.org, phpstan.org) for
   added, changed and removed features.
3. Diff the classes listed for the package [below](#what-depends-on-each-package) between the newest checked release
   and the new one, e.g. `git diff v3.1.8 v3.1.9 -- src/Latte/Essential/` in a clone of the package.
4. Install the release in its profile (`make update`, `make profile PROFILE=<name>`), run `make phpstan` and
   `make tests` there, and the package's extra steps below.
5. Support what was added or changed and record it under [version facts](#version-facts); then raise the newest
   checked release in the table, in the same commit as the support. For a new line, add its row and its
   `~<line>.0` to `composer.json` (and its `conflict`, for an optional package) and to the profile installing it.

## What depends on each package

Per package: what the library models or calls, and the classes and methods to diff when reviewing a release. The
existing drift tests, which a review runs first, are named with it.

### phpstan/phpstan

The library reaches PHPStan internals where no public API exists, listed with the reasons in
[phpstan-workarounds.md](phpstan-workarounds.md). `PharServiceWiringTest` pins the phar service definitions per
version. Diff in the phar:

- `conf/parsers.neon` (`defaultAnalysisParser`, `pathRoutingParser`, the cached/rich/simple/php8 parsers, the
  `cache.nodesByString*` parameters) and `conf/services.neon` (`cacheStorage`, `betterReflectionSourceLocator`,
  `registry`, the `phpstan.parser.richParserNodeVisitor`, `phpstan.resultCacheValueExtension` and
  `phpstan.resultCacheMetaExtension` tags);
- `Parser\` (`PathRoutingParser`, `CachedParser`, `CleaningParser`, `RichParser`, `SimpleParser`),
  `Type\FileTypeMapper` (the `PathRoutingParser` check, the `ftm-` key, the saved entry), `Analyser\NameScope`,
  `PhpDoc\TypeNodeResolver`, `Cache\CacheStorage`, `Cache\FileCacheStorage`;
- `Analyser\ResultCache\` (`ResultCacheManager` restore order, `ResultCacheMetaExtension`,
  `ResultCacheValueExtension`, `FileContentHasher`), `AnalyserResultFinalizer`, `ValueDependencyCollector`,
  `DependencyTracker`, `CollectedDataEmitter`, `Collectors\Collector` (its scope type), `Node\CollectedDataNode`;
- `Command\BootstrapFilesRunner`, `File\FileFinder`, `File\FileExcluder`;
- every internal the per-body scope pass of `ScopeValueTyper` reaches, listed in
  [phpstan-workarounds.md](phpstan-workarounds.md#template-values-typed-by-a-per-body-scope) (the walk is the tracing
  core's `Facts\NodeScopeWalk`, reviewed with the core and pinned here too,
  `ScopeValueTyperTest::testThePhpstanInternalsThePassReachesExist`), and `ResultCacheManager::getMeta()` with
  `parametersNotInvalidatingCache`, which `PhpstanConfigSalt` mirrors, with `ExtensionVersionProvider::getCacheKey()`
  and the scoped `PhpStormStubsMap` found through the `use` statement of `ExtensionVersionProvider`'s file
  (`RuntimeOnlySymbols`; if not found, every internal symbol counts;
  `PhpstanConfigSaltTest::testTheRunningPhpLacksStubsOnlyForFewSymbols`);
- `Rules\Rule`, `MultipleNodeTypesRule`, `Registry`, `LazyRegistry`, `FixableNodeRuleError`, `NodeFix`,
  `Rules\PhpDoc\VarTagTypeRuleHelper` and `WrongVariableNameInVarTagRule` (ported);
- `Reflection\BetterReflection\BetterReflectionSourceLocatorFactory`, `OptimizedSingleFileSourceLocator`,
  `Testing\TestCaseSourceLocatorFactory`, `DependencyInjection\Container::getExtensionsCollection()`;
- `Node\InClassNode`, `PropertyAssignNode`, `MethodReturnStatementsNode`, `Analyser\ExprHandlerRegistry` and the call
  handlers (first-class callables, partial application), the expression type resolver loop, `ExprHandler\CloneHandler`,
  what [`PassedReadHandler`](phpstan-workarounds.md#reads-already-passed) wraps and calls,
  `Type\Type` additions, `TypeCombinator`, `VerbosityLevel`.

Also read the phpstan.org blog post of a new minor, and check which nikic/php-parser the phar bundles
(`vendor/composer/installed.php` inside the phar).

### phpstan/phpstan-nette

The library patches it (`patches/phpstan-nette-conditional-dynamic-return-types.patch`, switching off its competing
extensions). Check that the patch applies, diff `extension.neon`, `rules.neon` and the extensions the patch touches
(component-model, form values, service locator), and update the range in the user guide's patch section
(`docs/README.md`).

### nikic/php-parser

The library's own parsing and node handling; at runtime the copy the PHPStan phar bundles, in the tests the vendor
copy, so the require-dev floor follows the lowest PHPStan's bundled version. Diff `Node\Expr\CallLike` (`getArgs()`,
`isFirstClassCallable()`, `isPartialFunctionApplication()`), `Arg`, `ArgPlaceholder`, `VariadicPlaceholder`,
`ParserFactory`, `NodeTraverser`, `NodeVisitor`, `NodeFinder`, `PrettyPrinter\Standard` (its output), `Modifiers` and
new or reshaped node classes.

### latte/latte

The compile of every template and the post-processing of its generated code ([latte-versions.md](latte-versions.md)):
the shape families, `FamilyPatterns` and the eliminators, `FilterRewriter`, the forms extraction, the facts read from
the node tree, the engine harvest. The stock filter and function tables are read from the installed engine, so only
closure-backed entries have stand-ins. Besides the general procedure:

1. Compile the fixtures and the harvested corpus with both releases and diff the generated code; give every new shape
   a `FamilyPatterns` entry, an eliminator unit test and a typed spawn fixture
   (`tests/Integration/Latte/Latte3/EchoEscapingPositionsSpawnTest`).
2. Refresh the corpus (`make corpus-harvest` + `make corpus-manifest`, one commit per profile) and compare its findings
   on both releases; re-record the raw snapshots whose generated code moved.
3. Update the shape provenance in [latte-versions.md](latte-versions.md) and the user guide's known limitations.

Diff, per line:

- 2.11: `Engine` (`$functions`, `filters`, `onCompile`, `getCompiler()`), `Compiler/Compiler.php`, `Parser.php`,
  `PhpWriter.php`, `MacroTokens.php`, `MacroNode.php`, `Token.php`, `Macros/CoreMacros.php`, `BlockMacros.php`,
  `MacroSet.php`, `Runtime/Defaults.php`, `Filters.php`, `FilterExecutor.php`, `Template.php`, `CachingIterator.php`,
  `FilterInfo.php`, `Html.php`.
- 3.0: `Engine` (`parse()`, `applyPasses()`, `generate()`, `getTemplateClass()`, `$features`, `$filters`, `$syntax`,
  `$contentType`), `Feature.php`, `Extension.php`, `Compiler/TemplateParser.php`, `TemplateParserHtml.php` (the
  unknown-tag messages, the head), `TemplateGenerator.php` (the method layout, line markers), `Tag.php`,
  `TagParser.php`, `TagLexer.php`, `PrintContext.php`, `Escaper.php`, `Block.php`, `Compiler/Nodes/**`,
  `Essential/CoreExtension.php`, `Passes.php`, `Filters.php`, `CachingIterator.php`, the mirrored
  `Essential/Nodes/{Var,Parameters,VarType,TemplateType}Node.php`, the include-family, block and attribute nodes,
  `TranslatorExtension.php`, `RawPhpExtension.php`, `Sandbox/`, `Runtime/{Template,FilterExecutor,FunctionExecutor,
  FilterInfo,Filters,Helpers}.php`, `attributes.php`.
- 3.1: the 3.0 list without `Feature.php` and `Runtime/Filters.php`, plus `enums.php`, `Helpers.php`
  (`resolveParams()`), `Runtime/HtmlHelpers.php`, `XmlHelpers.php`, `Essential/WhitespaceMinifier.php`,
  `Compiler/Dedent.php`, `Essential/Nodes/CustomFunctionCallNode.php`, `Compiler/Nodes/Html/{ExpressionAttributeNode,
  TagNode}.php`, the PHP placeholder nodes, `Engine::getAttributeContentTypes()`.

### nette/application

The presenter and control lifecycle and the render paths ([tracing.md](tracing.md), `NetteModel`), the template
factory variables (`FactoryProvidedVars`), discovery formulas (`FormulaVocabulary`), `#[TemplateVariable]`, the UI
Latte bridge. `NetteModelFreshnessTest`, `ModelledNetteMethodsParityTest`, the lifecycle and factory parity tests
(`tests/Integration/Latte/Parity/`) and `ComponentModelApiFreshnessTest` run the installed code. Diff:

- `UI\Presenter`: `run()` (step order, the `onStartup`/`onRender`/`onShutdown` positions, autoload, canonicalize,
  HEAD, the AJAX snippet send, `MaxSwitches`), `initGlobalParameters()`, `sendTemplate()`, `completeTemplate()`,
  `setView()`, `changeAction()`, `switch()`, `forward()`, `redirectUrl()`, `sendResponse()`, `sendJson()`,
  `sendPayload()`, `terminate()`, `canonicalize()`, `lastModified()`, `restoreRequest()`, `detectedCsrf()`,
  `checkHttpMethod()`, `processSignal()`, `formatTemplateFiles()`, `formatLayoutTemplateFiles()`,
  `findTemplateFile()`, `findLayoutTemplateFile()`, `setLayout()`, `createTemplate()`, `formatTemplateClass()`,
  `injectPrimary()`, `getTemplateFactory()`;
- `UI\Component`: `tryCall()`, `checkRequirements()`, `signalReceived()`, `formatSignalMethod()`, `getPresenter()`,
  `getPresenterIfExists()`, `getUniqueId()`, `error()`, `redirect()`, `link()`, `validateParent()`, `loadState()`,
  `saveStatePartial()`, whether it uses `SmartObject`;
- `UI\Control` (`createTemplate()`, `getTemplate()`, `setTemplateFactory()`, `formatTemplateClass()`,
  `checkTemplateClass()`, `templatePrepareFilters()`, `flashMessage()`), `UI\ComponentReflection`, `UI\AccessPolicy`,
  `Attributes\` (`Requires`, `CrossOrigin`, `TemplateVariable`), `UI\Form`, `UI\Multiplier`, `UI\Link`,
  `LinkGenerator`, `Responses\TextResponse`;
- `Bridges\ApplicationLatte\`: `TemplateFactory` (`createTemplate()`, `injectDefaultVariables()`), `DefaultTemplate`,
  `Template`, `LatteFactory`, `UIExtension` (`getTags()`, `getFilters()`, `getFunctions()`, `getProviders()`),
  `UIMacros` and `UIRuntime` (Latte 2), `Nodes/`; `Bridges\ApplicationDI\LatteExtension`.

### nette/component-model

The component tree, attachment (`ParentAccessors`, [component.md](component.md)), the typed component access
(`ComponentModelAccessDynamicReturnTypeExtension`). `ComponentModelApiFreshnessTest` runs the installed code. Diff
`Container` (`addComponent()`, `removeComponent()`, `getComponent()`, `createComponent()`, `getComponents()`,
`getComponentTree()`, `validateChildComponent()`, `__clone()`), the `ArrayAccess` trait, `Component` (`setParent()`,
`lookup()`, `lookupPath()`, `monitor()`, `unmonitor()`, `validateParent()`), `IComponent::NameSeparator`, `IContainer`,
and whether `Component` uses `SmartObject`.

### nette/forms

Form shapes, value types, rules, the forms Latte bridge ([forms.md](forms.md), [latte-forms.md](latte-forms.md)).
`VendorCatalogFreshnessTest` pins the stub's restated member tags and the `FormValueTypeCatalog` methods against the
installed `Container`. Diff:

- `Container`: every `add*()` (name, return type, the modifiers its body applies), `getValues()`,
  `getUntrustedValues()`, `getUnsafeValues()` (signature, default `$returnType`, mapped type, nested containers, the
  array spelling), `setMappedType()`, `getComponents()`, `getControls()`, `validate()`, the handler argument
  resolution, `__call()`;
- `Form` (rule constants, `ProtectorId`, `addProtection()`, the events, `@property` tags), `Rules` (`addRule()`,
  `setRequired()`, conditions, filters), `Validator` (which validators cast), `Helpers` (`tryEnumConversion()`,
  `extractHttpData()`, `getSingleType()`);
- `Controls\*`: `getValue()`, `setValue()`, `setNullable()`, `isNullable()`, `setFixedValue()`, the choice controls'
  items and parts, `DateTimeControl` formats, the buttons' `onClick`, the class docblocks the stub restates;
- `Bridges\FormsLatte\`: `FormsExtension` (`getTags()`, `getProviders()`), `Nodes/*` (`print()`, the `FormNode`
  modes), `Runtime`, `FormMacros` (Latte 2).

### nette/di

The container analysis ([dic.md](dic.md)): the compiled containers' metadata and the `Container` lookups typed from
it, the dead-code usage of the generated factory methods. Diff `Container` (`getService()`, `getByName()`,
`createService()`, `getServiceType()`, `hasService()`, `isCreated()`, `getByType()`, `createInstance()`,
`findByType()`, `findByTag()`, `getParameters()`, `getParameter()`, `getServiceDescriptors()`, `addService()`,
`removeService()`, `$aliases`, `$tags`, `$wiring`, `$names`, `$types`, `$factories`), the generated container
(`PhpGenerator`, `ContainerBuilder::exportMeta()`, `Autowiring::getClassList()`, `Extensions\DIExtension`,
`Extensions\ParametersExtension`, `Definitions\*Definition::generateMethod()`) and `ContainerLoader`.

### nette/utils

Form values (`ArrayHash`), date controls (`DateTime`), labels and controls (`Html`); the library also calls
`FileSystem`, `Strings`, `Finder`. Diff `ArrayHash`, `Html`, `DateTime`, `Type`, `Iterables::repeatable()`,
`Callback::toReflection()` and the `SmartObject` trait (events and magic properties of the modelled classes).

### nette/schema

`Configuration` validates the `orisai.nette` options with it. Diff `Expect` (`structure()`, `string()`, `bool()`,
`anyOf()`, `arrayOf()`, `listOf()`), `Elements\Type` and `Structure` (`required()`, `nullable()`),
`Processor::process()` and `onNewContext`, `Context::$path`, the `ValidationException` message.

### nette/caching

The `{cache}` tag of the Latte compile: `DeterministicCacheNode` replaces the bridge's node and its random key, and
the compile cache salts the installed version. Diff `Bridges\CacheLatte\CacheExtension`, `Nodes\CacheNode` (its
properties and `print()`, the `createCache()` key argument), `Runtime`, `CacheMacro` (Latte 2) and
`Storages\DevNullStorage`.

### kdyby/forms-replicator

Replicator containers in form shapes (`FormReplicatorCatalog`, `ReplicatorMethodReturnTypeExtension`) and the body
model of `Replicator\Container` (`models/KdybyReplicatorContainer.php`, `KdybyReplicatorModelTest`). Diff
`Replicator\Container`: `register()` (the `addDynamic` method and its factory argument), the constructor,
`attached()`, `loadHttpData()`, `setFactory()`, `createOne()`, `createDefault()`, `getContainers()`, `getButtons()`,
`createContainer()`, `createComponent()` (never null), `remove()`, the absence of a `getValues()` override, the
`SubmitButton` extension methods and the class docblock.

### shipmonk/dead-code-detector

`DicUsageProvider` (`src/Dic/DeadCode/`). Diff `Provider\MemberUsageProvider`, `ActivatableUsageProvider`,
`NetteUsageProvider` (its overlap with the library's provider), `LatteUsageProvider`, `Graph\ClassMethodUsage`,
`ClassMethodRef`, `ClassPropertyUsage`, `ClassPropertyRef`, `UsageOrigin::createVirtual()`,
`Provider\VirtualUsageData`, the `shipmonk.deadCode.memberUsageProvider` tag and `Rule\DeadCodeRule`.

### ublaboo/datagrid

The templates the grid includes by a path an application hands to it ([latte.md](latte.md)). Diff the methods taking
such a path and the parameters they keep (`DataGrid::setTemplateFile()`, `getTemplateFile()`,
`getOriginalTemplateFile()`, `setItemsDetail()`, `Column\ItemDetail` (`setTemplate()`, `setTemplateParameters()`,
`getTemplateVariables()`), `Column\Column` (`setTemplate()`, `getTemplateVariables()`), `Filter\Filter::setTemplate()`),
the variables `DataGrid::render()` assigns, and in `src/templates/` the include sites of those paths and their
arguments, the `{define}` and `{block}` names and `{extends}`.

## Version facts

What a version does that the library follows, by package. A fact names the test pinning it where one does.

### PHP

- 8.5 and 8.6 are supported versions; CI runs them, and each PHP minor is a row of the table.
- A partial function application in a template is refused by Latte below PHP 8.6 (corpus `expectedFail`).

### phpstan/phpstan

- 2.4.0 is the floor; its APIs are used where they simplify. Its phar bundles nikic/php-parser 5.10.0, so the
  require-dev floor of nikic/php-parser is 5.10.0.
- 2.4 types recursive types and self-referencing aliases (phpstan-src#7257), generic aliases and `@phpstan-type` above
  functions and methods: a global recursive alias passes through `setDefaults()`, `setDefaultValue()`, `{varType}` and
  `@orisai-nette-form-read-type` and resolves (`array{title: string, children: list<Tree>}` in a form's shape), warm
  equal to cold (`RecursiveTypesSpawnTest`). A class-local recursive alias reaches a template by its name, which the
  read-back guard turns into `mixed` ([latte.md](latte.md)). Every type walk of `src/` terminates on such a type
  ([phpstan-workarounds.md](phpstan-workarounds.md#type-traversals-and-recursive-types)).
- 2.4's new `Type` methods are inherited by the library's own types, which extend `ObjectType` or `ObjectShapeType`.
- 2.4's `TypeCombinator::union()` keeps, of two answers each the other's supertype, the other one: where phpstan-nette's
  component-model extension is left on, a form's shape wins over its plain class at `$this['form']`
  (`DynamicForm.expected`, `DynamicForm.forms31.expected`, whose snapshot configuration leaves it on).
- `AnalyserResultFinalizer` builds fixes of `CollectedDataNode` rules only with `--fix`; `FileTypeMapper` keys `v11`
  with the root directory, while the `ftm-[simplified-]<path>` key and the entry shape `SimplifiedAstNameScopeCache`
  relies on hold; `MultipleNodeTypesRule` lets rules register on their concrete nodes (`LatteInternalAccessRule`,
  `FormShapeUnknownAccessRule`, `FormExistenceCheckConstantRule`, `LatteVarTypeExpressionRule`).
- The isset-chain and offset-narrowing workarounds are needed on 2.4
  ([phpstan-workarounds.md](phpstan-workarounds.md#type-inference)). The library's configuration enables none of 2.4's
  new bleeding-edge toggles (witnessed mixed, general-array unions, `fixMissingReturnTypes`,
  `checkAssertTagsCompatibility`).
- 2.4.1: the service definitions the library copies, the `ftm-` key and entry shape are unchanged, and the bundled
  nikic/php-parser is still 5.10.0. `BetterReflectionSourceLocatorFactory` and `TestCaseSourceLocatorFactory` put the
  built-ins every PHP has before userland declarations; the library takes both from the container.
- 2.4.1: `DependencyResolver` no longer makes the types of a class's `@property` and `@method` tags dependencies of
  everything using the class; a read, write or call of such a member still records them. A read set taken from a scope
  pass therefore names such a class only where the body reaches the member (`RenderFactsSnapshotTest`).

### phpstan/phpstan-nette

- The patch applies to 2.0.15 – 2.0.16; `src/`, `extension.neon` and `rules.neon` are what it touches.

### nikic/php-parser

- From 5.9, `CallLike::getArgs()` asserts no partial application; with assertions off it returns the placeholders, which
  are no `Arg` and have no `value`. Creating a closure (`f(...)`, `f(1, ?)`) is never the call, so every method reading
  arguments asks `isPartialFunctionApplication()` (true for both) or is listed in `ArgumentReadsTest` with why a created
  closure cannot arrive: PHPStan asks its extensions about real calls only, the tracer hands the hooks call sites
  (`SummaryBuilder` turns a created closure into a `CallableCreation`), compiled containers and the code Latte generates
  hold none. `isFirstClassCallable()` is asked only where `f(...)` alone answers, its parameters being the callee's.
  `PartialApplicationSpawnTest` analyses a partial application of every read call (DI lookups, component access, links,
  forms reads and writes, rules, a constructor-built form, `setFile()` with discovery on) without an error or warning.

### latte/latte

- The harvest applies and salts the project engine's content type and syntax (`setContentType()`, `setSyntax()`; on
  Latte 2 the content type and the parser's default syntax, `ConfiguredParser`); a template's own `{contentType}` and
  `{syntax}` keep winning where Latte lets them. `Feature::Dedent` and `Feature::MigrationWarnings` (3.1) are copied
  from the harvest, pinned by a spawn of a harvested engine with both features.
- Without mbstring (or nette/utils) `CoreExtension` registers throwing closures for `capitalize`, `firstLower`,
  `firstUpper`, `lower`, `upper` and `webalize`; closure-backed entries have stand-ins (`DefaultCallables`), the stock
  tables are read from the installed engine.
- 3.1.9: `n:attr` names its element (`tag: 'div'`), which the eliminator drops (a named argument, not analysable below
  PHP 8.0).
- 3.1.10, 3.0.28: the compiled class name includes the version, which the analysis salts anyway; sandbox mode compiles
  the PHP 8.5 pipe `|>` to `$this->global->sandbox->pipe()`, a call the eliminator does not know (sandboxed templates
  are not analysed specially). The corpus harvest skips a test Nette Tester skips on the harvesting PHP (`@phpversion`).
- 3.0.29, 3.1.11: the loop tags `{first}`, `{last}`, `{sep}`, `{skipIf}`, `{iterateWhile}` and a `{foreach}`'s `{else}` call the
  internal `$ʟ_it` instead of `$iterator`: `IteratorEliminator` renames the calls to `$latteIterator` and hoists
  `$latteIterator = new CachingIterator([])` beside `$iterator`'s where the loop or its `{else}` calls it, the older
  shape unchanged (`LoopTagsIteratorSpawnTest`, `EliminatorTest`).
- 3.0.29, 3.1.11: arguments of `{include}`, `{embed}`, `{import}`, `{extends}` and `{sandbox}` that unpack or name a key
  dynamically are wrapped in `LR\Helpers::checkArguments()`: `BlockDispatchEliminator` unwraps it
  (`ROLE_CHECKED_ARGUMENTS`), so a `{include block, ...$args}` dispatches as before.
- 3.1.11: deprecation messages name the template file through `Helpers::guessTemplatePosition()` only inside
  `Engine::compile()`, which the library's compile does not call, so `orisai.nette.latte.deprecated` messages and their
  lines do not change; a null byte in a template name is a `CompileException`; node `getIterator()` yields children by
  reference and `IfContentNode` yields its `n:else`.
- 3.0.29, 3.1.12: a filtered `{capture}` stores the filtered value in `$ʟ_tmp` before assigning it; `CaptureEliminator`
  assigns it directly. A `<script>` with data (`type="text/html"`) is captured and printed through
  `LR\HtmlHelpers::sanitizeDataBlock()`; the shell is dropped (`ROLE_CONTENT_SANITIZER`). `<script>` and `<style>` in
  `<svg>` and `<math>` are escaped as markup or CDATA (`escapeForeignText()` of 3.0, `escapeRcData()` of 3.1,
  `escapeCdata()`), unwrapped as any escaping. `{include ...|noescape}` passes its content through a closure where the
  position needs a conversion; every such closure gets `string` parameters. `n:attr` in a `<script>` names the
  attributes already written (`usedNames:`): the eliminator drops every named argument.
- 3.1.12: `|noescape` in `<script>` with data casts the value to a string as `<title>` does since 3.1.8; the cast goes
  with the conversion (`ROLE_UNWRAP_CAST_VALUE`). Without the cast the conversion takes a string only and is kept.
- 3.1: Latte casts the value of `|noescape` in `srcdoc` and in `<svg>` too, inside `escapeAttr()` and `escapeRcData()`,
  which also take a cast the template writes: `WrittenCastNode` prints that one behind a comment, so only Latte's goes.
- 3.1.12: `{include}` hands on `$this->getNamedParameters()` instead of `$this->params`: a positional argument of a
  template no longer reaches the `{parameters}` of the templates it includes, which the analysis never assumed
  (`IncludeSemanticsParityTest`). A numeric name in the parameters of `render()` is dropped too.
- 3.0.29, 3.1.12: a filter, function, constant or argument name that is no PHP name and a second `type` attribute in one
  `<script>` are `CompileException`s, reported as `parseError`; `noCheck` is an alias of `nocheck`; the sandbox changes
  are not modelled.
- 3.0.29: a first-class callable of a mis-cased function compiles, so it is reported as `functionCaseMismatch`; before, it
  failed Latte's pass and was a `parseError` (`CaseSensitiveNamesSpawnTest`).
- 3.0.30, 3.1.13: the content of `<title>`, `<textarea>`, `<noscript>`, `<iframe>`, `<xmp>`, `<noembed>` and `<noframes>`
  is captured and printed through `LR\HtmlHelpers::sanitizeTextContent()`, as a `<script>` with data is: the same shell is
  dropped (`ROLE_CONTENT_SANITIZER`).
- 3.0.30, 3.1.13: content inserted where the scheme of a URL can be formed (`{$url|noescape}`, `{include}` in `href`) goes
  through `LR\HtmlHelpers::sanitizeUrlAttr()`, unwrapped as any escaping; the content type of such a place is
  `html/attr/url`. `|nocheck` on `{include}` and `{block}` is Latte's own there, no unknown filter any more.
- 3.0.30, 3.1.13: a callable of a custom function that does not take the template is
  `$this->global->fn->getAll()['own']` made a closure (`(...)`, on 3.0 `\Closure::fromCallable()`): `FilterRewriter` makes
  it the callable of what the name is registered with. On 3.1 before 3.1.13 it is a `parseError` below PHP 8.6
  (`CaseSensitiveNamesSpawnTest`).
- 3.0.30, 3.1.13: `{breakIf}`, `{continueIf}` and `{skipIf}` in the `{else}` of a `{foreach}` are of the loop around it: the
  iterator is restored before the jump, in a block `IteratorEliminator` flattens. Without a loop around they are a
  `CompileException`, as an empty item of `array(…)` is; both are reported as `parseError`.
- 3.1.13: more statements carry their position (a parameter, `{extends}`, a dynamic `{block}` and `{define}`, `{capture}`,
  `{ifchanged}`, `{for}`, `{iterateWhile}`, a filter of a block, the condition of `{/if}` and `{/while}`, `n:attr`,
  `n:tag`), so a finding there is on the line of its tag; before, it was on that of the next marked statement.
- 3.0.30, 3.1.13: `n:tag` refuses at runtime more changes of an element (`<svg>`, `<math>`, `<object>`, elements read as
  text); the changes `n:tag` refuses are not modelled.
- 2.11.8: `{sandbox}` and `Engine::setSandboxMode()` throw at runtime; the compiled code is that of 2.11.7. The tag is
  reported as `disabledSandbox` (`LatteCompilerTest`).

The Latte bridges of nette/application, nette/forms and nette/caching produce generated code too; they are reviewed
with their package.

### nette/application

- With Latte 2, `TemplateFactory` registers `isLinkCurrent()` and `isModuleCurrent()` for a presenter; with Latte 3
  from 3.2, `UIExtension` registers `|absoluteUrl` (`Helpers::absoluteUrl()`). Both have typed stand-ins
  (`PresenterTemplateCallablesParityTest`, which runs the registrations on the installed release).
- `Multiplier::createComponent()` returns `IComponent` up to 3.2.3 (a factory giving null is a `TypeError`) and
  `?IComponent` from 3.2.4 (the child does not exist); `MultiplierRows` reads the installed declaration.
  A factory giving no component is a `TypeError` in every supported version.
- 3.3: `TemplateFactory` does not add `UIExtension`; `Latte3EngineReader` appends `UIExtension(null)` to a harvested
  engine without one only below 3.3, so `{link}`/`{control}` with a `LatteFactory` not adding it are reported.
- 3.3: `UI\Component` uses `SmartObject` itself (component-model 4 dropped it; `NetteModelFreshnessTest` reads every
  method from its own file, trait methods included) and `{ifCurrent}` is gone (`Latte3Compiler`); on 3.2
  `getPresenter()` declares `bool $throw` (`ParentAccessors`).
- 3.2+: `formatTemplateFiles()`/`formatLayoutTemplateFiles()` fall back to templates next to the presenter
  (`<dir>/<view>.latte`, `@layout.latte` up the module levels) when no `templates/` directory exists; the branch is in
  `FormulaVocabulary`, gated on 3.2 (`FormulaParityTest`).
- 3.3: `sendTemplate()` calls the overridable `completeTemplate()`; a first-party override runs on every path that sends
  the presenter's own template, with that template bound.
- `tryCall()` runs `checkRequirements()` before each action, render and signal method, and the trace does likewise;
  `detectedCsrf()` always ends the request, `canonicalize()`, `lastModified()` and `restoreRequest()` may (both outcomes
  are paths), and `switch()` outside an action or render method throws.
- The trace follows at most 5 `switch()` hops (`Lifecycle::MAX_SWITCHES`) where 3.3 allows 20 at runtime: the limit
  guards the loop of `switch()`, which re-dispatches the same presenter instance with its state; `forward()` creates a
  new presenter and is not followed.
- `onStartup`, `onRender` and `onShutdown` handlers run where `run()` fires them, bound to the fired arguments; a
  control's `onAnchor` handlers run after its constructor and inject methods, before its signal and render
  (`Lifecycle::control()`), as a step the path may skip: Nette fires the event only when the control is attached to a
  presenter;
  handlers wired in the DI container come through the DI bridge (`DicTracing\ContainerEventHandlers`, an
  `EventHandlerSource`). A handler appended to an `on*` event of any class using `Nette\SmartObject` runs where the
  owning class fires the event, when the trace sees the fire; otherwise it stays a possible later arm. The AJAX
  snippet render before `shutdown()` is a documented limitation.
- 3.2+: `#[Requires]` (`AccessPolicy`) restricts `actions`; its other arguments depend on the request.
- `setLayout()` and `$layout` are class-wide, as the default layout: each literal layout is a candidate list, `false`
  none, a dynamic one an opaque.
- Public methods reaching `getPresenter()` or `getUniqueId()` without a direct `lookup()` (`link()`, `isLinkCurrent()`,
  `redirect()`, `flashMessage()`, `getParameterId()`, …) throw on a detached component like the accessors: a second
  table beside the accessors, the same identifier, a tip naming the accessor. The `$presenter`, `$linkCurrent` and
  `$form` magic properties are read through their accessors (`Support\MagicProperties`, `magicAccessor()` of the trace
  hooks).

### nette/component-model

- `getComponentTree()` is not typed: it is no usual use in an application, and generic tooling working with it does
  not type against specific types.
- 4.0: `getComponents()` with a truthy recursive flag or a filter type always throws, and is reported
  (`GetComponentsArgumentsRule`).

### nette/forms

- 3.2+: `getUntrustedValues()` defaults `$returnType` to null and so applies `setMappedType()`;
  `getUntrustedValues(null)` and `getUnsafeValues(null)` apply it on every version. The fixtures pinning it carry
  per-version expectations (`MFormSetMappedTypeGetValues`, `Inference/Fixtures/Type/MappedType.php`).
- A nested container's own `setMappedType()` maps that container's values to the object.
- 3.2+: `Helpers::tryEnumConversion()` maps values onto backed-enum properties (int-backed from 3.2.10), which
  `FormValuesMappedTypeRule` accepts.
- `:integer`/`:float` rules cast only when validation passes: outside a validated context such a rule, `addInteger()`
  and `addFloat()` add `string`, and the mapped-type check compares the validated type.
- 3.3: `addSubmit($name, $caption, $onSubmit)` registers a click handler; closures are recognised, a first-class
  callable handler is not (nor for `onClick[] =`).
- 3.3: `{form scope x}` inside another form is the enclosing form's container `x`.
- `addRule(Form::Filled)` is `setRequired()` and narrows alike.
- Uploads per version: from 3.2 an upload is `FileUpload`, `FileUpload|null` with `setNullable()`; a multi-upload reads
  the list of `FileUpload` once submitted, the single empty `FileUpload` before (not nullable) or `null`
  (`setNullable()`); 3.1 keeps its own behaviour (`null` before submission). The oddity is documented as a framework
  difference.
- 3.3: `Form::Enum` narrows a validated value to the backing values (an int-backed case also to a numeric string, as
  `validateEnum()` accepts); an unknown constant key of `getControlPart()`/`getLabelPart()` is reported
  (`orisai.nette.forms.unknownChoiceItem`).
- A default reads back as written: a `setDefaultValue()`/`setValue()` on the control where the shape is built adds the
  written type outside a validated context; kdyby's last `setFactory()` builds the rows. `setDefaults()`/`setValues()`
  on a form or container are a documented limitation ([forms.md](forms.md)).
- 3.3 removes `getValues(true)`.
- 3.3.2: `BaseControl::setFixedValue()` is read as `setDisabled()->setOmitted(false)->setValue()` and its value checked
  by `FormWriteAccessRule`, both only where `BaseControl` declares it (`MFormFixedValue332`, `WriteFixedValue`).
- 3.3.2: the Latte bridge prints a paired `{label}` or one with attributes through `Runtime::getLabelElement()` and an
  `{input}` with attributes through `getControlElement()`, which `FormsMacroEliminator` turns back into
  `get()->getLabel()`/`->getControl()` (`EliminatorTest`, `FormsShapeFamilyTest`,
  `FormMacroTypingSpawnIntegrationTest`).
- 3.3.2: `ChoiceControl::setValue()` accepts `scalar|Stringable|BackedEnum|null` and compares the value's string form
  with the item keys, which the library follows (gated on `BaseControl::setFixedValue()`, the release's marker); below
  it the declared `string|int|BackedEnum|null` stays (`ControlAcceptedTypeResolver::scalarChoice()`,
  `ChoiceSetValueParityTest`).
- 3.3.2: `UploadControl::getValue()` declares `list<FileUpload>`, which an unresolved upload control reads;
  `getControls()` declares `iterable<string, Control>`, which the narrowed type follows on the whole 3.3 line.

### nette/di

- 3.2.4+: lazy services compile to `newLazyGhost()` closures; `ContainerUsageVisitor` binds the closure's `$service`,
  so their constructors and setups are marked used.
- 3.1.10+: `Container::getParameter()` is typed; the `getParameters()` shape of a container with dynamic parameters is
  open (dynamic parameters are not enumerated).
- 3.2.7/3.2.8: the `$names` map is read (`getServiceNames()` returns `pDO` for `PDO`); `PsrContainer::get()` is a
  receiver resolving names and types as `getService()` and `getByType()` do; `getServiceDescriptors()` needs nothing.
- 3.2: `addService()` writes `$instances`/`$factories` ([dic.md](dic.md)).
- 3.2.9: the NEON replacing operator `!` accepts a non-array value; the library reads no NEON itself, and the
  generated container is unchanged.

### nette/caching

- 4.0: `DeterministicCacheNode::of()` copies every property of the bridge's node, so 4.0's `$tagRanges` reaches the
  print as 3.x's `$endLine` does. 4.0 is allowed in `require-dev`.

### nette/schema

- 1.4's `description()` and JSON-schema export could document the options; if descriptions are added, it is only
  through a compatibility wrapper used when 1.4 is installed, without raising a floor.

### shipmonk/dead-code-detector

- 0.15 stays supported (PHP 7.4). The library's provider is activated by including `dic-dead-code.neon`; the property
  usages of templates, events and the framework by including `dead-code.neon`.
- 1.4: `ActivatableUsageProvider` (absent in 0.15); shipmonk's `NetteUsageProvider` (`containerNeonPaths`, classes NEON
  statements create, static methods factories and setups call) overlaps `DicUsageProvider` ([dic.md](dic.md)).
- 1.5: `LatteUsageProvider` (on by default where latte/latte is installed) reads every public property of a
  `Template` subclass, writes the template factory's variables and reads the members of every object reaching a
  template and the `#[TemplateFilter]`/`#[TemplateFunction]` methods, so `TemplateUsageProvider`'s reads decide
  nothing while it is on. The user guide tells the user to set `shipmonkDeadCode.usageProviders.latte.enabled: false`
  on 1.5+ only; `dead-code.neon` cannot, as 0.15 and 1.4 reject the key (a PHP include setting it only on 1.5+ fails
  where the detector's rules are not loaded, a `PHPStanTestCase` container). The tests pinning template property
  findings switch it off (`Toolkit\DetectorLatteProvider`); `TemplateUsageProviderSpawnTest` pins what it hides.
- 1.6: requires PHPStan 2.3.6; `DeadCodeRule` reads the collected data with `CollectedDataNode::iterate()` and streams
  it into a usage graph, still a `Rule<CollectedDataNode>` with the same identifiers, messages and
  `findDefinerKeys()`; the provider API is unchanged.
- 1.6.1: `BuiltinUsageProvider` no longer marks a constructor used because it overrides a builtin one (a
  `SplFileInfo` subclass's still is), and `VendorUsageProvider` follows traits used by traits; the provider API,
  `DeadCodeRule` and the classes the library names are unchanged.

### ublaboo/datagrid

- 6 names its classes under `Ublaboo\DataGrid\` (`DataGrid`), 7 under `Contributte\Datagrid\` (`Datagrid`): the model
  is the installed major's (`DatagridModel::installed()`); the calls, the include sites and what they pass are the same
  on both (`DatagridModelParityTest`).
- 6 is checked with Latte 2 only (the `latte2`, `lowest` and `php74` profiles); with Latte 3 it is supported without a
  check.
- 7.3: the column and action sites pass their arguments as one expanded array
  (`(expand) ['row' => $row, 'item' => $item, ...$column->getTemplateVariables()]`) instead of named arguments around an
  expand, in the same order.
