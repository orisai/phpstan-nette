# Links

Links made in PHP and in Latte templates are checked against the presenters and signals they reach, the way the
installed nette/application reads them. Needs `orisai.nette.link.enabled` (on by default); presenter destinations need
[`orisai.nette.dic.containerLoader`](di.md#loader); template links need [Latte discovery](latte.md). Back to the [guide](README.md).

## What is checked

- `link()`, `lazyLink()`, `redirect()`, `redirectPermanent()`, `forward()`, `isLinkCurrent()` and `canonicalize()` of a
  presenter or a component, `LinkGenerator::link()`
- `{link}` and `n:href` of a template through each control or presenter rendering it; `{plink}`, `isLinkCurrent()` and
  `{ifCurrent}` through each presenter rendering it, in a control's template through any presenter: an absolute
  destination (`:Admin:Dash:`) is checked, a relative one is not
- the destination: its syntax, the presenter class the presenter factory maps it to, the `@alias`
  (nette/application 3.2 and newer), the signal method `handle<Signal>()`, the page of the action
- the arguments: their count, the required ones, the named ones and whether nette/application converts their types to
  the parameter types of `action<Action>()`, `render<Action>()` or `handle<Signal>()`

A presenter name is mapped by the presenter factory of every container the DI loader returns, a relative one within the
module of the linking presenter.

## Findings

| What is reported | Identifier | Notes |
|---|---|---|
| A destination not built from constant strings | `orisai.nette.link.dynamicDestination` | the link is not checked; ignore the identifier where it is intended |
| A destination nette/application refuses to parse | `orisai.nette.link.invalidDestination` | |
| A component other than a presenter linking a presenter (`':Front:'`) | `orisai.nette.link.componentLinksPresenter` | link it through `$this->getPresenter()` or `{plink}` |
| A presenter name the mapping gives no presenter class for | `orisai.nette.link.presenterNotFound` | a missing, abstract class or one that is no presenter |
| An `@alias` the presenter factory does not define | `orisai.nette.link.aliasNotFound` | |
| An action with neither `action<Action>()`, `render<Action>()` nor a template, whose request ends with an error 404 | `orisai.nette.link.actionNotFound` | see [the page of an action](#the-page-of-an-action) |
| A signal without its `handle<Signal>()` method | `orisai.nette.link.signalNotFound` | |
| More positional arguments than the method takes, or positional ones without a method to take them | `orisai.nette.link.tooManyArguments` | |
| No value for a required parameter | `orisai.nette.link.missingArgument` | not where a persistent parameter of that name may fill it |
| An argument nette/application does not convert to the parameter type | `orisai.nette.link.argumentType` | no value of the argument converts |
| An argument only some values of which convert (`string` to `int`) | `orisai.nette.link.possiblyArgumentType` | narrow the argument, e.g. to `numeric-string` or `int` |
| A named argument the target neither declares nor reads | `orisai.nette.link.undefinedParameter` | Nette passes it in the URL; declare it as a method parameter, a persistent or a `#[Parameter]` property, read it with `getParameter('name')`, or turn the report off with `link.reportUndefinedParameters: false` |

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

- A template link whose renderers are not known (a template no class renders) is not checked; nor are named arguments
  of `{ifCurrent}` on Latte 3.0 (`{ifCurrent Product:show id => 5}`), which PHP refuses at runtime.
- A destination passed through a variable, a parameter or a property is not followed: it is reported as
  `dynamicDestination`. Indirect calls (`call_user_func()`, a callable) are not checked.
- A link of a component to a signal of its subcomponent (`'grid:sort!'`) and the persistent parameters of components
  are not checked.
- A relative destination or an own signal of a class that may have subclasses is checked only in a closed project
  ([tracing options](README.md#tracing-options)), as each concrete class an object of it may be, and not where a
  generated test double of the class exists; or make the class final.
- A presenter reading the `action` parameter by name (`getParameter('action')`, `getParameters()['action']`,
  `ActionKey`), also from a variable or a parameter of its own method holding `getParameters()`, gets no
  `actionNotFound`. One passing `getParameters()` on to another object is taken to render the template for every
  action.
- A custom presenter factory, a presenter overriding `formatActionMethod()`, `formatRenderMethod()` or
  `formatSignalMethod()`, and a loader that fails turn the affected checks off.
