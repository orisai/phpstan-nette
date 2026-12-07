Maintainer documentation; the user-facing guide is ../README.md.

# Supported versions

The library models the behaviour of the packages below (the presenter lifecycle, the add methods of forms, the code
Latte generates, …) or calls their API. A release can change what is modelled, so every release of them is reviewed
before the library claims to support it. This page holds the one record of what was checked, the procedure to check a
new release, and the findings of the last review.

## Versions

One row per line of a package: the lowest release the library supports (what `composer.json` allows, the
configuration guard's version rows aside) and the newest release whose changes were reviewed against the library.
A line is the `major.minor` series that receives releases on its own. PHP is checked per minor version: its patch
releases are not reviewed, so its rows name the minor as the newest checked and the guard compares the minor only;
CI runs every checked minor (7.4, 8.3 – 8.6, `php-next` for 8.5 and 8.6). `–` marks a line `composer.json` allows but no
profile installs and nobody reviewed: installing it fails the guard.

| Package | Line | Lowest supported | Newest checked | Checked on |
|---|---|---|---|---|
| `php` | 7.4 | 7.4.0 | 7.4 | 2026-11-19 |
| `php` | 8.0 | 8.0.0 | – | – |
| `php` | 8.1 | 8.1.0 | – | – |
| `php` | 8.2 | 8.2.0 | – | – |
| `php` | 8.3 | 8.3.0 | 8.3 | 2026-11-19 |
| `php` | 8.4 | 8.4.0 | 8.4 | 2026-11-19 |
| `php` | 8.5 | 8.5.0 | 8.5 | 2026-11-19 |
| `php` | 8.6 | 8.6.0 | 8.6 | 2026-11-19 |
| `phpstan/phpstan` | 2.4 | 2.4.0 | 2.4.0 | 2026-12-04 |
| `phpstan/phpstan-nette` | 2.0 | 2.0.8 | 2.0.16 | 2026-12-05 |
| `nikic/php-parser` | 5.10 | 5.10.0 | 5.10.0 | 2026-11-29 |
| `latte/latte` | 2.11 | 2.11.7 | 2.11.7 | 2026-11-17 |
| `latte/latte` | 3.0 | 3.0.26 | 3.0.28 | 2026-11-26 |
| `latte/latte` | 3.1 | 3.1.4 | 3.1.11 | 2026-12-05 |
| `nette/application` | 3.1 | 3.1.15 | 3.1.15 | 2026-11-18 |
| `nette/application` | 3.2 | 3.2.0 | 3.2.13 | 2026-11-18 |
| `nette/application` | 3.3 | 3.3.0 | 3.3.1 | 2026-11-18 |
| `nette/component-model` | 3.0 | 3.0.3 | 3.0.3 | 2026-11-18 |
| `nette/component-model` | 3.1 | 3.1.0 | – | – |
| `nette/component-model` | 3.2 | 3.2.0 | 3.2.1 | 2026-11-18 |
| `nette/component-model` | 4.0 | 4.0.1 | 4.0.2 | 2026-11-18 |
| `nette/forms` | 3.1 | 3.1.15 | 3.1.15 | 2026-11-18 |
| `nette/forms` | 3.2 | 3.2.0 | 3.2.10 | 2026-11-18 |
| `nette/forms` | 3.3 | 3.3.0 | 3.3.2 | 2026-12-05 |
| `nette/di` | 3.1 | 3.1.3 | 3.1.10 | 2026-11-18 |
| `nette/di` | 3.2 | 3.2.0 | 3.2.9 | 2026-12-05 |
| `nette/utils` | 3.2 | 3.2.0 | 3.2.10 | 2026-11-18 |
| `nette/utils` | 4.0 | 4.0.0 | – | – |
| `nette/utils` | 4.1 | 4.1.0 | 4.1.6 | 2026-11-18 |
| `nette/schema` | 1.2 | 1.2.0 | 1.2.5 | 2026-11-18 |
| `nette/schema` | 1.3 | 1.3.0 | – | – |
| `nette/schema` | 1.4 | 1.4.0 | 1.4.0 | 2026-11-18 |
| `nette/caching` | 3.1 | 3.1.4 | 3.1.4 | 2026-11-18 |
| `nette/caching` | 3.2 | 3.2.2 | 3.2.3 | 2026-11-18 |
| `nette/caching` | 3.3 | 3.3.0 | 3.3.1 | 2026-11-18 |
| `nette/caching` | 3.4 | 3.4.0 | 3.4.3 | 2026-11-18 |
| `nette/caching` | 4.0 | 4.0.0 | 4.0.0 | 2026-11-19 |
| `kdyby/forms-replicator` | 2.0 | 2.0.0 | 2.0.0 | 2026-11-18 |
| `kdyby/forms-replicator` | 3.0 | 3.0.0 | 3.0.1 | 2026-11-18 |
| `shipmonk/dead-code-detector` | 0.15 | 0.15.0 | 0.15.1 | 2026-11-18 |
| `shipmonk/dead-code-detector` | 1.4 | 1.4.2 | 1.4.2 | 2026-11-18 |
| `shipmonk/dead-code-detector` | 1.5 | 1.5.0 | 1.5.0 | 2026-12-05 |
| `shipmonk/dead-code-detector` | 1.6 | 1.6.0 | 1.6.0 | 2026-12-07 |

Not listed: `symfony/polyfill-php80` (a polyfill, nothing modelled), `composer-runtime-api` (`InstalledVersions`, the
install data), and the packages the library only names in a type or a message: `nette/http` (`FileUpload` in the
upload controls' value types), `nette/security` (`User` of the template factory variables, read from the factory's
own declaration), `tracy/tracy` (`Debugger::barDump()` in Latte's generated code, part of the Latte shapes). nette/http
and nette/security behaviour is reached only through nette/application and nette/forms, whose rows cover it.

The configuration guard narrows the Latte rows: Latte 3 needs nette/forms ≥ 3.1.7 and nette/application ≥ 3.1.6,
Latte 3.1 needs both ≥ 3.2.7 (`LatteConfigurationCheck`). The Latte 3 floors are the releases that added `Latte\Feature`
and `Engine::$features`, which the compile and the harvest use (`ShapeFamily::supports()`).

## What depends on each package

Per package: what the library models or calls, and the classes and methods to diff when reviewing a release. The
existing drift tests, which a review runs first, are named with it.

### phpstan/phpstan

The library reaches PHPStan internals where no public API exists (ruling 2026-11-18), listed with the reasons in
[phpstan-workarounds.md](phpstan-workarounds.md) and [phpstan-engine.md](phpstan-engine.md). `PharServiceWiringTest`
pins the phar service definitions per version. Diff in the phar:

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
- the per-body scope pass of `ScopeValueTyper` ([phpstan-workarounds.md](phpstan-workarounds.md#template-values-typed-by-a-per-body-scope);
  the walk is the tracing core's `Facts\NodeScopeWalk` since 2026-12-05, reviewed with the core and still pinned here):
  `NodeScopeResolver::processStmtNodesInternal()`, `processFileNodes()`, `suspendNodeGatherers()`,
  `restoreNodeGatherers()`, `InternalStatementResult::getDependencies()`, `ExpressionResultStorage`,
  `MutatingScope::toWalkScope()`, `pushExpressionResultStorage()`, `popExpressionResultStorage()`, `enterTrait()`,
  `StmtHandler\TraitUseHandler` (the aliases it renames a trait method by), `Dependency\DependencyResolver::
  resolveFileDependencies()`, `ResolvedDependencies`, `ValueDependencyCollector::startFile()`, `finishFile()`,
  `noteClassDependency()`, `getExtension()` and its private `analysedFile`, `values`, `dependents`,
  `dependedOnClasses` and `collectedDataRuleValues`, `PhpDoc\TypeStringResolver::resolve()`, and
  `ResultCacheManager::getMeta()` with `parametersNotInvalidatingCache`, which `PhpstanConfigSalt` mirrors, and for the
  loaded extensions `ExtensionVersionProvider::getCacheKey()` and the scoped `PhpStormStubsMap`, found through the `use`
  statement of `ExtensionVersionProvider`'s file (`Tracing\Support\RuntimeOnlySymbols`; if not found, every internal symbol
  counts; `PhpstanConfigSaltTest::testTheRunningPhpLacksStubsOnlyForFewSymbols`)
  (`ScopeValueTyperTest::testThePhpstanInternalsThePassReachesExist`);
- `Rules\Rule`, `MultipleNodeTypesRule`, `Registry`, `LazyRegistry`, `FixableNodeRuleError`, `NodeFix`,
  `Rules\PhpDoc\VarTagTypeRuleHelper` and `WrongVariableNameInVarTagRule` (ported);
- `Reflection\BetterReflection\BetterReflectionSourceLocatorFactory`, `OptimizedSingleFileSourceLocator`,
  `Testing\TestCaseSourceLocatorFactory`, `DependencyInjection\Container::getExtensionsCollection()`;
- `Node\InClassNode`, `PropertyAssignNode`, `MethodReturnStatementsNode`, `Analyser\ExprHandlerRegistry` and the call
  handlers (first-class callables, partial application), `Type\Type` additions, `VerbosityLevel`.

Also read the phpstan.org blog post of a new minor, and check which nikic/php-parser the phar bundles
(`vendor/composer/installed.php` inside the phar).

### phpstan/phpstan-nette

The library patches it (`patches/phpstan-nette-conditional-dynamic-return-types.patch`, switching off its competing
extensions). Check that the patch applies, diff `extension.neon` and the extensions the patch touches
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
   on both releases.
3. Update the shape provenance in [latte-versions.md](latte-versions.md#known-limitations) and the user guide's
   known limitations.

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

The Latte bridges of nette/application, nette/forms and nette/caching produce generated code too; review them with
their package.

### nette/application

The presenter and control lifecycle and the render paths ([tracing.md](tracing.md#the-nette-lifecycle), `NetteModel`),
the template factory variables (`FactoryProvidedVars`), discovery formulas (`FormulaVocabulary`), `#[TemplateVariable]`,
the UI Latte bridge. `NetteModelFreshnessTest`, `ModelledNetteMethodsParityTest`, the lifecycle and factory parity
tests (`tests/Integration/Latte/Parity/`) and `ComponentModelApiFreshnessTest` run the installed code. Diff:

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
- `Controls\*`: `getValue()`, `setValue()`, `setNullable()`, `isNullable()`, the choice controls' items and parts,
  `DateTimeControl` formats, the buttons' `onClick`, the class docblocks the stub restates;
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

Replicator containers in form shapes (`FormReplicatorCatalog`, `ReplicatorMethodReturnTypeExtension`). Diff
`Replicator\Container`: `register()` (the `addDynamic` method and its factory argument), the constructor,
`setFactory()`, `createOne()`, `getContainers()`, `getButtons()`, `createContainer()`, `remove()`, the absence of a
`getValues()` override, the `SubmitButton` extension methods and the class docblock.

### shipmonk/dead-code-detector

`DicUsageProvider` (`src/Dic/DeadCode/`). Diff `Provider\MemberUsageProvider`, `ActivatableUsageProvider`,
`NetteUsageProvider` (its overlap with the library's provider), `Graph\ClassMethodUsage`, `ClassMethodRef`,
`UsageOrigin::createVirtual()`, `Provider\VirtualUsageData`, the `shipmonk.deadCode.memberUsageProvider` tag and
`Rule\DeadCodeRule`.

## The guard

`tests/Unit/Support/SupportedVersionsTest.php` reads the table above; there is no second list. In every profile it
fails when an installed package belongs to no line of the table, to a line with no checked release, or is newer than
the newest checked release of its line — a patch release included — and its message says what to do. It also fails
when the lowest supported release of a package `composer.json` requires is not the declared floor, when a lowest
supported release falls outside the `composer.json` constraint, and when a package `composer.json` requires (PHP and
`symfony/polyfill-php80` aside) has no row. A package a profile does not install is skipped.

The table is parsed rather than generated from a PHP constant: one source, readable where the procedure is, and a
review ends with an edit of this page only.

## Checking for new releases

List the releases newer than the installed ones, per profile (`COMPOSER` and `COMPOSER_VENDOR_DIR` as `make` sets
them for `PROFILE=<name>`):

```
composer outdated --direct --all --format=json
composer show --all <package>
```

`outdated` reports the newest release `composer.json` allows; `show --all` lists every release, so a patch release of an
older line (e.g. latte/latte 3.0.x beside 3.1.x) is seen too. A release outside the `composer.json` constraint (a new
major, latte/latte 3.2 behind the `conflict`) is a support decision, not a check.

To review a release:

1. Read its release notes (GitHub releases of the package) and, for PHPStan, the phpstan.org blog post of the minor.
2. Read the package's documentation of what the library models (doc.nette.org, latte.nette.org, phpstan.org) for
   added, changed and removed features.
3. Diff the classes listed for the package below between the newest checked release and the new one, e.g.
   `git diff v3.1.8 v3.1.9 -- src/Latte/Essential/` in a clone of the package.
4. Install the release in its profile (`make update`, `make profile PROFILE=<name>`), run `make phpstan` and
   `make tests` there, and the package's extra steps below.
5. Support what was added or changed, or record it under [findings](#findings) when it needs a decision; then raise
   the newest checked release and the date in the table, in the same commit as the support.

## PHPStan 2.4.0

Reviewed 2026-12-04 against 2.3.7 (the phars' `src/` and `conf/` diffed, the release notes read; the shared study of the
three packages is the core's `docs/internals/phpstan-2.4.md`). The phar bundles nikic/php-parser 5.10.0, reviewed on
2026-11-29, so the require-dev floor is 5.10.0.

| Change in 2.4.0 | Effect on the library | Action |
|---|---|---|
| Recursive types and self-referencing aliases (phpstan-src#7257), generic aliases (#7287), `@phpstan-type` above functions and methods (#7295) | `RecursiveTypesSpawnTest`'s smoke test runs for real: a global recursive alias passes through `setDefaults()`, `setDefaultValue()`, `{varType}` and `@form-read-type` and resolves (`array{title: string, children: list<Tree>}` in the form's shape, `string` for `$tree['title']`); no recursion marker or internal error, warm equals cold. A class-local recursive alias reaches a template by its name, which the read-back guard turns into `mixed` | the class-existence skip deleted; [latte.md](latte.md#recursive-types-phpstan-src7257) updated |
| `Type` gains `toExactNumberSet()`, `getKindMask()`, `getStringRefinement()`, `tryUnion()`, `tryIntersect()`, `hasUnresolvedTemplateArgumentType()` | the own types (`FormShapeType`, `FormReplicatorType`, `FormControlType`, `FormMappedValuesType`, `ContainerMissingServicesType` extend `ObjectType`, `FormValuesObjectShapeType` extends `ObjectShapeType`) inherit them | none |
| `TypeCombinator::union()` normalised through the `Type` methods (#7195) | of two answers each the other's supertype the other one is kept: `FormShapeType` and the plain `ObjectType` of its class are such a pair, so where phpstan-nette's component-model extension is left on (against the user guide) the form's shape now wins over its plain class at `$this['form']` | `DynamicForm.expected` and `DynamicForm.forms31.expected` (whose snapshot configuration leaves phpstan-nette's extension on): `handleSubmitted()`'s values are the open shape, and its `setMappedType()` reports the two containers the DTO lacks |
| Conditional expressions kept through loop joins (#7182), variables destructured from a union of shapes tied (#7260), narrowed mutable properties forgotten in closures that may run later (#7263), `@phpstan-assert-if-true` on a non-`bool` method reported (`assert.nonBool`) | seven new findings of the library's own code: four always-false halves of a null or empty check after a loop or a destructuring, a property read in an arrow function, an assert tag on `?String_` | fixed in the code (`ContainerModel`, `TracedFormShapes`, `RenderTimeCustoms`, `FormMacroTypeResolver`, `AnalysisPipeline`, `ControlExistence`) |
| `ResultCacheManager`: a value dependency's key is always read back; collected data spooled to a file (#6976); `AnalyserResultFinalizer` builds fixes of `CollectedDataNode` rules only with `--fix` (#7310) | `ResultCacheValueExtension` and `ResultCacheMetaExtension` unchanged; the library's `CollectedDataNode` rules are never reused (`RerunValueExtension`); `WarmRunCostSpawnTest`'s counts are the same on 2.4.0 (`memo pairing` 3 per run, cold `adds collect` 3, nothing re-analysed warm) | none |
| `FileTypeMapper`: function-level aliases in the name scope, cache key `v11` with the root directory | `SimplifiedAstNameScopeCache` keys on `ftm-[simplified-]<path>` and the entry shape, both unchanged; the `PathRoutingParser` check is the same | none |
| Parsers, `conf/parsers.neon`, `conf/services.neon`, `ValueDependencyCollector`, `CollectedDataNode`, `Collector`, `BootstrapFilesRunner`, `TypeStringResolver`, `TraitUseHandler`, `DependencyResolver`, `Registry`, `LazyRegistry`, `InClassNode`, `PropertyAssignNode`, `ExprHandlerRegistry`, `VarTagTypeRuleHelper`, the expression type resolver loop | unchanged | none |
| `MethodReturnStatementsNode` yields carry their scopes, `FileExcluder` excludes the files under a matched directory, `NodeScopeResolver`/`MutatingScope` internals | the scope pass's entry points exist (`ScopeValueTyperTest`) | none |
| The isset-chain (`FormExistenceCheckTypeResolver`) and offset-narrowing (`ComponentAccessTypeResolver::offsetGetType()`) workarounds | both still needed on 2.4.0 ([phpstan-workarounds.md](phpstan-workarounds.md#type-inference)) | kept |
| Bleeding edge: witnessed mixed (#7278), general-array unions kept apart (#7211), `fixMissingReturnTypes`, `checkAssertTagsCompatibility` | not enabled by the library's configuration | none |

## Findings

The review of 2026-11-18 compared the library with the installed releases of every row above (all profiles) and
their release notes. The newer upstream releases found since were reviewed on 2026-11-19 and are in the table now:

| Package | Release | Result |
|---|---|---|
| `latte/latte` | 3.1.9 | installed in the primary set; `n:attr` names its element (`tag: 'div'`), which the eliminator drops (a named argument, not analysable below PHP 8.0); `{include …\|noescape}` in attribute and RCDATA context, URL attributes of `n:attr` and the new `HtmlHelpers` compile without findings; partial function application is refused by Latte below PHP 8.6 (corpus `expectedFail`); default corpus refreshed (45d7ec0) |
| `nikic/php-parser` | 5.10.0 | reviewed 2026-11-29 against 5.9.0 (installed by every profile but `lowest`): parser and lexer speed-ups (tables read into locals, `T_BAD_CHARACTER`/comment checks on a local id), a fast path for single-quoted strings without a backslash, `NameResolver` reorganised with the same public methods, `ConstExprEvaluator` unpacking string keys as PHP 8.1 does (the library does not use it), a docblock fix in `Builder\Trait_`; no node class, `CallLike`, `Arg`, placeholder, `ParserFactory`, `NodeTraverser`, `NodeVisitor` or `NodeFinder` change |
| `latte/latte` | 3.1.10, 3.0.28 | reviewed 2026-11-26 (installed in the primary set and `latte30`): the generated code of a template outside sandbox mode is unchanged; the configuration signature (the compiled class name) gains the version, which the analysis salts anyway; a positional argument after an unpacked one no longer warns; sandbox mode forbids the superglobals as variables and compiles the PHP 8.5 pipe `|>` to `$this->global->sandbox->pipe()`, a call the eliminator does not know (sandboxed templates are not analysed specially; recorded, no support needed); `convertHtmlToRcData()` escapes a trailing `</t…` prefix (runtime only); default and `latte30` corpora refreshed, the harvest now skips a test Nette Tester skips on the harvesting PHP (`@phpversion`: the new sandbox pipe test needs 8.5) |
| `latte/latte` | 3.1.11 | reviewed 2026-12-05 against 3.1.10 (installed in the primary set and `php-next`; no 3.0 release since 3.0.28): the loop tags `{first}`, `{last}`, `{sep}`, `{skipIf}`, `{iterateWhile}` and a `{foreach}`'s `{else}` call the internal `$ʟ_it` instead of `$iterator`, so a template overwriting `$iterator` keeps them working (eceecea3), which the rewritten loop did not assign (`variable.undefined $ʟ_it` on every such tag): `IteratorEliminator` renames the calls to `$latteIterator` and hoists `$latteIterator = new CachingIterator([])` beside `$iterator`'s where the loop or its `{else}` calls it, the older shape unchanged (`LoopTagsIteratorSpawnTest`, `EliminatorTest`); arguments of `{include}`, `{embed}`, `{import}`, `{extends}` and `{sandbox}` that unpack or name a key dynamically are wrapped in `LR\Helpers::checkArguments()` (92e2c1f9), which hid the array from the block dispatch (a `{include block, ...$args}` stayed a `renderBlock()` call): `BlockDispatchEliminator` unwraps it (`ROLE_CHECKED_ARGUMENTS`, Latte 3.1 only), the findings equal 3.1.10's; `IterateWhileNode::$key`/`$value` and `TagParser::parseCallArguments()` removed (the library uses neither); `IfContentNode` yields its `n:else` to node traversals and `getIterator()` of every node yields its children by reference (the library's node walks read more, no fixture changed); `Block::$name` writable; deprecation messages name the template file through `Helpers::guessTemplatePosition()` only inside `Engine::compile()`, which the library's compile does not call, so `orisai.nette.latte.deprecated` messages and their lines are unchanged; a null byte in a template name is a `CompileException`; sandbox: dynamic property names cast to string, `\|sort`/`\|group` read through the policy, `createSafePolicy()` drops `\|query` and `\|escapeJs` (sandboxed templates are not analysed specially); raw snapshots of `control-flow`, `foreach-iterator` and `scoped-foreach` re-recorded (the `$ʟ_it` calls), their processed ones read `$latteIterator`; default corpus refreshed (new upstream tests analysed, the `Compiler.errors` indices shifted) |
| `phpstan/phpstan` | 2.3.7 | installed by `php-next`; type-inference fixes only (merged-call resolution and the generalization of constant arrays in `MutatingScope`, ternary arm narrowing after an assign, the left side of `??` in a condition, conditional types kept apart in `TypeCombinator::union()`, a `range()` throw type); no class or service the library reaches changed, the phar bundles the same nikic/php-parser 5.9.0; the render-facts snapshot now relativizes the vendor directory, which differs per profile |
| `nette/caching` | 4.0.0 | allowed in `require-dev` and installed in the primary set; `DeterministicCacheNode::of()` copies every property of the bridge's node, so 4.0's `$tagRanges` reaches the print as 3.x's `$endLine` did (3525475) |
| `phpstan/phpstan` | 2.4.0 | reviewed 2026-12-04 and made the floor (every profile installs it, the 2.3 row and php-parser's 5.9 row are gone); see [PHPStan 2.4.0](#phpstan-240) |
| `phpstan/phpstan-nette` | 2.0.16 | reviewed 2026-12-05 against 2.0.15 (installed by every profile but `lowest`): CI, mutation testing and `.gitattributes` only (the `e2e` and `.agents` directories left out of the archive); `src/`, `extension.neon` and `rules.neon` unchanged, the patch applies |
| `nette/di` | 3.2.9 | reviewed 2026-12-05 against 3.2.8 (installed in the primary set, `latte2-nette32`, `latte30` and `php-next`; no 3.1 release since 3.1.10, 3.3.0-RC1 is a pre-release): the NEON replacing operator `!` accepts a non-array value (`Config\Replacement`, resolved by `Compiler::processSchema()` and `DefinitionSchema::normalize()`), `ContainerLoader` accepts a `void` generator and invalidates opcache only for a container file it loaded before, `DependencyChecker` skips the empty file of an internal class, `Reference::isType()`/`isSelf()` gain assert tags, `ContainerPanel` hides sensitive keys; the generated container (`PhpGenerator`, `exportMeta()`, the definitions' `generateMethod()`), `Container`, `Autowiring`, `DIExtension` and `ParametersExtension` unchanged, so the compiled containers the analysis reads and their lookups are the same; the library reads no NEON itself |
| `nette/forms` | 3.3.2 | reviewed 2026-12-05 against 3.3.1 (installed in the primary set and `php-next`; no 3.1 or 3.2 release since 3.1.15 and 3.2.10): `BaseControl::setFixedValue()` (`setDisabled()->setOmitted(false)->setValue()`) is read by the forms trace as those three calls and its value checked by `FormWriteAccessRule`, both only where `BaseControl` declares it (`MFormFixedValue332`, `WriteFixedValue`), and the tree's freshness test follows a chain of calls returning their receiver; the Latte bridge prints a paired `{label}` or one with attributes through `Runtime::getLabelElement()` and an `{input}` with attributes through `getControlElement()`, which `FormsMacroEliminator` turns back into 3.3.1's `get()->getLabel()`/`->getControl()` (`EliminatorTest`, `FormsShapeFamilyTest`, `FormMacroTypingSpawnIntegrationTest`); `getControlPart()`/`getLabelPart()` throw for a string instead of returning null (runtime only); `ChoiceControl::setValue()` loses its PHPDoc and throws for a value neither scalar nor `Stringable`, which the accepted set of a single-choice control follows from 3.3.2 (F11, `ControlAcceptedTypeResolver::scalarChoice()`, `ChoiceSetValueParityTest`); `UploadControl::getValue()` declares `list<FileUpload>`, which an unresolved upload control reads (`DynamicForm.expected` on 3.3.2); `getControls()` declares `iterable<string, Control>`, which the narrowed type follows on the whole 3.3 line (its generator always yielded the names); `getValues()`/`getUntrustedValues()` check `'array'` first in their conditional return type, the error properties are lists, `DateTimeControl::validateMinMax()` takes an empty value as in no range (none of them modelled); stub, `VendorCatalogFreshnessTest` and the add methods unchanged |
| `shipmonk/dead-code-detector` | 1.5.0 | reviewed 2026-12-05 against 1.4.2 (installed by every profile on PHP 8.1+; `php74` keeps 0.15.1, `lowest` 0.15.0): the new `LatteUsageProvider` (on by default where latte/latte is installed, `shipmonkDeadCode.usageProviders.latte.enabled`) reads every public property a subclass of `Nette\Bridges\ApplicationLatte\Template` declares, writes the template factory's variables, and reads the members of every object a template parameter or a `$template->x = …` value references (transitively) and the `#[TemplateFilter]`/`#[TemplateFunction]` methods: a template class property is never reported unread, so `TemplateUsageProvider`'s reads decide nothing while it is on (S1); the tests pinning template property findings switch it off (`TemplateUsageProviderSpawnTest`, the Latte invalidation matrix, through `Toolkit\DetectorLatteProvider`) and `TemplateUsageProviderSpawnTest` pins what it hides; the user guide says to switch it off with `dead-code.neon`; `NetteUsageProvider` also marks the classes NEON statements create and the static methods factories and setups call, an overlap with `DicUsageProvider` as before ([dic.md](dic.md)); `MemberUsageProvider`, `ActivatableUsageProvider`, `ClassMethodUsage`, `ClassMethodRef`, `ClassPropertyUsage`, `ClassPropertyRef`, `UsageOrigin`, `VirtualUsageData`, the tag and `DeadCodeRule` unchanged |
| `shipmonk/dead-code-detector` | 1.6.0 | reviewed 2026-12-07 against 1.5.0 (installed by every profile on PHP 8.1+; `php74` keeps 0.15.1, `lowest` 0.15.0): requires PHPStan 2.3.6 (the library's floor is 2.4.0); `DeadCodeRule` reads the collected data with `CollectedDataNode::iterate()` and streams each unpacked usage into a usage graph whose edges keep only a propagation flag, still a `Rule<CollectedDataNode>` with the same identifiers, messages and `findDefinerKeys()`; the usage cache stores each usage as a flat JSON list (internal to the detector); `DebugUsagePrinter` records the walk's edges itself, `OutputEnhancer` and so the `debug.usagesOf` origin lines with the provider's note unchanged; `EnumUsageProvider` reads `from()`, `tryFrom()` and `cases()` first-class callables and skips placeholders through `getRawArgs()`; `ApiPhpDocUsageProvider` reads doc comments from native reflection; the `filterOutUnmatchedInlineIgnoresDuringPartialAnalysis` formatter only wraps (the library does not use it); `MemberUsageProvider`, `ActivatableUsageProvider`, `NetteUsageProvider`, `LatteUsageProvider` (the user guide's notice holds, `shipmonkDeadCode.usageProviders.latte.enabled` unchanged), `ClassMethodUsage`, `ClassMethodRef`, `ClassPropertyUsage`, `ClassPropertyRef`, `UsageOrigin`, `VirtualUsageData` and the tag unchanged; the dead-code, DI usage and template invalidation tests pass on 1.6.0 unchanged |

Each finding: package and version, what changed, what the library does today, the proposed support.

Status (fixes of 2026-11-19 unless noted; "open" = not done in this pass, "decision" = needs the owner, see the
item):

| Finding | Status |
|---|---|
| L1, L2 | fixed in 7078879 |
| A1 | fixed in 6a9b086 |
| D1 | fixed in d90a103 |
| L3 | fixed in 65dbbe7: floors raised to 3.0.26 and 3.1.4 |
| L4 | fixed: the harvest applies and salts the engine's content type and syntax, on Latte 2 the content type and the parser's default syntax (`ConfiguredParser`) |
| L5 | fixed in e743e8f |
| L6 | fixed in 89a6cc3 (a spawn pin of a harvested engine with both features) |
| L7 | fixed in 9e4d1b7 |
| N1 | fixed in f8d3f7e (nette/application 3.2.3+, where the branch first appears) |
| N2 | fixed in 64a3d9d (nette/application 3.3: a first-party `completeTemplate()` override runs on the paths that send the presenter's own template) |
| N3 | already fixed in 85d22ee (corrections round): action, render and signal methods run as `tryCall()` |
| N4 | `detectedCsrf()` fixed in d1f68f4, `switch()` outside an action or render method in 85d22ee; `canonicalize()`, `lastModified()` and `restoreRequest()` have both outcomes; the switch limit stays 5 and its difference from 3.3's 20 is documented (rulings 2026-11-19) |
| N5 | handlers the presenter appends run at their points, bound to the fired arguments (0e70434, 1f06e4d); the AJAX limitation documented; DI-wired handlers fixed (`DicTracing\ContainerEventHandlers`, an `EventHandlerSource`) |
| N6 | fixed in 795ab69 (`actions`; the other arguments depend on the request) |
| N7 | fixed in 6610597 (class-wide, as the default layout: each literal layout is a candidate list, `false` none, a dynamic one an opaque) |
| N8 | `getComponentTree()` is not typed (ruling 2026-11-19, the typing of 2724367 removed); `getComponents()` with a truthy recursive flag or filter type on component-model 4 reported (`GetComponentsArgumentsRule`) |
| N9 | methods fixed in 7d687c6 (second table); the `$presenter`, `$linkCurrent` and `$form` magic properties fixed (`Support\MagicProperties`, `TraceHooks::magicAccessor()`) |
| F1 | fixed in 7b30e4c (per-version expectations) |
| F2 | fixed in 56808f5 |
| F3 | fixed in 10d5d11 |
| F4 | fixed: outside a validated context an `:integer`/`:float` rule, `addInteger()` and `addFloat()` add `string` (ruling 2026-11-19); the mapped-type check compares the validated type |
| F5 | fixed in 1317c3f (closures; a first-class callable handler is not recognised for `onClick[] =` either) |
| F6 | fixed in 3a185e9 |
| F7 | fixed in c8043c6 |
| F8 | fixed (uploads per version: 3.2+ `FileUpload`, `FileUpload\|null` with `setNullable()`; a multi-upload reads the list once submitted, one empty `FileUpload` or `null` before; 3.1 `null` before; ruling 2026-11-19) |
| F9 | fixed: `Form::Enum` narrows a validated value to the backing values (an int-backed case also to a numeric string, as `validateEnum()` accepts); an unknown constant key of `getControlPart()`/`getLabelPart()` is reported on nette/forms 3.3 (`orisai.nette.forms.unknownChoiceItem`) |
| F11 | fixed: from 3.3.2 (gated on `BaseControl::setFixedValue()`, the release's marker) a single-choice control accepts `scalar\|Stringable\|BackedEnum\|null` and a constant value's string form is checked against the items; below it the declared `string\|int\|BackedEnum\|null` stays (owner ruling 2026-12-06: follow the vendor from 3.3.2) |
| F10 | fixed: forms.md no longer claims the read types hold regardless of writes; a `setDefaultValue()`/`setValue()` on the control where the shape is built adds the written type outside a validated context; kdyby's last `setFactory()` builds the rows; `setDefaults()`/`setValues()` on a form or container: open, documented as a limitation, needs a decision ([follow-ups](follow-ups.md#forms)) |
| P1 | fixed in 89e91f2 |
| P2 | fixed in 5ba4ebe; audit of 2026-11-19: of 147 `getArgs()` calls, 76 have no partial-application guard in their own function — the tracer's call sites (`SummaryBuilder` turns a partial application into a `CallableCreation`, never a `CallSite`), the Forms analyzer behind `FirstClassCallableDetector::inSubtree()` or on `new`/compiled-container nodes, and PHPStan entry points; `PartialApplicationSpawnTest` analyses a partial application of every read call (DI lookups, component access, links, forms reads and writes, rules, a constructor-built form, `setFile()` with discovery on) without an error or warning |
| P4 | fixed in dd52ae5 |
| P5 | `getParameter()` fixed in 23acd47; the shape of a container with dynamic parameters is open (ruling 2026-11-19) |
| P6 | the `$names` map fixed in 0045698, `PsrContainer::get()` typed; `getServiceDescriptors()`: closed, no action (ruling 2026-11-19) |
| P3 | the floor is 2.3.6 and the 2.3.5-only branches are gone (ruling 2026-11-19); the 2.3.6 APIs were not adopted where they would not simplify anything yet |
| P8 | closed, no change (ruling 2026-11-19); the `containerNeonPaths` overlap is described in dic.md |
| P9 | closed: descriptions would need text for every option and nothing exports the schema (ruling 2026-11-19 allows it) |
| P7 | fixed in 3525475 |
| S1 | closed: left to the user (owner ruling 2026-12-06, "just a doc notice"): the user guide's notice says to set `shipmonkDeadCode.usageProviders.latte.enabled: false` on the detector 1.5+ only (0.15 and 1.4 reject the key); no runtime notice, no rule, `dead-code.neon` unchanged |

Implemented in this review:

- **L1** nette/application 3.1–3.3 with Latte 2: `TemplateFactory` registers `isLinkCurrent()` and
  `isModuleCurrent()` for a presenter; the Latte 2 function table lacked them, so both were `function.notFound`. Now
  typed stand-ins as on Latte 3.
- **L2** nette/application 3.2+ with Latte 3: `UIExtension` registers `|absoluteUrl` for a presenter; it was an unknown
  filter. Now `Helpers::absoluteUrl()` from nette/application 3.2 on. Both pinned by
  `PresenterTemplateCallablesParityTest`, which runs the registrations on the installed release.
- **A1** nette/application 3.3: `UI\Component` uses `SmartObject` itself (component-model 4 dropped it).
  `NetteModelFreshnessTest` read every method body from the class's file, so trait methods were sliced from the wrong
  lines and its `__call`/`__get`/`__set` went unreviewed; it now reads the method's own file (and lists the
  SmartObject methods of the older profiles the fix exposed).
- **D1** Stale version facts corrected: `addService()` writes `$instances`/`$factories` on nette/di 3.2 ([dic.md](dic.md));
  `getPresenter()` declares `bool $throw` again on nette/application 3.2 (component.md, `ParentAccessors`);
  `{ifCurrent}` is dropped by nette/application 3.3, not by Latte 3 (`Latte3Compiler`); nette/forms 3.3 removed
  `getValues(true)` ([forms.md](forms.md)).

The findings as reported, each resolved as the status table says (only F10's `setDefaults()`/`setValues()` part is open):

Latte

- **L3** latte/latte 3.0.0–3.0.25 and 3.1.0–3.1.3 lack `Latte\Feature` and `Engine::$features`, which
  `Latte3Compiler::createFixedEngine()`, `createHarvestedEngine()` and `Latte3EngineReader` use unconditionally: an
  internal error on the first compile. `composer.json` and the configuration guard allow them. Raise the floors to
  3.0.26 and 3.1.4 (composer, guard, table), or add a pre-`Feature` path (`setStrictTypes()`).
- **L4** latte/latte 3.0/3.1: the harvest copies extensions, functions, providers and features, not
  `setContentType()` or `setSyntax()`; a text-mail or double-brace engine compiles as single-brace HTML. Read both
  private properties in the engine readers, apply them, salt them — or document as a limitation.
- **L5** latte/latte 3.0/3.1 without mbstring: `CoreExtension` registers throwing closures for `capitalize`,
  `firstLower`, `firstUpper`, `lower`, `upper` (and `webalize` without nette/utils); the Latte 3 table has no fallback,
  so `FilterTable` throws a `LogicException`. Add fallbacks as the Latte 2 adapter has, or a guard message.
- **L6** latte/latte 3.1: `Feature::Dedent` and `Feature::MigrationWarnings` are copied from the harvest but have no
  fixture outside the corpus.
- **L7** nette/application 3.3: `TemplateFactory` no longer adds `UIExtension`; `Latte3EngineReader` still appends
  `UIExtension(null)` to a harvested engine without one, hiding the runtime failure of `{link}`/`{control}` with a
  `LatteFactory` that does not add it. Append only below 3.3 (adds findings).

nette/application

- **N1** 3.2+: `formatTemplateFiles()`/`formatLayoutTemplateFiles()` fall back to templates next to the presenter
  (`<dir>/<view>.latte`, `@layout.latte` up the module levels) when no `templates/` directory exists — the recommended
  layout of 3.2/3.3. `FormulaVocabulary` emits only `templates/` candidates, so such presenters get wrong views and
  layouts. Add the branch gated on 3.2 and a `FormulaParityTest` case.
- **N2** 3.3: `sendTemplate()` calls the overridable `completeTemplate()`; a first-party override setting variables or
  the file is not run by the trace.
- **N3** all: `tryCall()` runs `checkRequirements()` before each action, render and signal method; the lifecycle runs
  it once per class.
- **N4** all: `detectedCsrf()` always ends the request, `canonicalize()`, `lastModified()` and `restoreRequest()` may;
  the model lets the path run on. `switch()` outside action/render throws. 3.3 caps switches at 20
  (`Lifecycle::MAX_SWITCHES` is 5).
- **N5** all: the steps of `Presenter::run()` the lifecycle omits — `AccessPolicy` and `checkHttpMethod()` (3.2+),
  the `onStartup`/`onRender`/`onShutdown` handlers, persistent-component autoload, the AJAX snippet render before
  `shutdown()` (worth a known-limitations entry).
- **N6** 3.2+: `#[Requires]` (`AccessPolicy`) restricts actions, methods and signals; not modelled (only drops paths).
- **N7** all: `setLayout()` and `$layout` are not modelled: `setLayout('admin')` and a path layout are not linked.
- **N8** component-model 3.1+: `getComponentTree()` is not typed; 4.0 `getComponents()` with arguments always throws
  (an optional rule).
- **N9** all: public methods reaching `getPresenter()`/`getUniqueId()` without a direct `lookup()` (`link()`,
  `redirect()`, `flashMessage()`, …) also throw on a detached component; outside the attachment table.

nette/forms

- **F1** 3.2+: `getUntrustedValues()` defaults `$returnType` to null and so applies `setMappedType()`;
  `getUntrustedValues(null)` and `getUnsafeValues(null)` apply it on every version. The library applies it only to
  `getValues()` (`FormGetValuesDynamicReturnTypeExtension`, `FormAccessExpressionTypeResolver`): a wrong type. The
  fixtures pinning the current answer (`MFormSetMappedTypeGetValues`, `Inference/Fixtures/Type/MappedType.php`) run
  on every profile and need per-version expectations.
- **F2** all: a nested container's own `setMappedType()` is ignored by the values projection (`FormValuesProjector`);
  vendor returns the mapped object. Mirror `replicatorItemType()`.
- **F3** 3.2+: `Helpers::tryEnumConversion()` maps values onto backed-enum properties (int-backed from 3.2.10);
  `FormValuesMappedTypeRule` reports them as not accepted.
- **F4** all: `:integer`/`:float` cast only when validation passes; the cast type is given in `onError`,
  `onValidate` and `getUntrustedValues()` too.
- **F5** 3.3: `addSubmit($name, $caption, $onSubmit)` registers a click handler; only `onClick[] =` is recognised.
- **F6** 3.3: `{form scope x}` inside another form is the enclosing form's container `x`; `NodeFormSiteCollector`
  opens a new form site.
- **F7** all: `addRule(Form::Filled)` is `setRequired()`; only `setRequired()` narrows.
- **F8** 3.2+: `UploadControl::getValue()` is never null unless `setNullable()` (new on it); `addMultiUpload()` before
  submission returns a single empty `FileUpload`. The catalog types are those of 3.1.
- **F9** 3.3: `Form::Enum` is not in the rule catalog (a narrowing, not a cast); unknown choice part keys now throw in
  `getControlPart()`/`getLabelPart()`.
- **F11** 3.3.2: `ChoiceControl::setValue()` lost its `@param string|int|\BackedEnum|null` and checks at runtime only that
  the value is scalar, `Stringable`, a `BackedEnum` or null before comparing its string form with the item keys; the
  library's accepted set of a choice control stays `string|int|BackedEnum|null`, so a float, bool or `Stringable` whose
  string form is a key is reported though Nette accepts it (as it did before 3.3.2, without a check). Widen the set on
  3.3.2 (on every line?) or keep the stricter contract. Ruled 2026-12-06: widen on 3.3.2 and up, keep the declared set
  below.
- **F10** all: a default written with `setDefaults()` is read back unconverted (an int from a text input), contrary to
  forms.md's claim that read types are sound regardless of submission; kdyby's `setFactory()` is not modelled.

PHPStan, php-parser, DI, caching, dead-code detector

- **P1** phpstan 2.3.0: `MultipleNodeTypesRule` lets `LatteInternalAccessRule`, `FormShapeUnknownAccessRule`,
  `FormExistenceCheckConstantRule` and `LatteVarTypeExpressionRule` register on their concrete nodes instead of
  filtering `Expr`/`Stmt`.
- **P2** php-parser 5.9 (bundled by PHPStan 2.3.5+): `CallLike::getArgs()` asserts no partial application; about 86
  `isFirstClassCallable()` guards before `getArgs()` should be `isPartialFunctionApplication()` (exposure low while
  `php` stops at 8.4).
- **P3** phpstan 2.3.6: `CollectedDataNode::iterate()`, the `Type` arithmetic methods (for `AssignedValueTyper`, then the typer of template values), float
  ranges — each needs the floor raised to 2.3.6.
- **P4** nette/di 3.2.4+: lazy services compile to `newLazyGhost()` closures; `ContainerUsageVisitor` does not bind the
  closure's `$service`, so their constructors and setups are not marked used.
- **P5** nette/di 3.1.10+: `Container::getParameter()` is not typed, dynamic parameters are missing from the metadata
  snapshot.
- **P6** nette/di 3.2.7/3.2.8: `getServiceDescriptors()`, the `$names` map (`getServiceNames()` returns `pDO` for
  `PDO`), `PsrContainer::get()`.
- **P7** nette/caching 4.0: see the table above — copy `tagRanges`, or wrap the original node; and a `require`/`conflict`
  decision.
- **P8** shipmonk/dead-code-detector 1.4.2: `ActivatableUsageProvider` (absent in 0.15); shipmonk's
  `NetteUsageProvider` `containerNeonPaths` overlaps `DicUsageProvider` (worth a sentence in dic.md).
- **S1** shipmonk/dead-code-detector 1.5: its `LatteUsageProvider` marks every public property of a typed template read
  and every member of an object reaching a template used, which makes `TemplateUsageProvider`'s precise reads (the
  owner's "Do so", not vacuous) moot. `dead-code.neon` cannot switch it off for 0.15 and 1.4, whose parameter schema
  lacks the key (a PHP include setting it only on 1.5+ fails where the detector's rules are not loaded, e.g. a
  `PHPStanTestCase` container); the user guide asks the user to set it. Decide: switch it off in `dead-code.neon` (the user loses the detector's reads of view
  objects and filter attributes, which the analysed templates mostly cover), report the combination, or leave it to the
  user. Ruled 2026-12-06: leave it to the user with a notice in the user guide.
- **P9** nette/schema 1.4: `description()` and JSON-schema export could document the options (floor 1.4).
