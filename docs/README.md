# PHPStan Nette

PHPStan understands Nette DI containers, Nette Forms, Latte templates and how they connect

## Content

- [Why do you need it?](#why-do-you-need-it)
- [Quick start](#quick-start)
	- [Patch phpstan-nette](#patch-phpstan-nette)
	- [Set up DI](#set-up-di)
	- [Set up Forms](#set-up-forms)
	- [Set up Latte](#set-up-latte)
	- [Set up Bridges](#set-up-bridges)
- [Configuration](#configuration)
	- [Tracing options](#tracing-options)
	- [DI options](#di-options)
	- [Forms options](#forms-options)
	- [Latte options](#latte-options)
	- [Bridges options](#bridges-options)
	- [Loader paths](#loader-paths)
	- [Narrowing store lifecycle](#narrowing-store-lifecycle)
	- [Dead code detection](#dead-code-detection)
	- [Validation](#validation)
	- [Result cache](#result-cache)
- [Debugging functions](#debugging-functions)
	- [Forms debugging](#forms-debugging)
	- [Latte debugging](#latte-debugging)
	- [Component debugging](#component-debugging)
	- [Trace debugging](#trace-debugging)
- [Custom code support](#custom-code-support)
	- [DI loader contract](#di-loader-contract)
	- [Forms annotations](#forms-annotations)
	- [Forms catalogs](#forms-catalogs)
	- [Latte engine loader](#latte-engine-loader)
	- [Latte render-time filters and functions](#latte-render-time-filters-and-functions)
	- [Latte template customs](#latte-template-customs)
	- [Latte discovery formulas](#latte-discovery-formulas)
	- [Bridges extension points](#bridges-extension-points)
	- [Modelling vendor and custom extensions](#modelling-vendor-and-custom-extensions)
	- [What an include reaches](#what-an-include-reaches)
	- [Rules with fixes](#rules-with-fixes)
- [Features](#features)
	- [DI features](#di-features)
	- [Forms features](#forms-features)
	- [Latte features](#latte-features)
	- [Bridges features](#bridges-features)
- [For maintainers](#for-maintainers)

## Why do you need it?

PHPStan knows PHP. Nette keeps a lot of its meaning in strings, conventions and generated code, and PHPStan cannot
read those on its own:

- `$form['email']` is an `IComponent`, so every method of the text input is unknown
- `$form->getValues()` is an `ArrayHash` of `mixed`, so every value read is untyped
- `$container->getService('mailer')` is an `object`, and a typo in the name is found only at runtime
- `.latte` templates are not analysed at all, so an undefined variable or a renamed method breaks a page in production

Orisai PHPStan Nette closes these gaps:

- [DI](#di-features) – reads your compiled containers, types every service lookup and reports missing services, types
  and tags
- [Forms](#forms-features) – infers the shape of every form and component, types controls and values and reports
  missing components and wrong writes
- [Latte](#latte-features) – analyses every `.latte` template like a `.php` file, on the template's own lines
- [Bridges](#bridges-features) – links templates to the presenters and controls rendering them and to the forms they
  render, so a renamed control is reported in the template

On top of that:

- [debugging functions](#debugging-functions) show what the analysis knows about a form or a template
- [annotations](#custom-code-support) teach it your own controls, filters and template conventions
- [invalid configuration](#validation) is rejected with a clear message

## Quick start

Install with [Composer](https://getcomposer.org):

```sh
composer require --dev orisai/phpstan-nette
```

The package requires `nette/forms`, `nette/application`, `nette/di`, `nette/component-model`, `nette/utils` and
`latte/latte` — Composer installs them with it. The extensions load classes from all of them at start, whether the
matching feature is on or off.

Supported versions:

- PHPStan 2.4.0 or newer 2.x.
- Latte 2.11, 3.0 and 3.1. The installed version is detected; there is nothing to configure. Latte 3.2 and newer
  cannot be installed with this release.
- nette/application and nette/forms 3.1, 3.2 and 3.3 (3.3 installs with Latte 3.1 only). Latte 3.1 needs nette/forms
  and nette/application 3.2.7 or newer — older releases do not support it; an unsupported pair is rejected with a
  [validation](#validation) message.
- nette/component-model 3 and 4 (4 installs with nette/application and nette/forms 3.3, on PHP 8.3 or newer).
- PHP 7.4 to 8.4, as far as the installed Latte line allows.

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the extension and the tracing core
it is built on, [orisai/phpstan-trace](https://github.com/orisai/phpstan-trace), are registered automatically.
Otherwise, include both in your PHPStan config (the extension does not include the core itself: PHPStan rejects a file
included twice, and every extension built on the core needs it):

```neon
includes:
	- vendor/orisai/phpstan-trace/extension.neon
	- vendor/orisai/phpstan-nette/extension.neon
```

### Patch phpstan-nette

> [!IMPORTANT]
> If you use [phpstan/phpstan-nette](https://github.com/phpstan/phpstan-nette) (extension-installer loads it
> automatically), Forms and DI typing need a small patch of it and three parameters that switch its own extensions off.
> phpstan-nette answers first — `IComponent`, `ArrayHash`, `mixed` — and would silently shadow the types this package
> infers. Without phpstan-nette, skip this step — the parameters exist only in the patched phpstan-nette.
>
> Declare the patch in your root `composer.json`: this package declares it in `extra.patches-file`, which
> [cweagans/composer-patches](https://github.com/cweagans/composer-patches) reads only from the root package, so declare
> the patch yourself. Allow the plugin too — Composer 2.2+ blocks plugins not listed in `config.allow-plugins`:
>
> ```json
> "require-dev": { "cweagans/composer-patches": "^1.7.0" },
> "config": { "allow-plugins": { "cweagans/composer-patches": true } },
> "extra": { "patches": { "phpstan/phpstan-nette": {
> 	"Make component-model, form values and service-locator dynamic return types switchable": "vendor/orisai/phpstan-nette/patches/phpstan-nette-conditional-dynamic-return-types.patch"
> } } }
> ```
>
> And switch phpstan-nette's extensions off:
>
> ```neon
> parameters:
> 	netteComponentModelDynamicReturnType: false
> 	netteFormContainerValuesDynamicReturnType: false
> 	netteServiceLocatorDynamicReturnType: false
> ```
>
> The patch is verified against phpstan/phpstan-nette 2.0.8 – 2.0.16.

The patch path above points inside `vendor/`. On a fresh checkout the file does not exist yet when patches are
applied, so `composer install` has to run twice.

Copy the patch file into your project instead (e.g. `patches/`) and point the root entry at the copy — this is the
recommended way:

```json
"extra": { "patches": { "phpstan/phpstan-nette": {
	"Make component-model, form values and service-locator dynamic return types switchable": "patches/phpstan-nette-conditional-dynamic-return-types.patch"
} } }
```

This package does not set the three parameters itself. They exist only in the patched phpstan-nette, and setting them
would make phpstan-nette a hard requirement.

### Set up DI

DI analysis is off until you tell it where your containers come from.

Create a loader file which returns your application's compiled container (e.g. `tests/phpstan/container-loader.php`):

```php
<?php declare(strict_types = 1);

use App\Bootstrap;

require __DIR__ . '/../../vendor/autoload.php';

$configurator = Bootstrap::boot();

return $configurator->createContainer();
```

Does your application build different containers, e.g. for web and console? Return all of them, keyed by a profile
name of your choice — build each the way your application does:

```php
return [
	'web' => Bootstrap::boot()->createContainer(),
	'console' => Bootstrap::bootConsole()->createContainer(),
];
```

All profiles are analysed together: every lookup on a `Nette\DI\Container` is checked against each profile, so a
service registered only for the web is reported as missing in the console profile. A receiver typed as one profile's
compiled container class is checked against that profile alone.
A single returned container is a shorthand for `['default' => $container]`.

Register the loader:

```neon
parameters:
	orisai:
		nette:
			dic:
				containerLoader: %currentWorkingDirectory%/tests/phpstan/container-loader.php
```

The whole contract is in [DI loader contract](#di-loader-contract).

### Set up Forms

Nothing to configure. Forms and component analysis is on by default. If you use phpstan/phpstan-nette, the
[patch and its three switches](#patch-phpstan-nette) are required.

### Set up Latte

Latte analysis is off by default. Add `latte` to the analysed file extensions and enable it:

```neon
parameters:
	fileExtensions: [php, latte]
	orisai:
		nette:
			latte:
				enabled: true
```

Every `.latte` file in your analysed paths is now analysed.

Templates of presenters are linked to their presenters through the application's presenter mapping, which the
analysis reads from a container. Point `templateFactoryContainerLoader` at a loader file — the DI loader works:

```neon
parameters:
	orisai:
		nette:
			latte:
				templateFactoryContainerLoader: %currentWorkingDirectory%/tests/phpstan/container-loader.php
```

Without it, presenter templates are linked only through [discovery formulas](#latte-discovery-formulas), and a
presenter whose name cannot be resolved is not reported.

Optionally, turn on call-site narrowing — an included template is then analysed with the types proven at each
`{include}`, not only with its own declarations. Narrowing needs a store directory which you commit:

```neon
parameters:
	orisai:
		nette:
			latte:
				narrowing:
					enabled: true
					storePath: %currentWorkingDirectory%/tests/phpstan/latte-narrowing
```

Run the analysis until it no longer reports `narrowingStoreChanged` and commit the directory it writes. See
[narrowing store lifecycle](#narrowing-store-lifecycle).

### Set up Bridges

Nothing to configure. The Latte and Forms bridge runs as soon as Forms, Latte and template discovery are all on —
Forms and discovery are on by default, so enabling Latte is enough. The Latte and component bridge runs when
components, Latte and template discovery are on, which with Latte enabled is the default too.

Run the analysis:

```sh
vendor/bin/phpstan analyse
```

Good to go!

## Configuration

The options live under the `orisai.nette` key, those of the tracing core under `orisai.trace`
([Tracing options](#tracing-options)). Defaults are shown in each block. Unknown keys, missing keys and values of a
wrong type under either key are rejected before the analysis starts.

Other orisai PHPStan extensions keep their options next to it, under their own key in `orisai`. Every such extension
declares the same loose schema for `orisai` (`orisai: arrayOf(array(), string())`) and validates only its own key, so
the extensions can be installed together. A key directly under `orisai` which no installed extension owns is therefore
not reported.

### Tracing options

Whether your code is a project or a library is PHPStan's own `projectType`: `open` (PHPStan's default) is a library,
`closed` a project. **An application sets `projectType: closed`** – once, for PHPStan and for this extension. With the
default `open` your tests count as usage: what they add to a component is a reason a child may exist, and a
`new Probed()` in a test makes an inject method or property of `Probed` `possiblyInjectNotConfigured`. A public method
of a library may be called by a package depending on it, so it counts as a way to render even when nothing calls it. In
a project it renders only where a call may reach it, counted as shipmonk/dead-code-detector counts calls. A template
only an uncalled method renders is reported as an orphan, naming the method. Mark a method another package calls `@api` (on the method,
its class or the interface declaring it), as for dead-code-detector: it stays a way to render.

In a closed project a class no class of your paths extends, and a method no subclass overrides, count as `final`
(test doubles count as subclasses, see `countTestDoubles`): a helper `$this->build($form)` of a non-final control is
followed as written, `static::NAME` is the class's own constant, a component the class does not hold certainly does
not exist. A finding resting on it says so in its tip ("Closed project: no class extends App\HomeControl."). Where a
subclass of your paths overrides the helper or redeclares the constant, or a counted test double replaces it, the
same findings are possible.

Evidence found in your paths counts in an open project (a library) as well: a subclass of your paths overriding a
helper or a factory, or a counted test double, keeps the findings resting on it possible. Without such evidence a
library is read as written, a practical assumption: a subclass in someone else's code is assumed not to change which
components exist by overriding a helper, redeclaring a constant or declaring a component factory.

A library is read strictly: a class reads only the components it or its parents define, never one only a subclass adds
(no interface or PHPDoc can describe that dynamic shape). So, as a library author:

- Read only the components your class or its parents define. A read of a name only a subclass adds (by its factory or
  by an add in its own body) is reported as a component that does not exist (on an abstract class, a vendor one
  included, one that may not exist); a component or form field a subclass of your paths leaves out (its factory
  override does not add it, its constructor does not run the parent's) is possibly missing.
- Type a value whose component only a subclass declares as that subclass: `$presenter['crumbs']` on a
  `Nette\Application\UI\Presenter` may not exist, on your `BasePresenter` declaring `createComponentCrumbs()` it does.
- To state that a child exists while a subclass builds it, declare its factory abstract:
  `abstract protected function createComponentMenu(): Menu;` makes `$this['menu']` certain in the base class; what the
  menu holds is what `Menu` itself defines.
- Remove a component of another package through a method that package provides; only the package defining a
  component removes it directly (`removeComponent()`, `unset($this['x'])`). A removal by code the analysis does not read
  is not counted.

A project (`projectType: closed`) reads the other way: what a scanned subclass adds possibly exists in the parent too
(the finding names the subclass), and what no scanned subclass declares certainly does not.

Reading a library as written is not substitutable for every subclass: a subclass elsewhere may override a helper, a
factory or a protected property and break what the library's own code was checked against. These places are listed,
each with an example and the declaration that would avoid it, in
[internals/lsp-violations.md](internals/lsp-violations.md); they stay until a component can declare its structure.

```neon
parameters:
	projectType: closed
```

The options of the tracing core the features share live under `orisai.trace`; they are validated the same way.

```neon
parameters:
	orisai:
		trace:
			testPaths: null
			traceModelledBodies: false
			buildWorkers: null
```

- `testPaths` – the files and directories of your test code; `null` reads the `autoload-dev` paths (`psr-4`, `psr-0`,
  `classmap`, `files`) of your root `composer.json`. In a project test code is a probe: what it adds to a component
  counts only with `component.adds.fromTests`, and an object it creates is no sign that something creates the object
  without injecting it (`possiblyInjectNotConfigured`); a `callInjects()` in it still counts
- `traceModelledBodies` – trace the bodies a model replaces in full instead of running the models
  ([Modelling vendor and custom extensions](#modelling-vendor-and-custom-extensions)); compare the findings of a run
  with it on and off to check a model
- `buildWorkers` – how many processes the build before the analysis forks on a first run; `null` takes as many as
  PHPStan's own parallel analysis would

Your code is the `paths` of your configuration: the classes and templates the template-linking rules check, and the
code whose forms, components and templates are traced; code outside them is used, never reported. Paths given on the
command line narrow what is analysed, not what is yours, so declare `paths` in the configuration.

### DI options

```neon
parameters:
	orisai:
		nette:
			dic:
				containerLoader: null
```

- `containerLoader` – PHP file returning your compiled containers; DI analysis is off while it is `null`
  (see [DI loader contract](#di-loader-contract))

### Forms options

```neon
parameters:
	orisai:
		nette:
			forms:
				enabled: true
				defaultContainerClass: Nette\Forms\Container
				reportUnannotatedRegistrars: true
				catalogs: []
			component:
				enabled: true
				adds:
					fromTests: null
```

- `forms.enabled` – form and component shape inference, typing and every Forms rule; `false` switches all of them off
  (the stub adding `@form-read-type` tags to Nette's own controls stays loaded, it only adds tags)
- `forms.defaultContainerClass` – container class assumed when the class of a nested container cannot be read from its
  `add*` method, e.g. your application's own container subclass
- `forms.reportUnannotatedRegistrars` – asks for `@form-adds` on a generic `add*` helper inside your analysed paths
  (see [Forms annotations](#forms-annotations))
- `forms.catalogs` – interfaces describing third-party controls and methods (see [Forms catalogs](#forms-catalogs))
- `component.enabled` – component attachment understanding: `getPresenter()`/`getForm()` typed as non-nullable where
  they throw instead of returning null, and its two rules
- `component.adds.fromTests` – whether what your test code adds to a component, or hands a component to, counts when a
  read decides whether something may add the child; `null` counts it in a library (whose API the tests exercise the
  way its users do) and not in a project (whose tests are probes: PHPStan's `projectType: closed`, see
  [Tracing options](#tracing-options)); `true` or `false` decides. A test modelling regular usage is treated like a probe — the
  analysis cannot tell them apart

### Latte options

```neon
parameters:
	orisai:
		nette:
			latte:
				enabled: false
				narrowing:
					enabled: false
					storePath: %currentWorkingDirectory%/phpstan-latte-store
				discovery:
					enabled: true
					storePath: %tmpDir%/orisai-nette/latte-discovery
					formulas: []
				engineLoader: null
				templateFactoryContainerLoader: null
				templateTypeRequired: false
				includeIsolation: false
				allowNarrowingOverride: false
				reportWrongPhpDocTypeInVarType: true
				reportAnyTypeWideningInVarType: true
```

- `enabled` – analyses `.latte` files; requires `latte` in `fileExtensions`
- `narrowing.enabled` – analyses an included template with the types proven at its `{include}` sites; requires
  `orisai.nette.latte.enabled`
- `narrowing.storePath` – committed directory holding the captured types (see
  [narrowing store lifecycle](#narrowing-store-lifecycle))
- `discovery.enabled` – links templates to the presenters and controls rendering them; it does nothing while Latte is
  off
- `discovery.storePath` – derived store of those links; it is rebuilt before every run and never committed
- `discovery.formulas` – assigns a formula to your own template locators (see
  [Latte discovery formulas](#latte-discovery-formulas))
- `engineLoader` – PHP file returning a `Latte\Engine` with your filters, functions and macros (see
  [Latte engine loader](#latte-engine-loader))
- `templateFactoryContainerLoader` – PHP file returning your containers, read for the presenter mapping, the template
  factory's default template class and the variables it provides (`$user`, `$baseUrl`, `$basePath`, `$flashes`); it
  may be the same file as `orisai.nette.dic.containerLoader`
- `templateTypeRequired` – reports a linked template without `{templateType}` whose renderer uses the default template
  class
- `includeIsolation` – analyses file includes with explicit arguments only; a local measurement aid, not a gate. Latte
  2.11, 3.0 and 3.1 all pass the includer's parameters to a file `{include}`, so it is off by default on every line
- `allowNarrowingOverride` – allows a `{varType}` to narrow the template's native declaration of the same variable
- `reportWrongPhpDocTypeInVarType` – compares a mid-file `{varType}` also with the PHPDoc type of the assigned
  expression
- `reportAnyTypeWideningInVarType` – reports a `{varType}` which widens a precisely inferred expression

### Bridges options

The bridges have no options of their own. The Latte and Forms bridge runs when `orisai.nette.forms.enabled`,
`orisai.nette.latte.enabled` and `orisai.nette.latte.discovery.enabled` are all on, the Latte and component bridge
when `orisai.nette.component.enabled`, `orisai.nette.latte.enabled` and `orisai.nette.latte.discovery.enabled` are.

### Loader paths

`orisai.nette.dic.containerLoader`, `orisai.nette.latte.engineLoader` and
`orisai.nette.latte.templateFactoryContainerLoader` are read as plain file paths. A relative path resolves against the
directory PHPStan runs from, not against the config file. Anchor them:

```neon
parameters:
	orisai:
		nette:
			dic:
				containerLoader: %currentWorkingDirectory%/tests/phpstan/container-loader.php
```

A Latte loader (`engineLoader`, `templateFactoryContainerLoader`) that throws still counts as configured — the file is
readable — and yields no engine, mapping or factory default; nothing is reported, by design. Run the file with `php`
when a Latte feature stays silent. A throwing `dic.containerLoader` fails the analysis.

Your `bootstrapFiles` run before a Latte loader or `dic.containerLoader` is read and before
`orisai.nette.forms.catalogs` are checked, also in PHPStan's main process before the result cache is restored, so the
containers and services a loader creates, and the catalog classes, may need classes only an autoloader registered there
loads.

### Narrowing store lifecycle

The narrowing store holds the types proven at each `{include}`, one file per including template. It is versioned like
a baseline: written by ordinary runs, committed with the change that moved it, conflicts resolved by regenerating it.

A type proven during one run can only feed the next run's analysis, so a store which moves needs another run — an
include chain of depth D settles within D + 1 runs: a template whose narrowing changed captures what it passes on to
its own includes only on the next run, so a change travels one include per run (an argument computed from a
narrowed variable, a guard on one; a variable handed on unchanged travels further in one run). Every run which
rewrites the store reports it as one error,
`narrowingStoreChanged` (see [Latte features](#latte-features)), naming the including templates whose captures moved
and the store files it removed:

```
The Latte narrowing store changed for 2 including templates: app/a.latte, app/b.latte. Run PHPStan again until this
error is gone, then commit the regenerated store files.
```

Its tip says how many runs are left at most — the longest chain of includes below a changed template, plus the run
that writes nothing — or that the number is not known, where that chain passes a block include or a cycle.

The error cannot be ignored or baselined: a hidden entry would let an outdated store pass forever. A missing or outdated
entry otherwise falls back to the template's own declarations.

- Run plain `vendor/bin/phpstan analyse`, locally and in CI; there is no other command. When the error appears, run it
  again until the error is gone, then commit the directory with your change.
- The directory at `orisai.nette.latte.narrowing.storePath` is created by the first run. A store built from nothing
  takes a few runs to settle.
- In CI, a store which does not match the code fails the run with the error above — the check compares content, not
  the git state, so it holds whether or not the store is committed yet.
- The file of a deleted template is removed by the next run, also by a run over part of the paths or one served from
  the result cache: each file records its template, and is removed once that template no longer exists. A file written
  by an older version, without that record and without captures, is removed only by a run over the configured paths
  which did not rewrite it. A template moved out of the analysed paths keeps its file until the template is deleted.

### Dead code detection

[shipmonk/dead-code-detector](https://github.com/shipmonk-rnd/dead-code-detector) reports class members nothing calls.
Members which only the compiled DI container calls, such as a service's constructor or a `setup:` method, have no call
site in your code, so it reports them as dead. The container usage provider reads your compiled containers and passes
those calls to the detector as usages.

Supported versions: shipmonk/dead-code-detector 0.15 and 1.4 or newer 1.x (1.x requires PHP 8.1).

The provider is opt-in. extension-installer registers only `extension.neon`, so include the provider's config yourself:

```neon
includes:
	- vendor/orisai/phpstan-nette/config/dic-dead-code.neon
```

It reads the containers your loader returns, so [set up DI](#set-up-di) first. With `orisai.nette.dic.containerLoader`
set to `null` it marks nothing.

The provider marks as used:

- the constructor of every class a container creates with `new` — services, and the classes created by generated
  factories (`implement:`)
- methods the container calls on a service right after creating it with `new` — `setup:` calls, decorator setups and
  `inject*()` methods (`dead-code.neon` below also marks an `inject*()` method the containers call on what they create
  otherwise, or that a `callInjects()` in your code may call)
- static methods the container calls, e.g. `factory: App\FooFactory::create()`

A member counts as used when any of your containers calls it. An inherited constructor or setup method is covered too:
the usage is recorded on the created class and the detector resolves it to the class that declares the member. The
usages carry the note "Called by compiled Nette DI container", which the detector's `debug.usagesOf` output shows.

It does not mark:

- properties the container sets with `setup: - $property = …` — only methods; `inject` properties are marked by
  `dead-code.neon` below
- instance factory methods (`factory: @other::create()`) — only static factory methods are marked
- methods called on a service the container did not create with `new` itself, e.g. one returned by
  `factory: @other::create()` or by a static factory method
- services added at runtime with `addService()`
- presenter and component convention methods (`action*()`, `render*()`, `handle*()`, `createComponent*()`,
  `inject*()`): the detector's own Nette usage provider handles them
- methods only templates call: with [Latte analysis](#set-up-latte) on, templates are analysed as PHP and these calls are
  ordinary usages; turn Latte analysis off and the detector reports such methods as dead

The analysis sees the containers your loader builds on the current machine, so a service registered only in a local
config file counts as used only where that file exists. A class is analysed again when the methods the compiled
containers call on it change, so the next run evaluates its usages again.

#### Properties Nette reads and writes

The detector reports a property no code reads (`shipmonk.deadProperty.neverRead`) or writes
(`shipmonk.deadProperty.neverWritten`). Nette reads and writes many properties where the detector does not look: a
template reads its template class's properties as variables, SmartObject calls an event's handlers through `__call()`,
the framework loads persistent parameters. A second opt-in config passes those accesses to the detector:

```neon
includes:
	- vendor/orisai/phpstan-nette/config/dead-code.neon
```

It works with every supported detector version.

> [!IMPORTANT]
> shipmonk/dead-code-detector 1.5 adds its own Latte usage provider, on by default wherever latte/latte is installed
> (`shipmonkDeadCode.usageProviders.latte.enabled`, default `null`). It marks every public property of a template class
> (a subclass of `Nette\Bridges\ApplicationLatte\Template`) read, `$user`, `$baseUrl`, `$basePath`, `$flashes`,
> `$control` and `$presenter` written, and every member of an object passed to a template used, so no template property
> is reported unread whatever your templates read. Switch it off to have the reads of your analysed templates decide:
>
> ```neon
> parameters:
> 	shipmonkDeadCode:
> 		usageProviders:
> 			latte:
> 				enabled: false
> ```
>
> Add the parameter only with the detector 1.5 or newer: 0.15 and 1.4 do not know it and PHPStan rejects the
> configuration (`Unexpected item 'parameters › shipmonkDeadCode › usageProviders › latte'`). This package does not
> switch it off for you, as its configuration has to load with every supported detector version. With it off, the
> detector's own marking of the members of objects passed to templates and of `#[TemplateFilter]`/`#[TemplateFunction]`
> methods is gone too; a member an analysed template calls directly is still a usage.

It marks as read:

- a public property of a template class that a template reads as a variable (`{$title}` reads `$title`), on every
  template class the template may be rendered with: the class its `{templateType}` declares, the template class of each
  presenter or control rendering it ([Latte discovery](#latte-options)), and those of every template including it or
  using it as a layout; needs [Latte analysis](#set-up-latte), as the reads come from the analysed templates. A variable a
  template names dynamically (`get_defined_vars()`, a variable variable) reads nothing. A template nothing renders
  still counts with its `{templateType}` (the template has its own orphan finding)
- an event property a call reads through SmartObject: `$this->onChange($value)` reads `$onChange` of a class using
  `Nette\SmartObject`
- a persistent parameter (`@persistent`, `#[Persistent]`), which links save, and a presenter's `#[TemplateVariable]`
  property, which the presenter copies into its template

and as written:

- the template class properties Nette's template factory sets: `$user`, `$baseUrl`, `$basePath`, `$flashes`,
  `$control`, `$presenter`
- a template class property set through `setParameters(['x' => …])`, `render($file, ['x' => …])` or
  `renderToString($file, ['x' => …])` with a literal key (`add()` throws for a declared property, so it writes none)
- a persistent parameter and a `#[Parameter]` property, which the request loads
- an inject property (`#[Inject]`, `@inject`), which nette/di sets — with a container loader only where a container
  sets it on an object of the class or a `callInjects()` may, and also where no container creates the class (nothing
  proves it is not injected)

Each usage carries a note the detector's `debug.usagesOf` output shows, e.g. "Read by template app/Ui/Foo.latte" or
"Persistent parameter loaded by Nette". A template edit adding or removing a read changes the result on the next run,
also from the result cache.

### Validation

A value which breaks the schema (an unknown option, a wrong type) stops PHPStan with a console exception and exit code
1, not with PHPStan's own `Invalid configuration:` message:

```
The item 'parameters › orisai › nette › forms › enabled' expects to be bool, 3 given.
```

Checks beyond the schema run when the first file is analysed. Each rejection is a one-sentence message:

- `orisai.nette.latte.enabled requires "latte" in fileExtensions.`
- `orisai.nette.latte.narrowing.enabled requires orisai.nette.latte.enabled.`
- `orisai.nette.latte.enabled requires a supported latte/latte version (2.11, 3.0 from 3.0.26 or 3.1 from 3.1.4); installed <v>.`
- `Latte 3 requires nette/forms >= 3.1.7 (FormsExtension); installed <v>.` — the Latte 3 rows are checked only with
  `orisai.nette.latte.enabled` on and Latte 3 installed
- `Latte 3 requires nette/application >= 3.1.6 (UIExtension); installed <v>.`
- `Latte 3.1 requires nette/forms >= 3.2.7 and nette/application >= 3.2.7; installed <v>/<v>.`
- `orisai.nette.dic.containerLoader "<path>" is not a readable file.` — the same for `orisai.nette.latte.engineLoader`
  and `orisai.nette.latte.templateFactoryContainerLoader`
- `orisai.nette.forms.catalogs: class "<name>" does not exist.`
- `orisai.nette.forms.catalogs: method "<method>" is declared by both <catalog> and <catalog>.` — method names are
  compared case-insensitively and inherited methods count, so a catalog extending a built-in one is rejected too
- `orisai.nette.latte.discovery.formulas: unknown formula "<name>" for <class>.`
- `orisai.nette.latte.discovery.formulas: unknown option "<option>" for <class>.` — only `formula`, `sharedFallback` and
  `nameProperty` are read
- `orisai.nette.latte.discovery.formulas: formula "<name>" for <class> requires option "<option>".` — `sharedFallback`
  for `dirname-templates-lcfirst-fallback`, `nameProperty` for `dirname-property-lcfirst`

PHPStan reports the rejection as an internal error and exits with code 1:

```
Internal error: orisai.nette.latte.enabled requires "latte" in fileExtensions. while analysing file /path/to/src/a.php
```

Fix the configuration; the suggestion to report the internal error to PHPStan does not apply. The checks do not run
again on a run which is fully answered from the result cache.

### Result cache

The extension never discards PHPStan's whole result cache. Each analysed file records what it read besides its own
code, and the next run analyses it again only when that changed:

- **DI** – every question a file asks the containers (whether a service exists, its type, a `getByType()` lookup, a
  tag, the parameters, the profiles a receiver resolves to) is recorded with its answer. A rebuilt container, a NEON
  edit or a new random class suffix on nette/di 3.2 re-analyses only the files whose answer moved. A class the
  containers construct is analysed again when the methods they call on it change (dead code detection).
- **Forms** – a file reading a form shape depends on every file the shape was read from: the builder, the form class,
  the factory, a shared `add*()` helper, a class constant used as a name or as items, a catalog. Comments, whitespace
  and the layout of doc comments in those files do not count. A file whose shape depends on where a handler or a
  pass-through is registered depends on that registration set across the whole analysed universe.
- **Latte** – a template depends on the include topology of the templates it is connected to, its and their
  discovery records, the harvested filters, functions and macros, and the template factory wiring; with narrowing on
  also on the store files of every template including it. A new `{include}` of an unedited template re-analyses the
  templates connected to it, never the rest. A presenter or control depends on its render facts, so a body edit of an
  ancestor or a template file appearing at a probed path re-analyses it.

Config parameters (`orisai.nette.*`) are part of PHPStan's own result-cache metadata: changing one discards the whole
cache. The discovery store is still rebuilt before every run.

Loading or unloading a PHP extension that changes no reflection (a profiler, a debugger) keeps the library's stores:
they depend only on the extension versions that select PHPStan's stubs and on the internal symbols missing from the
stubs that the files of your analysed `paths` mention. Vendor files are not searched for such mentions (installed
packages count by their versions): where a vendor body uses a symbol of an extension PHPStan has no stub of, clear
`%tmpDir%` after loading or unloading that extension.

With PHPStan's `reuseCollectedDataRuleErrors` feature toggle (part of bleeding edge), the extension's whole-project
rules - template reachability, `{templateType}` checks, the form-macro checks and the narrowing store writer - always
run, because they read the stores and files on disk besides the collected data.

## Debugging functions

Debugging functions print what the analysis knows. Call one where you want to look, run PHPStan and read the error it
reports — the same way PHPStan's own `\PHPStan\dumpType()` reports `Dumped type: …`.

The functions do not exist at runtime; PHPStan reports every leftover call with a non-ignorable error, so a forgotten
call never stays in the code.

| Function                                                  | Shows                                                                                        | Identifier                                |
|-----------------------------------------------------------|----------------------------------------------------------------------------------------------|-------------------------------------------|
| `Forms\Testing\dumpComponent($form)`                      | the component tree inferred for the expression, with control value types                     | `orisai.nette.forms.componentShapeDump`   |
| `Forms\Testing\dumpFormValues($form)`                     | what `getValues()` returns                                                                   | `orisai.nette.forms.formValuesDump`       |
| `Forms\Testing\assertComponent($form, '…')`               | a mismatch only, against the `dumpComponent()` text (for tests)                              | `orisai.nette.forms.componentShapeAssert` |
| `Forms\Testing\assertFormValues($form, '…')`              | a mismatch only, against the `dumpFormValues()` text                                         | `orisai.nette.forms.formValuesAssert`     |
| `Component\Testing\dumpComponentAdds(Foo::class, 'name')` | everything that may add a child of the name to an object of the class                        | `orisai.nette.component.addsDump`         |
| `Latte\Testing\dumpLatteIncluders()` and the other `dumpLatte*()` | the includes, variable origins, customs, render facts, pairing and discovery of a template or a class | `orisai.nette.latte.debugDump` |
| `Tracing\Testing\dumpTrace($value)`                       | the history of the value: where it came from, what happened to it, where knowledge was lost | `orisai.trace.traceDump`          |

The namespaces are under `OriPhpstan\Nette\`. The other dumps show results; `dumpTrace()` shows how the trace came to
them, so a construct it misreads (a condition it ignored, a call it did not follow) is visible.

### Forms debugging

```php
use function OriPhpstan\Nette\Forms\Testing\dumpComponent;
use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

dumpComponent($form);
dumpFormValues($form);
```

`dumpComponent($component, ?int $depth = null, bool $formValues = true)` prints the inferred component tree
(`orisai.nette.forms.componentShapeDump`). Each control shows its accepted write type and its read type:

```
App\Forms\SignForm{
  email: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
}
```

`$depth` limits nesting, `$formValues: false` leaves the value types out. An open shape — one the analysis could not
fully enumerate — ends with a `...` member.

`dumpFormValues($component)` prints what `getValues()` returns (`orisai.nette.forms.formValuesDump`):

```
Nette\Utils\ArrayHash{name: string, address: Nette\Utils\ArrayHash{city: string, zip: string}}
```

`assertComponent($component, string $expected, ?int $depth = null, bool $formValues = true)` and
`assertFormValues($component, string $expected)` compare the same output with a string and report only a mismatch
(`orisai.nette.forms.componentShapeAssert`, `orisai.nette.forms.formValuesAssert`). Use them in your own tests of
custom controls:

```php
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;

assertFormValues($form, 'Nette\Utils\ArrayHash{name: string}');
```

### Latte debugging

In a template, call them bare — no namespace needed:

```latte
{do dumpLatteIncluders()}
{do dumpLatteVarOrigin($user)}
```

All of them report `orisai.nette.latte.debugDump`.

- `dumpLatteIncluders()` – every `{include}`, `{extends}`, `{import}`, `{embed}` and `{sandbox}` site reaching the
  current template, one per line with its number of contexts, e.g. `app/templates/Home/default.latte:12 (include) - 1 context(s)`
- `dumpLatteVarOrigin($var)` – the variable's type in every context the template is analysed in and where it comes from
  (`declared`, `arg`, `captured`, `topLevel`, `default`), plus the union of all contexts
- `dumpLatteCustoms()` – filters, functions and macros (tags on Latte 3) read from your engine, the filters its
  filter loaders answered, plus the current template's `{templateType}` filters and functions — or a note that no
  engine source is configured

Three more describe a PHP class — a presenter or a control. The argument must be a `::class` constant:

```latte
{do dumpLatteDiscovery(\App\Presentation\Home\HomePresenter::class)}
```

- `dumpLatteRenderFacts(Foo::class)` – what the class assigns to its template, which files it sets, which template
  class it uses, and each render its lifecycle paths make, with what is registered on the template at that moment
- `dumpLattePairing(Foo::class)` – the template class the class renders with, which channel decided it, and conflicts
- `dumpLatteDiscovery(Foo::class)` – the class's views, candidate template files for each view (existing, missing,
  chosen), layout candidates and anything the discovery could not resolve

These three work from PHP too:

```php
use function OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery;

dumpLatteDiscovery(HomePresenter::class);
```

### Component debugging

```php
use function OriPhpstan\Nette\Component\Testing\dumpComponentAdds;

dumpComponentAdds(HomePresenter::class, 'grid');
```

`dumpComponentAdds(Foo::class, 'name')` lists everything that may add a child of the name to an object of the class
after its constructor (`orisai.nette.component.addsDump`), one reason per line with the site's indexed fact; of a class
that is no container it says so, as nothing can add a child to it. A
`possiblyNoSuchComponent` tip names at most three; the dump names all of them, so you can see which code keeps a read
from being certain.

Adds are judged by the object they act on, on a run of every file of the project. A read of a child of a factory's
child (`$this['grid']['x']`, `{control grid-x}`) counts only what may reach that child after the factory created it:
an add through `$this['grid']` in another method, through `$this` in the grid's own methods, a helper method it is
handed, a hand-over to code the analysis does not read. Another presenter's grid built with an `x` is no reason. In a
project a method nothing calls adds nothing: a name a call, a string, a first-class callable or a property spells
counts as a call, a method the framework calls by its name (actions, renders, signals, factories, inject methods) or
one overriding a vendor method always runs. A method your DI configuration may call runs too: with
`dic.containerLoader` every method your compiled containers call, without it every name a `.neon` file under the
analysed paths spells. A method called only by a name your code builds at runtime is not seen: call it from PHP or keep
it reachable another way. A run of some files only judges per class and reports such reads as possible.

Forms read through `$this['form']`, a handler a `createComponent*()` factory registers or `{input x}` in `{form form}`
are judged the same way where their shape is open only because code outside the builder adds to them in a way the
shape cannot read, or where such code adds by handing the form to a helper (`$this->fill($this['form'])`) or by
writing an element (`$this['form']['x'] = $control`) in a signal handler or another method: a name nothing may add to
that form is certain, otherwise possible with the code that may add it named in the tip. The values of such a form
(`getValues()`) may hold any further key.

### Trace debugging

```php
use function OriPhpstan\Trace\Testing\dumpTrace;

$qb = new QueryBuilder();
$qb->select('a');
if ($onlyActive) {
	$qb->where('x');
}

foreach ($columns as $column) {
	$qb->orderBy($column);
}

dumpTrace($qb);
```

```
dumpTrace($qb):
Origin: created at line 17 (App\QueryBuilder)
Events:
  line 18: $qb->select('a') -> entered App\QueryBuilder::select(); on every path
  line 20: $qb->where('x') -> entered App\QueryBuilder::where(); only when `$onlyActive`
  line 24: $qb->orderBy($column) -> entered App\QueryBuilder::orderBy(); only in a loop (body at line 24), zero or more times
Knowledge lost: nowhere
```

For a form, the calls carry what the forms domain makes of them:

```
  line 21: $form->addText('name', 'Name') [adds child 'name' (TextInput)] -> vendor, not read by the dump: Nette\Forms\Container::addText(); on every path
  line 23: $form->addEmail('email') [adds child 'email' (TextInput)] -> vendor, not read by the dump: Nette\Forms\Container::addEmail(); only when `$withEmail`
Knowledge lost:
  line 35: handed to `unknownFunction($form)`, not followed (the callee is not resolved: no such method or function, a dynamic name or a receiver of unknown class); on every path
```

- `Origin` – each object the value may be: `created at line N (Class)`, `arrived as parameter #N $name of
  Class::method()`, `read from property Class::$name`, a call's result whose body the trace did not read, or unknown;
  `or an object of unknown origin` when a path brings one.
- `Events` – each call made on the object (and a store of it into a property) and each call it is handed to, in the
  order the trace met them, with how the call resolved (`entered Class::method()`, a model, `vendor, not read by the
  dump`, `not followed (<reason>)`), the domain's label in brackets, and `on every path` or `only when `<condition>``,
  `only when not `<condition>``, `only in a loop (…), zero or more times`, `only on some paths`. A call made in
  another body says `(in Class::method())`.
- `Knowledge lost` – each point where the trace stopped knowing what happens to the object: handed to a call it does
  not follow (with the reason), exposed to code reaching the scope (`include`, `extract()`, …), and a spent budget.
  These are what make an answer "possibly".
- At most 20 lines per section, then `… N more`.

The dump traces the body holding the call again for the dump only; it follows first-party bodies and the library's
models of vendor bodies and reads no other vendor body (a domain answers those by its own models, which the bracketed
label says). Only methods bind their parameters: in a function a parameter's object is of unknown origin. A dump
changes no other finding. Your own tracing domains label calls for it with a service implementing
`OriPhpstan\Trace\Debug\TraceLabeller`, tagged `orisai.trace.traceLabeller`.

## Custom code support

### DI loader contract

`orisai.nette.dic.containerLoader` is a PHP file which returns either:

- `array<string, Nette\DI\Container>` – containers keyed by profile name; all of them are analysed together
- `Nette\DI\Container` – a shorthand for `['default' => $container]`

The file may be required several times per run — DI, Latte customs and template discovery each read it. Keep it
idempotent: no function or class declarations and no side effects which must not repeat. Returning a fresh container
each time and returning a memoized one both work.

Build the containers the way your application does, for every profile which runs (web, console, API, …):

```php
<?php declare(strict_types = 1);

require __DIR__ . '/../../vendor/autoload.php';

return [
	'web' => App\Bootstrap::boot()->createContainer(),
	'console' => App\Bootstrap::bootConsole()->createContainer(),
];
```

A change of the DI config re-analyses only the files whose question to the container gets a different answer (see
[result cache](#result-cache)).

The same file may serve `orisai.nette.latte.templateFactoryContainerLoader`. Latte also reads your filters, functions
and macros from the first container with a `Nette\Bridges\ApplicationLatte\ILatteFactory` service.

### Forms annotations

Your own controls, containers and form helpers are understood from their code. Where code alone is not enough, add a
`@form-*` tag. Class names in tags must be fully qualified — `use` statements are not applied to them.

For a class you do not own, put the same tag into a [PHPStan stub](https://phpstan.org/user-guide/stub-files) of it,
or into a [catalog](#forms-catalogs).

**`@form-read-type <type>`** and **`@form-write-type <type>`** – the value a control reads and the value `setValue()`
accepts:

```php
/**
 * @form-read-type 'a'|'b'|'c'
 * @form-write-type 'a'|'b'|'c'
 */
final class RatingControl extends BaseControl
{
}
```

**`@form-modifier nullable|required`** – a control method which makes the value nullable or required, like
`setNullable()` and `setRequired()`:

```php
/** @form-modifier nullable */
public function asNullable(): self
```

**`@form-read-by-arg <key>=<type>; *=<type>`** – a control method whose argument selects the read type; a key may be a
class constant, `*` is the fallback:

```php
/** @form-read-by-arg App\Forms\ModeControl::ModeInt=int; *=string */
public function withMode(string $mode): self
```

**`@form-rule-cast <rule> <readType> <writeSpec>`** – the cast a validation rule applies, the way `Form::Integer`
makes a value `int`. It is read from a [catalog](#forms-catalogs):

```php
/** @form-rule-cast :integer int integer */
public function integer(): void;
```

**`@form-choice single|multi <keyType>`** and **`@form-choice-open <extraType>`** – a choice control; `setItems()`
narrows the value to the item keys, `@form-choice-open` adds a type for free input:

```php
/**
 * @form-read-type int|string|null
 * @form-choice single int
 * @form-choice-open string
 */
final class OpenRatingControl extends BaseControl
```

**`@form-replicator <factoryArgument> [ContainerClass]`** – a replicator container; the number is the 0-based
position of the item factory in the `add*` method:

```php
/** @form-replicator 1 */
final class Multiplier extends Container
```

[kdyby/forms-replicator](https://github.com/Kdyby/FormsReplicator) is supported out of the box. A replicator creates a
row for every name it does not hold, so `$form['rows']['anything']` is a row, never a missing component; only the names
of its own children (`$rows->addSubmit('add')`) are read as children. A tagged replicator is read the same way, and an
`add*` method returning a tagged replicator class (or carrying the tag itself, naming a replicator class) is what the
tag says: it creates the replicator under the name its first argument gives, whose rows the given argument builds; its
body is not followed.

**`@form-disabler`** – a container method which disables every control in the container; the controls are then
omitted from `getValues()`:

```php
/** @form-disabler */
public function setDisabled(): void
```

**`@form-adds $name [ControlClass]`** – a generic `add*` helper which registers a component under the name passed in
a parameter. The class is optional — without it, the declared return type is used. The tag is repeatable, and it is
valid only on a method of a `Nette\Forms\Container` subclass:

```php
/** @form-adds $name */
public function addPhone(string $name): TextInput
{
	return $this->addText($name)->addRule(Form::Pattern, null, '\+?[0-9 ]+');
}
```

The tag names the class of the component added under the name; with several tags, each names the class of its own
parameter's component. A modifier the body calls on the control, such as `setNullable()`, is not reflected in the
types yet: the analysis keeps the tag's control as the tag alone describes it until its old forms engine is removed.

Inside your analysed paths, an unannotated helper registering one component under a parameter is reported
(`orisai.nette.forms.unannotatedRegistrar`). It works today, but the day the class moves into a package its body is not
read any more and the registration disappears. Turn the report off with `orisai.nette.forms.reportUnannotatedRegistrars`.

**`@form-wizard [stepPrefix]`** – a forms wizard; its `createStep1()`, `createStep2()`, … methods are its steps and
`getValues()` returns their values keyed by step number. The optional argument replaces the `createStep` prefix:

```php
/** @form-wizard */
final class RegistrationWizard extends Wizard
```

**`@form-write-spec <spec>`** – the accepted-value spec of a Nette factory method; it is used by the built-in catalog
only. For your own control use `@form-write-type`.

### Forms catalogs

A catalog describes third-party controls and methods by method name, through an interface with annotated methods.
Register it:

```neon
parameters:
	orisai:
		nette:
			forms:
				catalogs:
					- App\PHPStan\FormsCatalog
```

```php
namespace App\PHPStan;

interface FormsCatalog
{

	/** @form-replicator 1 Vendor\Forms\Multiplier */
	public function addMultiplier(): void;

	/** @form-read-by-arg Vendor\Forms\DateInput::FormatObject=DateTimeImmutable; *=string */
	public function setValueFormat(): void;

}
```

The interface is never implemented — only its methods and their tags are read.

- Built-in catalogs for nette/forms and kdyby/forms-replicator load first. Your catalog may add methods, but declaring
  a method a built-in catalog already declares — including by extending it — is a configuration error.
- `@form-read-type` and `@form-write-spec` entries only take effect for methods `Nette\Forms\Container` itself
  declares. Use catalogs for `@form-rule-cast`, `@form-read-by-arg` and `@form-replicator` entries; describe a control's
  value with `@form-read-type` on the control class (or its stub).
- Changing a catalog re-analyses the files whose form shapes read it.

### Latte engine loader

Filters, functions and macros registered on your Latte engine are read from the engine itself — calls through them are
checked against their real signatures.

With `orisai.nette.dic.containerLoader` set, the engine comes from the container's
`Nette\Bridges\ApplicationLatte\ILatteFactory`. Without nette/application, return the engine from a file — it is used
when no container provides one:

```php
<?php declare(strict_types = 1);

require __DIR__ . '/../../vendor/autoload.php';

$latte = new Latte\Engine();
$latte->addFilter('money', [App\Latte\Filters::class, 'money']);

return $latte;
```

```neon
parameters:
	orisai:
		nette:
			latte:
				engineLoader: %currentWorkingDirectory%/tests/phpstan/latte-engine-loader.php
```

With neither, only Latte's built-in filters, functions and macros are known. Filters your presenters and
controls add before rendering are read from their code ([render-time filters and functions](#latte-render-time-filters-and-functions)).

On Latte 3, everything the engine's extensions register is read: their tags (including the `n:` attributes Latte
derives from a paired tag), filters, functions and providers, plus the functions added with `addFunction()` and the
engine's features. Templates then compile as your engine compiles them — strict types and strict parsing follow its
settings. Without an engine source, Latte's own extensions, the Nette UI, forms, translator and (with nette/caching
installed) cache extensions are used, with strict types off.

Filter loaders (`addFilterLoader()`) are asked for every filter name your templates use which the engine does not
register, the way Latte asks them at runtime; a filter a loader returns is checked like a registered one. A change of
what the loaders answer invalidates the analysis. When the templates cannot be scanned for filter names, the loaders are
not asked, and a filter no one else registers is reported as `orisai.nette.latte.possiblyUnknownFilter` naming why.

A filter or function registered as an anonymous closure (`fn ($s) => …`) has no declaration to check against: it is
known, but neither its arguments nor its result are checked (`mixed`). Register a method or a named function to have
them checked.

Extensions are identified by their code: an extension from a Composer package by the package version, your own by
every PHP file in its class's directory and below, so editing one of its node classes invalidates the analysis. Declare
your extensions in a directory of their own — an extension in the project root directory is identified by the files of
that directory only. A directory which cannot be read is reported (`orisai.nette.latte.customsHarvest`) and left out.

### Latte render-time filters and functions

With [discovery](#latte-discovery-formulas) on (`orisai.nette.latte.discovery.enabled`), a filter or a function a
presenter or control registers on its template before rendering (`addFilter()`, `addFunction()`) is known in the
templates it renders — and in everything those include, import, embed or use as a layout, since they render with the
same engine:

```php
protected function createTemplate(): Template
{
	$template = parent::createTemplate();
	$template->addFilter('formatDescription', [$this->helpers, 'formatDescription']);
	$template->getLatte()->addFilter('email', [Functions::class, 'email']);

	return $template;
}

protected function beforeRender(): void
{
	$this->template->addFilter('visibleForRole', fn (?string $role): string => (string) $role);
	$this->template->addFunction('money', [Money::class, 'format']);
}
```

The registration is found wherever the presenter's template variables are: in its `action*()`, `render*()`,
`beforeRender()` and `startup()` methods, in `createTemplate()` overrides, in base classes, in helper methods it
calls and in its traits, on `$this->template`, `$this->getTemplate()`, a local holding the template, the template's
`getLatte()` and a local holding that engine.

- Calls are checked against the registered callable: a method or function (`[Foo::class, 'm']`, `'Foo::m'`,
  `[$this, 'm']`, `[$this->service, 'm']`, `'trim'`, `Foo::m(...)`, `$this->m(...)`, an invokable object) by its
  declaration, a closure, an arrow function or a private method by its native parameter and return types.
- A filter registered with a callable that cannot be read (a variable, a call result) is known, but neither its
  arguments nor its result are checked; the same holds for a name registered with different callables by different
  methods or renderers.
- The registration has to happen on the path that renders the template. A presenter renders the template of its
  action's view — `actionEdit()` and `renderEdit()` reach `edit.latte`, and `actionAdd()` reaches it only by calling
  `setView('edit')` or `changeAction('edit')`, `switch('edit')` or rendering that file itself; a view needs only its
  template file, the action and render methods are optional. A control renders its template where its `render*()`
  method calls `$template->render()`. A name registered on every path reaching a template is known; on some paths
  only — inside a condition, only in a signal handler, only in some actions or in some renderers of a shared template
  — it is reported as one which might not exist (`orisai.nette.latte.possiblyUnknownFilter`,
  `orisai.nette.latte.possiblyUnknownFunction`), naming a path that lacks it, and still checked against the callable;
  registered only after the render, a filter is unknown (`orisai.nette.latte.unknownFilter`, naming the method).
- A condition on the presenter's own action or view (`$this->getAction() === 'list'`, `$this->action`,
  `$this->getView()`, `in_array($this->getAction(), […])`) is decided on each path, so `if ($this->getAction() ===
  'list') { $this->template->addFilter(…); }` in `beforeRender()` makes the filter known in the `list` view's templates
  only. A redirect, a forward, `error()`, `terminate()`, `sendResponse()` and `throw` end a path, so a registration
  after `if (!$allowed) { $this->redirect(…); }` counts as made; so does a call of your own method you list in
  PHPStan's `earlyTerminatingMethodCalls`. Conditions in the template itself
  (`{if $presenter->getAction() === 'add'}`) are not related to the paths.
- A method no lifecycle path of the renderer calls (a public helper called by another class) may run before the
  render: what it registers might exist. A renderer whose render the analysis does not see (a class handing its template to a
  mailer, a control rendered only by a vendor base class) counts with what it registers anywhere: known where one of
  its methods registers it on every path returning from it, possibly unknown otherwise. A control's `inject*()` methods run only when the container creates the
  control as a service with inject enabled, not when a `createComponent*()` factory does, so what they register might
  exist too.
- `setFile()`, `render($file)` and `renderToString($file)` follow the paths too: a file set conditionally is rendered
  on the paths setting it, with what those paths registered, and the convention template on the others; a file set
  after a redirect or a `throw` is not rendered at all. A template that exists by convention but that no path of its
  renderer renders any more (an action whose method changes the view, a file set only after a redirect) is still
  analysed and may be included or rendered from elsewhere: what the renderer registers anywhere might exist there.
- A template you create (`$template = $this->createTemplate()`) starts with what your `createTemplate()` registers,
  through a trait method you call under an alias too. Set its file and send it — `sendTemplate($template)`,
  `sendResponse(new TextResponse($template))`, `(string) $template`, `"{$template}"`, `$template->renderToString()`,
  wherever the expression stands — and it is rendered there with what that path assigned. Handed to another response
  you send (`$this->sendResponse(new PdfResponse($template))`), it is rendered where that response's `send()` renders
  it; when that code is not read, it counts in its file with what the action's paths assigned on it, and a variable or
  filter missing there might still exist. What another action assigns on its own template does not count there.
- A filter or function registered with a dynamic name (`addFilter($name, …)`, `addFunction($name, …)`) or a filter
  loader added on the template's engine (`addFilterLoader()`) can be any name. An otherwise unknown filter or function
  in the templates that renderer reaches is then reported as one which might not exist
  (`orisai.nette.latte.possiblyUnknownFilter`, `orisai.nette.latte.possiblyUnknownFunction`), naming the registration,
  instead of as unknown — ignore the identifier to accept such names.
- A registered filter or function replaces one of the same name from your engine, Latte or PHP, as at runtime; one of
  the template's `{templateType}` class replaces both.
- Renderers of one template registering a name with different callables (one a method, another a closure) each have
  the call checked against their callable: an error one of them gives is reported with a tip naming the renderer
  registering that callable. One method several renderers reach through a shared trait is one callable, its errors
  reported once.
- Editing the registration, or the file declaring the callable, analyses the affected templates again.

### Latte template variables assigned in PHP

With [discovery](#latte-discovery-formulas) on, the variables a presenter or control assigns to its template before
rendering it are the template's variables, typed by the assigned values — nothing to declare:

```php
public function actionDetail(int $id): void
{
	$this->template->article = $this->articles->get($id);
	if ($this->getUser()->isAllowed('article', 'edit')) {
		$this->template->editLink = $this->link('edit', $id);
	}
}
```

```latte
{$article->getTitle()}
{ifset $editLink}<a href="{$editLink}">edit</a>{/ifset}
```

- Read are `$template->x = …` (also `??=` and writes into an element), `setParameters([...])`, `add('x', …)` and the
  parameters of `$template->render($file, [...])` / `renderToString($file, [...])`, on the same templates and along
  the same paths as [render-time filters](#latte-render-time-filters-and-functions): a presenter's action renders its
  view, a control renders at its `render*()` calls.
- A variable assigned on every path reaching the template is defined, its type the union of the assigned types.
  Assigned on some paths only — inside a condition, only in a signal handler, only in some actions, by some renderers
  of a shared template — it is reported as one which might not be defined
  (`orisai.nette.latte.possiblyUndefinedVariable`, naming a path lacking it) and still typed; check that it exists
  (`{ifset $x}`, `isset($x)`, `$x ?? …`) and the report is gone. Assigned only after the render, it is undefined
  (`variable.undefined`, naming the render). Conditions in the template itself (`{if $presenter->getAction() === 'add'}`)
  are not related to the paths.
- A variable assigned with a dynamic name (`$template->$name = …`) or in an array that is not spelled out
  (`setParameters($values)`) can be any name: an otherwise undefined variable in that template is reported as one which
  might not be defined, naming the assignment.
- A class that renders through a Latte engine of its own (`new Latte\Engine()`, an engine in a property) — a mailer, a
  PDF builder — is read the same way: its render's parameters (an array, one the method builds, an object) are the
  template's variables, and the engine's filters and functions count. A file given by a partly literal path
  (`__DIR__ . '/pdf/agreement-' . $type . '.latte'`, `sprintf('%s/%s.latte', __DIR__, $name)`) links every existing
  template it matches (up to 64), each as one the method possibly renders.
- A function or method the renderer calls is followed with its arguments: what it assigns on a template it is passed
  (`fill($this->template)`, `$this->filler->fill($this->template)`, `Helper::decorate($this->template)`,
  `new Decorator($this->template)`) is assigned on the caller's template, along the caller's paths — vendor code too
  (see [Latte vendor code](#latte-vendor-code)). A call on another object is followed only when it is handed a template
  and its receiver's class is known (a typed property, parameter or local). The template is followed as a value: a
  local holding the same template (`$t = $template`), one a method returns (`$template = $this->buildTemplate()`), and
  an object you create handing it the template or the renderer (`$column = new Column($this)`) and then call
  (`$column->render()`) — what that object's code does to the template counts.
- A method taking the template in a parameter (`show(Template $t)`) renders what its callers pass. In a project
  (`projectType: closed`), and for a private method, its template has what its callers assign: a variable one caller
  assigns and another does not might not be defined, naming the latter. Tag a method that renders or passes on the
  template its callers give it:

  ```php
  /** @orisai-latte-generic-render $t */
  public function show(Template $t): void
  ```

  One tag per parameter. In a library, the template keeps its own findings and each call of the method reports the
  variables the template reads that the caller does not assign, at the call
  (`orisai.nette.latte.callerUndefinedVariable`, `orisai.nette.latte.callerPossiblyUndefinedVariable`). In a project, a
  chain of tagged methods passing the template on (`relay()` calling `show()`) has what the outermost callers assign; a
  method without the tag ends the chain, and the template's variables beyond it are not known completely. A tag naming
  no parameter, a parameter that is no Latte template, or one the method neither renders nor passes on is
  `orisai.nette.latte.genericRender`; on a promoted constructor parameter the template is kept in a property, which the
  tag does not cover. PHPStan ignores tags it does not know; a coding standard restricting annotations needs this one
  allowed.
- A template handed to code the analysis does not read — a service whose class it cannot tell, a method called
  dynamically (`$this->$method($this->template)`), a callable the analysis cannot tell
  (`$callback($this->template)` with a parameter `$callback`), an interface without a known implementation, the renderer
  itself (`$service->setUp($this)`), a file included or code evaluated in the method, `extract()` or a variable
  variable reaching it — or stored where
  it does not follow it (`$this->kept = $this->template`, an object holding it stored in a property or handed to such
  code) can have any variable afterwards: an otherwise undefined
  variable of the template is reported as one which might not be defined, naming the call, and so are its filters,
  functions and tags.
- A callback the renderer hands to a call (`$grid->setRenderer(function () { … })`, `$this->fill(...)`,
  `[$this, 'fill']`) may run there, later or never: what it assigns is possibly defined. A callable is created without
  running anything, and runs where it is invoked: a closure in a local, a first-class callable or a callable array
  invoked (`$fill()`, `call_user_func([$this, 'fill'])`), an object with `__invoke()`, a pipe (`$this->template |>
  $this->fill(...)`). A generator runs where it is iterated (`foreach ($this->rows() as $row)`); one kept for later
  leaves what it is handed open. A property hook runs where the property is read or written, and a `finally` block on
  every way out of its `try`.
- A local passed to a by-reference parameter of a method the analysis reads holds what the method leaves in it, and a
  local bound by reference (`$alias = &$template`) is the same variable.
- A SmartObject event the renderer calls (`$this->onRedraw()`) runs the handlers the renderer's own class appends
  (`$this->onRedraw[] = function () { … }`): what they assign is possibly defined. Handlers other code appends get only
  the event's arguments, so an event called without the template leaves it as it is.
- Reflection and PHP functions that only read what they are given (`new ReflectionClass($this)`, `get_class()`,
  `in_array()`) leave the template as it is; one keeping the value (`ArrayObject`) leaves it open.
- A PHP file outside classes — a procedural script, a file of functions — renders as a way of its own when it calls a
  [template locator](#latte-template-locators)'s method, creates a Latte engine or creates a template: its top-level
  statements are the way named by the file (`content/send.php`), each function it declares that they do not call is
  a way named by the function (`notify()`). A file it includes is not followed: a template object a local holds there
  is left open, so its variables, filters and functions might not exist rather than not exist.
- An array of parameters the method builds and then hands to a by-reference parameter (`enrich($data)`) may have
  been changed by the callee: the variables of that render are not known completely.
- Types are PHPStan's own types of the assigned values in the assigning method, with your configuration's
  extensions: exact literal types (`$this->template->wide = true` is `true`, so a condition on it is reported as always
  true in the template), narrowing (`if ($article === null) { throw … }`), generics and dynamic return types. A method
  inherited from a parent is typed in the parent: `static::` and `$this->` calls there are the parent's methods, not a
  subclass's override.
- A template declaring `{templateType}` or `{parameters}` keeps its declared variables only, and a renderer whose
  template class is your own class (not Nette's `DefaultTemplate` or `Template`) declares its variables there: what it
  assigns is not traced, and every public property of the class — the template factory's `$control`, `$presenter`,
  `$user`, `$flashes`, `$baseUrl` and `$basePath` included — is a variable of the template with the property's type,
  as `{templateType}` gives it, whether or not the render assigns it: the class is a contract the template trusts, and a
  property no render assigns is reported at the render ([typed template properties](#latte-typed-template-properties)),
  not as an undefined variable. The class is
  read the way `{templateType}` reads it, through PHPStan's reflection: a class only your analysed paths declare needs
  no autoloader. The variables are the ones a render has — every public property, static, inherited and trait ones
  included, no `@property` tag — typed as PHPStan types the property (its PHPDoc type, a type alias of the class, a
  generic bound by `@extends`); an unknown class is `orisai.nette.latte.unknownType` at the `{templateType}`.
- A template rendered in several ways — a layout every view extends, a partial some templates include and a control
  renders — has a variable defined only when every one of those ways assigns it; otherwise it might not be defined,
  naming a way lacking it.
- Editing the assignment, a file PHPStan reads to type it, or a value an extension declares it depends on, analyses the
  affected templates again.

### Latte typed template properties

With `checkUninitializedProperties: true`, PHPStan reports every property of a typed template class without a default
(`class ArticleTemplate extends Nette\Bridges\ApplicationLatte\Template { public Article $article; }`) as
`property.uninitialized`, because it is assigned from outside, in the presenter or control. The library answers that
from the render paths it traces (needs `orisai.nette.latte.enabled` and template discovery, on by default):

- A property every render of the template assigns before the render is initialised, and PHPStan does not report it.
  A render path of a presenter is its lifecycle for one action (`startup()`, `action<Name>()`, signals,
  `beforeRender()`, `render<Name>()`), of a control each `render<Name>()`; what counts as an assignment is what the
  [template variables](#latte-template-variables-assigned-in-php) are read from: `$this->template->x = …`, the same
  object through a local or a helper method, `render($file, ['x' => …])`, a first-party `createTemplate()` override,
  and what the template factory writes (`$control` and, for a presenter, `$presenter` when the renderer creates the
  template for itself, `$flashes`, and with `orisai.nette.latte.templateFactoryContainerLoader` set `$user`,
  `$baseUrl`, `$basePath` when the container wires them), each only where the property's native type accepts the
  value.
- A template created at a call site is judged the same way, by what happens to that object between its creation and
  each render of it: `$templateFactory->createTemplate($this, FooTemplate::class)` with the class as a constant (no
  class argument: the factory's own class), `$this->createTemplate(FooTemplate::class)` of a control or presenter, and
  `new FooTemplate($latte)`. Assignments count through locals, helper methods receiving the object,
  `setParameters()`/`add()` and render parameters; the factory's variables count for the control that creation
  passes (`$this`: `$control` and the attached `$presenter`; `null`: neither; `$user`, `$baseUrl`, `$basePath` and
  `$flashes` whatever it passes), and nothing for `new`, which no factory creates. A finding stands at the render call
  of that object, and its tip names where the template is created:

  ```php
  $template = $this->templateFactory->createTemplate($this, BellTemplate::class);
  $template->count = 1;
  $template->render(__DIR__ . '/bell.latte'); // BellTemplate::$unread is not assigned on any render path of BellControl.
  ```
- The template class is a contract: the template trusts every property it declares (see
  [template variables](#latte-template-variables-assigned-in-php)), and whoever renders the template has to fulfil it.
  A property a render does not assign is reported where the template is rendered — at the `->render()`,
  `->renderToString()` or `->renderToFile()` call of a control or another class, once per call and property; for a
  presenter, whose template Nette sends, at its `render<View>()` method of the view, else its `action<View>()` method,
  else at the `action<Action>()` method the request entered by (`actionEdit()` calling `setView('preview')`), else at
  the class (only `beforeRender()` code); a render inside a trait or
  vendor code at the renderer's class, with a tip naming the call:

  ```
  Template property ArticleTemplate::$article is not assigned on any render path of ArticlePresenter.
  (orisai.nette.latte.templatePropertyUninitialized)

  Template property ArticleTemplate::$article might not be assigned: render path action 'edit' of
  ArticlePresenter does not always assign it.
  (orisai.nette.latte.templatePropertyPossiblyUninitialized)
  ```

  The first when no render path of the renderer assigns it, the second when some do (or one assigns it only
  conditionally, or through a name the trace cannot read). The tip says why, and how many other render paths through
  the same call lack it.
  A certain finding becomes possible when a file outside the render paths may write the property onto the
  template (`$control->getTemplate()->article = …`, a value typed as the template class or a supertype, an `onCreate`
  handler).
- A control rendered by first-party code outside a presenter has no `$presenter`. Its template's `$presenter` is
  reported as possibly uninitialised at the control's render call, naming the outside call; a render of a `new` object
  no path attached before it (`(new FooControl)->render()` in a script, or `$c = new FooControl()` after an earlier
  attach of another one) is certainly uninitialised there:

  ```
  Template property FooTemplate::$presenter is not assigned in this render of FooControl: the object rendered here is
  not attached to a presenter.
  (orisai.nette.latte.templatePropertyUninitialized)
  ```

  Where every render of the control is such a render, no code attaches an object of it, and the container
  `orisai.nette.latte.templateFactoryContainerLoader` loads gives none (no service, generated factory or setup names
  the class), the control's finding is certain: no render path of it assigns `$presenter`. Test code counts with
  `component.adds.fromTests`. Selecting existing children by class
  (`getComponents(false, FooControl::class)`, `lookup()`, `monitor()`) creates no control.
- A property a shared base template class declares (`$presenter` of a `BaseTemplate` every control's template extends)
  is judged for each concrete template class on its own, by the renderers creating that class, and the finding names
  the concrete class (`Template property BellTemplate::$presenter might not be assigned`). PHPStan's report on the base
  class is replaced only when every concrete class extending it is judged or nothing may create it, so one template
  class the analysis cannot follow keeps PHPStan's `property.uninitialized` on the base without hiding the answers for
  the others.
- Before nette/application 3.2.7 the template factory assigns `$user`, `$baseUrl`, `$basePath`, `$flashes`,
  `$control` and `$presenter` whatever the property's type, so a type that does not accept the value throws a
  `TypeError` when the template is created: `orisai.nette.latte.templatePropertyFactoryTypeError`. Since 3.2.7 such a
  value is skipped, and the property counts as initialised only where the render paths assign it (`public UserEntity
  $user;` assigned in `beforeRender()`).
- Everything the analysis cannot follow keeps PHPStan's own `property.uninitialized`: a template class code the
  analysis does not trace as a renderer may create, render or hand on (`new ArticleTemplate(…)` in a service,
  `ArticleTemplate::class` handed around; reading its properties and test code, unless `component.adds.fromTests` counts
  it, are no reason), a template created at a site whose class is no constant (`createTemplate($this, $class)`), that
  is stored in a property or handed to code the trace does not read before it is rendered, a renderer whose
  template class is dynamic, whose templates are handed to code the trace does not read, a presenter with a
  per-action template class (`ArticleEditTemplate`) or whose lifecycle has no traced path, a property only a render of
  another template object of the renderer may not assign, and `$presenter` of a control's template unless every
  creation of the control is a `createComponent<Name>()` of a presenter or of an attached control, `$user`,
  `$baseUrl`, `$basePath` without the container loader. Such a class's reason is not on PHPStan's finding, which an
  extension cannot change, so where the cause is a construct of your code the library adds a note of its own at that
  site, once per site (`orisai.nette.latte.templatePropertiesNotFollowed`, ignorable like any identifier):

  ```
  Template properties of a template StoredControl::prepare() hands on are not checked: the analysis does not follow
  it where it is stored or passed.
  (orisai.nette.latte.templatePropertiesNotFollowed)
  ```

  at the method storing or passing the template, at a `createTemplate()` whose class is no constant, and at a presenter
  with per-action template classes; the tip says what would make it followable (a constant class, rendering where the
  template is created or a method declaring the template class as its parameter type).
- A template handed in as a parameter (`public function send(ArticleTemplate $template)` rendering it) is not judged
  there: the parameter type is itself a contract the callers answer for, so a class rendered that way keeps PHPStan's
  `property.uninitialized`.

A property with a default, a static, promoted or readonly one, and one the template class's own constructor writes is
never judged.

**Dropping a blanket ignore.** Applications typically ignore `property.uninitialized` for every template class:

```neon
parameters:
	ignoreErrors:
		-
			identifier: property.uninitialized
			path: app/*Template.php
```

Remove the entry and run the analysis once: what is left as `property.uninitialized` in a template class file is
what the library cannot prove (often the `$presenter`/`$user`/`$baseUrl`/`$basePath` of a shared base template class,
which `orisai.nette.latte.templateFactoryContainerLoader` settles for the factory's dependencies); ignore those by
their file. The new `templatePropertyUninitialized`/`templatePropertyPossiblyUninitialized` findings name the render
path to fix (assign the property, give it a default, or make it nullable with a default).

### Latte vendor code

Vendor code your presenter or control runs — a base class from a library (its `startup()`, `render()`,
`createTemplate()`), a vendor method it hands its template to — is read for what it does to the template: the variables
it assigns, the filters, functions and tags it registers, the template class it creates (`createTemplate(): LibTemplate`,
`parent::createTemplate(LibTemplate::class)`). Calls inside it resolve on your class, so a vendor `render()` calling
`$this->getTemplateFile()` reaches your override. Nothing inside vendor is reported.

- nette/application's and nette/component-model's own classes (`Presenter`, `Control`, `Component`, `Container`) are
  not read: the library models them (the presenter lifecycle, `redirect()`, `setView()`, …) and takes every other
  method of theirs as leaving the template as it is.
- Vendor code is read as PHPStan reads it, as PHP 8, whatever `phpVersion` your project is analysed with.
- A vendor body that cannot be read — a PHP extension's class, code evaluated at runtime, an interface, a file that does
  not parse — and one nested
  more than eight vendor calls deep (or past 512 vendor bodies in one class) leaves the template open, as code the
  analysis does not read.
- A vendor file a result depends on is an input of that result: updating the package analyses the affected templates
  again.

### Latte template locators

A library rendering templates by name — a mail manager's `createMessage('welcome', $params)`, a PDF builder's
`render('contract')` — builds the path from its own configuration, which the analysis cannot read. Share the code your
application uses instead: implement `OriPhpstan\Nette\Latte\Locator\TemplateLocator` and register it as a service
tagged `orisai.nette.latte.templateLocator`.

```php
final class MailTemplateLocator implements TemplateLocator
{

	public function getCalls(): array
	{
		return ['Acme\Mail\Postman::createMessage'];
	}

	public function locate(LocatorCall $call): ?LocatedTemplates
	{
		$directory = MailConfig::TEMPLATE_DIR;
		$name = $call->getStringArgument(0);
		if ($name === null) {
			$call->dependsOnDirectoryListing($directory);

			return new LocatedTemplates([$directory . '/*.latte'], 1, true);
		}

		return new LocatedTemplates([$directory . '/' . $name . '.latte'], 1, true);
	}

}
```

```neon
services:
	-
		class: App\PHPStan\MailTemplateLocator
		tags: [orisai.nette.latte.templateLocator]
```

- `getCalls()` lists the methods (`Class::method`, a call of the method declared by that class or a subclass).
- `locate()` gets the call: `getStringArgument()` is the string an argument is known to be (a literal, a class
  constant), `getArgument()` the expression. It answers with the template files (absolute, `*` in a file name for any
  part of it), the position of the argument holding the template parameters, and whether the template factory sets the
  template up (its variables, providers and filters) or a bare engine renders it. Null means it cannot tell.
- The located template is rendered like any other: its parameters type it, and every call is a way of its own. A
  located file that does not exist is `orisai.nette.latte.templateMissing` at the call; a call the locator cannot locate
  is `orisai.nette.latte.fileDiscoveryOpaque`; a pattern links every existing match as possibly rendered.
- The application's own classes are often not loadable at runtime inside PHPStan (a RobotLoader the container loader
  unregisters, a class only PHPStan's analysed paths know): read their constants and signatures through
  `getReflectionProvider()`, as PHPStan reads the code, and declare their files. Vendor classes and the compiled
  containers load as usual, so a locator can create the library's own service from the compiled container's
  definition and ask it, with dependencies it never uses replaced.
- An implementation must be pure: the same call and inputs, the same answer. It may live in your tests namespace: no
  analysed template refers to it. Its own source is an input; declare every
  other file it reads (`dependsOnFile()`) and every directory it lists (`dependsOnDirectoryListing()`), so editing one
  re-analyses the callers. Nothing inside vendor is reported.

### Latte template customs

A template declaring `{templateType}` gets that class's public methods tagged `@filter` or `@function` as its own
filters and functions — the way Latte's `processParams()` registers them:

```php
final class ProductTemplate extends Template
{

	/** @filter */
	public function price(int $cents): string
	{
		// ...
	}

}
```

```latte
{templateType App\Presentation\Product\ProductTemplate}
{$product->cents|price}
```

On PHP 8, the `#[TemplateFilter]` and `#[TemplateFunction]` attributes work too, if PHPStan's `phpVersion` is 8.0 or
higher. Each Latte line is followed as it registers them: Latte 3.0 reads the attributes and the (deprecated) tags,
Latte 3.1 the attributes only. The customs apply only to templates declaring that class — never to other templates,
even though at runtime they may leak there depending on render order.

### Latte discovery formulas

Templates are linked to the presenters and controls rendering them — the file passed to `$template->setFile()`, to
`$template->render()` or to `$template->renderToString()` included. Nette's own `formatTemplateFiles()` and
`formatLayoutTemplateFiles()` are recognized without configuration. An override of either, and a control method
deriving its template path by convention, is your code — assign it a formula:

```neon
parameters:
	orisai:
		nette:
			latte:
				discovery:
					formulas:
						App\Presentation\TemplateLocator: samedir-single
						App\Component\BaseControl: dirname-lcfirst
						App\Component\BaseGridControl:
							formula: dirname-templates-lcfirst-fallback
							sharedFallback: '@@grid.latte'
						App\Component\ArticleControl:
							formula: dirname-property-lcfirst
							nameProperty: layout
```

The key is the class declaring the method — for a method declared in a trait, the trait.

Examples use a presenter `app/Ui/Admin/UserPresenter.php` (presenter `Admin:User`, view `edit`, with an
`app/Ui/Admin/templates/` directory) and a control `app/Ui/UserGrid.php`.

| Formula                              | Derives                                                                                                                  | Example                                   |
|--------------------------------------|--------------------------------------------------------------------------------------------------------------------------|-------------------------------------------|
| `vendor-two-candidate`               | `<dir>/templates/<Presenter>/<view>.latte`, then `<dir>/templates/<Presenter>.<view>.latte`; `<dir>` moves one level up when it has no `templates/`; with neither having one, `<dir>/<view>.latte` (nette/application 3.2.3+) | `app/Ui/Admin/templates/User/edit.latte`  |
| `vendor-layout-walk`                 | for `@layout.latte` and every layout a literal `setLayout()` names: `<dir>/templates/<Presenter>/@layout.latte`, `<dir>/templates/<Presenter>.@layout.latte`, then `templates/@layout.latte` upwards, one level per module; without a `templates/` next to the presenter or above it, `<dir>/@layout.latte` and `@layout.latte` upwards (3.2.3+) | `app/Ui/Admin/templates/User/@layout.latte` |
| `samedir-single`                     | `<dir>/<Presenter>.<view>.latte`                                                                                         | `app/Ui/Admin/User.edit.latte`            |
| `dirname-lcfirst`                    | `<dir>/<lcfirst class name>.latte`                                                                                       | `app/Ui/userGrid.latte`                   |
| `dirname-templates-lcfirst`          | `<dir>/templates/<lcfirst class name>.latte`                                                                             | `app/Ui/templates/userGrid.latte`         |
| `dirname-templates-lcfirst-fallback` | as `dirname-templates-lcfirst`, or `<declaring dir>/templates/<sharedFallback>` when that file does not exist            | `app/Ui/templates/@grid.latte`            |
| `dirname-property-lcfirst`           | `<dir>/<default of the nameProperty property>.latte`; for a `null` default, `<dir>/<lcfirst directory name>.latte`       | `app/Ui/default.latte` (default `'default'`) |

`sharedFallback` is required by `dirname-templates-lcfirst-fallback` only, `nameProperty` by `dirname-property-lcfirst`
only; `<declaring dir>` is the directory of the class declaring the override. A leading `@` in a value is written as
`@@`, otherwise it is read as a service reference. `nameProperty` is read from the rendered class, so a subclass
overriding the property's default gets its own template.

A control method whose whole body is `return <path>;` with a static path (string literals, `__DIR__`, concatenation)
needs no formula — each class rendering through it is linked to the path its own implementation returns:

```php
abstract class BasicFormControl extends Control
{
	public function render(): void
	{
		$this->template->setFile($this->getFormTemplateFile());
		$this->template->render();
	}

	abstract protected function getFormTemplateFile(): string;
}

final class TermsFormControl extends BasicFormControl
{
	protected function getFormTemplateFile(): string
	{
		return __DIR__ . '/TermsFormControl.latte';
	}
}
```

An override without a formula and without such a body is reported (`orisai.nette.latte.fileDiscoveryOpaque`) and never
guessed. An abstract class whose method is abstract is not reported; its subclasses are.

### Bridges extension points

Nothing to add. The bridge uses what Forms and Latte know — annotations and formulas improve it too.

### Modelling vendor and custom extensions

The analysis follows calls into the bodies of your code and of vendor code it is handed forms and components, which
for some packages costs more than the answer is worth (a replicator re-running its row loops on every form). A model
replaces such a body: where the trace would enter the method, it runs the model's method of the same name instead, on
the same object and arguments, and everything after it sees the model's effects as if the body had run. Kdyby's
replicator (`createOne()`, `createDefault()`, `getContainers()`, `attached()`, `loadHttpData()`) and the constructor
of nette/forms controls are modelled out of the box.

A model is a PHP file with one class whose methods are the models; it is parsed, never loaded or instantiated, so
`$this` is the modelled object and private members of the modelled class are in reach. Register it for the class
declaring the methods:

```neon
services:
	-
		class: OriPhpstan\Trace\Model\FileBodyModels
		arguments:
			files:
				App\Forms\RowsContainer: %currentWorkingDirectory%/phpstan/models/RowsContainer.php
		tags:
			- orisai.trace.bodyModels
```

```php
<?php declare(strict_types = 1);

// phpstan/models/RowsContainer.php: models of App\Forms\RowsContainer, a replicator-like container adding rows on attach
use function OriPhpstan\Trace\Model\anyName;
use function OriPhpstan\Trace\Model\maybe;

final class RowsContainerModel
{

	// Attached, the container runs its row factory on a new row, any number of times: one row stands for them all.
	protected function attached(Nette\ComponentModel\IComponent $obj): void
	{
		if ($obj instanceof Nette\Forms\Form && maybe()) {
			$row = new App\Forms\RowContainer();
			$this[anyName()] = $row;
			($this->factory)($row);
		}
	}

	// Iterating the rows creates nothing.
	public function getRows(): array
	{
		return $this->getComponents();
	}

}
```

- A model covers the method of the modelled class and every subclass inheriting it; a subclass overriding the method
  keeps its own body, unless the model's method has `@trace-model-overrides` in its PHPDoc.
- Write what the body does to what it is handed: the children it adds or removes (`$this['name'] = …`,
  `removeComponent()`), the objects it creates and returns, the callables it calls on which arguments, the properties
  it sets. An empty method does nothing.
- Say what plain PHP cannot say well with the functions of `OriPhpstan\Trace\Model` (declared for PHPStan
  and your IDE; the analysis recognises them by name and never runs them):
  - `maybe(): bool` – a condition the analysis does not know: `if (maybe()) { … }` may run, `while (maybe()) { … }`
    runs zero or more times;
  - `anyName(): string` – a name no analysis knows: `$this[anyName()] = $row` adds a child under a dynamic name;
  - `unread(...$values)` – the values are handed to code the analysis does not read, which may change them.
- Code the model calls is traced as usual (or modelled). A model stands in for the body it replaces: a model of a
  method of your code is your code (what it leaves out is certainly missing, and the body it replaces no longer counts
  anywhere), a model of a vendor method is vendor code. Say what is uncertain with the functions below.
- A model is trusted: a wrong model gives wrong findings. Check one by comparing the findings with
  `orisai.trace.traceModelledBodies` on and off. Changing, adding or removing a model re-analyses the project.
- Implement `OriPhpstan\Trace\Model\BodyModels` for a service of your own that names the files
  (`modelFiles(): array<class-string, string>`), tagged the same way.

A vendor data grid is a typical candidate. It is a component, not a form, and builds an inner form for its filters,
page size and inline editing: each column adds a filter control in a branch, and rendering writes the remembered
filter in loops. The analysis reads all of that code on every read of the grid's form. The work per trace is bounded
(see [Forms limitations](#forms-limitations)), but a model keeps the form precise and costs little. Model the
methods that build or change the form, and leave the rest (data sources, rendering, sorting) to the trace or
hand it to `unread()`:

```php
<?php declare(strict_types = 1);

// phpstan/models/DataGrid.php: models of Vendor\Grid\DataGrid
use function OriPhpstan\Trace\Model\anyName;
use function OriPhpstan\Trace\Model\maybe;
use function OriPhpstan\Trace\Model\unread;

final class DataGridModel
{

	// The inner form: the buttons, the page size and a container of filters, one control per column under its name.
	protected function createComponentForm(): Nette\Forms\Form
	{
		$form = new Nette\Forms\Form();
		$buttons = $form->addContainer('buttons');
		$buttons->addSubmit('search');
		$buttons->addSubmit('reset');
		$form->addSelect('count');
		$filters = $form->addContainer('filters');
		if (maybe()) {
			$filters[anyName()] = new Nette\Forms\Controls\TextInput();
		}

		return $form;
	}

	// A column only records itself; its filter control is the one the form's model adds.
	public function addColumnText(string $name, string $label): Vendor\Grid\Column
	{
		return new Vendor\Grid\Column($this, $name);
	}

	// Rendering writes the remembered filter into the form: values the analysis need not know.
	public function render(): void
	{
		unread($this->getComponent('form'));
	}

}
```

### What an include reaches

An `include` or `require` runs the included file in the including scope, so the analysis does not know what it does
to the locals: after it, every form, component tree and template a local or `$this` holds is open, and a wrong name
read there is only "may not exist". A package that knows the included files — phpstan-spaghetti for legacy scripts —
tells the analysis what each include may reach through `OriPhpstan\Trace\Includes\IncludeResolver`, a service
tagged `orisai.trace.includeResolver`:

- `resolve(IncludeSite $site): ?IncludeAnswer` – for the include at `$site` (its file, line, byte offset, kind and
  whether it is in the file's top-level code), the files it may run and the locals they may read or write
  (`IncludeAnswer::of($targets, $variables, $dependencies)`, `this` naming `$this`, null for "any"); null leaves the
  site to the next resolver, and with no answer the include reaches everything, as without a resolver;
- `fingerprint(): string` – what the answers depend on besides the files they name, constant for a run.

After an include whose answer names neither `$form` nor `$this`, `$form` keeps its shape: a name it lacks is reported
as not existing. A resolver is trusted: a variable it leaves out that the included code does touch gives wrong
findings. Changing, adding or removing a resolver re-analyses the project.

### Rules with fixes

Writing your own PHPStan rule which offers a fix (`fixNode()`)? Code analysed from a `.latte` file has no source to
rewrite, so fixes on template code are dropped. Check `OriPhpstan\Nette\Latte\FixSupport::supportsFixes($scope)` to
skip building them. A fix is also dropped when the error is reported in a `.latte` file (`->file()`, as a
`CollectedDataNode` rule does) or a fixed node names one (`fixNode($node, $callback, $file)`); the error stays.

## Features

### DI features

Service lookups on `Nette\DI\Container` are typed from your compiled containers:

- `getService()`, `getByName()`, `createService()` – the service's class, across every profile which has it
- `getByType(Foo::class)` – `Foo`; with a `$throw` which is not `true`, `Foo|null` unless every profile has exactly
  one autowired `Foo`; a `class-string<T>` argument gives `T`
- `createInstance(Foo::class)` – `Foo`
- `PsrContainer::get('name')` / `get(Foo::class)` (nette/di 3.2.7+) – resolved as nette/di's PSR-11 bridge resolves it
- `findByType()` – the list of service names, exact when every profile agrees
- `findByTag()` – `array<string, T>` of the tag's attribute values
- `getServiceType()` – the service's class name
- `getParameter('name')` – the type of that parameter, as `getParameters()` holds it
- `getParameters()` and `->parameters` – the shape of your parameters; scalar values are widened to their types, so no
  value (e.g. a password) appears in errors or a baseline
- `hasService()` – narrows a later `getService()` in the same branch

| What is checked or typed                                        | Error identifier                              | Notes                                   |
|-----------------------------------------------------------------|-----------------------------------------------|-----------------------------------------|
| Service name not registered in any container                    | `orisai.nette.dic.serviceNotFound`             | `getService()`, `getByName()`, …        |
| Service name missing in some profiles                           | `orisai.nette.dic.serviceNotInAllContainers`   | names the profiles                      |
| Service name is not a literal                                   | `orisai.nette.dic.dynamicServiceName`          |                                         |
| `hasService()` is always true                                   | `orisai.nette.dic.hasServiceAlwaysTrue`        | partial existence is not reported       |
| `hasService()` is always false                                  | `orisai.nette.dic.hasServiceAlwaysFalse`       |                                         |
| Lookup of a service the `hasService()` guard excluded           | `orisai.nette.dic.serviceMissingInBranch`      | best-effort                             |
| Type not registered in any container                            | `orisai.nette.dic.typeNotFound`                | `getByType()`, `findByType()`           |
| Type missing or not autowirable in some profiles                | `orisai.nette.dic.typeNotInAllContainers`      |                                         |
| Type has several autowired services                             | `orisai.nette.dic.typeAmbiguous`               | `getByType()` throws                    |
| Type registered but not autowired                               | `orisai.nette.dic.typeNotAutowired`            | `getByType()` throws                    |
| Type is not a literal `::class`                                 | `orisai.nette.dic.dynamicType`                 |                                         |
| Tag not present in any container                                | `orisai.nette.dic.tagNotFound`                 | `findByTag()`                           |
| Tag missing in some profiles                                    | `orisai.nette.dic.tagNotInAllContainers`       |                                         |
| Tag is not a literal                                            | `orisai.nette.dic.dynamicTag`                  |                                         |
| Inject member no service of its class is configured to inject   | `orisai.nette.dic.injectNotConfigured`         | on the member's declaration             |
| Inject member some services, or first-party `new`, may miss     | `orisai.nette.dic.possiblyInjectNotConfigured` | the tip names them                      |
| Constructors and setup methods called by the container are used | –                                             | [dead code detection](#dead-code-detection) |
| Inject properties are written                                   | –                                             | [dead code detection](#properties-nette-reads-and-writes) |
| Properties an inject method assigns, and inject properties, are initialised | –                                 | `checkUninitializedProperties`          |

Inject methods (public methods named `inject*()`) are additional constructors, and inject properties (public, not read-only,
non-static, marked `#[Inject]` or `@inject`) are initialised and written, as nette/di's `InjectExtension` sets them
after the constructor: PHPStan's `checkUninitializedProperties` does not report them, with phpstan/phpstan-nette
installed or not.

That holds where the containers really inject them. nette/di injects an object it creates only with `inject: true`
on the service (or on its generated factory, for what the factory creates) or in the `decorator` section for its type;
nette/application turns it on for every presenter it registers (an extension may turn it off again, which the compiled
container shows). `createInstance()` and `new` inject nothing, `callInjects()` does.
With `orisai.nette.dic.containerLoader` set, the compiled containers decide: where they create objects of a class (a
service, or what a generated factory creates, the class or a subclass) and none of them gets a member, the member is
no longer initialising — PHPStan reports what an uninjected `inject*()` method leaves uninitialised — and it is
reported on its declaration:

```
Property App\Model\Mailer::$logger is marked to be injected, but no service of App\Model\Mailer is configured to inject.
```

The tip names the services creating the object without it and the fix: `inject: true` on the service or its factory,
or the class in the `decorator` section. Where only some services miss it (the class registered twice), or no container
creates the class but your code does with `new` or `createInstance()`, the report is
`orisai.nette.dic.possiblyInjectNotConfigured`. Nothing is reported, and every member counts as injected, for a
presenter no container creates (nette/application 3.1 and 3.2 inject it in the presenter factory, 3.3 cannot create it), for a class a `callInjects()` in your code may be given an object of (an untyped argument may be any class),
for a class no container creates and nothing creates with `new`, for an abstract class whose subclasses nothing creates,
for a trait's members, for vendor code and without a container loader. phpstan/phpstan-nette declares `@inject`
properties initialised on its own, so with it installed an uninjected property is reported by this rule and by the
dead-code detector only, not by `checkUninitializedProperties`.

#### DI limitations

- In a library (`projectType: open`) a non-final class is read as written: see
  [internals/lsp-violations.md](internals/lsp-violations.md) for what a subclass elsewhere may break.
- Only direct calls on `Nette\DI\Container` are analysed — generated accessors and parametric service managers are not.
- Services added or removed at runtime (`addService()`, `removeService()`) are not tracked.
- On nette/di 3.1, an imported service whose type the container does not export (`di › export › types`) is known by
  name only: `getService()` types it as `object`.
- Inject members: a service created by another service's method (`factory: @maker::create()`) and a `callInjects()`
  in vendor code (other than nette/application's presenter factory) are not seen through; the first counts as
  injecting everything. Test code counts as creating an object with `new` like any other code, so a class only your
  tests create may get the possible report.
- The analysis sees the containers your loader builds — local config files included, so results may differ between
  machines.
- Guard-based reports (`serviceMissingInBranch`) may be lost in complex flows; they are never made up.

### Forms features

The shape of a form — its children, their classes and values — is inferred wherever the form is reachable: the
`createComponent*()` building it, an `onSuccess` callback, a presenter nesting it, a helper, a template.

- `$form['email']` and `getComponent('email')` – the control's class; paths such as `$form['address-city']` too
- `getValues()` (and `$form->values`), `getUntrustedValues()`, `getValue()` – typed values; disabled and omitted
  controls and buttons are handled; a control no shape knows (a processor iterating `getControls()` with
  `instanceof`) reads what its class may hold (`TextInput` any scalar or `Stringable`, `Checkbox` `bool`, `SelectBox`
  `int|string|null`, …), without `null` and `''` inside `if ($control->isFilled())`
- `onSuccess` and other callbacks – the form and `$values` parameters typed; in an `onClick` handler, a parameter typed
  as the form (nette/forms hands it the form before the button) and `$button->getForm()` are the form the button was
  added to
- validation – `setRequired()` and rules narrow values in `onSuccess` and after `isValid()`/`isSuccess()`; an
  `:integer`/`:float` rule (and `addInteger()`/`addFloat()`) converts the value only there, elsewhere it may still be the
  submitted `string`
- choice controls – `setItems()` narrows the value to the item keys; `Form::Enum` (nette/forms 3.3) narrows a validated
  value to the enum's backing values
- date controls – `setFormat()` selects the value type
- upload controls – typed as the installed nette/forms returns them: once submitted (`onSuccess`, after
  `isValid()`) `FileUpload` and a `list<FileUpload>`; before, nette/forms 3.1 gives `null`, 3.2+ one empty `FileUpload`
  (also for a multi-upload) or `null` with `setNullable()`
- containers, replicators (including kdyby/forms-replicator and its `setFactory()`), wizards; a replicator's rows are
  keyed `int|string`, as Kdyby creates a row under any name its defaults, a read or the submitted data give: compare a
  row key with a string where rows are named (defaults, `$replicator['red']`); iterating a replicator's
  `getComponents()` without the deep flag yields its rows and its own children the class filter admits
  (`getComponents(false, Container::class)` the rows only); a replicator whose row factory cannot be resolved (held in
  a property or a parameter, a non-constant callable, a method of an interface) has open rows of the class its
  `createContainer()` declares (`Nette\Forms\Container` for Kdyby, whose `$containerClass` must extend it): every
  offset is a row, a name read in a row may not exist (`possiblyNoSuchComponent`, shape opened by
  `unresolved_row_factory`), and a method of a custom `$containerClass` needs an `instanceof`
- locals holding a container, control or replicator of a form the same method creates
  (`$c = $form->addContainer('a')`, `$input = $form->addText('a')`, `$rows = $form->addDynamic('rows', …)`) – they
  carry what the form holds there, and they are the same object as `$form['name']`: anything added or switched
  through the variable, through an alias of it or through a helper it is handed to is seen by every other way of
  reading the object from that point on. A replicator held in a variable reads its rows as `$form['name']` does
  (`getContainers()`, `createOne()`, `$rows[$i]`, `getComponents()`), in the method and in a closure capturing it. A
  `clone` of a form is another object: names added through either do not reach the other, and the clone reads as open
  (nette/forms throws on cloning a form or a container, so code after such a clone never runs)
- `setMappedType(Dto::class)` and `getValues(Dto::class)` – the DTO, also from `getUntrustedValues()` on nette/forms 3.2+
- `addProtection()` – the `_token_` control
- `getPresenter()`, `getForm()`, `lookupPath()` – not nullable when called with the default `$throw`
- fields another class adds to a built component (`$control['form']->addText('extra')` where the control is
  created, `$this['form']->addHidden('x')` in a signal) – part of the form's values in handlers and `$this['form']`
  reads, as optional keys (`extra?: string`)
- a builder in a base class calling a hook on `$this` (`$this->buildFields($form)`, abstract or overridable) – the
  subclass's override is followed, so each subclass, its templates and its callbacks see the fields its own override
  adds; on the base class itself an abstract hook keeps the shape open

A form's shape is treated as closed: the components the analysis sees added are all it has. At runtime any package
can add, change or remove a component of any form, and a project analysis never sees that a form of one package is
modified by another. Changing and removing components that way almost never happens, so treating every component as
possibly missing and every type as `mixed` would be impractical; adding components does happen, and the package adding
one handles it by name. That is why a name the analysis does not know is reported, although Nette only throws for it
at runtime, and why a read with a computed name is not narrowed to the children the analysis knows — a component of
another type may be the one added:

```php
$form['email'];                    // TextInput
$form[$name];                      // Nette\ComponentModel\IComponent, narrow it with instanceof
$form->getComponent($name, false); // Nette\ComponentModel\IComponent|null
$values[$name];                    // mixed, also on an ArrayHash
```

This is a deliberate trade-off: Nette's component model has no visibility scope (like friends in C++) that would let
the analysis know which code may add a component. A shape the analysis cannot close — names from data, a dynamic
method name — makes an unguarded literal read possibly missing (`possiblyNoSuchComponent`); check it with `isset()` or
`getComponent('x', false)` first. A `foreach` over an array literal of up to eight items whose body neither leaves the
loop early nor writes the loop variables adds each name for certain (`foreach (['street', 'city'] as $n) {
$form->addText($n); }`); any other loop adds each name it may add on some paths only.

Writing a child (`$form['phone'] = $control`) and `unset($form['x'])` read nothing and are never reported. An add that
certainly ran before a read in the read's own code proves the name whatever the shape held before it, on an open shape
too and in a method handed the form by a call: a statement of its own (`add…('x')`, `addComponent($c, 'x')`,
`$form['x'] = …`), every arm of an `if` with an `else` (an arm leaving the function counts), and a call of a private or
final method of the class whose own statements certainly add the name to the parameter it is handed.

| What is checked or typed                                                      | Error identifier                                  | Notes                                                   |
|-------------------------------------------------------------------------------|---------------------------------------------------|---------------------------------------------------------|
| Component which does not exist                                                | `orisai.nette.component.noSuchComponent`           | only on a fully known shape; a value read is a missing value; where the read is decided at the end of the run, its type is `IComponent` and PHPStan reports a method call, an offset or a property on it on the same line, the tip says that error follows from this one |
| Component which may not exist, on an open shape                               | `orisai.nette.component.possiblyNoSuchComponent`   | in the builder, handlers and other methods; the tip says why the shape is open; guarded by `isset()`, a checked `getComponent('x', false)`, an early return, `??`, a `try` catching `Nette\InvalidArgumentException` or a supertype |
| Component added on some paths only                                            | `orisai.nette.component.possiblyNoSuchComponent`   | not where an add certainly ran before the read (the same branch, every arm of an `if`/`else`, a private method called with the container, through the variable holding its container, before a closure reading it is created, the replicator's own row factory); guarded as above, also through a variable holding the guarded container (`$edit = $form['edit']` inside `isset($form['edit']['save'])`); a condition repeating the one the add ran under is no guard |
| Value of an unknown type                                                      | `orisai.nette.forms.partiallyUnknown`              | the tip says why                                        |
| Component path with an empty segment (`$form['a--b']`)                        | `orisai.nette.component.shapeInvalidComponentName` | Nette throws                                            |
| Component registered under an invalid name (`addText('first-name')`)          | `orisai.nette.forms.invalidComponentName`          | Nette throws                                            |
| `isset()`/`??` on a component whose presence is known                         | `orisai.nette.component.constantExistenceCheck`    | always or never exists                                  |
| Incompatible value written by `setValue()`, `setDefaults()`, `setValues()`, … | `orisai.nette.forms.writeType`, `orisai.nette.forms.possiblyWriteType` | Nette throws; a choice key the control has no item of too |
| Values of unknown structure written by `setDefaults()`/`setValues()`        | `orisai.nette.forms.writeUnknownValues`            | `array<string, mixed>`, `ArrayHash`, `Traversable`; tip shows the shape the form takes |
| A key `setDefaults()`/`setValues()` writes which names no control           | `orisai.nette.forms.writeUnknownKey`               | Nette ignores it; only on a fully known shape           |
| Value a text control reads back as written, wider than its read type        | `orisai.nette.forms.writeWiderThanRead`, `orisai.nette.forms.possiblyWriteWiderThanRead` | an `int` default of `addText()`; write a string |
| `setValue()` on an upload control                                             | `orisai.nette.forms.writeNoEffect`                 |                                                         |
| A clone of a form, a container or a replicator (nette/forms throws `NotImplementedException`) | `orisai.nette.forms.cloneNotSupported`, `orisai.nette.forms.possiblyCloneNotSupported` | possibly where the value may be one, or a control whose factory may attach a form; certainly for a control the component trace proves a form attached to at the clone, directly or under children (added, assigned or created through its factory before it on every path, in the same method, or inside a guard proving it: `$form->getParent() === $c`, `isset($c['form'])` on a container the method creates), and the parent a form's `monitor()` callback receives (possibly an ancestor further up), and a value of a final class whose constructor attaches a form (in a closed project also a class no scanned class extends, or whose subclasses all run its constructor, the tip stating it), unless analysed code may remove it (`removeComponent()`, `unset()`, `setParent(null)`, a dynamic call on a value that may be of the class: possibly, naming the code; a value declared `mixed` is data, an untyped one counts where it may come from a component or an analysed call gives its parameter one); not inside a `try` catching the exception, nor through a `__clone()` override not calling its parent's |
| `getControlPart()`/`getLabelPart()` with a key the choice control lacks      | `orisai.nette.forms.unknownChoiceItem`             | nette/forms 3.3 throws; only with known items           |
| Form values not mappable to the mapped type                                   | `orisai.nette.forms.mappedTypeWrite`               | missing property, required member unset, type mismatch  |
| Mapping outside a validated context the unconverted values fail              | `orisai.nette.forms.possiblyMappedTypeWrite`       | `TypeError`; take the array or `ArrayHash` values       |
| A form field read where it is or may be missing from the values, a name the form has no field of included | `orisai.nette.forms.missingValue`, `orisai.nette.forms.possiblyMissingValue` | `ArrayHash` (property and offset), array, mapped object; possibly on an open shape; guarded by `isset()`, `??`, a check before the read, `isSubmittedBy()`; a guard of the control on the form (`isset($form['x'])`, of anything inside it, a checked `getComponent('x', false)`, a throwing read before) removes only "the control may not exist": on an open shape the read stays possible, naming the unknown flags |
| Mapped value the PHPDoc type of the property or parameter forbids            | `orisai.nette.forms.mappedTypePhpDocWrite`         | Nette checks only the native type                       |
| `getValues()` in a rule callback                                             | `orisai.nette.forms.getValuesDuringValidation`     | throws; use `getUntrustedValues()`                      |
| `getValues()` in an `onError` handler, or one also registered elsewhere      | `orisai.nette.forms.getValuesInvalidForm`, `orisai.nette.forms.possiblyGetValuesInvalidForm` | warns on an invalid form; `onValidate` is the possible variant |
| `createComponent*()` returning `Nette\Forms\Form` instead of a UI form        | `orisai.nette.forms.createComponentNonUiForm`      | signals and submission would be lost                    |
| Generic `add*` helper without `@form-adds`                                    | `orisai.nette.forms.unannotatedRegistrar`          | `orisai.nette.forms.reportUnannotatedRegistrars`         |
| `@form-adds` outside a `Nette\Forms\Container` subclass                       | `orisai.nette.forms.outsideContainer`              |                                                         |
| `@form-adds` which does not parse                                             | `orisai.nette.forms.malformed`                     |                                                         |
| `@form-adds` naming no parameter of the method                                | `orisai.nette.forms.unknownParameter`              |                                                         |
| `@form-adds` naming a parameter twice                                         | `orisai.nette.forms.duplicateParameter`            |                                                         |
| `@form-adds` naming a class which does not exist                              | `orisai.nette.forms.unknownControlClass`           | write the class fully qualified                         |
| `@form-adds` naming a class which is not a component                          | `orisai.nette.forms.invalidControlClass`           |                                                         |
| `@form-adds` without a class and without a usable return type                 | `orisai.nette.forms.missingControlClass`           |                                                         |
| `@form-adds` class contradicting the declared return type                     | `orisai.nette.forms.returnTypeContradiction`       |                                                         |
| `dumpComponent()`, `assertComponent()` output                                 | `orisai.nette.forms.componentShapeDump`, `orisai.nette.forms.componentShapeAssert` | [debugging](#forms-debugging)                           |
| `dumpFormValues()`, `assertFormValues()` output                               | `orisai.nette.forms.formValuesDump`, `orisai.nette.forms.formValuesAssert`         | [debugging](#forms-debugging)                           |
| `getPresenter()`, `getForm()` and similar on a component not attached yet     | `orisai.nette.component.unattachedParentAccess`    | always throws; also `$presenter`, `$form`; `component.enabled` |
| The same where the component is not attached on some path reaching the call  | `orisai.nette.component.possiblyUnattachedParentAccess` | may throw; the tip names why; `component.enabled`  |
| `action*()`, `render*()`, `handle*()` returning a value                       | `orisai.nette.component.magicMethodReturnType`     | must return `void` or `never`; `component.enabled`      |
| A child read by name (`$this['x']`, `getComponent('x')`) no path holds, on a presenter or control | `orisai.nette.component.noSuchComponent` | throws; certain where the method creates the container, or where no code of the project can add the child to an object of the class (a final class, or any class in a project); forms answer from their shape; `component.enabled` |
| The same where it is held on some paths only, or the container may hold children not known | `orisai.nette.component.possiblyNoSuchComponent` | the tip says why, naming the class and method that may add it (an add, a dynamic name, an object handed to vendor code, a subclass declaring the factory); guarded by `isset()`, `offsetExists()`, `getComponent('x', false)` checked, and a `try` whose `catch` catches `Nette\InvalidArgumentException` or a supertype (`InvalidArgumentException`, `LogicException`, `Exception`, `Throwable`), not inside a closure of it; a certain `noSuchComponent` inside such a `try` stays |
| `isset($this['x'])`/`offsetExists('x')` the tree answers on a presenter or control | `orisai.nette.component.constantExistenceCheck` | always exists with a factory; never on a container the method creates or a class nothing adds it to; `component.enabled` |
| `dumpComponentAdds()` output | `orisai.nette.component.addsDump` | [debugging](#component-debugging) |
| `getComponents()` with a recursive flag or a filter type (nette/component-model 4 throws) | `orisai.nette.component.getComponentsArguments`, `orisai.nette.component.possiblyGetComponentsArguments` | use `getComponentTree()`; `component.enabled` |
| A direct call of a `createComponent<Name>()` factory (`$this->createComponentGrid()`, a callable of it) | `orisai.nette.component.directFactoryCall` | the container does not hold what it creates, and reading the component creates another one; read it (`$this['grid']`) instead; not reported for `parent::` in an override of the same factory, inside `createComponent()`, or where the result is added explicitly (`$this['grid'] = …`, `addComponent()`, `offsetSet()`); `component.enabled` |

What may add a child to an object of a class is every add, hand-over and subclass factory of your code, judged under
these assumptions, each a deliberate trade-off: a parameter without a type is a possible container only where its
method shows a component — creates one, calls a method returning one (`$this['x']` included), or has another
parameter or a return of a component type (a return type only where some `return` gives something other than
`$this`, a scalar or `null`: a fluent `setItemId($id): static { …; return $this; }` shows none); a dynamic call (`$callback($item)`, `$x->$method()`) shows none — so
`attachTo($parent) { $parent['x'] = new Control(); }` counts and `handleRemove($id)` passing `$id` to the database
does not (a method showing no component that still receives one
untyped needs the parameter typed); code of an installed package that does not depend on
`nette/component-model` (through `require`, `require-dev` or `conflict`, directly or over `require`, a monorepo's
subpackage included) does not work with components, so handing a component to it adds nothing; a value declared
`mixed` (natively or by `@param`, `@return`, `@var`) is data, never a container, and a vendor parameter declared
`mixed` takes none — leave a type out, or declare `object` or the class, where any object may come. Nette's data
getters — a control's `getValue()` and `$control->value`, `getValues()`, `getHttpData()`, `Html` and HTTP request
getters, `getParameter()` — give data, never a component, whatever they declare; your own override of one is judged
by its own return type. A presenter is
the root of the component tree: a component read as a child (`$c['x']`, `getComponent()`, `getComponents()`, a form's
control, a fluent call returning `$this` on one) is never taken for a presenter, and a child of a form is a form
control or container, never an application control; so is the parent of a form control (`$button->getParent()`), of a
child read from a form, and of a form container that cannot be a form, and what `lookup()` finds is of the class it
looks up. The parent of a form, and of a value typed only as `Nette\Forms\Container`, which may be a form, may be any
container. Nette does allow attaching a presenter as a child, or an application control or a form control to something
that is no form container; the analysis does not support either.

Whether a component is attached is traced along the paths of the method holding the call, into the methods,
classes and files it calls — the component's own methods and constructor included, vendor code too — so a component
attached by a helper of another file is not reported, and one a helper only reads still is. A call the analysis
cannot read (a dynamic method name, a method a subclass may override, an abstract hook), a component stored where the
analysis cannot follow it and then a call, an attach on some paths only, a loop or a `catch` make the access possibly
throwing rather than certainly.

#### Forms limitations

- In a library (`projectType: open`) a non-final class is read as written: see
  [internals/lsp-violations.md](internals/lsp-violations.md) for what a subclass elsewhere may break.
- `add*` methods registered through `extensionMethod()` are not real methods — no shape is inferred for them. Add a
  real method instead.
- A component name which is not a constant string opens the shape; on an open shape a literal read is only possibly
  missing (`possiblyNoSuchComponent`), never certain.
- A helper receiving the form as a parameter (`$this->process($form)`) is judged only where the call hands it a read of
  the component itself (`$this->process($this['form'])`); handed a local variable, the helper's reads are not judged.
- A form overriding `createComponent()` (a generic factory, a replicator) may create any name its body decides: a
  `getComponent()` read on it opens the shape, and an existence check on a name it does not hold is not reported.
- A helper typed `function (Form $form)` is analysed once for all its callers; a field present at any call site counts
  as present in it.
- A container pulled into a variable and passed around (`$section = $form['section']`) opens the whole form's shape.
- `@form-adds` is checked against the method's signature, not its body — a wrong tag gives a wrong shape.
- A default written by `setDefaults()` or `setValues()` outside the builder (`$this['form']->setDefaults($row)` in an
  action) is checked but does not widen what the controls read.
- A field another class adds is always optional: nothing proves the adding code runs for every instance. An addition
  the analysis cannot read exactly — through a local copy of the component, a getter, a helper it is passed to, a
  closure, or on a receiver whose class is unknown — opens the form's shape instead, and a container nested in the form
  and mutated from outside (`$control['form']['address']->addText()`) is not followed.
- A hook is followed only when it is called on `$this` as a method (`$this->buildFields($form)`); `static::` and
  `parent::` calls are not followed and open the shape.
- A form read in another file uses the builder's own names and container classes, but a modifier argument held in a
  variable (`setRequired($flag)`, `setItems($items)`) is typed in the reading file's scope.
- Writing a field the form has (`$values->name = 'x'` on typed values) is allowed, but the written value is not checked:
  `$values->name = 1` on a `string` field is not reported, and later reads keep the field's form type.
- `$button->getForm()` is typed only in an `onClick` handler registered on a button added to a form in the same
  method (a closure) or in a `createComponent*()` of the same class (`[$this, 'method']`), with the button as its first,
  `SubmitButton`-typed parameter.
- A handler's parameter is read as the object the handler's own class appends it to (`$this['grid']->onAnchor[] =
  [$this, 'anchored']`), whatever the method's visibility. A subclass appending the same method to another object
  (`$this['other']->onAnchor[] = [$this, 'anchored']` in a child class) is not read: the parameter is typed as if only
  the parent's registration existed.
- One trace of a form enters at most 4,096 method and closure bodies. Past that it reads no further call, and the form
  it built is open: no name is reported missing and its values are not narrowed. `dumpComponent()` then ends the form
  with `...<IComponent> (the trace spent its budget)`. A vendor component with a lot of code behind its form (a data grid)
  can reach this; [model it](#modelling-vendor-and-custom-extensions).
- A control written with more than eight different values (`setValue()`, `setDefaultValue()`, `setDefaults()`) is read
  back as any value it accepts, as if the values were unknown.

### Latte features

Every `.latte` file is compiled with the real Latte compiler and analysed like a `.php` file, with errors on the
template's lines. PHPStan's own rules (`variable.undefined`, `method.notFound`, `argument.type`, …) work in templates.

- `{templateType}`, `{varType}`, `{parameters}` and typed `{define}` parameters type the template; the `@var` types of
  a `{templateType}` class's properties are read with the `use` statements of the file declaring each property (the
  class, its parent or a trait), so imported and same-namespace class names work
- `{include}`, `{extends}`, `{layout}`, `{import}` and `{embed}` pass types between templates, checked against what the
  target declares (`{include block from 'file'}` against the file's declarations and the block's parameters, a block
  the file lacks reported); an unpacked argument (`...$args`, `...['a' => 1]`, `...array_merge($a, $b)`) provides the
  keys its array shape proves and a key
  expression (`$k => …`, `($k = 'a') => …`) the constant string its type proves, a later argument overriding an earlier
  one as in Latte, and arguments whose names their types do not prove make a declared variable possibly missing
- filters and functions are checked against their real signatures, including your own
  ([engine loader](#latte-engine-loader), [render-time filters and functions](#latte-render-time-filters-and-functions),
  [template customs](#latte-template-customs))
- the template factory's variables (`$control`, `$presenter`, `$user`, `$baseUrl`, `$basePath`, `$flashes`) are provided
  where the factory provides them, in the template class it creates (the renderer's, Nette's `<Name>Template`, else the
  factory's own — Nette's `DefaultTemplate` without `templateFactoryContainerLoader`): `$control` and `$flashes` always,
  a presenter's `$presenter` too; a control's `$presenter` (set only while it is attached) and, without
  `templateFactoryContainerLoader`, `$user`, `$baseUrl` and `$basePath` (set only where the container wires them) are
  null with nette/application 3.1 and possibly undefined from 3.2, which leaves them unset; so are a presenter's
  `#[TemplateVariable]` properties (nette/application 3.2)
- templates are compiled by the installed Latte — 2.11, 3.0 or 3.1 — so Latte 3-only tags such as `{linkBase}` and
  `{templatePrint}` work there, and Latte 2 tags Latte 3 dropped (`{includeblock}`, `{status}`, `{use}`, and
  `{ifCurrent}` with nette/application 3.3) are reported as compile errors
- templates are linked to the presenters and controls rendering them; each render method of a control links its own
  template

- errors caused by generated code carry a tip naming the filter or macro which produced it
- PHPStan's unused-variable rules (bleedingEdge) see only what the template writes: the variables Latte binds by itself —
  `$iterator` and Latte 2's `$iterations` around `{foreach}`, `$form` of `{form}`, `$formContainer` of
  `{formContainer}` and Latte's own `$ʟ_*` temporaries — are left out where nothing reads them, while a `{var}` or a
  `{foreach}` key the template never reads is still reported

The package replaces PHPStan's `defaultAnalysisParser` and `cacheStorage` services for every consumer, Latte on or
off; both delegate to PHPStan's own services for everything but `.latte` files. PHPStan keeps the PHPDoc cache of a
file it only reads (outside the analysed paths) apart from the cache of a file it analyses only while its own parser is
in place, so the replaced `cacheStorage` keeps them apart in its stead: a run of only some paths does not hide the
PHPDoc of anonymous classes from a later full run.

| What is checked or typed                                                 | Error identifier                                | Notes                                              |
|--------------------------------------------------------------------------|-------------------------------------------------|----------------------------------------------------|
| Template which does not compile                                          | `orisai.nette.latte.parseError`                  | also compiled code the analysed PHP version does not parse (`{=$a \|> trim(...)}` below PHP 8.5) |
| Unknown macro or `n:` attribute                                          | `orisai.nette.latte.unknownMacro`                |                                                    |
| Unknown filter, or engine function with no declaration to check          | `orisai.nette.latte.unknownFilter`               |                                                    |
| Filter or function a dynamically named registration may define           | `orisai.nette.latte.possiblyUnknownFilter`, `orisai.nette.latte.possiblyUnknownFunction` | names the registration; needs discovery |
| Filter or function registered on some paths rendering the template only  | `orisai.nette.latte.possiblyUnknownFilter`, `orisai.nette.latte.possiblyUnknownFunction` | names a path lacking it; needs discovery |
| Tag or `n:` attribute registered on the engine of some paths rendering the template only, or by a registration the analysis cannot read | `orisai.nette.latte.possiblyUnknownMacro` | names a path lacking it; needs discovery |
| Tag, filter, function or provider of the configured engine on a path rendering through a `Latte\Engine` of its own that does not register it | `orisai.nette.latte.possiblyUnknownMacro`, `possiblyUnknownFilter`, `providerPossiblyUnavailable` (certain variants when no path has it) | needs discovery |
| Template variable assigned in PHP on some paths rendering the template only, or where variables are assigned with a dynamic name, or one the template factory may not set (nette/application 3.2+) | `orisai.nette.latte.possiblyUndefinedVariable` | names a path lacking it; needs discovery |
| [Typed template property](#latte-typed-template-properties) no render path of a renderer assigns (PHP side) | `orisai.nette.latte.templatePropertyUninitialized` | at the renderer; needs discovery and `checkUninitializedProperties` |
| Typed template property a render path of a renderer does not always assign (PHP side) | `orisai.nette.latte.templatePropertyPossiblyUninitialized` | names the render path; needs discovery and `checkUninitializedProperties` |
| Typed template property rejecting what the template factory assigns, before nette/application 3.2.7 (PHP side) | `orisai.nette.latte.templatePropertyFactoryTypeError` | at the renderer; needs discovery and `checkUninitializedProperties` |
| Template object whose properties are not checked because the analysis cannot follow it (PHP side) | `orisai.nette.latte.templatePropertiesNotFollowed` | a note at the site: a creation with a non-constant class, a template stored or passed to code the analysis does not read, a presenter's per-action template classes; the template class keeps PHPStan's `property.uninitialized`; needs discovery and `checkUninitializedProperties` |
| Unknown class in `{templateType}` or `{varType}`                         | `orisai.nette.latte.unknownType`                 |                                                    |
| Include target not statically known                                      | `orisai.nette.latte.dynamicInclude`              |                                                    |
| Extends or layout target not statically known                            | `orisai.nette.latte.dynamicExtends`              |                                                    |
| Included file does not exist, or `excludePaths` exclude it              | `orisai.nette.latte.unknownInclude`              | a template outside `paths` is read for its declarations and blocks, never reported in |
| Included block exists in no reachable template                           | `orisai.nette.latte.unknownBlock`                | `{include block from 'file'}`: not in the file, its imports or its layouts |
| Included block a template outside the analysis may define               | `orisai.nette.latte.possiblyUnknownBlock`        | an unreached template or an `@` layout             |
| Include cycle                                                            | `orisai.nette.latte.includeCycle`                |                                                    |
| Include passes a type the target does not accept                         | `orisai.nette.latte.includeTypeMismatch`         |                                                    |
| Include misses a variable the target declares                            | `orisai.nette.latte.includeMissingVariable`      | `latte.includeIsolation` widens it                 |
| Include misses a variable the target declares on some paths              | `orisai.nette.latte.includePossiblyMissingVariable` | also arguments providing it on some values only, or names their types do not prove |
| `{varType}` repeating the native declaration                             | `orisai.nette.latte.duplicateDeclaration`        |                                                    |
| `{varType}` narrowing the native declaration                             | `orisai.nette.latte.narrowingOverride`           | `latte.allowNarrowingOverride`                     |
| `{varType}` wider than or unrelated to the native declaration            | `orisai.nette.latte.impossibleOverride`          |                                                    |
| Mid-file `{varType}` not directly above an assignment                    | `orisai.nette.latte.varTypeMisplaced`            |                                                    |
| Mid-file `{varType}` naming another variable than the assignment         | `orisai.nette.latte.varTypeDifferentVariable`    |                                                    |
| Mid-file `{varType}` naming none of the assigned variables               | `orisai.nette.latte.varTypeVariableNotFound`     |                                                    |
| `{varType}` conflicting with the assigned expression's native type       | `orisai.nette.latte.varTypeNativeType`           | `latte.reportAnyTypeWideningInVarType`             |
| `{varType}` conflicting with the assigned expression's PHPDoc type       | `orisai.nette.latte.varTypeType`                 | `latte.reportWrongPhpDocTypeInVarType`             |
| Filter spelled in a different case than registered                       | `orisai.nette.latte.filterCaseMismatch`          | reported on every line; breaks on Latte 3          |
| Function spelled in a different case than registered                     | `orisai.nette.latte.functionCaseMismatch`        | reported on every line; breaks on Latte 3.1        |
| Template writing `$this->…` of the compiled template class                | `orisai.nette.latte.internalAccess`              |                                                    |
| Deprecation raised by Latte while compiling                              | `orisai.nette.latte.deprecated`                  |                                                    |
| Invariant of the analysis itself broken                                  | `orisai.nette.latte.internalError`               | please report it                                   |
| Engine extension directory which cannot be read                          | `orisai.nette.latte.customsHarvest`              | once, on line 1 of the first template              |
| Template class conflict between declaration and creation (PHP side)      | `orisai.nette.latte.pairingConflict`             | reported on the class                              |
| Template class not statically resolvable (PHP side)                      | `orisai.nette.latte.pairingOpaque`               | reported on the class                              |
| Template file not resolvable (PHP side)                                  | `orisai.nette.latte.fileDiscoveryOpaque`         | e.g. an override without a [formula](#latte-discovery-formulas) |
| `setView()` or another template write made when it has no effect (PHP side) | `orisai.nette.latte.ineffectiveTemplateMutation` |                                                    |
| `{templateType}` other than the renderer's template class                | `orisai.nette.latte.templateTypeMismatch`        | needs discovery                                    |
| View with no existing template file                                      | `orisai.nette.latte.templateMissing`             | needs discovery                                    |
| `setView()` naming a view with no template file (PHP side)               | `orisai.nette.latte.viewMissing`                 | needs discovery; literal views only                |
| `changeAction()` naming an action with no action or render method and no template file (PHP side) | `orisai.nette.latte.actionMissing` | needs discovery; literal actions only |
| Template variable or `setFile()` only on paths that redirect or send JSON or a payload (PHP side) | `orisai.nette.latte.unsentTemplateSetup` | at the write |
| The same where a response may be the template (`sendResponse()` of a response the trace does not see render the template) (PHP side) | `orisai.nette.latte.possiblyUnsentTemplateSetup` | at the write |
| Linked template without `{templateType}`                                 | `orisai.nette.latte.templateTypeRequired`        | needs discovery, `latte.templateTypeRequired`      |
| Template no render, include or layout reaches (its findings that depend on how it is rendered are not reported) | `orisai.nette.latte.orphanTemplate` | needs discovery; advisory |
| `{control}`, `{link}`, `{snippet}`, … where no control renders the template | `orisai.nette.latte.providerUnavailable`       | needs discovery                                    |
| `{control}`, `{link}`, `{snippet}`, … where one renderer gives no control, or no renderer of the template is known | `orisai.nette.latte.providerPossiblyUnavailable` | needs discovery                                  |
| Debugging function output                                                | `orisai.nette.latte.debugDump`                   | [debugging](#latte-debugging)                      |
| Narrowing store rewritten by this run                                    | `orisai.nette.latte.narrowingStoreChanged`       | non-ignorable; [lifecycle](#narrowing-store-lifecycle) |

#### Latte limitations

- In a library (`projectType: open`) a non-final class is read as written: see
  [internals/lsp-violations.md](internals/lsp-violations.md) for what a subclass elsewhere may break.
- The `slice` filter keeps value types, but keys widen to `int|string`.
- `{default $x = …}` is analysed as `$x ??= …`; at runtime an existing `null` variable keeps `null`.
- [Render-time filters and functions](#latte-render-time-filters-and-functions) need discovery. A registration is not
  seen on an engine not obtained from the template (a `Latte\Engine` your code creates), inside a closure, or for a
  file the engine renders itself (`$latte->render($file)`).
- A registration is read on the renderer's own template and the templates it creates only: a template another object
  hands it and a template of another object (`$this['grid']->template`) are not traced. A template handed to code the analysis does not read leaves it open (its filters, functions and
  tags might not exist) instead of being followed; a callback runs once, as one which might not run, at the call it is
  handed to, and a callable that is not a closure (`[$service, 'method']`) handed to unread code is not run. An object
  holding the template or the renderer stored in a property of the renderer (`$this->columns[] = new Column($this)`)
  opens it. What a component factory a read creates
  (`$this['grid']`) does to the renderer's template is not read. A renderer whose render the analysis does not see (a
  control rendering only in a vendor base class it cannot read) counts its registrations anywhere, a conditional one
  as one which might not exist. Registrations in `shutdown()` count for the full-page render, also for an AJAX snippet
  rendered before it.
- [Template variables assigned in PHP](#latte-template-variables-assigned-in-php) are read only from statements
  assigning them (not from inside an expression), on the renderer's own template (not `$control->template->x = …` from
  another class); a variable possibly undefined in one render is possibly undefined in every `{block}` of the template.
- A script is a renderer only when it declares no class, interface or trait; a closure it stores (`$send = function
  () {...}`) is not run, and a `global` variable is `mixed` unless an inline `@var` declares it. Includes are not
  followed: what an included file renders is its own way, what it assigns to the includer's template object leaves
  that object open. A local array passed to a call the analysis cannot resolve is taken as unchanged. A missing template a
  script's locator call names is not reported.
- Render-time closures are typed by their native types only; their PHPDoc types are not read. A function whose first
  parameter takes the template (`Latte\Runtime\Template`, which Latte 3 passes in) is checked as if it did not.
- A template property declared with a supertype of the factory's template class gets no factory variables.
- [Typed template properties](#latte-typed-template-properties) and the template factory's variables: without
  `templateFactoryContainerLoader`, a template class configured as the template factory's `templateClass`
  (`latte: templateClass:`) is not known: a renderer pairing to nothing is taken to create Nette's default template.
  Whether a control is attached is not proved for the factory's `$presenter`, which is possibly undefined (null with
  nette/application 3.1) in every control's template. A control's template rendered by code outside the
  control (`$control->getTemplate()->render()`) is not a render path; such a render is assumed not to exist. A
  presenter's per-action template classes are not resolved; such presenters leave their template classes to PHPStan.
- In the `@var` of a `{templateType}` class's property, type aliases (`@phpstan-type`, `@phpstan-import-type`) are not
  resolved and only the tag's first line is read; a `@template` parameter of the class is what the template class's
  `@extends` chain binds it to, else its class bound, else `mixed`.
- `orisai.nette.latte.templateMissing` is not reported for a renderer which links no template at all.
- `orisai.nette.latte.unsentTemplateSetup` is reported in the file of the write only: a write in a trait is not
  reported.
- The Latte shapes are verified on latte/latte 2.11.7, 3.0.26, 3.0.27, 3.1.6, 3.1.7, 3.1.8 and 3.1.9; other patch releases are
  not tested.
- Sandbox policies are not modelled: a template breaking a `{sandbox}` or sandbox-mode policy is not reported.
- A presenter's `#[TemplateVariable]` property counts as present even when it is never initialized; at runtime such a
  variable is missing.
- An unknown tag (one no engine registers) passes through and is reported as `orisai.nette.latte.unknownMacro`; its
  arguments are not analysed. On Latte 3:
  - it is paired when the template contains its closing tag anywhere — also inside a Latte comment — or any generic
    `{/}`; using one unknown tag both paired and unpaired in one template is a compile error, and so is `{foo}` left
    open when some `{/}` elsewhere closes another tag
  - `{else}`, `{elseif}`, `{elseifset}` and `{case}` directly inside an unknown paired tag pass through with it, as the
    branches of a custom conditional registered without an engine loader; their conditions are not analysed either
- An error thrown inside Latte or a Latte extension while compiling a template is reported as
  `orisai.nette.latte.parseError` (`Thrown exception '…'`).
- Latte 2's `$iterations` counters stay in a template, block or closure which reads `$iterations` anywhere, so a loop
  whose counter is not read there can still be reported as an unused value.

### Bridges features

The bridge joins template discovery with form shapes. For every template, it finds the forms its renderers build and
checks the controls the template names:

```latte
{form userForm}
	<input n:name="e-mail">  {* Control 'e-mail' does not exist on form 'userForm' (App\UserControl). *}
	{input address}          {* Component 'address' on form 'userForm' is a container, not a control (App\UserControl). *}
{/form}
```

Inside `{form}`, `$form` is typed as the paired form with its shape, and `{input}`, `{label}`, `n:name` and
`{formContainer}` type their control as the class the builder added.

```latte
{form form}
	{foreach $form['rows']->getContainers() as $id => $row}
		{formContainer rows-{$id}}
			{input name}
			{input nmae}       {* Control 'rows.*.nmae' does not exist on form 'form' (App\OrderControl). *}
			{label remove /}   {* Control 'rows.*.remove' on form 'form' is a Nette\Forms\Controls\SubmitButton, which renders no label (App\OrderControl). *}
		{/formContainer}
		{input $row}           {* Component App\RowContainer given to a form macro is a container, not a control. *}
	{/foreach}
{/form}
```

Inside a replicator row the macros are checked as inside `{formContainer}`. A dynamic part of a name — `rows-{$id}`,
`"rows-$id"`, `{formContainer $id}` — names a row when PHPStan proves it an int or a string with no constant value
(a key of `getContainers()`); a `*` stands for it in the messages. A literal name under a replicator is its own child
when the replicator has one of that name and a row otherwise (`{input rows-addX}` next to the own child `add` is
reported as a row, naming `add`). A component handed to a macro as a value is checked by its type.

| What is checked or typed                                              | Error identifier                              | Notes                              |
|-----------------------------------------------------------------------|-----------------------------------------------|------------------------------------|
| Control absent from the form of every linked renderer                 | `orisai.nette.latteForms.unknownControl`       | reported on the template line; also inside replicator rows and for the literal part of a dynamic name |
| `{form x}` naming a component which is not a form                     | `orisai.nette.latteForms.unknownForm`          |                                    |
| `{input}`, `{label}`, `n:name` naming a container                     | `orisai.nette.latteForms.containerAsControl`   | also for a component given as a value (`{input $row}`) |
| `{formContainer}` naming a control                                    | `orisai.nette.latteForms.controlAsContainer`   |                                    |
| `{label}` on a control which renders no label (e.g. a submit button) | `orisai.nette.latteForms.labellessControl`     |                                    |
| A control no resolved form is known to hold, where a form is open, not resolved, or holds it while another lacks it | `orisai.nette.latteForms.possiblyUnknownControl` | the tip names the forms it exists on, the forms it is missing on and why each open form is open (`subclass`, `unfollowed_call`, ...) |
| The same three type checks proven on some of the resolved forms only | `orisai.nette.latteForms.possiblyContainerAsControl`, `possiblyControlAsContainer`, `possiblyLabellessControl` | the tip names the forms the macro fails and fits on |

Changes of a form builder's body reach its templates at most one warm run later; changes of signatures reach them in
the same run.

A second bridge joins templates with the component tree. A template rendered by several presenters or controls (a
layout, a base control's template) reads their children per renderer: `$control['x']`, `$presenter['x']`,
`getComponent('x')` and `{control x}` are typed by each renderer's own factory, an override in a subclass included,
and a name some renderers lack is reported:

```latte
{* rendered by HomePresenter, which declares createComponentToolbar(), and GuestPresenter, which does not *}
{control toolbar}    {* Component 'toolbar' may not exist on App\BasePresenter. *}
{ifset $presenter['toolbar']}{control toolbar}{/ifset}   {* guarded *}
```

| What is checked or typed                                              | Error identifier                              | Notes                              |
|-----------------------------------------------------------------------|-----------------------------------------------|------------------------------------|
| A child no renderer of the template holds (`{control x}`, `$control['x']`, `$presenter['x']`) | `orisai.nette.component.noSuchComponent` | the same judgement as `$this['x']` in PHP, per renderer; `component.enabled` |
| The same where some renderers hold it, or it is held on some paths only | `orisai.nette.component.possiblyNoSuchComponent` | the tip names the renderers it is missing on; guarded by `{ifset}`, `n:ifset`, `isset()`, a checked `getComponent('x', false)`, `{try}` |
| The type of such a read                                               | –                                             | the union of each renderer's answer; a name that is not a constant is `IComponent` |

#### Bridges limitations

- The check reports as certain only what it can prove, and as possibly what some form contradicts or an open form
  leaves unknown; a template no renderer resolves a form for (a form built outside its `createComponent*()`) is
  silent. A dynamic part of a name is resolved only directly under a replicator: under
  another container (`{formContainer address-{$i}}`) everything below it is silent.
- The template of an abstract control is checked for missing controls with certainty in a closed project only, against
  the forms of its concrete subclasses; where one of them gives no form, and in an open project where a subclass
  elsewhere may add the control, a missing control is possibly missing.
- Inside a replicator row, a dynamic part is resolved only when PHPStan proves it an int or a string with no constant
  value. A constant string (`{foreach ['a', 'b'] as $k}{formContainer rows-{$k}}`) may name one of the replicator's
  own children, and an object or a value of unknown type is not a name, so the row is not checked. A row of a
  factory the analysis cannot enumerate (a control added under a computed name) reports no unknown control, and a
  row of a class the analysis did not resolve is not checked at all.
- On Latte 3, `rows-$id` is the subtraction `'rows' - $id`, reported by PHPStan as `binaryOp.invalid` (level 2 and
  up); write `rows-{$id}`. Latte 2 accepts it with its own deprecation.
- On Latte 2, a `{label}` whose own name holds a value (`{label "rows-{$id}-remove" /}`) is not checked: Latte 2
  compiles `{label}` without a line of its own. For the same reason a macro given a component as a value is not
  checked on the line right after a `{label}` given one.
- A template rendered by several forms reports a control as certainly missing only when it is absent from all of them;
  missing from some, it is possibly missing.
- A `{define}` inside `{form a}` which is included from `{form b}` is attributed to `a`, where it is written.
- `<label n:name="x">` is not checked for a label-less control.
- In a library (`projectType: open`) the template of an abstract or non-final control reads its components as the
  control declares, not as its subclasses give them: `$control['form']` of an abstract `createComponentForm():
  IComponent` is `IComponent` in the template as in the control's PHP, and a name only subclasses declare may not
  exist there. Controls not extending one another that render one template are each read on their own.
- The component bridge judges reads on `$control`, `$presenter` and `{control}` only: a read on another template
  variable holding a component is typed but not checked, `{form x}` naming a missing component and `{control x:part}`
  naming a missing `render<Part>()` are not reported.

## For maintainers

Architecture, invariants and test layout are described in [internals](internals/).
