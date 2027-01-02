# DI

Service lookups on `Nette\DI\Container` are typed and checked against your compiled containers. Back to the
[guide](README.md).

## Loader

`orisai.nette.dic.containerLoader` is a PHP file returning `array<string, Nette\DI\Container>` (containers keyed by
a profile name of your choice) or one `Nette\DI\Container` (a shorthand for `['default' => $container]`). Build every
container your application runs (web, console, API, …) the way it builds them:

```php
<?php declare(strict_types = 1);

require __DIR__ . '/../../vendor/autoload.php';

return [
	'web' => App\Bootstrap::boot()->createContainer(),
	'console' => App\Bootstrap::bootConsole()->createContainer(),
];
```

- Every lookup on `Nette\DI\Container` is checked against each profile: a service registered only for the web is
  missing in the console profile. A receiver typed as one profile's compiled container class is checked against that
  profile alone.
- The file may be required several times per run (DI, Latte customs, template discovery): keep it idempotent, without
  function or class declarations. A fresh or a memoized container both work.
- The same file may serve `orisai.nette.latte.templateFactoryContainerLoader`; Latte reads your filters, functions and
  tags from the first container with a `Nette\Bridges\ApplicationLatte\ILatteFactory` service.
- The analysis sees the containers your loader builds on the current machine, local config files included.
- A DI config change re-analyses only the files whose question to the containers gets a different answer.

## Services the analysis reads

Links, Latte and template discovery read services of your containers:

| Option | Service | Without it |
|---|---|---|
| `dic.containerLoader` | `Nette\Application\IPresenterFactory` | links to presenters are not checked |
| `dic.containerLoader` | `Nette\Bridges\ApplicationLatte\ILatteFactory` | the filters, functions and tags of your engine are not known |
| `latte.templateFactoryContainerLoader` | `Nette\Bridges\ApplicationLatte\TemplateFactory` | the template class and the factory's variables are not known |
| `latte.templateFactoryContainerLoader` | `Nette\Application\IPresenterFactory` | templates are not linked to presenters |

A service no container gives is reported once, at the loader file (`orisai.nette.containerLoader.missingService`, the
tip says why), a Latte loader that throws as `orisai.nette.containerLoader.failed`. Containers without the service are
fine where the analysed code has no presenter. A container compiled with
`di › export › types: false` gives a service that is the only one of its type; for several, export the type
(`di › export › types: [Nette\Application\IPresenterFactory]`).

## Typed lookups

- `getService()`, `getByName()`, `createService()` – the service's class, across every profile having it
- `getByType(Foo::class)` – `Foo`; with a `$throw` that is not `true`, `Foo|null` unless every profile has exactly one
  autowired `Foo`; a `class-string<T>` argument gives `T`
- `createInstance(Foo::class)` – `Foo`
- `PsrContainer::get('name')`, `get(Foo::class)` (nette/di 3.2.7+) – as nette/di's PSR-11 bridge resolves it
- `findByType()` – the service names, exact when every profile agrees; `findByTag()` – `array<string, T>` of the
  tag's attribute values; `getServiceType()` – the service's class name
- `getParameter('name')`, `getParameters()`, `->parameters` – the shape of your parameters, scalars widened to their
  types so no value (a password) appears in errors or a baseline
- `hasService()` – narrows a later `getService()` in the same branch

## Findings

| What is reported | Identifier | Notes |
|---|---|---|
| Service name registered in no container | `orisai.nette.dic.serviceNotFound` | `getService()`, `getByName()`, … |
| Service name missing in some profiles | `orisai.nette.dic.serviceNotInAllContainers` | names the profiles |
| Service name is not a literal | `orisai.nette.dic.dynamicServiceName` | |
| `hasService()` always true / always false | `orisai.nette.dic.hasServiceAlwaysTrue`, `orisai.nette.dic.hasServiceAlwaysFalse` | partial existence is not reported |
| Lookup of a service a `hasService()` guard excluded | `orisai.nette.dic.serviceMissingInBranch` | best effort: may be lost in complex flows, never made up |
| Type registered in no container | `orisai.nette.dic.typeNotFound` | `getByType()`, `findByType()` |
| Type missing or not autowired in some profiles | `orisai.nette.dic.typeNotInAllContainers` | |
| Type with several autowired services | `orisai.nette.dic.typeAmbiguous` | `getByType()` throws |
| Type registered but not autowired | `orisai.nette.dic.typeNotAutowired` | `getByType()` throws |
| Type is not a literal `::class` | `orisai.nette.dic.dynamicType` | |
| Tag in no container / missing in some profiles | `orisai.nette.dic.tagNotFound`, `orisai.nette.dic.tagNotInAllContainers` | `findByTag()` |
| Tag is not a literal | `orisai.nette.dic.dynamicTag` | |
| Inject member no service of its class is configured to inject | `orisai.nette.dic.injectNotConfigured` | on the member's declaration |
| Inject member some services, or first-party `new`, may miss | `orisai.nette.dic.possiblyInjectNotConfigured` | the tip names them |

## Inject members

Inject methods (public `inject*()`) and inject properties (public, not read-only, non-static, `#[Inject]` or
`@inject`) are additional constructors: PHPStan's `checkUninitializedProperties` does not report what they initialise.

That holds where the containers inject: nette/di injects an object it creates only with `inject: true` on the service
(or its generated factory) or in the `decorator` section for its type, and nette/application turns it on for every
presenter. `createInstance()` and `new` inject nothing, `callInjects()` does. With a container loader, a member no
container sets on the objects of its class is reported on its declaration, and PHPStan reports what an uninjected
`inject*()` method leaves uninitialised:

```
Property App\Model\Mailer::$logger is marked to be injected, but no service of App\Model\Mailer is configured to inject.
```

Fix it with `inject: true` on the service or its factory, or the class in the `decorator` section. The report is only
possible where some services miss it, or where no container creates the class but your code does with `new` or
`createInstance()` — test code included in a library; in a project (`projectType: closed`) an object a test creates
is no such sign. Nothing is reported, and every member counts as injected, without a container loader, for a presenter
no container creates, for a class a `callInjects()` may be given, for a class nothing creates, for an abstract class
whose subclasses nothing creates, for a trait's members and for vendor code.

## Dead code detection

[shipmonk/dead-code-detector](https://github.com/shipmonk-rnd/dead-code-detector) 0.15 and 1.4+ (1.x needs PHP 8.1)
reports members nothing calls. Two opt-in configs pass the calls Nette makes to it (extension-installer registers
neither):

```neon
includes:
	- vendor/orisai/phpstan-nette/config/dic-dead-code.neon
	- vendor/orisai/phpstan-nette/config/dead-code.neon
```

`dic-dead-code.neon` reads the containers your loader returns (nothing without one) and marks as used, on the class
declaring the member: the constructor of every class a container creates with `new` (services and what generated
factories create), the methods it calls on such a service right after creating it (`setup:`, decorator setups,
`inject*()`), and static factory methods (`factory: App\FooFactory::create()`). Usages carry the note "Called by
compiled Nette DI container" (`debug.usagesOf`). It does not mark properties set by `setup:`, instance factory methods
(`factory: @other::create()`), methods called on a service the container did not create with `new`, services added
with `addService()`, and convention methods (`action*()`, `render*()`, `handle*()`, `createComponent*()`,
`inject*()`: the detector's own Nette provider handles them).

`dead-code.neon` passes the property accesses Nette makes (`shipmonk.deadProperty.neverRead`,
`shipmonk.deadProperty.neverWritten`):

- read: a public property of a template class a template reads as a variable (`{$title}`), on every template class
  the template may render with (needs [Latte analysis](latte.md)); an event property a SmartObject call reads
  (`$this->onChange($value)`); a persistent parameter (`@persistent`, `#[Persistent]`) and a presenter's
  `#[TemplateVariable]` property
- written: the template factory's `$user`, `$baseUrl`, `$basePath`, `$flashes`, `$control`, `$presenter`; a template
  property set by `setParameters(['x' => …])` or `render($file, ['x' => …])` with a literal key; a persistent
  parameter and a `#[Parameter]` property; an inject property where a container or a `callInjects()` may set it, or
  where nothing creates the class
- `inject*()` methods the containers call on what they create otherwise, or a `callInjects()` may call

With Latte analysis on, methods only templates call are ordinary usages; with it off the detector reports them.

> [!IMPORTANT]
> The detector 1.5+ marks every public property of a template class read, and the members of objects passed to
> templates used, through its own Latte provider. To have your analysed templates decide, switch it off (only with 1.5+:
> older versions reject the parameter):
>
> ```neon
> parameters:
> 	shipmonkDeadCode:
> 		usageProviders:
> 			latte:
> 				enabled: false
> ```

## Limitations

- In a library a non-final class is read as written
  ([what a subclass elsewhere may break](internals/principles.md#where-an-open-project-is-read-as-written)).
- Only direct calls on `Nette\DI\Container` are analysed, not generated accessors or service managers.
- Services added or removed at runtime (`addService()`, `removeService()`) are not tracked.
- On nette/di 3.1 an imported service whose type the container does not export (`di › export › types`) is an
  `object`.
- Inject members: a service created by another service's method counts as injecting everything; a `callInjects()` in
  vendor code (other than nette/application's presenter factory) is not seen.
