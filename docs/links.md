# Links

Links made in PHP and in Latte templates are checked against the presenters and signals they reach, the way the
installed nette/application reads them. Needs `orisai.nette.link.enabled` (on by default); presenter destinations need
[`orisai.nette.dic.containerLoader`](di.md#loader); template links need [Latte discovery](latte.md). Back to the [guide](README.md).

## What is checked

- `link()`, `lazyLink()`, `redirect()`, `redirectPermanent()`, `forward()`, `isLinkCurrent()` and `canonicalize()` of a
  presenter or a component, `LinkGenerator::link()`
- `{link}` and `n:href` of a template through each control or presenter rendering it; `{plink}`, `isLinkCurrent()` and
  `{ifCurrent}` through each presenter rendering it, in a control's template through any presenter: an absolute
  destination (`:Admin:Dash:`) is checked, a relative one is reported as not checked
- the destination: its syntax, the presenter class the presenter factory maps it to, the `@alias`
  (nette/application 3.2 and newer), the signal method `handle<Signal>()`, the page of the action
- the arguments: their count, the required ones, the named ones and whether nette/application converts their types to
  the parameter types of `action<Action>()`, `render<Action>()` or `handle<Signal>()`

A presenter name is mapped by the presenter factory of every container the DI loader returns, a relative one within the
module of the linking presenter. Any `IPresenterFactory` is asked; a class is a destination only where the factory takes
one.

### Presenter names of your own factory

A relative destination and the templates of a presenter need the name of its class. Nette's factory and one with a public
`unformatPresenterClass()` or `formatMappedPresenterName()` need nothing. For another factory implement
`OriPhpstan\Nette\Support\Presenter\PresenterNaming` and tag the service `orisai.nette.presenterNaming`:

```php
final class AppPresenterNaming implements PresenterNaming
{

	public function getPresenterName(string $class, IPresenterFactory $factory): ?string
	{
		return $factory instanceof AppPresenterFactory ? $factory->nameOf($class) : null;
	}

}
```

```neon
services:
	-
		class: App\PHPStan\AppPresenterNaming
		tags:
			- orisai.nette.presenterNaming
```

A name the factory does not map back to the class is not used. The method must be pure; do not load the class.

Where a factory takes classes and no method or service names one, the class is its name, outside every module. Name the
presenters your factory maps one by one, unless its `formatMappedPresenterName()` does.

## Findings

| What is reported | Identifier | Notes |
|---|---|---|
| A destination whose [constant strings](#destinations-of-several-values) are not known, in PHP or in a template | `orisai.nette.link.dynamicDestination` | the link is not checked; type the destination as the strings it may be, or ignore the identifier where it is intended |
| A destination nette/application refuses to parse | `orisai.nette.link.invalidDestination` | also a `//`, a query or a fragment in a destination of `forward()`, `isLinkCurrent()` or `{ifCurrent}` on nette/application 3.2 and newer, which reads them as a part of the action or presenter name |
| A component other than a presenter linking a presenter (`':Front:'`) | `orisai.nette.link.componentLinksPresenter` | link it through `$this->getPresenter()` or `{plink}` |
| A presenter name the mapping gives no presenter class for | `orisai.nette.link.presenterNotFound` | a missing, abstract class or one that is no presenter |
| An `@alias` the presenter factory does not define | `orisai.nette.link.aliasNotFound` | |
| An action with neither `action<Action>()`, `render<Action>()` nor a template, whose request ends with an error 404 | `orisai.nette.link.actionNotFound` | see [the page of an action](#the-page-of-an-action) |
| A signal without its `handle<Signal>()` method | `orisai.nette.link.signalNotFound` | |
| More positional arguments than the method takes, or positional ones without a method to take them | `orisai.nette.link.tooManyArguments` | |
| No value for a required parameter | `orisai.nette.link.missingArgument` | not where a persistent parameter of that name may fill it |
| An argument nette/application does not convert to the parameter type | `orisai.nette.link.argumentType` | no value of the argument converts |
| An argument only some values of which convert (`string` to `int`) | `orisai.nette.link.possiblyArgumentType` | narrow the argument, e.g. to `numeric-string` or `int` |
| A named argument the target does not declare and no code the analysis follows reads; with `this`, one no action of the presenter declares | `orisai.nette.link.possiblyUndefinedParameter` | never certain, as code elsewhere may read it ([limitations](#limitations)); Nette passes it in the URL; declare it as a method parameter, a persistent or a `#[Parameter]` property, read it with `getParameter('name')` or the HTTP request's `getQuery('name')`, or turn the report off with `link.reportUndefinedParameters: false` |
| A named argument of `{ifCurrent}` on Latte 3 (`{ifCurrent Product:show id => 5}`), which PHP refuses as `isLinkCurrent()` has no such parameter | `orisai.nette.link.ifCurrentNamedArgument` | pass the arguments in an array: `{ifCurrent Product:show [id => 5]}` |
| A relative destination or an own signal of a class an object of which may be of a subclass the analysis does not know, or a `{link}` of a template no class is known to render, itself or through a template including it | `orisai.nette.link.linkingClassOpaque` | the link is not checked; make the class final, set `projectType: closed` in an application, type the object as its own class or state the destination absolutely |
| A relative destination or a signal of `{plink}`, `isLinkCurrent()` or `{ifCurrent}` in a template no presenter is known to render (a control's template) | `orisai.nette.link.presenterOpaque` | the link is not checked; state the destination absolutely |
| A destination relative to the module of a presenter no presenter mapping names | `orisai.nette.link.presenterNameOpaque` | the link is not checked; map the class, [name it](#presenter-names-of-your-own-factory) or state the destination absolutely |
| A presenter whose class the presenter factory fails to give, throwing another exception than `InvalidPresenterException` | `orisai.nette.link.presenterClassOpaque` | the link is not checked; the tip has the exception's message |
| A signal of a subcomponent (`'grid:sort!'`, `'grid-sort!'`) | `orisai.nette.link.subcomponentSignalOpaque` | the link is not checked; make it through the subcomponent, `$this['grid']->link('sort!')` |

nette/application converts an argument only without loss, the same way when it makes the link and when it reads the
request:

| Parameter type | Takes | Refuses |
|---|---|---|
| `int` | `int`, `bool`, a float without a fraction, `'5'`, `'-5'` | `'05'`, `'+5'`, `' 5'`, `'1.5'`, `'1e3'`, `''`, `'true'` |
| `float` | `int`, `float`, `bool`, `'5'`, `'1.5'`, `'1.0'` | `'1.50'`, `'05'`, `'1e3'`, `''` |
| `bool` | `bool`, `0`, `1`, `'0'`, `'1'` | other numbers, `''`, `'true'`, `'false'` |
| `string` | any scalar | an array, an object |
| `array` | an array | anything else |
| no type and no default | anything but an array | an array |

A `mixed` argument is judged from the levels on which PHPStan reports `mixed` arguments: an explicit `mixed` from level
9 (`checkExplicitMixed`), an implicit one from level 10 (`checkImplicitMixed`); below them it is taken. The key of an
`array<string>` is judged as an `int` or a `string`, whichever fits, unless `checkBenevolentUnionTypes` is on.

A constant argument is judged by its value. A `numeric-string` passed to `int` or `float` and an `int` passed to `float`
are taken, although `'1.5'` does not convert to `int` and an integer beyond 2^53 not to `float`.

A finding that holds for some of the destinations a union gives, some classes of the linking object or some containers
only is reported with the `possibly` variant of the identifier (`orisai.nette.link.possiblyMissingArgument`).

An `*Opaque` identifier marks a link the analysis cannot judge, once per link: where one of its readings is judged and
another is not, the judged findings are reported too.

## Destinations of several values

A destination that is one of at most 32 constant strings is checked as each of them, and a finding names the one it is
about. The strings come from the type of the destination (a class constant, a ternary, a `match`, a local, a parameter
typed `'Shop:default'|'Shop:detail'`) or, where the type is `string`, from the code giving it:

```php
private function section(Kind $kind): string
{
	return $kind === Kind::Front ? Links::Front : Links::Admin;
}

$this->redirect($this->section($kind)); // checked as both
```

A method is followed where no other method can run instead: a private or a final one, one of a final class, and in a
closed project ([tracing options](README.md#tracing-options)) one no subclass overrides. Where one of its returns is
not known, give the method a return type: `@return 'Shop:default'|'Shop:detail'`.

## The page of an action

nette/application makes a link to any action. The request of an action with neither its action nor its render method
renders the template `formatTemplateFiles()` lists for it; without one it ends with an error 404, unless a step of the
lifecycle (`startup()`, `beforeRender()`, ...) sets another view, sends a response or redirects.

Such a link is reported where the presenter renders the template of the action on some path and the template file does
not exist. The file decides, whether or not templates are analysed; creating or deleting it re-judges the link. Nothing
is reported for a presenter that overrides `run()`, `tryCall()`, `sendTemplate()`, `completeTemplate()`,
`findTemplateFile()` or `formatTemplateFiles()` (without a [formula](latte.md#discovery-formulas)), nor for one with a
part outside the analysed paths.

## Limitations

- A destination read from a property or an array, passed through a parameter typed `string` or held in a `{var}` of a
  template is not followed: it is reported as `dynamicDestination` unless its type is constant strings. Indirect calls (`call_user_func()`, a callable) are not checked.
- The persistent parameters of components are not checked.
- A relative destination or an own signal of a class that may have subclasses is checked only in a closed project
  ([tracing options](README.md#tracing-options)), as each concrete class an object of it may be, and not where a
  generated test double of the class exists (`linkingClassOpaque`).
- A parameter read by another class counts where the target passes itself to it (`$helper->read($this)`, followed by
  the declared types of the calls); one read through a component's `getPresenter()`, a template's `$presenter`, an event
  handler or a subclass's override of the called method is not seen, so an undeclared parameter is reported as
  `possiblyUndefinedParameter`. A call the analysis cannot follow (an interface,
  an untyped receiver) leaves the named arguments of the target unchecked.
- A presenter reading the `action` parameter by name (`getParameter('action')`, `getParameters()['action']`,
  `ActionKey`), also from a variable or a parameter of its own method holding `getParameters()`, gets no
  `actionNotFound`. An `if` in `startup()`, `beforeRender()` or `checkRequirements()` comparing the read with a string
  (`if ($this->getParameter('action') === 'export')`) is decided per action and keeps the check on.
  One passing `getParameters()` on to another object is taken to render the template for every
  action.
- A presenter overriding `formatActionMethod()`, `formatRenderMethod()` or
  `formatSignalMethod()`, and a loader that fails turn the affected checks off.
