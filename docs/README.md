# PHPStan Nette

PHPStan understands Nette DI containers, Nette Forms, Latte templates and how they connect

PHPStan sees `$form['email']` as an `IComponent`, `getValues()` as `mixed`, `getService('mailer')` as an `object`, and
does not analyse `.latte` files. This package reads your compiled containers, infers the shape of every form and
component tree, analyses templates like `.php` files and links them to the presenters, controls and forms rendering
them.

## Content

- [Quick start](#quick-start), [Configuration](#configuration), [Validation](#validation),
  [Result cache](#result-cache), [In an editor](#in-an-editor), [Debugging functions](#debugging-functions),
  [Extending the analysis](#extending-the-analysis), [For maintainers](#for-maintainers)
- [DI](di.md) – typed service lookups, inject members, dead code detection
- [Forms](forms.md) – form shapes, values, annotations, catalogs
- [Components](components.md) – the component tree, attachment
- [Latte](latte.md) – templates, their renderers, forms and components in templates
- [Links](links.md) – link destinations and arguments

## Quick start

```sh
composer require --dev orisai/phpstan-nette:v1.x-dev orisai/phpstan-trace:v1.x-dev
```

There is no stable release yet, so both packages are named with their development version.

Supported versions:

- PHPStan 2.4
- Latte 2.11 from 2.11.7, 3.0 from 3.0.26 and 3.1 from 3.1.4 (detected, nothing to configure)
- nette/application and nette/forms 3.1, 3.2 and 3.3 (3.3 with Latte 3.1 only; Latte 3.1 needs 3.2.7 or newer)
- nette/component-model 3.0 to 3.2 and 4.0 (4.0 with nette/application and nette/forms 3.3, on PHP 8.3+)
- nette/di 3.1 and 3.2, nette/utils 3.2 to 4.1, nette/schema 1.2 to 1.4
- when installed: kdyby/forms-replicator 2.0 and 3.0, nette/caching 3.1 to 3.4 and 4.0, shipmonk/dead-code-detector
  0.15 and 1.4 to 1.6, phpstan/phpstan-nette 2.0
- PHP 7.4 to 8.6, as far as the installed Latte line allows

The oldest and the newest minor line of each were checked against the package. Composer installs their patch releases
and any line between them, but refuses to install the package beside a newer minor or major until a release of the
package supports it: wait for that release rather than forcing the install.

The package requires `nette/forms`, `nette/application`, `nette/di`, `nette/component-model`, `nette/utils` and
`latte/latte` and loads classes from all of them, whichever feature is on.

[phpstan/extension-installer](https://github.com/phpstan/extension-installer) registers the extension and the tracing
core it is built on, [orisai/phpstan-trace](https://github.com/orisai/phpstan-trace). Without it, include both:

```neon
includes:
	- vendor/orisai/phpstan-trace/extension.neon
	- vendor/orisai/phpstan-nette/extension.neon
```

### Patch phpstan-nette

> [!IMPORTANT]
> With [phpstan/phpstan-nette](https://github.com/phpstan/phpstan-nette) installed, its return type extensions answer
> first (`IComponent`, `ArrayHash`, `mixed`) and hide the types this package infers. Patch it and switch them off.
> Without phpstan-nette, skip this step: the parameters exist only in the patched package.

Copy `vendor/orisai/phpstan-nette/patches/phpstan-nette-conditional-dynamic-return-types.patch` into your project and
declare it in your root `composer.json` ([cweagans/composer-patches](https://github.com/cweagans/composer-patches)
reads patches only from the root package; a path into `vendor/` would need `composer install` to run twice):

```json
"require-dev": { "cweagans/composer-patches": "^1.7.0" },
"config": { "allow-plugins": { "cweagans/composer-patches": true } },
"extra": { "patches": { "phpstan/phpstan-nette": {
	"Make component-model, form values and service-locator dynamic return types switchable": "patches/phpstan-nette-conditional-dynamic-return-types.patch"
} } }
```

```neon
parameters:
	netteComponentModelDynamicReturnType: false
	netteFormContainerValuesDynamicReturnType: false
	netteServiceLocatorDynamicReturnType: false
```

The patch is verified against phpstan/phpstan-nette 2.0.15 – 2.0.16.

### Set up DI, Forms and Latte

Forms and component analysis is on by default. DI analysis needs a [loader file](di.md#loader) returning your
compiled containers (`return App\Bootstrap::boot()->createContainer();`). Latte analysis is off by default; point
`templateFactoryContainerLoader` at a container loader so presenter templates are linked through your presenter
mapping. Filters, functions and tags of templates come from the Latte factory of `dic.containerLoader`; both options may
name the same file. List your code in `paths` of the config, as [what is yours](#configuration) is read from there:

```neon
parameters:
	paths: [app, tests]
	projectType: closed # an application; leave it out for a library
	fileExtensions: [php, latte]
	orisai:
		nette:
			dic:
				containerLoader: %currentWorkingDirectory%/tests/phpstan/container-loader.php
			latte:
				enabled: true
				templateFactoryContainerLoader: %currentWorkingDirectory%/tests/phpstan/container-loader.php
```

The bridges between templates, forms and components run as soon as Latte is enabled. Optionally turn on
[call-site narrowing](latte.md#call-site-narrowing). Then run `vendor/bin/phpstan analyse`.

### Check your `@var` tags

Turn on PHPStan's check of `@var` tags, unless phpstan/phpstan-strict-rules is installed, which sets it:

```neon
parameters:
	reportWrongPhpDocTypeInVarTag: true
```

Without it, a wrong `@var` above a component, the value of a control, the values of a form handler or a parameter of the
container is not reported.

## Configuration

The options live under `orisai.nette`, those of the tracing core under `orisai.trace`. Defaults are shown below.
Unknown keys, missing keys and values of a wrong type are rejected before the analysis starts. A key directly under
`orisai` that no installed orisai extension owns is not reported: every such extension validates only its own key.

Your code is the paths given to PHPStan, in the configuration or on the command line alike: it is traced and reported,
code outside it is only used. Where you also run PHPStan over a part of the project, declare all its `paths` in the
configuration.

### Project or library

Set PHPStan's `projectType: closed` in an application, once, for PHPStan and for this extension. The default `open`
is a library.

```neon
parameters:
	projectType: closed
```

In a project (`closed`):

- your paths are all there is: a class no class of your paths extends and a method no subclass overrides count as
  `final` (test doubles count as subclasses, see `countTestDoubles`); a finding resting on it says so in its tip
  (`Closed project: no class extends App\HomeControl.`)
- what a scanned subclass adds to a component possibly exists in its parent too, naming the subclass; what no scanned
  subclass declares certainly does not exist
- a method renders a template, or adds a component, only where a call may reach it (counted as
  shipmonk/dead-code-detector counts calls); a template only an uncalled method renders is an orphan naming the method
- your tests are probes: they do not count as usage (`component.adds.fromTests`, `testPaths`)

In a library (`open`):

- a class is read strictly as it and its parents define it: a component only a subclass adds is reported as not
  existing (on an abstract class: as possibly missing). Type a value whose child only a subclass declares as that
  subclass, or declare the factory abstract (`abstract protected function createComponentMenu(): Menu;` makes
  `$this['menu']` certain). Remove a component of another package through a method that package provides.
- evidence in your paths still counts: a subclass of your paths overriding a helper or a factory, or a counted test
  double, keeps the findings resting on it possible; without such evidence a non-final class is read as written
  ([what a subclass elsewhere may break](internals/principles.md#where-an-open-project-is-read-as-written))
- a public method may be called by a package depending on yours, so it renders even when nothing calls it
- your tests count as usage

Mark a method another package calls `@api` (on the method, its class or the interface declaring it), as for
dead-code-detector: in a project it then stays a way to render.

### Tracing options

```neon
parameters:
	orisai:
		trace:
			testPaths: null
			traceModelledBodies: false
			countTestDoubles: true
```

- `testPaths` – your test code; `null` reads the `autoload-dev` paths of your root `composer.json`
- `traceModelledBodies` – trace the bodies a [model](#models-of-vendor-and-custom-code) replaces instead of running
  the model; compare the findings with it on and off to check a model
- `countTestDoubles` – whether test doubles (generated and hand-written) count as subclasses of a closed project

The build before the analysis runs in as many processes as PHPStan's parallel analysis: a lower
`parallel.maximumNumberOfProcesses` uses less memory.

### DI options

```neon
parameters:
	orisai:
		nette:
			dic:
				containerLoader: null
```

- `containerLoader` – PHP file returning your compiled containers; DI analysis is off while it is `null`
  ([loader contract](di.md#loader))

### Forms and component options

```neon
parameters:
	orisai:
		nette:
			forms:
				enabled: true
				reportUnannotatedRegistrars: true
				catalogs: []
			component:
				enabled: true
				adds:
					fromTests: null
				scopes:
					traceOutside: false
```

- `forms.enabled` – form shapes, their typing and every Forms rule (the stub adding `@orisai-nette-form-read-type` to
  Nette's controls stays loaded)
- `forms.reportUnannotatedRegistrars` – asks for `@orisai-nette-form-adds` on a generic `add*` helper
  ([annotations](forms.md#annotations))
- `forms.catalogs` – interfaces describing third-party controls and methods ([catalogs](forms.md#catalogs))
- `component.enabled` – component attachment and the component tree: non-nullable `getPresenter()`/`getForm()` and
  the [component rules](components.md)
- `component.adds.fromTests` – whether what test code adds to a component counts; `null` counts it in a library and
  not in a project, `true`/`false` decides. A test modelling regular usage is treated like a probe
- `component.scopes.traceOutside` – whether what code outside a component does to its forms is read too, beside being
  reported. It slows the analysis: turn it on while you
  [work through the findings](components.md#what-the-analysis-assumes)

### Link options

```neon
parameters:
	orisai:
		nette:
			link:
				enabled: true
				reportUndefinedParameters: true
```

- `link.enabled` – the [link rules](links.md); presenter destinations need `dic.containerLoader`
- `link.reportUndefinedParameters` – reports a named link argument the target does not declare, which Nette passes in
  the URL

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
- `narrowing.enabled`, `narrowing.storePath` – analyse an included template with the types proven at its `{include}`
  sites, kept in a committed directory ([call-site narrowing](latte.md#call-site-narrowing))
- `discovery.enabled` – links templates to the presenters and controls rendering them; everything a renderer
  assigns or registers, and both bridges, need it
- `discovery.storePath` – derived store of those links, rebuilt before every run, never committed
- `discovery.formulas` – formulas for your own template locating methods ([formulas](latte.md#discovery-formulas))
- `engineLoader` – PHP file returning a `Latte\Engine` with your filters, functions and tags
  ([engine](latte.md#filters-functions-and-tags))
- `templateFactoryContainerLoader` – PHP file returning your containers, read for the presenter mapping and the
  template factory (its template class and `$user`, `$baseUrl`, `$basePath`, `$flashes`); may be the DI loader
- `templateTypeRequired` – reports a linked template without `{templateType}` whose renderer uses the default template
  class
- `includeIsolation` – analyses file includes with explicit arguments only; a measurement aid, not a gate (every
  Latte line passes the includer's parameters to a file `{include}`)
- `allowNarrowingOverride` – allows a `{varType}` to narrow the native declaration of the same variable
- `reportWrongPhpDocTypeInVarType` – compares a mid-file `{varType}` also with the PHPDoc type of the assigned
  expression
- `reportAnyTypeWideningInVarType` – reports a `{varType}` widening a precisely inferred expression

The Latte and Forms bridge runs with `orisai.nette.forms.enabled`, `orisai.nette.latte.enabled` and
`orisai.nette.latte.discovery.enabled` on, the Latte and component bridge with `orisai.nette.component.enabled`,
`orisai.nette.latte.enabled` and `orisai.nette.latte.discovery.enabled`.

### Loader paths

`orisai.nette.dic.containerLoader`, `orisai.nette.latte.engineLoader` and
`orisai.nette.latte.templateFactoryContainerLoader` are plain file paths; a relative one resolves against the
directory PHPStan runs from. Anchor them with `%currentWorkingDirectory%`.

- Your `bootstrapFiles` run before a loader is read and before `orisai.nette.forms.catalogs` are checked, also in
  PHPStan's main process, so an autoloader registered there may load the classes they need.
- A throwing `dic.containerLoader` fails the analysis. A throwing Latte loader yields nothing and reports nothing: run
  the file with `php` when a Latte feature stays silent.

## Validation

A value breaking the schema stops PHPStan with a console exception:

```
The item 'parameters › orisai › nette › forms › enabled' expects to be bool, 3 given.
```

Checks beyond the schema run when the first file is analysed and are reported as an internal error (exit code 1;
fix the configuration, the advice to report it to PHPStan does not apply). They do not run again on a run answered
fully from the result cache.

- `orisai.nette.latte.enabled requires "latte" in fileExtensions.`
- `orisai.nette.latte.narrowing.enabled requires orisai.nette.latte.enabled.`
- `orisai.nette.latte.enabled requires a supported latte/latte version (2.11 from 2.11.7, 3.0 from 3.0.26 or 3.1 from 3.1.4); installed <v>.`
- `Latte 3 requires nette/forms >= 3.1.7 (FormsExtension); installed <v>.`, the same for nette/application >= 3.1.6
  (UIExtension), and `Latte 3.1 requires nette/forms >= 3.2.7 and nette/application >= 3.2.7; installed <v>/<v>.` —
  only with Latte enabled
- `orisai.nette.dic.containerLoader "<path>" is not a readable file.`, the same for the two Latte loaders
- `orisai.nette.forms.catalogs: class "<name>" does not exist.`
- `orisai.nette.forms.catalogs: method "<method>" is declared by both <catalog> and <catalog>.` (case-insensitive,
  inherited methods count)
- `orisai.nette.latte.discovery.formulas: unknown formula "<name>" for <class>.`, `unknown option "<option>"`,
  `formula "<name>" for <class> requires option "<option>".`

## Result cache

The extension never discards PHPStan's whole result cache. A file records what it read besides its own code — the
answers of the DI containers, the files a form shape was read from, the templates connected to it, the harvested
filters, the render facts of its renderers — and is analysed again only when that changed. Changing an `orisai.nette.*`
parameter discards the cache, as any PHPStan parameter does.

Loading or unloading a PHP extension that changes no reflection (a profiler, a debugger) keeps the caches. Where a
vendor body uses a symbol of an extension PHPStan has no stub of, clear `%tmpDir%` after loading or unloading that
extension.

With `reuseCollectedDataRuleErrors` (bleeding edge), the extension's whole-project rules still run on every analysis:
they read stores and files besides the collected data.

## In an editor

PHPStan's editor mode reports what an unsaved edit changes, in every file and template it reaches:

```sh
vendor/bin/phpstan analyse --tmp-file /tmp/edit/HomeControl.php --instead-of app/Home/HomeControl.php
```

- Run the whole analysis once before: the result cache and the stores it leaves are what makes these runs short.
- Name the copy of a template `*.latte`.
- PHPStan resolves `__DIR__` in the copy from the copy's directory and may report an existing path of a `require` as
  missing; the extension resolves it from the file's directory.
- What your loaders run (the containers, the Latte engine) is the saved code.
- With [call-site narrowing](latte.md#call-site-narrowing) the store is not written;
  `orisai.nette.latte.narrowingStoreChanged` says when the included templates are not judged with the types of the edit.

## Debugging functions

Call one, run PHPStan and read the error it reports, like PHPStan's `\PHPStan\dumpType()`. They do not exist at runtime,
and every leftover call is a non-ignorable error.

| Function | Shows | Identifier |
|---|---|---|
| `OriPhpstan\Nette\Forms\Testing\dumpComponent($form)` | the inferred component tree with value types ([forms](forms.md#debugging)) | `orisai.nette.forms.componentShapeDump` |
| `OriPhpstan\Nette\Forms\Testing\dumpFormValues($form)` | what `getValues()` returns | `orisai.nette.forms.formValuesDump` |
| `OriPhpstan\Nette\Forms\Testing\assertComponent($form, '…')`, `assertFormValues($form, '…')` | a mismatch against the dump text, for tests | `orisai.nette.forms.componentShapeAssert`, `orisai.nette.forms.formValuesAssert` |
| `OriPhpstan\Nette\Component\Testing\dumpComponentAdds(Foo::class, 'name')` | everything that may add the child ([components](components.md#debugging)) | `orisai.nette.component.addsDump` |
| `dumpLatteIncluders()`, `dumpLatteVarOrigin($x)`, `dumpLatteCustoms()`, `dumpLatteRenderFacts(Foo::class)`, `dumpLattePairing(Foo::class)`, `dumpLatteDiscovery(Foo::class)` | what the analysis knows of a template or a renderer ([latte](latte.md#debugging)) | `orisai.nette.latte.debugDump` |
| `OriPhpstan\Trace\Testing\dumpTrace($value)` | the history of a value: where it came from, what happened to it, where knowledge was lost | `orisai.trace.traceDump` |

`dumpTrace()` shows how the trace reached its results, so a construct it misreads is visible:

```
dumpTrace($qb):
Origin: created at line 17 (App\QueryBuilder)
Events:
  line 18: $qb->select('a') -> entered App\QueryBuilder::select(); on every path
  line 20: $qb->where('x') -> entered App\QueryBuilder::where(); only when `$onlyActive`
  line 35: handed to `unknownFunction($qb)` -> not followed (the callee is not resolved: no such method or function, a dynamic name or a receiver of unknown class); on every path
Knowledge lost:
  line 35: handed to `unknownFunction($qb)`: what it does is not known; on every path
```

`Origin` lists each object the value may be, `Events` each call made on it or handing it on, with how the call
resolved and on which paths, `Knowledge lost` each point that makes an answer "possibly", once, with the reasons the
events already name left out. At most 20 lines per section.
A dump changes no other finding.

To see why a form's shape is wrong or "possibly", dump the form, a container or a control: the dump then reads the trace
the shapes come from (`dumpTrace($form) in the forms trace:`). Dump any other component to read the component tree's
trace (`in the component tree trace:`), and a template object or a Latte engine to read the Latte trace (`in the Latte
trace:`, [latte](latte.md#debugging)). Calls show what answered them (`modelled by the domain`, `answered by a tag of`
for an `@orisai-nette-form-*` tag), `opens the answer: …` the point where the answer opened and why, and
`Open at the call` the reasons still open there. Other values, and a form the forms trace does not hold at the
call (a parameter), get a neutral trace, which follows first-party bodies and models and reads no other vendor body.

For your own tracing domain, label calls with a service implementing `OriPhpstan\Trace\Debug\TraceLabeller` (tag
`orisai.trace.traceLabeller`), and run the domain's own trace for a dump with one implementing
`OriPhpstan\Trace\Debug\TraceDomain` (tag `orisai.trace.traceDomain`).

## Extending the analysis

Your own controls and filters are understood from their code; see [Forms annotations](forms.md#annotations),
[catalogs](forms.md#catalogs), [the engine loader](latte.md#filters-functions-and-tags),
[template locators](latte.md#template-locators) and [discovery formulas](latte.md#discovery-formulas).

### Models of vendor and custom code

The analysis follows calls into your code and into vendor code it hands forms, components and templates. Where a body
costs more than its answer is worth (a data grid building its filter form in loops), a model replaces it: the trace
runs the model's method of the same name, on the same object and arguments. Kdyby's replicator and the constructors of
nette/forms controls are modelled out of the box.

A model is a PHP file with one class, parsed, never loaded, so `$this` is the modelled object and its private members
are in reach. Register it for the class declaring the methods:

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

use function OriPhpstan\Trace\Model\anyName;
use function OriPhpstan\Trace\Model\maybe;

final class RowsContainerModel
{

	protected function attached(Nette\ComponentModel\IComponent $obj): void
	{
		if ($obj instanceof Nette\Forms\Form && maybe()) {
			$row = new App\Forms\RowContainer();
			$this[anyName()] = $row;
			($this->factory)($row);
		}
	}

}
```

- Write what the body does to what it is handed (children added or removed, objects created, callables called,
  properties set); an empty method does nothing. `maybe(): bool` is a condition nobody knows, `anyName(): string` a
  name nobody knows, `unread(...$values)` hands values to code that is not read.
- A model covers the method in every subclass inheriting it, an override keeps its own body unless the model's method
  has `@orisai-trace-model-overrides`. A model of your method counts as your code, of a vendor method as vendor
  code.
- A model is trusted: check it with `orisai.trace.traceModelledBodies`. Changing a model re-analyses the project. A
  service implementing `OriPhpstan\Trace\Model\BodyModels`, tagged the same way, names model files too.

### What an include reaches

After an `include` or `require` every form, component tree and template a local or `$this` holds is open, and a local
may hold another object, so a name read there is only "may not exist", even one added before the include. To keep the
answers certain, resolve the includes: install a package that knows the included files (such as
[orisai/phpstan-spaghetti](https://github.com/orisai/phpstan-spaghetti)), or write a service implementing
`OriPhpstan\Trace\Includes\IncludeResolver`, tagged `orisai.trace.includeResolver`. A local stays the object it was
unless a file the answer names may write it:

- `resolve(IncludeSite $site): ?IncludeAnswer` – the files the include may run and the locals they may read or write
  (`IncludeAnswer::of($targets, $variables, $dependencies)`, `this` for `$this`, null for any); null leaves the site to
  the next resolver
- `fingerprint(): string` – what the answers depend on besides the files they name, constant for a run

A resolver is trusted: a variable it leaves out that the included code touches gives wrong findings.

### Rules with fixes

Code analysed from a `.latte` file has no source to rewrite: fixes on template code, on an error reported in a
`.latte` file or on a fixed node naming one are dropped, the error stays. Your own rules need nothing for it.

## For maintainers

Architecture, design rules and test layout are in [internals](internals/README.md).
