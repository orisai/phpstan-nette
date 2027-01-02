# Latte

Every `.latte` file is compiled with the installed Latte (2.11, 3.0 or 3.1) and analysed like a `.php` file, with
errors on the template's lines; PHPStan's own rules (`variable.undefined`, `method.notFound`, …) work there. Templates
are linked to the presenters and controls rendering them, which type their variables, filters and functions. Back to
the [guide](README.md).

## Set up

Enable it with `latte` in `fileExtensions` and `orisai.nette.latte.enabled: true` ([options](README.md#latte-options)).
Presenter templates are linked through the presenter factory of the container `templateFactoryContainerLoader`
returns; without the option they are linked only through [discovery formulas](#discovery-formulas), and not reported
otherwise. A factory of your own works; one that cannot name a class needs a
[`PresenterNaming`](links.md#presenter-names-of-your-own-factory) service. What your containers
[do not give](di.md#services-the-analysis-reads) is reported once. The option does not supply filters, functions and
tags: those are read [from `dic.containerLoader` or `engineLoader`](#filters-functions-and-tags).

## What is analysed

- `{templateType}`, `{varType}`, `{parameters}` and typed `{define}` parameters type the template; the `@var` of a
  `{templateType}` class's property is read with the `use` statements of the file declaring it.
- `{include}`, `{extends}`, `{layout}`, `{import}` and `{embed}` pass types between templates, checked against what the
  target declares (`{include block from 'file'}` against the file and the block). An unpacked argument (`...$args`)
  provides the keys its array shape proves, a key expression the constant string its type proves; arguments whose
  names their types do not prove make a declared variable possibly missing.
- A template included from several places is checked once, with what all the places pass together: a variable is the
  union of the passed types, literals included (one place passing `true` and another `false` give `bool`, a single
  place passing `true` gives `true`). A variable one place does not pass is possibly undefined in the template and
  reported at that place, unless the template checks it with `{ifset}`, `isset()` or `??`. To write a partial for any
  value, declare what it expects (`{varType bool $primary}`, `{parameters}`): the template then uses the declared type
  and only the include is checked against it.
- Filters and functions are checked against their real signatures: [your engine](#filters-functions-and-tags),
  [render-time registrations](#render-time-filters-and-functions), [template customs](#template-customs).
- The template factory's variables (`$control`, `$presenter`, `$user`, `$baseUrl`, `$basePath`, `$flashes`) are
  provided where the factory provides them, in the template class it creates. A control's `$presenter` (set only
  while attached) and, without `templateFactoryContainerLoader`, `$user`, `$baseUrl`, `$basePath` are null with
  nette/application 3.1 and possibly undefined from 3.2; so is a presenter's `#[TemplateVariable]` property. A partial
  has them from every presenter and control rendering a template that includes it; in a `{sandbox}` pass them.
- Tags follow the installed Latte: Latte 3-only tags (`{linkBase}`, `{templatePrint}`) work there, Latte 2 tags Latte 3
  dropped (`{includeblock}`, `{status}`, `{use}`, `{ifCurrent}` with nette/application 3.3) are compile errors.
- An error caused by generated code carries a tip naming the filter or tag that produced it. PHPStan's unused-variable
  rules see only what the template writes, not the variables Latte binds by itself (`$iterator`, `$form`, …). PHPStan's
  messages name the main content `File`, a `{block}` or `{define}` `Block <name>` and a snippet `Snippet <name>`:
  *Block row has parameter $item with no type specified*.

## Call-site narrowing

With `narrowing.enabled`, an included template is analysed with the types proven at each `{include}`, not only with its
own declarations. The store (`narrowing.storePath`, one file per including template) is versioned like a baseline:
written by ordinary runs, committed with the change that moved it, conflicts resolved by regenerating it.

A type proven in one run feeds the next run, so a change travels one include per run. Every run rewriting the store
reports it as the non-ignorable `orisai.nette.latte.narrowingStoreChanged`, whose tip says how many runs are left at
most:

```
The Latte narrowing store changed for 2 including templates: app/a.latte, app/b.latte. Run PHPStan again until this
error is gone, then commit the regenerated store files.
```

- Run plain `vendor/bin/phpstan analyse` until the error is gone, then commit the directory. In CI a store that does
  not match the code fails the run (content is compared, not the git state).
- A missing or outdated entry falls back to the template's own declarations.
- The file of a deleted template is removed by the next run; a template moved out of the analysed paths keeps its file
  until it is deleted.

## Filters, functions and tags

Filters, functions and tags are read from your engine: the container's `Nette\Bridges\ApplicationLatte\ILatteFactory`
with `orisai.nette.dic.containerLoader`, else the file `orisai.nette.latte.engineLoader` returns:

```php
<?php declare(strict_types = 1);

require __DIR__ . '/../../vendor/autoload.php';

$latte = new Latte\Engine();
$latte->addFilter('money', [App\Latte\Filters::class, 'money']);

return $latte;
```

- On Latte 3 everything the engine's extensions register counts (tags, `n:` attributes, filters, functions,
  providers) and templates compile with the engine's strict types and parsing. Without an engine source, Latte's own,
  the Nette UI, forms, translator and cache extensions are used, strict types off.
- Filter loaders are asked for every filter name a template uses that nothing registers; when the templates cannot be
  scanned, a filter nobody registers is `orisai.nette.latte.possiblyUnknownFilter`.
- A filter or function registered as an anonymous closure is known, but its arguments and result are `mixed`: register
  a method or a named function to have them checked.
- An extension is identified by its package version, your own by every PHP file in its class's directory and below:
  keep your extensions in a directory of their own. A directory that cannot be read is
  `orisai.nette.latte.customsHarvest`.

## Render-time filters and functions

With discovery on, a filter or function a presenter or control registers on its template before rendering
(`$template->addFilter()`, `addFunction()`, also on `getLatte()`) is known in the templates it renders and everything
those include, import, embed or use as a layout. It is found in `action*()`, `render*()`, `beforeRender()`,
`startup()`, `createTemplate()` overrides, base classes, traits and helper methods.

- A presenter renders the template of its action's view: `actionEdit()` and `renderEdit()` reach `edit.latte`,
  `actionAdd()` only by `setView('edit')`, `changeAction('edit')` or `switch('edit')`. A control renders where its
  `render*()` calls `$template->render()`.
- Registered on every path reaching a template: known. On some paths only (in a condition, a signal, some actions or
  some renderers of a shared template): `orisai.nette.latte.possiblyUnknownFilter`,
  `orisai.nette.latte.possiblyUnknownFunction`, naming a path lacking it. Only after the render:
  `orisai.nette.latte.unknownFilter`, naming the method.
- A condition on the presenter's own action or view (`$this->getAction() === 'list'`) is evaluated per path. A redirect,
  a forward, `error()`, `terminate()`, `sendResponse()`, `throw` and the methods of PHPStan's
  `earlyTerminatingMethodCalls` end a path. Conditions in the template are not related to the paths.
- A dynamic name (`addFilter($name, …)`) or a filter loader on the template's engine can be any name: an otherwise
  unknown name is reported as possibly unknown, naming the registration.
- A registered name replaces one of your engine, Latte or PHP; one of the `{templateType}` class replaces both.
- Calls are checked against the registered callable (a closure by its native types); renderers registering a name with
  different callables each have their call checked, the tip naming the renderer.

## Template variables assigned in PHP

With discovery on, what a presenter or control assigns to its template before rendering is the template's variables,
typed by the assigned values:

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

- Read are `$template->x = …`, `??=`, element writes, `setParameters([...])`, `add('x', …)` and the parameters of
  `render($file, [...])`/`renderToString($file, [...])`, along the same paths as render-time filters.
- Assigned on every path: defined, typed as the union. On some paths only: `variable.undefined`
  "might not be defined", naming a path lacking it; check it with `{ifset}`, `isset()` or `??`. Only after the
  render: `variable.undefined` "Undefined variable".
  A dynamic name (`$template->$name = …`, `setParameters($values)`) makes an undefined variable possibly undefined.
- Types are PHPStan's types in the assigning method, with literal types and narrowing (`$this->template->wide = true`
  makes a condition on it always true). A method inherited from a parent is typed in the parent.
- Calls are followed with their arguments: what a helper, a service of a known class or an object you create does to a
  template it is handed counts on the caller's template, vendor code too. A template handed to code the analysis does
  not read (an unknown service, a dynamic call, an interface without a known implementation, `extract()`) or stored
  where it is not followed can have any variable afterwards: an undefined one is possibly undefined, naming the call;
  so are its filters, functions and tags.
- A callback handed to a call may run there, later or never: what it assigns is possibly defined. A SmartObject event
  the renderer calls runs the handlers its own class appends.
- What other code writes on the template of a control or presenter (`$child->template->x = …` in a component factory,
  a service filling a control it is given) is possibly defined in the templates that class renders, naming the write.
  Declare the class of the object (a typed parameter, property or local, a return type of `createComponentChild()`): a
  write through a value of no known class makes its variable possibly defined in every template.
- A class rendering through a Latte engine of its own (a mailer, a PDF builder) is a renderer too: its render's
  parameters are the variables, the engine's filters count. A partly literal file path (`__DIR__ . '/pdf/' . $type .
  '.latte'`) links every existing template it matches as possibly rendered; one matching more than 64 links none and is
  a render of an unknown file (below).
- A render of a file the analysis cannot read (`renderToString($this->file, ['x' => 1])`) is
  `orisai.nette.latte.fileDiscoveryOpaque`. It links no template; `$x` is possibly defined in every template whose
  known renders do not assign it, and a filter, function or tag it registers is possibly unknown where they do not
  register it.
- A PHP file outside classes (a script) is a renderer when it calls a [template locator](#template-locators), creates
  an engine or a template: its top level and each function it does not call are ways of their own. A file it includes
  is not followed.
- A template declaring `{parameters}` has only the parameters in its main body, however it is rendered or included,
  and so has a layout it extends; its blocks get every variable the template is given, only the parameters where the
  template extends a layout. A template declaring `{templateType}` gets its class's variables instead of the ones its
  renderers assign; an include still passes it the includer's. A renderer whose template
  class is your own class declares its variables there: every public property (the factory's variables included) is
  a variable, assigned or not; a property no render assigns is reported at the render
  ([typed template properties](#typed-template-properties)).
- A template rendered in several ways (a layout, a partial) has a variable defined only where every way assigns it.

### Declarations that do not accept the values

A declared variable keeps its declared type in the template, whatever PHP gives it. A value the declaration does not
accept is reported at the declaration, the tip naming the code giving it:

```latte
{varType OtherForm $form}
```

> Variable $form (OtherForm) does not accept HomeForm.
> It gets HomeForm from `$this->template->form = …` in HomePresenter::renderDefault() (app/HomePresenter.php).

- `{varType}`, `{parameters}`, a typed `{default}`, a `{varType}` at the top of a `{block}` and the properties of a
  `{templateType}` class are compared with every assignment, `add()`, `setParameters()` and render parameter.
- `renderTypeMismatch`: every value the variable may get contradicts the declaration. `renderPossibleTypeMismatch`
  ("might not accept"): only some renders give such a value, the value may fit (`Cat|null`, a parent class), or other
  values are not known.
- A value is accepted as an argument of a method would be at your rule level: a nullable one is reported since level
  8, `mixed` since level 9. A value without any stated type is never reported.
- A value given to a property of your own template class is reported where it is written, by PHPStan
  (`assign.propertyType`) if `$template` is typed by the class, by `renderTypeMismatch` otherwise.
- A value an include passes is reported at the include (`includeTypeMismatch`, `includePossibleTypeMismatch`), with
  the type it has there: `{if $cat}{include 'cat.latte'}{/if}` passes no null.

Fix the declaration or the PHP code; the fields of a form whose declaration is contradicted are not checked until then.

### Generic renders

A method taking the template in a parameter (`show(Template $t)`) renders what its callers pass. In a project, and for
a private method, its template has what its callers assign: a variable one caller assigns and another does not might
not be defined, naming the latter. Tag a method that renders or passes on the template its callers give it:

```php
/** @orisai-nette-latte-generic-render $t */
public function show(Template $t): void
```

- One tag per parameter. In a library, the template keeps its own findings and each call reports the variables the
  template reads that the caller does not assign (`orisai.nette.latte.callerUndefinedVariable`,
  `orisai.nette.latte.callerPossiblyUndefinedVariable`).
- In a project a chain of tagged methods (`relay()` calling `show()`) has what the outermost callers assign; an untagged
  method ends the chain.
- A tag naming no parameter, a parameter that is no template, or one the method neither renders nor passes on is
  `orisai.nette.latte.genericRender`; a promoted constructor parameter is not covered. A coding standard restricting
  annotations needs the tag allowed.
- The tag may stand on an interface or abstract method. An override without a tag of its own inherits it, its
  parameters matched by position, and is reported where it does not render the template; an override's own tag must
  render at least the parameters of the method it overrides (`orisai.nette.latte.incompatibleTagOverride`).

## Typed template properties

With `checkUninitializedProperties: true`, PHPStan reports every property of a template class without a default as
`property.uninitialized`. The library answers that from the render paths instead (needs Latte and discovery):

- A property every render assigns before rendering is initialised. A render path is a presenter's lifecycle for one
  action, or a control's `render<Name>()`; assignments count as for [template variables](#template-variables-assigned-in-php),
  plus what the template factory writes where the property's type accepts it (`$user`, `$baseUrl`, `$basePath` only
  with `templateFactoryContainerLoader`).
- A template created at a call site (`createTemplate($this, FooTemplate::class)`, `$this->createTemplate(Foo::class)`,
  `new FooTemplate($latte)`) is judged by what happens to that object up to each render of it.
- A missing assignment is reported where the template is rendered — the `render()`/`renderToString()`/`renderToFile()`
  call, for a presenter its `render<View>()`, else `action<View>()`, else the entry action, else the class:

```
Template property ArticleTemplate::$article is not assigned on any render path of ArticlePresenter.
(orisai.nette.latte.templatePropertyUninitialized)

Template property ArticleTemplate::$article might not be assigned: render path action 'edit' of
ArticlePresenter does not always assign it.
(orisai.nette.latte.templatePropertyPossiblyUninitialized)
```

- A certain finding becomes possible where a file outside the render paths may write the property. A control rendered
  outside a presenter has no `$presenter`: possible at its render, certain where no code attaches it and the container
  creates none.
- A property of a shared base template class is judged per concrete template class.
- Before nette/application 3.2.7 the factory assigns its variables whatever the type: a type rejecting the value is
  `orisai.nette.latte.templatePropertyFactoryTypeError`.
- What the analysis cannot follow keeps PHPStan's `property.uninitialized`: a template class code outside the renderers
  may create, a creation with a non-constant class, a template stored or handed to unread code, a per-action template
  class, `$presenter` of a control created outside a `createComponent<Name>()`, a template handed in as a parameter
  (the parameter type is a contract of the callers). Where your code causes it, a note marks the site
  (`orisai.nette.latte.templatePropertiesNotFollowed`), its tip saying what would make it followable.
- A property with a default, a static, promoted or readonly one, and one the class's constructor writes, is never judged.

To drop a blanket `ignoreErrors` entry for `property.uninitialized` in template classes, remove it and run once: what
remains is what the library cannot prove (often `$presenter`/`$user`/`$baseUrl`/`$basePath` of a shared base class,
which `templateFactoryContainerLoader` settles); ignore those by file.

## Vendor code

Vendor code your renderer runs (a library base class's `startup()`, `render()`, `createTemplate()`, a method handed the
template) is read for what it does to the template. Calls inside it resolve on your class. Nothing inside vendor is
reported.

- nette/application's and nette/component-model's own classes are not read: their lifecycle is modelled, every other
  method of theirs leaves the template as it is.
- Vendor code is read as PHP 8. A body that cannot be read (an extension's class, evaluated code, an unparsable file),
  more than eight vendor calls deep or past 512 vendor bodies in one class leaves the template open.
- Updating a package a result depends on re-analyses the affected templates.

### ublaboo/datagrid

A template handed to the grid by its path is checked as the grid's templates include it, with nothing to configure:

- `Column::setTemplate($file, $variables)` on a column or an action gets `$row`, `$item` and the variables;
  `Filter::setTemplate()` gets `$filter`, `$input` and `$outer` (`true` outside the grid's header, `false` inside,
  so `bool` together); `setItemsDetail($file)` and `ItemDetail::setTemplate()`
  get `$item`, `$_form`, possibly `$items_detail_form`, and the variables of `setTemplateParameters()` chained on the
  returned object.
- Every other variable is possibly defined: the grid's own template passes them, which is not modelled.
- Hand the grid an absolute path (`__DIR__ . '/column.latte'`). A file that does not exist is
  `orisai.nette.latte.templateMissing`; a relative path or one that is not a constant string
  `orisai.nette.latte.fileDiscoveryOpaque`.
- In a template of a grid, the parts of the filter form a feature adds (`submit` and `cancel` of `inline_edit` and
  `inline_add`, `perPage`, `perPage_submit`, `submit` of the filters) may not exist, inside `{if $inlineEdit}` or
  `{if $control->isPaginated()}` as well: the feature may be switched after the form is created. Check the part itself:
  `{ifset $filter['inline_edit']['submit']}{input $filter['inline_edit']['submit']}{/ifset}`.
- `DataGrid::setTemplateFile()` and the tree view are not modelled. Do not register a template locator for the
  modelled calls.

## Template locators

A library rendering templates by name (`createMessage('welcome', $params)`) builds the path from configuration the
analysis cannot read. Share your application's code: implement `OriPhpstan\Nette\Latte\Locator\TemplateLocator` and tag
the service `orisai.nette.latte.templateLocator`.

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

- `getCalls()` lists the methods (`Class::method`, the class or a subclass). `locate()` answers with the files
  (absolute, `*` in a file name), the position of the argument holding the template parameters, and whether the
  template factory sets the template up (`true`) or a bare engine renders it; `null` when it cannot tell.
- `getStringArgument()` is the argument's constant string (a literal, a class constant, `__DIR__ . '/grid.latte'`),
  `null` for any other value. An argument that may be one of several (`$admin ? 'welcome-admin' : 'welcome'`) asks
  `locate()` once per string.
- Variables the library adds to every render go to the fourth argument, by name with their type
  (`['grid' => new ObjectType(DataGrid::class)]`). They are defined in the template whatever parameters the call
  passes.
- When the call returns an object whose methods add template parameters later
  (`$grid->setItemsDetail($file)->setTemplateParameters([...])`), name the methods in the fifth argument with the
  position of their parameters argument (`['setTemplateParameters' => 0]`). Their calls count where the returned object
  is discarded, chained or held in a local the method only calls methods on, discarding their results; an object the
  method passes on, returns or stores leaves the template's variables open.
- A located file that does not exist is `orisai.nette.latte.templateMissing`, a call it cannot locate
  `orisai.nette.latte.fileDiscoveryOpaque`, and the variables it passes are possibly defined in every template whose
  known renders do not assign them; a locator throwing is reported the same, with the exception's message, as
  are added variables not given as name => type.
- The application's classes may not load inside PHPStan: read their constants through `getReflectionProvider()`.
- A locator must be pure. Declare every other file it reads (`dependsOnFile()`) and directory it lists
  (`dependsOnDirectoryListing()`).

## Template customs

A template declaring `{templateType}` gets that class's public methods tagged `@filter` or `@function` (or, with
PHPStan's `phpVersion` 8.0+, `#[TemplateFilter]`/`#[TemplateFunction]`) as its own filters and functions, as Latte's
`processParams()` registers them: Latte 3.0 reads attributes and tags, 3.1 attributes only. They apply only to
templates declaring that class.

```php
final class ProductTemplate extends Template
{

	/** @filter */
	public function price(int $cents): string
	{
		return number_format($cents / 100, 2);
	}

}
```

## Discovery formulas

Templates are linked to their renderers through `setFile()`, `render($file)`, `renderToString($file)` and Nette's
`formatTemplateFiles()`/`formatLayoutTemplateFiles()`. An override of either, or a control method deriving its path by
convention, needs a formula, keyed by the class (or trait) declaring the method:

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

For a presenter `app/Ui/Admin/UserPresenter.php` (view `edit`) and a control `app/Ui/UserGrid.php`:

| Formula | Derives | Example |
|---|---|---|
| `vendor-two-candidate` | `<dir>/templates/<Presenter>/<view>.latte`, then `<dir>/templates/<Presenter>.<view>.latte`; `<dir>` one level up without `templates/`; with neither, `<dir>/<view>.latte` (nette/application 3.2.3+) | `app/Ui/Admin/templates/User/edit.latte` |
| `vendor-layout-walk` | `@layout.latte` and every literal `setLayout()`: `<dir>/templates/<Presenter>/@layout.latte`, `<dir>/templates/<Presenter>.@layout.latte`, then `templates/@layout.latte` upwards; without `templates/`, `<dir>/@layout.latte` upwards (3.2.3+) | `app/Ui/Admin/templates/User/@layout.latte` |
| `samedir-single` | `<dir>/<Presenter>.<view>.latte` | `app/Ui/Admin/User.edit.latte` |
| `samedir-single-lcfirst` | `<dir>/<Presenter>.<lcfirst view>.latte` | `app/Ui/Admin/User.edit.latte` for `edit` and `Edit` |
| `dirname-lcfirst` | `<dir>/<lcfirst class name>.latte`; with `nameProperty`, the lcfirst string that property holds instead, when it holds one | `app/Ui/userGrid.latte` |
| `dirname-templates-lcfirst` | `<dir>/templates/<lcfirst class name>.latte` | `app/Ui/templates/userGrid.latte` |
| `dirname-templates-lcfirst-fallback` | as above, or `<declaring dir>/templates/<sharedFallback>` when that does not exist | `app/Ui/templates/@grid.latte` |
| `dirname-property-lcfirst` | `<dir>/<default of the nameProperty property>.latte`; for `null`, `<dir>/<lcfirst directory name>.latte` | `app/Ui/default.latte` |

`<view>` is the view as Nette names it, with a lowercase first letter (`actionEdit()` renders `edit`), and file names are
matched with their letter case: `User.Edit.latte` is not found.

A leading `@` in a value is written `@@`. `nameProperty` is read from the rendered class: its default, or the string literal its constructor assigns. A method whose whole body is
`return <path>;` with a static path (literals, `__DIR__`, concatenation) needs no formula. An override without either is
`orisai.nette.latte.fileDiscoveryOpaque` and never guessed (an abstract method is not reported, its implementations
are).

## Debugging

Call the functions bare in a template, all reporting `orisai.nette.latte.debugDump`:

```latte
{do dumpLatteIncluders()}
{do dumpLatteVarOrigin($user)}
{do dumpLatteDiscovery(\App\Presentation\Home\HomePresenter::class)}
```

- `dumpLatteIncluders()` – every `{include}`, `{extends}`, `{import}`, `{embed}` and `{sandbox}` site reaching the
  template
- `dumpLatteVarOrigin($var)` – the variable's type, the templates including this one, the type they pass together and
  where it comes from (`declared`, `arg`, `captured`, `topLevel`, `default`)
- `dumpLatteCustoms()` – the filters, functions and tags of your engine, its loaders and the `{templateType}`
- `dumpLatteRenderFacts(Foo::class)`, `dumpLattePairing(Foo::class)`, `dumpLatteDiscovery(Foo::class)` – what a
  renderer assigns, sets and registers on each render path; the template class it renders with and why; its views,
  candidate files and layouts. These take a `::class` constant and work from PHP too
  (`use function OriPhpstan\Nette\Latte\Testing\dumpLatteDiscovery;`).

In PHP, `OriPhpstan\Trace\Testing\dumpTrace($template)` of a template object or a Latte engine shows what the Latte
trace saw happen to it on the paths reaching the call: the file, filters, functions and variables registered on it, its
renders, and why its answer is "possibly":

```
dumpTrace($template) in the Latte trace:
Origin: named by the domain for `$this->template` at line 14
Events:
  line 15: $template->setFile(__DIR__ . '/show.latte') [sets file 'show.latte'] -> runs no body the trace reads; on every path
  line 18: writes `$template->footer`; only when `$withFooter`
  line 21: $template->addFunction($name, static fn(): string => 'dynami… [registers a function under a name that is not a literal] -> runs no body the trace reads; on every path
Knowledge lost:
  line 21: opens the answer: its functions are not known: one is registered under a name that is not a literal, in App\ShowPresenter::renderDefault(); on every path
Open at the call:
  its functions are not known: one is registered under a name that is not a literal, in App\ShowPresenter::renderDefault()
```

## Findings

"Discovery" marks findings that need `discovery.enabled`; "PHP" those reported in the renderer's PHP code.

| What is reported | Identifier | Notes |
|---|---|---|
| Template that does not compile, or compiled code the PHP version does not parse | `orisai.nette.latte.parseError` | also an exception thrown by Latte or an extension |
| Unknown tag or `n:` attribute | `orisai.nette.latte.unknownMacro` | its arguments are not analysed |
| Unknown filter, or engine function without a declaration | `orisai.nette.latte.unknownFilter` | |
| Filter or function registered on some paths only, or by a dynamic name | `orisai.nette.latte.possiblyUnknownFilter`, `orisai.nette.latte.possiblyUnknownFunction` | names the path or the registration; discovery |
| Tag on the engine of some paths only, or of the configured engine missing on an engine of its own | `orisai.nette.latte.possiblyUnknownMacro` | discovery |
| Variable assigned in PHP on some paths only, by a dynamic name, or a factory variable that may be unset | `variable.undefined` ("might not be defined") | names a path lacking it; discovery |
| Variable a caller of a generic render does not assign | `orisai.nette.latte.callerUndefinedVariable`, `orisai.nette.latte.callerPossiblyUndefinedVariable` | at the call; [generic renders](#generic-renders) |
| Malformed `@orisai-nette-latte-generic-render` | `orisai.nette.latte.genericRender` | |
| `@orisai-nette-latte-generic-render` on what is no method | `orisai.nette.latte.misplacedTag` | |
| A generic-render tag of an override dropping a parameter the overridden method renders | `orisai.nette.latte.incompatibleTagOverride` | |
| Typed template property not assigned on any / on some render paths (PHP) | `orisai.nette.latte.templatePropertyUninitialized`, `orisai.nette.latte.templatePropertyPossiblyUninitialized` | `checkUninitializedProperties`; discovery |
| Typed template property rejecting a factory variable before nette/application 3.2.7 (PHP) | `orisai.nette.latte.templatePropertyFactoryTypeError` | |
| Template object the analysis cannot follow (PHP) | `orisai.nette.latte.templatePropertiesNotFollowed` | a note |
| Unknown class in `{templateType}` or `{varType}` | `orisai.nette.latte.unknownType` | |
| Include, extends or layout target not statically known | `orisai.nette.latte.dynamicInclude`, `orisai.nette.latte.dynamicExtends` | the templates it may name are [no orphans](#includes-with-a-computed-target) |
| Included file does not exist or is excluded | `orisai.nette.latte.unknownInclude` | a template outside `paths` is read, never reported in |
| Included block in no reachable template / possibly in a template outside the analysis | `orisai.nette.latte.unknownBlock`, `orisai.nette.latte.possiblyUnknownBlock` | |
| Include cycle | `orisai.nette.latte.includeCycle` | |
| Declaration not accepting what PHP renders the template with / with some values or renders | `orisai.nette.latte.renderTypeMismatch`, `orisai.nette.latte.renderPossibleTypeMismatch` | the rule level, as for an argument |
| Include passing a type the target does not accept / may not accept | `orisai.nette.latte.includeTypeMismatch`, `orisai.nette.latte.includePossibleTypeMismatch` | the rule level, as for an argument |
| Include missing a declared variable, or one the template reads without a check / on some paths | `orisai.nette.latte.includeMissingVariable`, `orisai.nette.latte.includePossiblyMissingVariable` | `includeIsolation` widens it |
| `{varType}` repeating / narrowing / contradicting the native declaration | `orisai.nette.latte.duplicateDeclaration`, `orisai.nette.latte.narrowingOverride`, `orisai.nette.latte.impossibleOverride` | `allowNarrowingOverride` |
| Mid-file `{varType}` not above an assignment / naming another variable / none of them | `orisai.nette.latte.varTypeMisplaced`, `orisai.nette.latte.varTypeDifferentVariable`, `orisai.nette.latte.varTypeVariableNotFound` | |
| `{varType}` conflicting with the native / PHPDoc type of the assigned expression | `orisai.nette.latte.varTypeNativeType`, `orisai.nette.latte.varTypeType` | `reportAnyTypeWideningInVarType`, `reportWrongPhpDocTypeInVarType` |
| Filter / function spelled in another case than registered | `orisai.nette.latte.filterCaseMismatch`, `orisai.nette.latte.functionCaseMismatch` | breaks on Latte 3 / 3.1 |
| Template writing `$this->…` of the compiled class | `orisai.nette.latte.internalAccess` | |
| Deprecation raised by Latte while compiling | `orisai.nette.latte.deprecated` | |
| `{sandbox}` on Latte 2 from 2.11.8, which throws when rendered | `orisai.nette.latte.disabledSandbox` | upgrade to Latte 3 |
| Broken invariant of the analysis | `orisai.nette.latte.internalError` | please report it |
| Engine extension directory that cannot be read | `orisai.nette.latte.customsHarvest` | once |
| Template class conflict / not statically resolvable (PHP) | `orisai.nette.latte.pairingConflict`, `orisai.nette.latte.pairingOpaque` | on the class |
| Template file not resolvable (PHP) | `orisai.nette.latte.fileDiscoveryOpaque` | [formulas](#discovery-formulas) |
| `setView()` or another template write without effect (PHP) | `orisai.nette.latte.ineffectiveTemplateMutation` | |
| `{templateType}` other than the renderer's template class | `orisai.nette.latte.templateTypeMismatch` | discovery |
| View without a template file (PHP) | `orisai.nette.latte.templateMissing` | on the view's render or action method, else the class; discovery |
| `setView()` / `changeAction()` naming a view or action without a template (PHP) | `orisai.nette.latte.viewMissing`, `orisai.nette.latte.actionMissing` | literal names only |
| Template setup only on paths that redirect or send another response (PHP) | `orisai.nette.latte.unsentTemplateSetup`, `orisai.nette.latte.possiblyUnsentTemplateSetup` | at the write |
| Linked template without `{templateType}` | `orisai.nette.latte.templateTypeRequired` | `templateTypeRequired` |
| Template nothing renders, includes or uses as a layout | `orisai.nette.latte.orphanTemplate` | advisory; its render-dependent findings are not reported |
| `{control}`, `{link}`, `{snippet}`, … where no control renders the template / where one renderer gives none | `orisai.nette.latte.providerUnavailable`, `orisai.nette.latte.providerPossiblyUnavailable` | discovery |
| Checked exception the template lets out | `missingType.checkedException` | [checked exceptions](#checked-exceptions-in-templates) |
| Debugging output | `orisai.nette.latte.debugDump` | |
| Narrowing store rewritten | `orisai.nette.latte.narrowingStoreChanged` | non-ignorable |

### Checked exceptions in templates

With PHPStan's `exceptions.check.missingCheckedExceptionInThrows` on, a [checked exception](https://phpstan.org/blog/bring-your-exceptions-under-control)
a template lets out is reported at the line throwing it, also where the PHP code rendering the template catches it:

```latte
{$service->load()}                  {* Checked exception LoadFailed is thrown here and not caught in the template. *}
{try}{$service->load()}{/try}
{try}{include 'detail.latte'}{/try} {* covers detail.latte when nothing else renders it *}
```

- Reported are calls with `@throws`, and for `{control x}`, `{form x}` and `$control['x']` the `@throws` of
  `createComponentX()` and of the rendered `render*()` method.
- Put the code in `{try}`, catch the exception in the called code, or declare the exception unchecked.
- A `{try}` around `{include}`, `{embed}` or a block counts when every tag rendering it is in one. A template in the
  directory of a presenter's views is also a view of its own, and a snippet is also rendered alone by an AJAX request:
  put the `{try}` inside them.
- `InvalidLinkException` of a link is not reported, [the link itself is checked](links.md).

### Includes with a computed target

`{include "_field.$type.latte"}` may include every template the text around the value matches. Those are no orphans, and
their links, components, forms and variables are checked against the renderers of the including template, with the
possible findings only:

- `"_field.$type.latte"` matches `_field.*.latte` beside the template, `"$dir/row.latte"` every `row.latte`,
  `"$name.latte"` every template in its directory and below.
- Where only literals give the value, exactly those: a `{foreach ['text', 'date'] as $type}`, a `{var $type = 'text'}`, a
  `'text'|'date'` property of the `{templateType}` class, literals of a condition in the path itself.
- A PHP constant is read: `{extends Paths::LAYOUT}`, `{include Paths::DIR . '/row.latte'}` name one file as a literal
  does.
- `{include $file}` has no text to match and names no template: include by a path with a literal part.
- A template a constant include reaches too is checked by that one alone.

## Forms in templates

With Forms, Latte and discovery on, the forms a template's renderers build check the controls it names. Inside `{form}`,
`$form` is the paired form and `{input}`, `{label}`, `n:name`, `{formContainer}` type their control.

```latte
{form form}
	{foreach $form['rows']->getContainers() as $id => $row}
		{formContainer rows-{$id}}
			{input nmae}       {* Control 'rows.*.nmae' does not exist on form 'form' (App\OrderControl). *}
			{label remove /}   {* Control 'rows.*.remove' on form 'form' is a Nette\Forms\Controls\SubmitButton, which renders no label (App\OrderControl). *}
		{/formContainer}
	{/foreach}
{/form}
```

A dynamic part of a name (`rows-{$id}`) names a replicator row when PHPStan proves it an int or a non-constant string;
a `*` stands for it in messages. A literal name under a replicator is its own child where it has one, a row otherwise.

The form stays open in the templates and blocks rendered inside it, so tags of an included template are checked
against the form of each place including it, through nested includes, layouts, imports and embeds:

```latte
{* panel.latte *}
{form edit}{include '_fields.latte'}{/form}

{* _fields.latte *}
{input nmae}    {* Control 'nmae' does not exist on form 'edit' (App\Panel). *}
```

A form given by a value (`{form $form}`) is checked where the type of the value carries the form's controls, as of
`{var $form = $control['edit']}`, `{form $control['edit']}` or a form the renderer assigns
(`$this->template->form = $this['edit']`), also where the template declares it (`{varType Nette\Application\UI\Form $form}`). A template drawing any form has no names to check: a
literal name inside is reported as not checked (`formOpaque`). Name the form by a constant, or ignore the identifier in
that file. Where the renderer assigns different forms on different paths, a control only some of them have may not
exist; where the analysis does not know one of them, the `{form}` is `formOpaque`.

A control the form's factory adds on some paths only (in an `if`, a loop, after an early return, in one of the
returned forms) may not exist, in a tag as in `$form['first']`. Check the control itself:

```latte
{form edit}
	{input first}                                      {* Form component 'first' may not exist. *}
	{if $user->isAdmin()}{input first}{/if}            {* reported too, whatever the factory's condition is *}
	{ifset $form['first']}{input first}{/ifset}
	<input n:ifset="$form['first']" n:name="first">
{/form}
```

`isset()`, `instanceof` and `$form->getComponent('first', false)` in an `{if}` or `n:if` do as well, as does
`$control['edit']['first']` for the form `{form edit}` opened and `$formContainer['first']` in a `{formContainer}`. A condition repeating the
factory's is evaluated again and may give another result; the tip says so where the two read the same. A check of a
container covers the children every container of the name has: `{ifset $form['box']}{input box-street}{/ifset}` is fine
where `street` is always added with `box`, and reported where `box` is added always and `street` in a condition.

Only the first read of such a control is reported: what comes after it in the template is reached only where the control
exists, or an exception was thrown. A read inside an `{if}`, a loop body or a `{block}` says nothing for the code after it:

```latte
{form edit}
	{foreach $form['rows']->getContainers() as $id => $row}  {* Form component 'rows' may not exist. *}
		{input "rows-$id-name"}                              {* fine where each row has the name *}
	{/foreach}
	{input rows-add}                                         {* fine where rows is always added with it *}
{/form}
```

Where only some renderers have a form of the name, check it:

```latte
{if $control['grid'] instanceof Nette\Forms\Form}{form grid}…{/form}{/if}
```

| What is reported | Identifier | Notes |
|---|---|---|
| Control absent from the form of every linked renderer | `orisai.nette.component.noSuchComponent` | also in replicator rows |
| `{form x}` naming a component no renderer holds / only some hold | `orisai.nette.component.noSuchComponent`, `orisai.nette.component.possiblyNoSuchComponent` | guarded by `{ifset $control['x']}`; not `{form scope x}` |
| `{form x}` naming a component that is no form | `orisai.nette.latteForms.unknownForm` | |
| The same on some of the renderers only, or where only a subclass of a renderer overrides `offsetGet()` | `orisai.nette.latteForms.possiblyUnknownForm` | the tip names the renderers; guarded by `{if $control['x'] instanceof Form}`, `n:if` |
| `{input}`, `{label}`, `n:name` naming a container | `orisai.nette.latteForms.containerAsControl` | also a component given as a value |
| `{formContainer}` naming a control | `orisai.nette.latteForms.controlAsContainer` | |
| `{label}` or `<label n:name>` on a control rendering no label | `orisai.nette.latteForms.labellessControl` | |
| A control some forms hold, or a form holds on some paths, or no resolved form is known to hold (an open or unresolved form, or a subclass of a renderer overriding `offsetGet()`) | `orisai.nette.component.possiblyNoSuchComponent` | the tip names the forms, why each open form is open and the check to write |
| Names not checked, as the form or the container around them is not known: a value whose type carries no form, no renderer known, no form open where the template or block is rendered | `orisai.nette.latteForms.formOpaque` | once per form, container or block; the tip says what is not known |
| The three checks above proven on some forms only | `orisai.nette.latteForms.possiblyContainerAsControl`, `orisai.nette.latteForms.possiblyControlAsContainer`, `orisai.nette.latteForms.possiblyLabellessControl` | |

A template rendered by several forms reports a control as certainly missing only where all of them lack it. The
template of an abstract control is checked with certainty in a project only, against the forms of its concrete
subclasses. A change of a builder's body reaches its templates at most one warm run later.

## Components in templates

With components, Latte and discovery on, a template rendered by several presenters or controls reads their children
per renderer: `$control['x']`, `$presenter['x']`, `getComponent('x')` and `{control x}` are typed by each renderer's
factory, and a name some renderers lack is reported:

```latte
{* rendered by HomePresenter, which declares createComponentToolbar(), and GuestPresenter, which does not *}
{control toolbar}    {* Component 'toolbar' may not exist on App\BasePresenter. *}
{ifset $presenter['toolbar']}{control toolbar}{/ifset}
```

| What is reported | Identifier | Notes |
|---|---|---|
| A child no renderer holds | `orisai.nette.component.noSuchComponent` | judged as `$this['x']` in PHP, per renderer |
| A child read by `$control['x']`, or a form, container or control named by a form macro, where the renderer or the form overrides `offsetGet()` and the child is not held for certain | `orisai.nette.component.childReadOpaque` | the read is not checked; `{control x}` and `getComponent('x')` do not run the override and are |
| A child some renderers hold, or held on some paths, or read where only a subclass of a renderer overrides `offsetGet()` | `orisai.nette.component.possiblyNoSuchComponent` | the tip names the renderers; guarded by `{ifset}`, `n:ifset`, `isset()`, `{try}` |

## Limitations

- In a library a non-final class is read as written
  ([what a subclass elsewhere may break](internals/principles.md#where-an-open-project-is-read-as-written)); the
  template of an abstract or non-final control reads components as the control declares them.
- `slice` keeps value types, keys widen to `int|string`. `{default $x = …}` is analysed as `$x ??= …`.
- Registrations are read on the renderer's own templates only, not on an engine your code creates or inside a closure;
  `shutdown()` registrations count for the full page. Assignments are read from statements, not from inside
  expressions, and not from another class (`$control->template->x = …`).
- Render-time closures are typed by their native types only. A template property declared with a supertype of the
  factory's template class gets no factory variables. A `templateClass` configured in the `latte:` section is not known
  without `templateFactoryContainerLoader`.
- In a `{templateType}` property's `@var`, type aliases are not resolved and only the first line is read.
- `templateMissing` is reported for a concrete class nothing creates too: declare a base class `abstract`.
  `unsentTemplateSetup` is not reported for a write in a trait.
- Sandbox policies are not modelled. A `#[TemplateVariable]` property counts as present even when never initialized.
- On Latte 3 an unknown tag is paired when its closing tag (or any `{/}`) appears anywhere; `{else}` and similar inside
  it pass through unanalysed. Latte 2's `$iterations` counters stay where `$iterations` is read anywhere.
- The Latte shapes are verified on latte/latte 2.11.7, 2.11.8, 3.0.26, 3.0.28, 3.0.29, 3.0.30, 3.1.4, 3.1.11,
  3.1.12 and 3.1.13.
- Forms in templates: certain only what can be proven, possible what an open form leaves unknown; a template whose
  renderer gets its form from code the analysis does not follow is `formOpaque`; a dynamic name is resolved only
  directly under a replicator, elsewhere it is not checked; on Latte 3 `rows-$id` is a subtraction (`binaryOp.invalid`): write `rows-{$id}`; on Latte 2 a `{label}`
  with a value name is not checked; the
  blocks of an `{embed}` are read in the form around the `{embed}`, not in one the embedded template opens.
- Components in templates: reads on `$control`, `$presenter`, `{control}` and `{form}` only; `{control x:part}` naming a
  missing `render<Part>()` is not reported.
