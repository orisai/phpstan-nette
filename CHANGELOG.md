# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [Unreleased](https://github.com/orisai/phpstan-nette/compare/...v1.x)

### Added

- Components: code outside a component, a template included, adding, removing, changing, writing, reading or handling
  what is inside it is reported (`orisai.nette.component.outsideAdd`, `outsideRemove`, `outsideChange`,
  `outsideWrite`, `outsideRead`, `outsideHandle`, `possiblyOutsideAction`, `outsideActionOpaque`), and so is a subclass removing or changing what its
  parent class defines, or replacing it by a component lacking a part, of another class or giving other values
  (`subclassRemove`, `subclassChange`); a class allows it by
  `@orisai-nette-component-scope`, `@orisai-nette-component-generic` marks a class meant to be filled from outside;
  a form is what its component and these tags make of it, `component.scopes.traceOutside` reads the outside code too; a
  closed project's `scope` line no code uses is `orisai.nette.component.unusedTag`
- Components: an add to a form or a container of one reached under a name that is not constant
  (`$this[$name]->addText('x')`), or to each one of a loop over `$this->getComponents()`, which the reads do not see,
  is reported (`orisai.nette.component.changeNotFollowed`), also where a method returns the component or takes it; names
  a loop over a written array, a condition or a class constant gives are followed
- Latte: a declaration that does not accept the value the variable gets (`{varType}`, `{parameters}`, a typed `{default}`,
  a property of a `{templateType}` class or of the control's own template class) is reported, against assignments,
  `add()`, `setParameters()` and render parameters as `orisai.nette.latte.renderTypeMismatch` or
  `orisai.nette.latte.renderPossibleTypeMismatch`, naming the code giving the value; an include passing a value that may
  not fit is `orisai.nette.latte.includePossibleTypeMismatch`, its arguments typed where the include stands
- Latte: a template handed to ublaboo/datagrid by its path (`Column::setTemplate()` on columns and actions,
  `Filter::setTemplate()`, `setItemsDetail()` and `ItemDetail::setTemplate()`) is checked with the variables the grid's
  templates pass it (`$row`, `$item`, `$filter`, `$input`, `$outer`, `$_form`, the variables handed with the path and
  `setTemplateParameters()`); the grid's own template variables are possibly defined; a file that does not exist is
  `orisai.nette.latte.templateMissing`, a relative path or one that is not a constant string
  `orisai.nette.latte.fileDiscoveryOpaque`
- Components: a catch of the exception a `createComponent<Name>()` factory declares is no dead catch
  (`catch.neverThrown`) around a read of the component
- Latte: with PHPStan's `exceptions.check.missingCheckedExceptionInThrows`, a checked exception a template lets out is
  reported at its line, those of component factories and render methods included; a `{try}` around an include or a block
  counts
- Links: `link()`, `lazyLink()`, `redirect()`, `redirectPermanent()`, `forward()`, `isLinkCurrent()`,
  `canonicalize()`, `LinkGenerator::link()` and the links of templates (`{link}`, `n:href`, `{plink}`,
  `isLinkCurrent()`, `{ifCurrent}`, judged per class rendering the template or one including it) are checked as the
  installed nette/application reads them: the destination, the presenter the presenter factory maps it to, the alias,
  the signal method, the page of the action, the count, presence, names and types of the arguments
  (`orisai.nette.link.*`, options `link.enabled` and `link.reportUndefinedParameters`; a named argument the target does
  not declare and no followed code reads is `orisai.nette.link.possiblyUndefinedParameter`, as code elsewhere may read
  it); a link the analysis cannot judge is reported by an identifier of its own (`*Opaque`, `dynamicDestination`); any
  `IPresenterFactory` is asked, and a `PresenterNaming` service names the classes of one without an inverse, for links
  and for the templates of presenters
- Forms: `getRenderer()` returns the renderer `setRenderer()` set on the traced form (a union with
  `DefaultFormRenderer` where it is set on some paths only), in PHP and in templates
- Forms: a clone of a form, a container of one or a Kdyby replicator (`clone $form`, PHP 8.5's `clone($form, [...])`) is
  reported, as nette/forms throws `Nette\NotImplementedException` from `Container::__clone()`
  (`orisai.nette.forms.cloneNotSupported`); a value that may be one, or a control whose factories may attach a form (in a
  closed project those of its concrete scanned subclasses too), possibly (`orisai.nette.forms.possiblyCloneNotSupported`),
  and such a control certainly where the method holding the
  clone added, assigned or created through its factory a form on it, or under its children, before the clone on every path
  (a constructor of an object it creates included; through a factory declaring a component return, on a name no method
  running before may have added another component to; on `$this`, after a read or inside a presence check of the name
  — `isset($this['form'])`, `offsetExists()`, `getComponent('form', false)` truthy —, judged at the end of the run:
  where every object of the class is of a class whose factory or constructor creates forms only (a final class; in a
  closed project the class and each of its concrete scanned subclasses overriding the factory, `createComponent()` or the
  constructor, themselves, through a class between or a trait, an abstract class's concrete scanned subclasses, an
  abstract class nothing extends read as final; possibly naming the subclass whose factory may give something else, and
  where a counted test double may replace the class, an anonymous subclass overrides the factory or a subclass uses a
  trait the analysis does not read) and every add the analysed code may make under the name to an object of those
  classes adds a form created there, a factory returning null included, as nette then throws), or inside a guard proving
  the form its child
  (`$form->getParent() === $c`, an early return on `!==`, `assert()`, an `&&` chain) or a presence check of a name added
  on some paths of a container the method creates (`isset($c['form'])`, `getComponent('form', false) !== null`), until a
  removal, a detach or code the analysis does not read may undo it, and where a `monitor()` callback of a form of `$this` clones the `$this` it
  receives (possibly where the ancestor it receives may be further up), a clone of a value the component trace holds in an
  arm it proves no path enters (as for the component reads) not reported where only the control's factories make it
  possible, and where the value is of a final class whose
  constructor attaches a form on every path and whose own code removes no child (`clone $this` in it included, unless the
  constructor may run the clone), judged at the end of the run: possibly where any analysed code may remove the form from
  an object of the class (`removeComponent()`, `unset($c[…])`, `offsetUnset()`, `setParent(null)`, a method called by a
  name not known, on a receiver of the class or a type that may be it; a receiver declared `mixed` is data, an untyped
  one counts where it may come from a component or where an analysed call gives its parameter one, an untyped property
  where its writes give it a component or a call gives one to an untyped parameter written to it, an element of an
  untyped parameter where a call gives it a collection of components or a component, and a copy of the parameter, an
  element deeper down or a callback's parameter of `array_map()` and the like over it once a call gives it one, as does
  an untyped parameter passed on to another one; an array
  of components is no receiver, an element of one counts by its type), naming that code. An override of `__clone()` not calling its parent's, and a
  `try` catching the exception (in a method, a function, a closure or a file's top level), are respected. The forms trace ends its path at a clone of a local, a property of
  `$this` or a child of either holding a form it created, so nothing after it is answered from the trace; the component trace ends its path at a clone of a control it proves holding a form. A control of
  a form, which nette's `Component::__clone()` clones detached, is not reported.

- Forms: the keys of a choice control are those of `@orisai-nette-form-choice`: an own `@orisai-nette-form-read-type`
  that differs is reported at the class (`orisai.nette.forms.choiceTypeContradiction`), a written value no key can be
  whatever the items (`orisai.nette.forms.writeType`, `possiblyWriteType`), items with other keys
  (`orisai.nette.forms.choiceItemType`, `possiblyChoiceItemType`); items that are not a literal narrow the read keys by
  their type (`array<int, string>` reads `int|null`), as PHP keys an array, a key `''` of a required choice and the items
  another method sets (`$this['form']['x']->setItems()`) included; `@orisai-nette-form-choice-open` takes a bound (`of`). A union
  value only partly without an item is `possiblyWriteType`.
- The values of a form a method builds in a local are validated under an `isValid()`, `isSuccess()` or `!hasErrors()`
  condition, as those of `$this['form']` are; an explicit `validate()` or `fireEvents()` alone validates nothing.
- A replicator's rows are keyed `int|string`, and an offset or `getComponent()` with any non-constant name of that type
  is the row: `$form['rows'][$id]['name']` with `$id` from `getContainers()` is the row's control; iterating a replicator's
  `getComponents()` (without the deep flag) yields its rows and its own children the class filter admits. A replicator
  whose row factory the analysis cannot resolve (a property, a parameter, a non-constant callable, a method it cannot
  read) has open rows of the class its `createContainer()` declares, never missing ones: `$form['rows'][0]` is no
  `offsetAccess.notFound`, a name read in such a row is only possibly missing and its tip names
  `unresolved_row_factory`. A row read by a literal name (`$form['rows'][0]`, `$form['rows-0-name']`) exists
  where the replicator creates it on the read (its class overrides `createComponent()`, as Kdyby's does), and the field
  below it is checked on the row; `isset()`, `empty()`, `??` and `offsetExists()` of such a row create it, so they are
  constant (`orisai.nette.component.constantExistenceCheck`; not for a `createComponent()` that may return null), and so
  are those of a child of `Nette\Application\UI\Multiplier` whose factory never gives null, in templates too; on
  any other replicator it may not exist (`orisai.nette.component.possiblyNoSuchComponent`) unless it is iterated,
  checked or created before the read.

- Forms: nette/forms 3.3.2's `setFixedValue()` keeps the control among the values and its value is checked as a
  `setValue()`'s; a select box or radio list accepts any scalar or `Stringable` on 3.3.2+, as its `setValue()` does,
  and a constant one is checked by its string form against the items (`string|int|BackedEnum|null` below); the
  `{label}` and `{input}` its Latte bridge prints through `getLabelElement()`/`getControlElement()` are analysed as
  before; `getControls()` on nette/forms 3.3 is keyed by `string`
- Dead code: shipmonk/dead-code-detector 1.5 and 1.6 supported; the user guide says how to switch off its Latte usage
  provider, which reads every template class property, so the template reads of `dead-code.neon` decide

- Support for PHP 7.4 – 8.6 and PHPStan 2.4.0+ (recursive type aliases included), with Latte 2.11, 3.0 (from 3.0.26) and 3.1 (from 3.1.4), nette/application and nette/forms
  3.1 – 3.3, nette/di 3.1 and 3.2, nette/component-model 3 and 4, kdyby/forms-replicator 2 and 3 and ublaboo/datagrid
  6.10 and 7.0 – 7.3; the installed
  lines are detected, nothing to configure
- Configuration under `orisai: nette:`, validated with nette/schema and cross-field checks reported with
  one-sentence messages; error identifiers `orisai.nette.*`; messages state the claim, the tip explains it
- Patch for phpstan/phpstan-nette 2.0.15 – 2.0.16 making its competing extensions switchable
- Granular result cache: every analysed file records what it read (container answers, form shape sources,
  template neighbourhoods, render facts), so a change re-analyses only the files depending on it; `bootstrapFiles`
  run before the loaders and catalogs are read
- DI: `Nette\DI\Container` lookups (`getService()`, `getByType()`, `createInstance()`, `findByType()`, `findByTag()`,
  `getParameters()`, …) typed from your compiled containers (`dic.containerLoader`), across every profile; missing,
  partial, ambiguous and dynamic services, types and tags reported; `hasService()` narrows
- DI: inject methods and inject properties initialise what they set, for `checkUninitializedProperties`, where the
  compiled containers inject them; a member no service of its class is configured to inject is reported
  (`orisai.nette.dic.injectNotConfigured`, possibly where only some services or first-party `new` miss it:
  `orisai.nette.dic.possiblyInjectNotConfigured`); a presenter is judged by its service like any class, one no
  container creates counts as injected, and a service another service's method makes by the setups compiled for it; in a project an object created in test code (`testPaths`) is no sign of a
  creation nothing injects; the containers and the `callInjects()` calls are read once per run by the main process
  before the workers start, the containers' inject sites kept per container content in PHPStan's cache
- DI: usage provider for shipmonk/dead-code-detector 0.15 and 1.x (`config/dic-dead-code.neon`) marking constructors
  and methods the containers call (a method of another service creating a service included), read from the compiled containers once per run by the main process before the
  workers start and kept per container content in PHPStan's cache, which a spawned worker reads
- Dead code: usage providers for shipmonk/dead-code-detector 0.15 and 1.x (`config/dead-code.neon`) marking template
  class properties a template reads as read, those the template factory, `setParameters()` and `render()` set as
  written, SmartObject event properties a call fires as read, persistent parameters as read and written, and
  `#[Parameter]` and inject properties as written (an inject property and an inject method only where the containers
  inject them)
- Forms: shape inference for every form and component wherever it is reachable (builders, `createComponent*()`,
  handlers, helpers, subclasses and base-class hooks, fields other classes add, also through a component declared by its
  base class, forms held in properties): typed
  component access and paths, `getComponents()`/`getControls()`, values (`getValues()`, `$form->values`,
  `getUntrustedValues()`, `getValue()`), `onSuccess`/`onClick` parameters, validation narrowing (casting rules cast only
  in validated contexts, `Form::Enum`), validation scopes of submit buttons (per handler, after click handlers that end
  the request, narrowed by `isSubmittedBy()`), choice items, date
  formats, uploads and omitted buttons per nette/forms version (`setNullable()` included), containers, replicators, wizards, DTO mapping
  (`forms.enabled`)
- Forms: rules for missing and possibly missing components (possibly wherever a literal name is read on a shape the
  analysis cannot close — names from data, a dynamic method name, lost fields — in the builder, handlers and other
  methods, guarded by `isset()`, a checked `getComponent('x', false)`, an early return and `??`; a read reported as
  certainly missing where it stands is typed as PHPStan's error type, so PHPStan reports nothing more on what follows it
  (`getComponent('x', false)` of such a name is `null`, and a hop of an `isset()` reported as never existing is an error
  type too),
  and a certain read decided at the end of the run names PHPStan's error on it in its tip; certain in a handler
  only of a `createComponent*()` factory returning the form; a form read through `$this['form']`, a handler such a
  factory registers or `{input x}` in `{form form}` whose shape is open only because code outside its builder mutates
  it is judged by what first-party code may add to that instance, `add*()` calls included, certain where nothing can
  and possible with the adders named otherwise; a name a signal handler or another method adds by handing the form to
  a helper or by writing an element is judged so too, and the values of such a form are open), unknown value types, invalid component names, constant
  existence checks (`isset()`, `empty()`, `offsetExists()` and the left side of a `??` of a component that always or never exists,
  PHPStan's own finding of the same check dropped, unless only a condition around the check answers it), incompatible writes (choice keys the control has no item of included, a control class's own
  write type checked), values a text control or a button reads back wider than its read type, values of unknown structure written into a form (the values take a closed shape of the fields), keys naming no control, unmappable values (outside a validated context against the unconverted values,
  PHPDoc types apart), reads of form fields missing from the values (omitted, disabled, conditional, out of a
  validation scope, a name the form has no field of; `ArrayHash`, array and mapped object, guarded by `isset()`, `??`
  and checks before the read; a guard of the control on the form removes only the cause that it may not exist; possible where `setMappedType()` maps on some paths only, the values being the union of the mapped class and the unmapped values), unknown choice item keys of `getControlPart()`/`getLabelPart()`, `getValues()` where the form is
  being validated or not valid (narrowed by `isValid()`/`hasErrors()` conditions) and `createComponent*()` returning a non-UI form
- Forms: forms read in another method, a handler or a template, and a form a method or a top-level script builds in a
  local, are answered from shapes traced on the tracing core where they are more precise than the indexed ones (a
  local as it is at the read: a name the body adds later is not there yet; the class of a component read, of a
  handler's form parameter and of `$button->getForm()` in a button's handler too; a handler receives the object it was
  registered on, also in the helpers it hands it to (after a read of a name the form lacks too, and judged on the same
  instance as the handler's own reads), at any position the event passes it at — `onRender`, `onAnchor`,
  a container's `onValidate`, a button's `onClick`, a first-party event fired as `$this->onSelect($this, …)`, and a
  component's or presenter's handler parameter read as the path of the object it was appended to, a public handler of
  a class that is not final included (a subclass appending it elsewhere is not read); what a handler adds
  is part of the form when the handler takes the form at another position than the first, as nette/forms 3.3 gives it
  to `function (array $values, Form $form)`, and never through a parameter given the values; `$form->values` read as
  `getValues()`; a modifier read by its argument, `setFormat()`, called on some paths only widens the value): a form built by a trait method, a helper, a static factory or a
  generated factory's product (an interface no scanned class or counted test double implements) has its full shape, a
  form copied into an array, a property, a static property or a closure's result is read through the copy as its
  class, as do aliases, rebinds, constructor builds, `addDynamic()` chains, a
  removal under a dynamic name, custom button classes and names held in locals (a literal, a class constant or a
  concatenation of them in every write of the local, either arm of a ternary, the key or the value, destructured too,
  of a `foreach` over an array known item by item — an array literal, a class constant, a local holding one whose items
  nothing writes — and in first-party code the constant strings PHPStan types the name as, `array_keys()` of a constant
  or a method's array shape; several names, at most eight, each possibly added and the form staying closed, while a
  `foreach` over an array known item by item of up to eight items — a literal in its head, a class constant, a
  parameter bound to one, a local assigned one once, else the constant arrays PHPStan types it as, a name in some of
  them optional, an enum's `cases()` with a case's name, value (an int-backed one cast to a string by `(string)`, `strval()`, a
  concatenation or an interpolated string) or what a method returns for it — whose body leaves early nowhere and writes no loop variable adds
  each for certain, a destructured value too, also through a helper it calls), and a
  method handed the form by calls on `$this` gets what the calls hand it, an add through `getForm()`, `getParent()` or
  `lookup(X::class)` of a child the trace holds (`$form['a']->getForm()->addText('late')`) is the form's, a switch flag
  (`setRequired($flag)`, `setNullable()`, `setDisabled()`, `setOmitted()`, `checkDefaultValue()`) PHPStan types `true`
  or `false` switches by it, a nullsafe call that cannot return null (`$form->addText('a')?->setRequired()`) runs on
  every path, with what may be added until the calling
  method ends (one that is not private open for names they do not hold); a control read through a property, a call's
  result or a parameter (`$presenter->control()['form']['x']`) is the form of its class, and a control an interface
  factory creates is of the class `create()` declares; every read asks the trace, a closed indexed
  shape taking from it only the names it says may be there (a callback a public method may run makes its add possibly
  there instead of certainly missing), and its answers are kept in the shape store, so a warm run traces nothing; a name a form holds on some paths only is
  possibly missing where it is read, unless an add that certainly ran before the read (also in every arm of an
  `if`/`else` or in a private method called with the container, on any shape), `isset()` or
  `getComponent($name, false) !== null` of the same read or of the read a variable is an alias of proves it there; writing
  a child and `unset()` read nothing; and
  a variable holding a container keeps what was added through it when it is rebound; a replicator's row is traced
  with its owner (a row factory building rows of itself, a comment tree, is followed until it repeats, the repeated
  row open), so a row factory calling a method of the owner (`$this->addLanguageInputs($row)`), a callable array,
  a first-class callable, `Closure::fromCallable()`, an invokable, the factory of a `new` replicator and of a
  third-party add method fill it; what the owner's other methods (a signal handler, a render method) and other classes
  add to the component directly is possibly there, each site an arm of its own; and a callback stored on an event of a
  form, its container or its controls (a button's `onClick`) runs, so what it adds is possibly there from its
  registration on; a button's validation scope leaves the controls outside it possibly missing where it may have
  submitted the form, judged by its click handlers as before; an abstract owner's form joins what its concrete subclasses
  build in a closed project (open where it calls an abstract hook), in an open one holds what its own builder adds (a
  factory it leaves abstract, itself, through an interface or a trait, or a name only a subclass declares, is what the
  factory declares: a declared `IComponent` is no form), a container read from a property the code never writes is one object per
  property holding what the traced code adds, an `add*()` extension method a container does not declare adds a
  child of unknown class, the form of a class that is no container is what its `createComponent<Name>()` returns, a
  component read of a factory declaring another class beside the forms it returns (`@return Form|TextInput`, a native
  union, `static|Form`), or of an abstract owner's form some concrete subclass gives a component that is no form in a
  closed project, is that class too, as the component tree answers (any component where that subclass's class is not
  known), while a read narrowed by `instanceof` keeps the narrowing, a form
  kept in an array literal and read back by key, destructured or returned to a call destructuring it stays in sight, a
  value written by `setDefaults()`/`setValues()`/`setDefaultValue()`/`setValue()` that is no literal reads back as
  PHPStan's type of it (an array's int and list keys naming their controls, a key that is no literal writing every
  control below the container), and a Kdyby replicator keeps its own children through Kdyby's own code, a name its own children
  lack is a row it creates (never a missing component), and an `addDynamic()` override declaring a subclass creates it; a form held in a property
  (`$this->form`) is what the methods binding it leave there with what the class's other methods reading it may add, a
  container class's own form (`$this['x']` of a form whose constructor adds `x`) and a form a first-party method
  returns to a caller (`$form = $builder->createForm()`) are traced, and a local of a method, a function or a script
  PHPStan types as a form is the trace's at the read in any file (a form from `$this->formFactory->createForm()` in a
  file with no `new Form()` included) and, read by a closure capturing it or as the target of an assignment, the form
  where the body is left; a method, `?->`, static or function call of first-party code whose result is read where it
  is made (`$this->create()['x']`, `$factory->create()['c']['n']`, `make()->getValues()`, and the write, `isset()` and
  `unset()` of such an offset) is typed as such a local holding the result there (`FormShapes::RESULT`); a read of a form the body created before the add of the name, which throws on every path,
  reports the name as not existing; a local holding a container, a control or a Kdyby replicator of a form the method,
  function or script created (`$c = $form->addContainer('a')`, `$input = $form->addText('a')`,
  `$rows = $form->addDynamic('rows', …)`), or a closure capturing it, is typed as that object of the traced form: a
  container with its children, a control with the value its container's slot holds, a replicator with its own children
  and the rows its row factory builds (`$rows->getContainers()`, `$rows->createOne()`, `$rows[$i]`,
  `$rows->getComponents(false, Container::class)` on component-model 3 and `$rows->getComponents()` on 4 read as
  through `$form['rows']`), a local that may hold a control too (an element of `getComponents()`) keeping the type
  PHPStan narrows it to by `instanceof`; `getComponents()` without the deep flag of any traced container, with or
  without a class filter, yields the union of its children (a container as its shape, two containers of one class as
  two shapes; of a replicator its rows and its own children, none where it has none, a row Kdyby's code created for a
  read such as `$form['rows'][0]` being a row and not an own child), and of a container narrowed from such a union by `instanceof` the children of each container it may be;
  a `clone` of a traced container is another object, so what is added through either does not
  reach the other and the clone's shape is open; the trace reads only the configured `paths`, so
  a form built outside them keeps its declared types
- Forms: `$control->getValue()` of a control no shape knows typed by its class, and narrowed by `isFilled()`; a write of
  a control's value forgets what PHPStan remembered of it
- Forms: `@orisai-nette-form-adds` and the other annotations for your own controls and `add*` helpers, checked by their
  own rules (`forms.reportUnannotatedRegistrars`), and catalogs for third-party controls (`forms.catalogs`); every tag
  of the package is prefixed `orisai-nette-`, like its configuration keys; a method tag is inherited by an override, a
  class tag by a subclass from its parent class and interfaces, and an own tag incompatible with an inherited one is
  reported (`orisai.nette.forms.incompatibleTagOverride`); a read type with a bound
  (`@orisai-nette-form-read-type int of mixed`) lets a subclass specialise it, read and write types without
  one are fixed for every class below
- Every `@orisai-nette-*` tag is checked where it is written, in stub files too: an unknown name
  (`orisai.nette.unknownTag`), a place nothing reads it (`orisai.nette.forms.misplacedTag`,
  `orisai.nette.latte.misplacedTag`), written twice (`orisai.nette.forms.duplicateTag`), operands that do not parse
  (`orisai.nette.forms.malformed`)
- Forms: debugging functions `dumpComponent()`, `assertComponent()`, `dumpFormValues()`, `assertFormValues()`
- Components: debugging function `dumpComponentAdds()`, every reason what may add a child to an object of a container class
- Tracing: the tracing core is the package orisai/phpstan-trace (`OriPhpstan\Trace\`), which this one requires; without
  phpstan/extension-installer include `vendor/orisai/phpstan-trace/extension.neon` before this extension's
- Tracing: the options of the tracing core under `orisai.trace` (`testPaths`, `traceModelledBodies`, `countTestDoubles`),
  validated as those under `orisai.nette`; the first-party code of every feature is the configured `paths`; a project
  or a library is PHPStan's `projectType` (an application sets `projectType: closed`, else its tests count as usage)
- Tracing: debugging function `OriPhpstan\Trace\Testing\dumpTrace($value)` (`orisai.trace.traceDump`), the objects the value holds at
  the call, where each came from, every call made on them or handed them on the paths reaching the call (how the trace
  resolved it, on every path or under which arms and loops) and every point where the trace lost sight of them; the
  forms and component-model domains label the calls in their words, your own domains through
  `OriPhpstan\Trace\Debug\TraceLabeller` services (tag `orisai.trace.traceLabeller`); a form, a container or a control
  is dumped from the forms trace itself, another component from the component tree's, a template object or a Latte engine
  from the Latte trace (its file, filters, functions, variables and renders), with what their models and tags answered
  and where and why the answer opened
- Components: what test code adds counts as `component.adds.fromTests` says, by default in a library and not in a
  project, test code being `orisai.trace.testPaths` or the root package's `autoload-dev` paths
- Component attachment (`component.enabled`): `getPresenter()`, `getForm()` and `lookupPath()` not nullable with the
  default `$throw`, access to a parent that is not attached yet (`link()`, `redirect()`, `flashMessage()` and the
  other methods calling an accessor included, and the `$presenter`, `$linkCurrent` and `$form` magic properties) — traced into the methods, classes and files it calls,
  vendor code included, a statement's attachments and locals taken where PHP runs them (an input attached or assigned
  earlier in the statement holds for a call later in it), and reported as possibly throwing where some path attaches it, a detached
  callback of `monitor()` may put it back or code the analysis does not read may — and `action*()`/`render*()`/`handle*()` returning a value and `getComponents()` with arguments on
  nette/component-model 4 reported; in a `closed` project a class no scanned subclass extends, or a helper no scanned
  subclass overrides (test doubles per the tracing core's `countTestDoubles`), is final for every domain: the
  attachment, forms, component-tree and Latte traces follow the helper as final (an abstract class's too, decided by
  its subclasses), `static::CONST` reads the class's constant where no scanned subclass redeclares it, a component read the class does not hold is certainly missing (the tip stating the assumption), a
  protected form handler or property of the class is not written by other code (a protected property of an extended
  class holds what the class writes where no scanned subclass accesses it; in an open project a concrete class's
  always, an abstract one's never; a form property only its subclasses declare, read by the class through a
  `@property` tag, holds what the scanned subclasses' properties hold, joined, and in an open project what the class
  itself defines), and a clone of the class copies what
  its constructor attached (of an extended class too where each scanned subclass runs its constructor), the tips of
  these findings stating the closed project's assumption (the component tree's answers carry the assumptions of the
  traces behind them, naming only helpers of the analysed code); where a scanned subclass overrides the helper or a counted test double replaces it, the
  findings resting on it are possible, in an open project too (the class hierarchy is read in every project type; an
  `eval()` or a `class_alias()` of names it cannot read is not read, nor a declaration that cannot run, and an alias
  answers as its original under either name, an alias added or removed in another file re-analysing the files
  resolving either name); an
  open project's code is otherwise read as written, a subclass in other code overriding a helper, redeclaring a constant
  or declaring a component factory assumed not to change which components exist (a practical assumption), and a class
  reads only the components it or its parents define: a name only a subclass adds (its factory or an add in its own
  body) certainly does not exist on a concrete class and may not exist on an abstract one, a vendor one too (the tip
  suggesting to type the value as the subclass declaring it); a component or form field a subclass's factory, constructor or
  helper override leaves out is possibly missing in either project type, and in a closed project one only a subclass
  adds possibly exists (the finding naming the subclass); an abstract factory's child exists, its children are what
  every concrete subclass adds (closed) or what the declared class itself defines (open)
- Latte and components: a template's reads of its renderer's children (`$control['x']`, `$presenter['x']`,
  `getComponent('x')`, `{control x}`) are typed and judged per class rendering the template or one including it, so a
  subclass's factory override or a factory only some renderers declare is seen (in an open project a renderer
  extending another renderer of the template is read as that class, as the class's own code reads it: the template
  of an abstract or non-final control is what the control declares, not what its scanned subclasses give), while a
  read through a form keeps the Forms shape's type; a name no renderer holds is
  `orisai.nette.component.noSuchComponent`, one some renderers lack `possiblyNoSuchComponent`, the tip naming first
  the renderers lacking it and how many hold it, then what may add it to them, reported once however many contexts
  the template is analysed in
- Components: a read of a child no path holds (`$this['x']`, `getComponent('x')`) on a presenter or control is
  reported from the component tree — certain where the method creates the container, possible where the child is
  held on some paths only or the container may hold children the analysis does not name (a later method, a subclass,
  a dynamic name; a name held in a local every write of which is a literal, or a loop variable over an array known
  item by item, is known), certain on a class no first-party code can add the child to (every add, handing and subclass
  factory of the project indexed, counted only where its receiver or the value handed may be of the class by its
  type and a written value may be a component, a constructor's parameter being what the calls of the constructor pass, named in the tip where one may;
  a value handed counting with what it holds — the items of an array, the elements and properties written into a local —
  and a callable PHP's functions call, `call_user_func()` and the array functions among them, taking what they pass it,
  data in arrays opening nothing;
  in a closed project a subclass overriding `getComponent()` or `offsetGet()` may give any name; a read from a component
  such a subclass may give may not exist either; such a read of a class
  itself overriding `offsetGet()`, or inheriting an override, or from a component such an override gives, in PHP, in a
  template and by a form macro, is reported as not checked, `orisai.nette.component.childReadOpaque`; the component has
  the class the override declares where that is another than the factory's; a child of
  `Nette\Application\UI\Multiplier` read by a literal name exists, unless the factory may return null, and what is read
  below it is judged by what the factory builds, a form's fields included),
  guarded by `isset()`, `offsetExists()`, a
  checked `getComponent('x', false)` and, where it may exist, a `try` (`{try}` in a template) catching what a missing
  component throws (`Nette\InvalidArgumentException` or a supertype), and proven by an earlier read of it on every path
  to the read, in PHP and by tags and reads of a template, as the read returns the component or throws, so one that
  may not exist is reported at the first read only; and an `isset()` whose answer the tree proves (always with a factory, never on a
  container the method creates or on a class nothing adds the child to); the right operand of `$c['x'] ?? …` and a
  `$c['x'] === null` arm do not run where the container holds the child, as a component container's read never gives
  null; a read or an `isset()` of a local, `$this` or a child of either in an arm the component trace proves no path
  enters (every path it handed the condition refused it: an if's, elseif's or else's arm, the rest after an early return
  or `assert()`, a ternary's or match's arm, the right operand of `&&` and `||`) is not reported, a finding not resting
  on the trace (an invalid name) is; the existence
  findings of forms share the identifiers (`orisai.nette.component.noSuchComponent`,
  `orisai.nette.component.possiblyNoSuchComponent`, `orisai.nette.component.constantExistenceCheck`,
  `orisai.nette.component.shapeInvalidComponentName`)
- Components: what first-party code may add to a component is judged at the end of the run, over the facts of every
  analysed file typed by PHPStan (the others' from their syntax), so an add appearing elsewhere does not re-analyse
  the reading file; an untyped value outside component context is no container, an untyped property only where a
  write of the code allowed to write it gives it a component (a public property, a protected one of a class that is not
  final and a write the analysis cannot judge count), an element of an array parameter whose PHPDoc names objects
  (`array<IContainer>`, a recursive type) by that type, an untyped parameter of a method or a function where an
  analysed call gives it a component (or its elements a collection of them; an override, an interface's implementation
  and a setter written to an untyped property included, the tip naming the call's file; a parameter passed on to
  another untyped one, or to a constructor, makes any child of the component it is given possible) and otherwise only where its
  method shows a component (creates one, calls a method returning one, another parameter or the return, the return
  only where it may give a component other than `$this`; a dynamic call shows none, a variable a closure
  captures by value is what the creating method's variable is), a value
  reading itself through element reads (`$values = $values['filter']`) keeps its other origins, a value
  or a vendor parameter declared `mixed` is data and takes or holds none, and so are nette's data getters (`getValue()`,
  `getValues()`, `getHttpData()`, `Html` and HTTP request getters, `getParameter()`), a child read is never a presenter (nor a call on it returning `$this`, nullsafe included, unless a first-party
  subclass overrides the method to return something else), a child of a form, the parent of a form control and
  what `lookup()` of a form container class finds never an application control, a
  call on an untyped receiver
  counts only where the class has the method, a call runs what the class PHPStan types its receiver as declares (a static call on a class an expression names,
  an object or a `class-string`, included),
  reading a property or describing an object through reflection adds nothing, and nor do nette/* magic methods,
  the library's own runtime models and code of a package that does not depend on nette/component-model; judged by
  instance on a run of every file: a read of a child of a factory's child (`$this['grid']['x']`) counts what may be
  added to that child later (through `$this['grid']` in another method, the child's own methods, a helper it is
  handed), not what is added to another instance of its class, and in a project a method nothing calls adds nothing
  (a method a DI configuration may call counts as called: what the compiled containers call with `dic.containerLoader`,
  every identifier of a `.neon` file under the analysed and first-party paths without it); in the component tree too a
  `foreach` over a few literal items adds each for certain; a call of a method the receiver's type does not declare
  (nor `__call()`), such as `$form[$name]->setItems($items)` on the `IComponent` a computed name reads, runs the methods
  of that name the subtypes of the type and the traits outside first-party code declare, found in the files the
  Composer autoloaders load (a final class has none), and `func_get_args()`/`func_get_arg()` hold a function's
  parameters and, beyond them, what its callers pass, judged as an untyped parameter
- Components: a direct call of a `createComponent<Name>()` factory, which creates a component its container does not
  hold while a read of the component creates another one, is reported (`orisai.nette.component.directFactoryCall`);
  the attachment trace keeps the object such a call returns apart from the one a later read creates
- Components: `$c['x']`, `getComponent()` and `offsetGet()` typed by the classes the factories and constructors really
  create, traced into the bodies they call (an override in the asking subclass, every return of a factory, the
  concrete replicator, the children a generated factory's or a builder's form gets in the factory; a factory returning
  forms of different classes is their union with the joined fields; `getComponent('x', false)` is null only where
  the child may be missing, by the tree or the form's shape), with or without
  Forms, and nette/forms' factories (`addText()` … `addContainer()`, `addProtection()`) read from a tested model, so the
  later fields of a large form keep their class; the type a read had before is only narrowed; a read by a computed
  name (`$c[$name]`, `getComponent($name)`) is the component model's `IComponent` (`IComponent|null` without
  `$throw`), on forms too, and a form value read by a computed name is `mixed` — shapes are treated as closed, and a
  computed name may read a component another package added; PHPStan gets the
  classes, the value of a control and the form and values of a handler as the type of the read, whose native type stays
  the declared one
- Latte: a `createComponent<Name>()` factory runs where the presenter or control reads the component (`$this['grid']`,
  `getComponent()`), once per path, and in the signal step, so the template variables and filters it sets are defined
  on the paths reading the component before the render
- Components: a lazy read runs the component's factory in the attachment check too: the child it returns is attached,
  and a control read lazily stays detached when its factory attaches nothing, which is reported as certain; a child
  removed by `unset($c['x'])` or `removeComponent($c['x'])` is detached, and a `foreach` over `getComponents()` yields
  the children the container holds
- Latte: a handler another class appends to a component's event (`$grid->onReload[] = …` in a presenter's
  `createComponent*()`, `$this['grid']->onAfterSuccess[] = [$this, 'refresh']`) runs where the component fires the
  event, as a possible arm, so a template variable it assigns is possibly, not certainly, undefined
- Latte: `.latte` files compiled with the installed Latte and analysed like PHP, PHPStan's own rules included, with
  errors on the template's lines (`latte.enabled`); compile errors (compiled code the analysed PHP version does not
  parse among them, e.g. `|>` below PHP 8.5, without hiding the other templates' findings), unknown tags, deprecations
  and `$this` access to the compiled class reported; messages name what the template writes (`File has parameter $x …`,
  `Block row has parameter $item …`, `Variable $x …`, `Parameter #1 $name of {input} expects …`, `… of n:class …`,
  `… of |truncate …`, numbered as the template writes the arguments, the filtered value being #1) instead of the compiled class, its methods and the helpers it calls, so baseline entries naming
  `LatteTpl_*`, `Runtime\Helpers` or `Latte\Essential\Filters` no longer match: regenerate them
- Latte: `{templateType}`, `{varType}`, `{parameters}` and typed `{define}` declarations type a template, with checks
  of their consistency (`latte.templateTypeRequired`, `latte.allowNarrowingOverride`,
  `latte.reportWrongPhpDocTypeInVarType`, `latte.reportAnyTypeWideningInVarType`); the main body of a template
  declaring `{parameters}`, and a layout it extends, see only the parameters, as Latte extracts nothing else, its blocks
  every variable it is given (only the parameters under its own `{layout}`, possibly under a presenter's layout)
- Latte: `{include}`, `{extends}`, `{layout}`, `{import}` and `{embed}` pass types between templates, `$control` and
  `$presenter` included, and are checked against what the target declares (`{include block from 'file'}` against the
  file's declarations and the block's parameters, the block looked up in the file), a target outside the analysed paths
  (a shared layout, a vendor template) read for its declarations, its blocks and the analysed templates it includes
  only; missing files and blocks, targets `excludePaths` exclude, cycles and dynamic targets reported
  (`latte.includeIsolation`); an unpacked argument (`...$args`, `(expand) $args`, `...['a' => 1]`) provides the keys its
  array shape proves and a key expression (`'a' => …`, `$k => …`, `($k = 'a') => …`) the constant string its type proves
  (a literal array or string, an assignment or a ternary of them typed as written, a method call `...$control->args()`,
  `...Helpers::args()` by its declared return, a PHP function call or an array union on literals and variables
  `...array_merge($a, $b)`, `...['a' => 1] + $rest` as PHPStan types it), in Latte's order (a later item overrides an
  earlier one), and anything else they may provide leaves a declared variable possibly missing
  (`orisai.nette.latte.includePossiblyMissingVariable`) and the target's other variables possibly undefined; a block's
  parameters take such arguments by position and name as Latte binds them, and PHPStan checks a block call on the
  include's line; a template several sites include is analysed once with the union of what they pass, a literal by its
  value, and a variable it reads which a site does not pass is possibly undefined in it and reported at that site
  (`orisai.nette.latte.includeMissingVariable`), unless the template declares it
- Latte: call-site narrowing of included templates with a committed store (`latte.narrowing.*`); a run rewriting
  the store reports `orisai.nette.latte.narrowingStoreChanged`, its tip bounding the runs left by the longest include
  chain below a changed template
- Latte: filters, functions, tags and providers checked against their real signatures, read from your engine
  (`latte.engineLoader`, Latte 3 extensions harvested, filter loaders asked), from `{templateType}` customs and from
  render-time registrations; names spelled in another case and names only possibly defined have their own
  identifiers
- Latte: `{sandbox}` on Latte 2 from 2.11.8, which always throws when rendered, is `orisai.nette.latte.disabledSandbox`
- Latte: discovery linking templates to the presenters and controls rendering them, with the layouts `setLayout()` sets
  and nette/application 3.2's templates next to the presenter (`latte.discovery.*`, formulas for
  your own conventions, the configured `paths` being your code): template factory variables provided as the class the
  factory creates declares them (the renderer's, Nette's `<Name>Template`, else the factory's own, Nette's
  `DefaultTemplate` without `latte.templateFactoryContainerLoader`), one the factory may not set (a control's
  `$presenter`, `$user`, `$baseUrl` and `$basePath` where no container read proves them wired) null with
  nette/application 3.1 and possibly undefined from 3.2, with the reason, and `#[TemplateVariable]` properties provided,
  template class pairing, missing and orphan templates (an orphan only with what holds however it is rendered: the
  orphan finding, with the uncalled method rendering it, syntax, unknown tags and includes, and what its own
  declarations type), a template an include with a computed target
  may name (`{include "_field.$type.latte"}`) checked against the including template's renderers with possible findings, and unavailable providers reported, and `setView()` and `changeAction()` naming a view or an action that does not exist
- Latte: a variable a template assigns before the place of a `{block}` or of an `{include block}` is defined in the
  block, one assigned on some ways to it only possibly undefined
- Latte: template variables and files a presenter sets up only on paths that redirect or send another response
  reported where they are written
- Latte: template variables, files, filters, functions and tags a renderer assigns or registers in PHP are traced
  along its render paths (a variable passed to a render of a file the analysis cannot read or to a call a template
  locator cannot locate, both `orisai.nette.latte.fileDiscoveryOpaque`, or written on the template of an object of no
  known class is possibly defined in any template) — the presenter lifecycle (`#[Requires(actions)]` included), terminators, `earlyTerminatingMethodCalls`, conditions on the
  action, traits, called functions, procedural scripts, renders through an engine of its own, templates sent in a response or cast to a string, templates and renderers
  followed as values through locals, references, by-reference parameters, returns and the objects created with them, closures, first-class callables,
  callable arrays and invokable objects run where they are invoked (`call_user_func()` too), handed over or fired as
  an event, property hooks where the property is accessed, SmartObject magic properties through their getters and setters, pipes as the calls they make, generators where they are
  iterated — and what only some
  paths provide is reported as possibly undefined or unknown; vendor code a renderer runs or hands its template to is
  followed without configuration, and a template handed to code the analysis does not read — an `include`, `eval()`, `extract()` or a
  variable variable reaching it included — is possibly changed; the variables are typed by PHPStan's own inference of the assigning
  method, with exact literal types, a callable array staying callable, and types joined from several renders, include
  sites and block calls as one normalised union; a template write in a callback appended to another object's event (a
  grid's `onReload[]` in its factory) is a maybe in the signal, and runs where the object fires the event when the
  trace sees both, with the fired arguments; event handlers a DI container setup appends
  (`'$onStartup[]' = [@handler, method]`, also in a generated factory, on a service a factory call or a lazy ghost
  creates, a handler spanning several lines) run where the created object fires the event;
  a template a renderer stores into its own `$template` property (a constructor creating it through the template
  factory) is its own template, with what was registered on it before the store, its file and where it was created
  (a later `setFile()` on the own template replacing the file, a store on some paths bringing it on those paths only, a
  local holding the stored object writing to the own template from there on), and an object stored there the
  analysis does not follow replaces it with one whose variables are not known; what any public method of a renderer
  that is neither a presenter nor a control registers (a static method on an object of the class it creates too) is
  possibly there when another one renders, as an outside caller may run them in any order; a template created by a
  template factory a parameter, a local, a static locator, an array item or a nullsafe call holds is followed as one
  a property holds, and a template whose creation the analysis cannot tell (an untyped locator, a template parameter)
  has its variables open instead of being an orphan with every variable undefined; a template a method receives in a
  parameter is, in a closed project or for a private method, what the calls of the method pass (a variable one caller
  assigns and another does not possibly undefined, naming the latter; one no caller assigns undefined) where every call
  that may enter it is a direct one the analysis follows (a same-named call on a receiver of an unrelated class, or in
  a method nothing reachable calls, is none), through any number of methods whose
  `@orisai-nette-latte-generic-render $parameter` says they render or pass on what their callers pass; in an open
  project such a method's template keeps its findings and each call passing it a template reports at the call the
  variables the template reads that it does not assign (`orisai.nette.latte.callerUndefinedVariable`,
  `orisai.nette.latte.callerPossiblyUndefinedVariable`), and a tag naming no template parameter the method renders or
  passes on is `orisai.nette.latte.genericRender`; a class taking a template parameter is analysed wherever it is
  declared (before, only in a file creating a template or a Latte engine); in a closed project, and for a private
  method in any, a method the framework does not call that the Latte domain ran on its own (a public method of a class
  without a lifecycle, a method of a presenter or a control no lifecycle path calls) renders only where a call may
  enter it, counted as shipmonk/dead-code-detector counts calls (on the class, a subclass, an ancestor or interface it
  implements, an object of no known class, by a built name, a string, a template; not on an unrelated class, the
  receiver typed as PHPStan types it, `@var`, `@param`, `@return` and `@property` included, and not from a method
  nothing reachable calls; a method `@api` marks, on itself, its class or an ancestor or interface
  declaring it, stays a way in), so a template only such a method renders is an orphan
- Latte: a typed template class is a contract: its properties, the template factory's (`$presenter`, `$control`,
  `$user`, …) included, are variables of the templates their class is paired with, typed as `{templateType}` types
  them, whether or not a render assigns them (read, like a `{templateType}` class, through PHPStan's reflection: a
  class no autoloader loads is read too, with PHPStan's types), and they are judged by the render paths of their renderers (with `checkUninitializedProperties: true`): a property every
  render assigns is initialised for PHPStan, and one a render does not assign is reported where the template is
  rendered — the `->render()`/`->renderToString()` call, a presenter's `render<View>()` or `action<View>()` method, else
  the class — a presenter's template judged by the class Nette creates for the request's action (`<Base><Action>Template`
  where it exists, else `<Base>Template`; the view plays no part) — also for a template created at a call site (`$templateFactory->createTemplate($this, X::class)`,
  `$this->createTemplate(X::class)`, `new X($latte)`, which gets nothing from the factory), judged at the render call
  of that object, as
  `orisai.nette.latte.templatePropertyUninitialized` / `orisai.nette.latte.templatePropertyPossiblyUninitialized`
  instead of PHPStan's `property.uninitialized`; test code (unless `component.adds.fromTests` counts it) and files only
  reading a template's properties leave no template class to PHPStan; a control's `$presenter` is initialised where
  every creation of the control is a component factory of a presenter or an attached control (or an `addComponent()`
  of one, a `render()` after it in the same body included where the variable holds the attached object on every path;
  selecting children by class, `getComponents(false, X::class)`, creates none), uninitialised at a render of a `new`
  object of the control no path attached before it, uninitialised on every render path where every render of the
  control is such a render, no object of it is attached anywhere and the container (`latte.templateFactoryContainerLoader`)
  gives none, and possibly uninitialised where first-party code renders the control outside one otherwise; a
  property a shared base template class declares is judged for each concrete template class extending it, and PHPStan's
  report on the base class is replaced only when every concrete class is answered; where a template class stays with
  PHPStan's `property.uninitialized` because the analysis cannot follow a template object (a creation with a
  non-constant class, a template stored or passed to code it does not read, a presenter's per-action template
  classes where something may change the action before the template is created), a note `orisai.nette.latte.templatePropertiesNotFollowed` stands at that site; a value the template factory assigns that the property's type rejects is reported as
  `orisai.nette.latte.templatePropertyFactoryTypeError` on nette/application before 3.2.7 (it throws a `TypeError`) and
  is skipped since (the property must then be assigned like any other)
- Latte: `OriPhpstan\Nette\Latte\Locator\TemplateLocator` services telling the tracer which template a library call
  renders, with a missing located file reported, the variables the library adds typed and defined whatever the call
  passes, the parameters later calls on the returned object add, and a failing locator reported with its message
- Latte: debugging functions `dumpLatteIncluders()`, `dumpLatteVarOrigin()`, `dumpLatteCustoms()`,
  `dumpLatteRenderFacts()`, `dumpLattePairing()`, `dumpLatteDiscovery()`
- Latte: fixes of any rule aimed at template code are dropped, and variables Latte binds by itself are hidden from
  PHPStan's unused-variable rules
- Bridges: `{form}` types `$form` with its shape and `{input}`, `{label}`, `n:name` and `{formContainer}` their
  control; unknown controls and forms, containers used as controls and the reverse (each typed as an error exactly
  where reported, so PHPStan adds nothing beside the finding), and labels of label-less controls
  reported, also inside a replicator row (`{formContainer rows-{$id}}` … `{input name}`, `{input rows-{$id}-name}`,
  `{input "rows-{$id}-name"}`, `n:name="rows-{$id}-name"`, `{formContainer rows}{formContainer $id}`, nested
  replicators and, on Latte 2, `rows-$id`) and for the literal part of a dynamic name (`{formContainer rowsX-{$id}}`:
  `Control 'rowsX.*' does not exist on form 'form' (…).`); a dynamic part of a name is a row when PHPStan proves it an
  int or a string with no constant value, as a key of `getContainers()` is; a literal name under a replicator follows
  the replicator row rule (`{input rows-add}` is the replicator's own child, `{formContainer rows-0}` and any other name
  the closed own children lack a row, and a row named by a typo of an own child says so and names the child, a
  decimal name too); a
  component handed to a form macro as a value (`{input $row['name']}`, `{formContainer $row}`, `{label
  $row['remove'] /}`) is checked by its type (`containerAsControl`, `controlAsContainer`, `labellessControl`), never
  for its existence, also on a form first-party code outside its builder adds to; a form the trace proves empty
  (`return new AppForm();`, a constructor adding nothing) is checked like any other; a control no resolved form is
  known to hold, where a form is open (a subclass elsewhere, an unread call, a computed name), a linked renderer
  resolves no form, or one form holds it while another lacks it, possibly
  (`orisai.nette.component.possiblyNoSuchComponent`), as is one the form's factory adds on some paths only, unless the
  template checks the control itself (`{ifset $form['x']}`, `n:ifset`, `isset()`, `instanceof`) or a container every
  form fills with it, or has read it by a tag or an expression before — the tip names the methods whose container has the child and tells a condition that reads the
  same as the one around the add —, and the three type checks proven on some of the forms only
  possibly too (`possiblyContainerAsControl`, `possiblyControlAsContainer`, `possiblyLabellessControl`), the tip naming
  the forms it exists on, those it is missing on and the reasons each open form is open; a nested name is judged like
  PHPStan's nested offset on an array shape: inside a container only some paths attach as inside any other, and inside
  a `{formContainer}` the form lacks not at all (`{formContainer missing}{input name}` reports `missing` once); the tags
  of an included template, a layout or a block are judged by the forms open where it is rendered; names not judged, as
  their form or container is not known, are `orisai.nette.latteForms.formOpaque`; a form given by a value
  (`{form $form}`) is checked where the type of the value carries its controls, as of a form the renderer assigns to the
  template, passes to `render()` or keeps in a property of its template class; a `{form x}` naming a component no
  renderer holds is `orisai.nette.component.noSuchComponent`, or possibly so; a `{form x}` naming a component that is no form on
  some of the renderers only is possibly no form (`orisai.nette.latteForms.possiblyUnknownForm`), unless the template
  checks it by `instanceof`; where only a subclass of a renderer overrides `offsetGet()`, the findings are the possible
  ones, the tip naming the subclass

- Tracing: models replacing the trace of method bodies (`OriPhpstan\Trace\Model\BodyModels`, services
  tagged `orisai.trace.bodyModels`, `FileBodyModels` for a map in the configuration), for vendor and custom
  extensions the trace would follow at a cost; the library models Kdyby's replicator (its attach chain included) and
  the constructor of nette/forms controls through them; `orisai.trace.traceModelledBodies` traces the bodies
  in full to compare; a model
  stands in for the body it replaces (a model of your method is your code, the replaced body no longer counts) and
  states what is uncertain with `maybe()`, `anyName()` and `unread()` of `OriPhpstan\Trace\Model`; an add
  method tagged `@orisai-nette-form-adds` or `@orisai-nette-form-replicator` (or returning a tagged replicator class) is
  read as its tag says
- Tracing: the build before the analysis computes the Latte facts of a first run in forked workers
  (as many as PHPStan's parallel analysis takes, `parallel.maximumNumberOfProcesses`), and where PHP cannot fork, in
  subprocesses booting the main process's container, the paths of its command line included
  (`OriPhpstan\Trace\Support\SpawnedRunner`, for at least 128 units found without a walk or 32 walked per
  subprocess)
- Tracing: what an `include` reaches of the including scope comes from services tagged
  `orisai.trace.includeResolver` (`OriPhpstan\Trace\Includes\IncludeResolver`): an include whose
  answer names neither a local nor `$this` leaves the forms, component trees and templates they hold closed; without
  an answer it opens them, as before
- PHPStan's editor mode (`--tmp-file`, `--instead-of`): an unsaved PHP file or template is analysed with everything
  reading it, reported under the project's paths, and changes no store a later run reads; the call-site narrowing store
  is compared, not written

### Internal

- A class, function or constant that appears where analysed code, or a declaration it uses, named it gives the findings of a
  first run; so does a constant whose value is read through another class
- A constant or a property default naming a class that does not exist no longer ends the analysis
- Latte: the kept types of a body stay valid when only a body or a comment changed in a file they depend on,
  the kept render facts of a class or script when only comments or blank lines changed in a file they do not name a line of
- Every area asks the tracing core's `VendorBoundary` whether a file is first-party
- Performance: work repeated per expression, statement or method is done once and only where it can matter: the places of
  a file's bodies, the variables a body writes, the properties a statement reads, the calls of a file, the bodies
  appending event handlers and the template surface of a class are read once; methods are selected by name, declaring
  class or file before PHPStan's reflection wraps them; equal component trees and callables are joined as they are;
  recorded dependencies are joined as whole sets; variables no form can be in are not looked up. A method writing into a
  form from outside its builder is traced once per run for every form it may write into, whichever process asks first;
  the container loader file runs once per process and a compiled container is parsed once per content. What a file does
  with templates is read by the forked workers and stored per content; the classes linking in a template, the files
  mentioning a name and the classes declared in methods are found once; one node visitor sets every mark of the
  component rules; a body is traced for a parent accessor only where the types say it may throw. What a method writes
  into a form is asked apart from the forms it reads on the way, so two forms writing into each other have answers every
  process can reuse, traced as if nothing else were asked, and the build's workers settle those answers before the
  templates needing them; an abstract form's answer joins the stored answers of its subclasses; the read-ahead parses a
  file once, in batches of files; the renderers of typed templates are read in workers; the forms of component
  factories are traced by the build's workers. Findings are the same, except
  that a form whose items are read from the form itself has one type whichever process asks first, however it is asked
  and whatever part of its answers is stored already;
  `AnalysisBench` counts 2–8 % fewer instructions, `FormShapeBench` 6–9 %, `RenderWalkBench` 10–62 %,
  `SharedStoreBench` 48 %
- Benchmarks: `make bench-native` compares checkouts or commits in seconds by the processor's own instruction counter;
  `RenderWalkBench` parses with the shared parser, as an analysis does
- Tests: `make tests` runs every process with its temporary files in the directory of the run, removed at its end, an
  OPcache file cache shared across the run and, where PHPStan ships it, the turbo extension loaded by ini instead of
  PHPStan's restart, and keeps the PHPStan test containers from run to run (`tools/tests/run.php`); a failed run keeps
  its complete output in `var/tests/failed`; tests create their temporary paths through `Toolkit\TempDirectory`,
  removed when the process ends
- Forms: `DependencyRecorder::track()` hands a dependency to PHPStan once per context of its `ValueDependencyCollector`
  and side of the walk (inside it, or outside it for the scope's file), as a repeat records nothing new, decoding each
  key once per process; `record()` and the other writers write the innermost frame only, which `endFrame()` merges
  into the frame around it, so the cost no longer grows with the depth; the dependencies each file ends with are the
  same, 156,749 keys handed over instead of 4.12 M on the benchmark
- Latte: a template's dependency edges name its neighbours by `LatteEdge_*` classes, which `LatteTemplateSourceLocator`
  declares in the neighbour's file without compiling it, so a process compiles the templates it analyses, not their
  neighbours as well
- Forms: the registration facts of a file are read off one walk of each function body (`Forms\Graph\FunctionNodes`) and
  one walk of the file, instead of a walk per recognition and per closure
- Tests: the tests pinning template property findings switch off shipmonk/dead-code-detector 1.5's Latte usage
  provider (`Toolkit\DetectorLatteProvider`), so those findings come from the library's provider alone
- Tests: every form macro naming what a form lacks, in `{form}` and `<form n:name>`, is pinned on every Latte profile
  in both project types for a concrete and a non-final control, a presenter, a factory class's form, a bare
  `Nette\Application\UI\Form` and abstract controls of each family (`FormMacroVerdictMatrixSpawnTest`)
- Forms: the read point (`ReadPoint`), the event locator and the visible adds ask the tracing core's variable effects
  instead of walking the syntax (`SyntaxMemo` removed; the statements holding a read are the core's `Facts\Structure`,
  so a read in a method of an anonymous class is no longer proved by an add before the statement creating the class,
  and a read in a closure of a constant expression, PHP 8.5, by the adds before it in that closure); an add proves a later read only while the variable holds the
  same form: a variable bound by reference, a `foreach`, destructuring, `catch`, include or `extract()` between ends the
  proof, a property store, a write in another closure's body and `unset()` of another variable do not; a variable
  passed by reference to a call that may write it ends it too, as the scope tier of the tracing core's whole-body pass
  of the body says (`Forms\Rule\Effects\ScopedBodies`: a by-value argument or another variable passed by reference
  does not; a trait's method answers at the scope tier of the class using it, `ScopeFacts::inContext()`; where the
  body has no scope tier, a trait's method read without its class or a file's top level, any variable argument may)
- Component and forms: a pending read carries what PHPStan reports next on its `IComponent` type
  (`ReadFollowUpNodeVisitor`, a rich-parser visitor; the pending entries of `PendingExistenceCollector` and
  `FormPendingExistenceCollector` gain the follow-up), named in the tip of a certain `noSuchComponent`; the component
  rule's certain read names it too; `Forms\Rule\FormReadJudge` decides a read of a form child once, for
  `FormShapeUnknownAccessRule`'s findings and for `FormAccessExpressionTypeResolver`'s `ErrorType` of a certain read
  (`ContainerModel::provenAbsent()` and the projector's `ErrorType` of an offset read are gone)
- Robustness against PHPStan's recursive types (phpstan-src#7257, adopted nowhere): the `{varType}` widening check
  without `reportAnyTypeWideningInVarType` stops descending into iterable values at depth 8; a type description a
  template, an include or the edge scope captures is kept only where it reads back as a supertype of the described
  type (`ScopeValueTyper::describe()`/`readsBack()`, `TypeDescriptionUnion`; `LatteEdgeScopeCollector` drops a
  description with an internal marker or one not reading back; `ScopeValueTyper` cache format 7); `__recursive` and
  `__recursion` are keywords, not classes, where a type is qualified for a template; the form types and the container
  value extension compare and hash by the cache description; a compound type of no object has no class for the component
  adds; a smoke test of recursive aliases through every entry point runs once PHPStan ships the feature
- Components: `Component\Model\EventSenders` answers at which argument positions an event passes the object it is
  fired on, read from the firing code (`$this->onFoo(…)`, `Arrays::invoke($this->onFoo, …)`) and a table of the events
  nette/forms dispatches by parameter types; `Component\Tree\HandlerSenders` maps a handler's parameter to a path from
  `$this`; the forms trace starts a handler of the call graph with its sender parameters bound
  (`TracedFormShapes::handlerSeeds()`), and a handler on several objects joins them instead of merging; the builder's
  trace fires a stored handler with the arguments `EventSenders` decides for it (`Tracing\Compose\HandlerArguments`,
  a per-handler argument list of Composer's event dispatch; `TracedFormShapes::FORMAT_VERSION` 28); a button's
  `onClick` gives a parameter of a type the form is an instance of the button's form, checked before the button, and on
  nette/forms 3.3 resolves the first two parameters (`EventSenders::formPositionsFor()`), which the builder's trace
  hands the nearest form holding the button
- Forms: a form asked for while an answer it is part of is computed (forms whose traces read each other) is an open,
  empty form with the reason `cycle` (`UnknownReason::CYCLE`) instead of no form; `AnswerOrderSpawnTest` runs one
  project in one process and on workers, in both file orders, and a warm run after each
- Forms: answers computed while a question asked itself again, and the members of a cycle of forms, are stored
  (a cycle with the files of all its members), so a cold or warm run with the store kept traces none of them again
- Forms: the Latte pairing reads the traced form of a component whether it is open or closed; the trace answers an
  open form where a factory returns a value of unknown origin, reads Kdyby's `setFactory()`, a string written to a
  nullable text control back non-empty and the declared class of an object of unknown origin a write adds; a
  first-party method tagged `@orisai-nette-form-adds` is traced through its body, the child added under a tagged
  parameter taking the tag's class and the body's modifiers; the trace answers a component that is no form with its
  class (open), a path through one with that class's answer, and omits `Form::addProtection()`'s token from the values;
  a shape lists the names only code outside the builder adds by a hand-over or an element write
  (`FormShape::getOutsideNames()`)
- Tracing: `TraceHooks::replaces()` answers a first-party method in place of its body (the forms domain for a
  method returning an `@orisai-nette-form-replicator` only); a model's frame keeps the
  standing of the body it replaces (`Frame::getStandingFile()`); the add index reads a first-party class's model
  instead of the bodies it replaces (`Component\Adds\ReplacedBodies`)
- Components: the workers send which methods of their classes only a visible call can enter, the method names each
  file calls or names and the instances its calls hand, for the end-of-run judgement of outside adds by instance;
  an `add*()` call is a fact of its own (`ComponentAdd::FORMS_ADD`, counted only for a form container), and an
  instance the trace created with `new` is judged without the reasons of subclasses (`ChildAnswer::isCreated()`)
- A name that is not valid UTF-8 reaches PHPStan's main process whole: collected data and the keys of the value
  dependencies pass `Support\SentText`, and the findings of the end of the run are printable (`CollectedDataTest`)
- Forms: the reads of a form instance open only for outside mutations are pending entries judged at the end of the
  run (`Forms\Rule\FormExistencePendingJudgement`), and so is a template's form macro naming a control absent from such
  a form (`LatteForms\PendingFormMacroRule`, `FormMacroPendingJudgement`), so the Latte forms rule PHPStan runs on
  every run judges no adds; the forms stores are salted by the component adds and tree areas; the add index names a
  modelled class as the model's source spells it, not by a lower-cased lookup whose answer depended on what the
  process had reflected before (which made the first warm run judge the outside adds again)
- Tracing: a `foreach` over a few literal items, or over the items the component tree knows of a class constant or a
  local (`ComponentTreeModel::iteratedItems()`, the core's `TraceHooks::iteratedItems()`), is unrolled (the items bound
  to the loop's variables in the body's frame, `Frame::withBoundLocals()`)
- Tests: the profile `latte31-lowest` installs the lowest supported Latte 3.1; it, `latte2`, `latte2-nette32` and
  `latte30` run the suite `versions`, the tests depending on an installed version
- Tests: the render context tracer's work is pinned by the paths entering a body instead of CPU seconds

- Components: what the workers resolve of outside adds depends on which installed packages relate to the component
  model and on whether the file is test code, both tracked as values of each file, so a `composer update` or a
  `composer.json` changing them re-analyses the files they decide

- Components: the syntactic facts of outside adds keep at most 16 origins per value, which shrinks the cached
  facts of a file reassigning a value in a loop of calls (183 MB to 2.3 MB on the library's own sources), and follow
  a variable reading itself around its cycle once
- Components: a worker sends to the end-of-run judgement of outside adds only the facts of its file that may give a
  reason, resolved with the profiles of the classes they name, keeps what it extracts of a PHP file under its content
  hash, and a run analysing every file reads no syntactic index; a constructor's parameter is resolved from what the
  workers of the constructor's calls narrowed, a trait's `$this` from what the workers of the classes using it made of
  the fact, and a fact is judged by what its worker could tell before what it could not; the judgement is then set
  membership, typing no fact and reflecting no class, so it records no dependency on a class that PHPStan would
  evaluate (reflect, locate, parse) on every run to decide whether `reuseCollectedDataRuleErrors` may replay it, and a
  judgement that still has to reflect declares a value no two runs share before its first lookup; a parameter of
  `callable` or of a template type is described for it too (an invokable profile, the template's bound)
- Components: a container's pending profile is sent in every analysis of a file, not once per process, so a process
  analysing a file again (a test) judges it without reflection; a template read is reported once per analysis of its
  template, not once per process
- Support: the configuration salt of the library's caches leaves out a parameter `parametersNotInvalidatingCache` names
  at any depth, not only a top-level one, and of the loaded PHP extensions holds only the extension versions selecting
  PHPStan's stubs and the internal symbols missing from the stubs that the configured paths mention, so loading a
  profiler or a debugger no longer discards the library's stores; a respelling of the same declared `paths` or
  `orisai.trace.testPaths` (order, duplicates, a symlink) keeps the salt
- Components: the attachment domain reads nette/forms from the tested model (`Component\Model\FormFactories`) as the
  component tree does, entering no modelled body
- Forms: `FormShapeType` and `FormReplicatorType` describe themselves at PHPStan's cache level with their class and a
  digest of their shape, so carriers of different classes or shapes no longer share a cached `isSuperTypeOf()` answer
- Forms: form shapes are traced on the tracing core (`Forms\Tracing`, answered by `Forms\Shapes\FormShapes`, with
  `functionLocal()` for a local of a function) and every read takes the traced shape; the in-file walk, the indexed
  shapes and their selection are gone (`Forms\Analyzer`'s walk, `Forms\Graph`'s summaries, `IndexShapeResolver`,
  `FormFileIndex`, the store keys `prop:`/`file:`/`fm:`/`vm:`/`mp:`/`ctor:`/`bf:`); the read files are recorded as the
  answer's dependencies, the traced answers kept in the shape store with what they were read from
  (`FormShapeCache::rememberValidated()`); `FormReadNarrowingTest` guards that no finding downgrades an add the read's
  own code proves; per control
  and container the records of the modelled calls (`FieldRecord`), the Forms catalog's container factories
  (`NetteTracing\ComponentTree\ContainerFactories`) and the projection to `FormShape`; the tracing core offers a
  method without a body and an undeclared method to the hooks' model (`TraceHooks::undeclaredCall()`), lets a model
  construct the call's value, binds the parameters of a closure the driver runs and types receivers by their
  declarations (`Tracing\Dispatch\DeclaredClasses`); the component tree's hooks moved to `NetteTracing\ComponentTree`
  and follow static calls, receivers in locals and parameters and generated factories, let a container stored in an
  array or an unkept property out of sight, keep an unknown child apart through a join and read `offsetGet()` as a
  child read; the Forms salt covers the tracing; the trace answers a component with the adds the registration index
  records outside its builder (`TracedFormShapes::withOutsideAdds()`) and fires the events of the traced forms
  (`TracedFormShapes::fired()`); `Composer::invokeBound()` enters a method with parameters bound by position; the projection builds
  a `ScopedSubmitter` per traced scoped button (`HandlerEnds::ofHandlerOf()` judging a handler without a scope), an
  abstract owner's answer records the fingerprint of its subclass set (`Forms\Index\SubclassUniverse`, validated by
  `RegistrationIndex::currentFingerprint()`, reflecting only the declared classes that may derive from it), a callable parameter the body never writes runs certainly where it is
  invoked, and a method adding to the component from outside the builder is traced on the instance the builder's trace
  built; the tracing core keeps the items of an array literal by key in the bounded uses `Tracing\Compose\ArrayLocals`
  describes and types an expression through `Tracing\Compose\ExpressionTypes` (implemented by `ScopeValueTyper`), and
  `KdybyReplicatorModelTest` pins the replicator model against the real package; the tracing core lets an observer
  watch the paths reaching each statement and call and leaving a body (`Tracing\Compose\PathObserver`), which the
  reads of locals use (`FormShapes::local()`/`script()`, kept per body in the shape store), the parity compares every
  local the in-file walk types, the form parameters' classes and the button-handler forms too, the Latte pairing takes
  a closed traced form without the indexed walk, and `ValuesPropertyModelTest` pins `$values` on the real forms;
  `FormShapes` gained `property()` and `factoryMethod()` and `LocalAnswer` `isCreated()`, the parity compares the forms
  properties hold and the own children of container classes (`RootFormParityRule`, `OwnChildParityRule`), a property of
  the traced object holds what a statement assigns to it, an offset of an object a property holds is what the object
  answers (`Values::of()`), and PHPStan's `dumpType()`/`assertType()` functions run nothing on the trace
  (`Composer::ANALYSIS_ONLY_FUNCTIONS`)
- Latte: template values are typed by a per-body PHPStan scope pass (`ScopeValueTyper`, through the tracing core's
  scope walk, `Facts\ScopeWalks`, run by its `ScopePass`, which feeds the body's scope tier from the same walk and keeps
  it only for a pass no open question cut, a script's top level included, the body located by the core's
  `VariableEffects::declarationsAt()`; the PHPStan internals guarded by a test), kept per body under PHPStan's configuration salt, with PHPStan's dependencies of the pass and the
  values extensions declare in the facts' read set and envelope; `AssignedValueTyper` types only what the trace needs a
  class or a constant of, and a parameter its body reassigns is no longer typed as its declaration; joined type
  descriptions go through `TypeDescriptionUnion` (PHPStan's union of the parsed types), and `SignalWiring` runs a
  callback appended to an `on<Event>` list of any object but `$this` in the signal
- Latte: the views, view mutations and `setFile()` targets discovery uses are read off the traced lifecycle paths
  that run them, in the lifecycle step each runs in and within a statement in the order PHP runs it (a variable
  assigned or a file set before a render in the same statement is in its context, a variable assigned after is late, a
  file set in a part that may not run is unknown), instead of a class-wide phase classification; the signal wiring
  the trace runs comes from a per-body pass of the tracing core, and a view a `setView()` writes is reached from the
  path writing it rather than traced as an action of its own; the template class and the control `createTemplate()`
  is given are read off the methods the trace runs, and the render facts follow no call of their own; whether a view
  reaches the template file resolution for `orisai.nette.latte.templateMissing` is read off the paths that send its
  template, replacing the collector of always-terminating render methods; an abstract presenter no action names runs
  the path of an action nothing names as a concrete one does, and a path that redirects takes no part in the
  class-wide join of what the renderer registers; the discovery candidates are what each traced path sends (the
  `setFile()` site whose file a render renders), replacing the per-view winner of the latest proven write; render
  contexts record whether they render the renderer's own template (`RenderContextFact::isOwn()`, which the template
  properties are judged by; `PhpFactsCache::FORMAT_VERSION` 70)
- Components: the component tree is traced on the tracing core: the component model's operations and lazy read
  (`NetteTracing\ComponentTree`) answer a child path's classes, presence, open reasons and read files per class
  (`Component\Tree\ComponentChildren`), which `Component\Tree\ComponentReadTypeResolver` types reads from, with
  `Component\Type\ComponentTypeNarrowing` for an area's own carriers, `Component\Type\DynamicChildRead` for a read by a
  computed name (also asked by the Forms return type extension, whose union of the known children is gone) and `ComponentTreeValueExtension` for
  invalidation, narrowing the Forms answer, which stays the fallback; the token digest of a source moved
  to `Tracing\Support\SourceTokenDigest`; the core keeps the fields of objects a domain names
  (`TraceHooks::holdsFields()`) and runs the calls a model makes per path, with arguments and a result that becomes
  the call's value (`callsBack()`); the vendor facts of nette/component-model moved to `Component\Model`; nette/forms is
  a tested model of the tree (`Component\Model\FormFactories`, pinned on the installed sources and the real forms): a
  factory adds a control of its class and returns it, `Container::addComponent()` adds, every other method of the
  package changes no child and is not entered, but those running code they are handed and every method on an object
  of a class overriding one the package calls on itself, so a form factory no longer spends the vendor budget on
  nette/forms' bodies; `TraceHooks::models()` is handed the class of the object the method runs on
- Components: the appends of handlers to events of other objects are read ahead per project file and kept per content
  hash (`Component\Tracing\Events`, a `Tracing\Support\FirstPartyFileReader` and the second `NetteTracing\EventHandlerSource`);
  a handler of an event source runs with what the variables of its appending frame hold (`TraceHooks::eventHandlers()`);
  every `EventHandlerSource` answers a value of what it may answer (`handlersValue()`), which the facts of a class
  firing the event depend on through `NetteTracing\EventHandlerValues`, so an append appearing, going away or reaching
  another class in a file the facts did not read reaches a warm run; asked by class name, the value reflects and traces
  nothing for an unchanged project: the classes each append's object may be and the firing class's supertypes are kept
  across runs with the content hashes of the files they were resolved from and the classes found absent
  (`ResolvedAppendStore`, salted by `ComponentTracingCodeVersion` and the PHPStan configuration)
- Components: the component tree's answers are kept across runs and processes (`Component\Tracing\ChildAnswerStore`,
  per class and path, with the content hashes of every file the trace read and the classes it or a read first-party
  file named and found absent, salted as `ResolvedAppendStore`), so a run with the stores kept traces no tree and an
  edit traces again only the answers that read the file
- Latte: the rule decorators return a rule's empty result untouched, without asking the scope
- Components: the component tree's operations are `NetteTracing\ComponentTree\ComponentTreeModel`, which the tree, Latte
  and attachment domains run on the tree their states carry (`ComponentTreeHolder`); the Latte salt covers
  `src/Component/Model`; a `foreach` over an expression other than a property or an array literal asks the domain what
  it yields (`TraceHooks::iterated()`), and the per-class tree answer reads the path without throwing, so a name held
  on some paths only is `maybe`; a read no path holds goes on past its throw with a value the trace does not know, so
  the code after a reported read is traced as if it had succeeded; the attachment trace records what each read of a named child finds and runs the
  component model's operations as its model, a joined name held hop by hop included, and traces the method a scope
  is in (`AttachmentTracer::traceAt()`); `ExistenceCheckMarkingNodeVisitor`
  moved to `Component\Shape`; a tree answer reads the files of the class's ancestors and traits and those declaring a
  property or method whose declared type names a container on the path; the adds of
  first-party code are read ahead per project file and kept in one cache entry, each file's under its content hash
  (`Component\Adds`, a `Tracing\Support\FirstPartyFileReader`, which the pass now tells when every file was read,
  `finish()`), a judgement resolves them only as it reaches them and reflects only the first-party classes whose
  declarations may make them a subclass, a trait user or a holder of the factory it asks for (`DeclaredHierarchy`),
  and it is a value of `ComponentAddValues`; a value's origin follows the hops of one expression to its end and six
  assignments back, a static property is typed by its declaration, an increment is no object, a list whose second
  element cannot be a string no callable, nor is a destructuring target, a constructor's parameter is an origin of its
  own resolved through the constructor's calls in the facts, whose constructor calls are never dropped; a write whose
  value cannot be a component is no fact, a `new` keeps its classes for the judgement, `parent::addComponent()` adds to
  `$this`, a referenced variable may be set elsewhere, and `allReasons()` lists every reason uncapped
  (`ComponentAddIndex::FORMAT_VERSION` 6)
- Components and Latte: the component–Latte bridge (`LatteComponent`, its own config and phpat rules) types a
  template's read on each renderer class with the renderer variable narrowed to the class (the Forms shape reads a
  variable root), stands aside inside a form and for a renderer answering the component model's own `IComponent`,
  shares the narrowing of the component area's resolver (`Component\Type\ReadNarrowing`), is pinned against the
  types without it (`TemplateReadNarrowingSpawnTest`), reads the renderers' classes
  from `Latte\Includes\TemplateContext::getRenderers()`, its own and its includers', and judges existence through
  `Component\Tree\ChildExistence`, the class-level judgement the existence rule now shares; the joined reasons of
  several classes leave out those of the classes holding the child
- The newest checked release of every package the library models, per line, is recorded in
  `docs/internals/supported-versions.md` with the review procedure; the constraints allow every release from the lowest
  supported one to the end of the highest checked minor, and a check apart from the suite (`make tests-releases`) fails
  on a release newer than the newest checked one of its line, patch releases included
- Code coverage (`make coverage`, `tools/coverage/`) records every PHP process of the tests with pcov (or turbocov),
  spawned PHPStan processes, their workers and the core's `diagnose` subprocesses included; the weekly workflow
  `Coverage` merges it over the coverage profiles, uploads it to Coveralls and fails on uncovered code of `src/` that is
  neither marked `@codeCoverageIgnore` with its reason nor in the backlog of `tools/coverage/gaps.json`, which only
  shrinks ([testing.md](docs/internals/testing.md#coverage)), which CI checks on every push (`make coverage-shrink`);
  `make coverage-report` writes the clover and an HTML report
- `make text` checks comments and docs against mechanical text rules, with a baseline that only shrinks; CI runs it on
  every push ([text-rules.md](docs/internals/text-rules.md))
- The rules that filtered a broad node type (`Expr`, `Stmt`) for a few node classes register for those classes only
  (`MultipleNodeTypesRule`)
- The coordinator releases the parses and method summaries of Latte's pre-analysis discovery build between classes and
  once the build is over, so they no longer grow its memory with the project nor raise it for the rest of the run; whether
  a class renders is read off one pass over its file's methods instead of three; the build reads every first-party file
  once ahead of its walks, finding there the facts of what renders nothing and Forms' registration facts, so a fold of
  the registration index during the build no longer parses every file again, and the index is built there at the end
  of the pass, so a forked worker inherits it and a spawned one reads its fold from the store; validating the kept facts and the kept
  classes of event appends hashes each file once per run (`Tracing\Support\FileHashes`)
- A warm run no longer tokenises unchanged files: what a file's tokens say (the layout-free token digest the forms and
  component tree values compare, the class-likes it declares for the Latte discovery build, the names it mentions) is
  kept in `%tmpDir%/orisai-trace/token-facts` under the file's content hash (`Tracing\Support\TokenFactsStore`)
- Tracing: `Composer::record(?TraceRecorder)` attaches a recorder told of entered bodies, recursion cuts and the paths
  entering and leaving arms and loops, called only behind `if ($this->recorder !== null)`; only a dump attaches one;
  `dumpTrace()` is an analysis-only function (`Composer::ANALYSIS_ONLY_FUNCTIONS`), so a dump changes no other answer
  (`TraceDumpNeutralityTest`)
- Tracing: `Tracing\Support\ForkedRunner` runs jobs in forked workers taking the next job of a shared queue (results
  through files, a failed worker's jobs again in the main process, OPcache off, workers ending with SIGKILL to
  themselves); `LatteAnalysisCache` and `FormShapeCache` replace an entry with `rename()` under a temporary name
  carrying the process id, so two processes writing one entry at once no longer leave a `.tmp` file and, for a moment,
  no entry
- Forms: a builder reading the form many times (`addConditionOn($form['x'], …)` per control) resolves each distinct
  control record once per body (200 controls: 15.5 s → 4.5 s); a builder of many controls reading each other is
  analysed in time and store size linear in its controls where both were quadratic (800 such controls: a first run
  about 9 s instead of 15 s at low load, 1.4 GB instead of 2.1 GB, its stored body answer 14 MB instead of 652 MB, at
  200 controls 1.3 MB instead of 41 MB, and a cold run with the stores kept 1.9 s instead of 6 s): `ReadPoint` and
  `EventContextLocator` walk the syntax of a function, statement list and statement once and keep what they found on
  the parsed nodes (`Forms\Inference\SyntaxMemo`, an attribute of the list's first node, so it lives and goes with the
  file's AST; a list is recognised by its first and last node and its length): the writes of every variable, the
  removals, the variable assignments and returns, the statements' positions (a binary search finds the statement
  spanning a read where the list is in position order, a scan where an extension inserted statements out of order),
  the closures of a statement and the calls they are handed to, the closures of a file with the assignments and the
  rule calls taking them, where every read walked the whole function and the whole file (`VisibleAdds::innermostClosure()`
  the same; `ReadPointCostTest` counts the visited nodes, `SyntaxMemo::visited()`: at most 70 per control and linear
  between 100 and 200 controls); the shapes of a body answer's read positions keep equal slots as one instance
  (`Forms\Shape\SlotInterner`, applied where `TracedFormShapes::eachPositionAnswer()` keeps a new shape), so
  `serialize()` writes each slot once and the unserialised answer shares them again, where the k-th read position held
  the k slots added before it (`SlotInternerTest`; no format version changes); a first-class callable of an add call
  before a component read (`$form->addText(...)`) is no add, where `ReadPoint` failed php-parser's assertion with
  `zend.assertions=1`
- Forms: the answer to a question asked again while it is open, and an answer computed while an outer question was
  open, are kept only until the outermost question is answered and never reach a reader,
  so a first run with empty stores reports what a cold and a warm run report; questions asking each other are cut for
  each other whichever is asked first, the forms, component-tree and scope-pass stores share that bookkeeping
  (`Tracing\Support\OpenQuestions`), and a scope pass is kept and stored with the questions it consulted, used only
  where they are cut as they were (`TracedFormShapes::FORMAT_VERSION` 25, `ScopeValueTyper::FORMAT_VERSION` 4); every
  in-process memo of a value derived from such an answer keeps it by the same rule (`Tracing\Support\QuestionMemo`:
  for the process only when computed with nothing cut and not provisional, otherwise within one generation where its
  questions are cut as they were, taking it asks them again and a provisional one makes its asker provisional), a
  provisional answer computed with no question open is computed again at once instead of reaching its reader, a scope
  pass, a facts envelope, a resolved append or a component-tree answer is stored only when it is not provisional and
  nothing but its own question was cut beneath it (`OpenQuestions::lastStorable()`), the members of a cycle are
  completed as soon as one is answered (the others computed as where they are asked first, `OpenQuestions::detached()`)
  and stored together, each answering with the dependencies of every member, and a frame asking a member depends on
  none of the cycle's cuts (`OpenQuestions::absorb()`), so a warm run computes nothing and a cold run with the stores
  kept no stored answer (`WarmRunCostSpawnTest`, counted by `OpenQuestions::computations()`, which also counts the
  templates compiled, the templates scanned for form macros, the first-party adds judged, the component traces and the
  files parsed in the main process, for a project and a library (`projectType` closed and open), with the classes the rules PHPStan runs on every run reflect read from the result cache;
  `TracedFormShapes::FORMAT_VERSION` 36, a body answer also holding the rows of a replicator local, the name a
  container holds a control local under and the forms of call results read where they are made, `LocalAnswer::getRows()`/`getControl()`); the readers' re-entry guards are
  guards of the same bookkeeping (`OpenQuestions::guard()`), cut for themselves only where they re-enter with no
  question in between, what is computed with one cut provisional while it is open; every array property of the answering namespaces is decided in an allow-list
  (`AnswerMemoPropertiesTest`)
- Tracing: a computation provisional with no question open is computed once more, never again
  (`OpenQuestions::settling()`, every store's retry): facts reusing an answer of a forms cycle no longer recompute
  without end
- Component: the event-append index, the add index and the typed add facts are kept under the code version of the
  component area (`ComponentTracingCodeVersion`) besides their format versions, so a code change never reads their
  entries again (`StoreCodeVersionTest`), the add index and the typed add facts under `PhpstanConfigSalt` and the
  parser's PHP version instead of `PHP_VERSION` and the loaded PHP extensions, so loading a profiler for one run keeps
  them (`AddIndexSaltTest`); the forms and Latte-forms salts cover that file
  (`SourceTreeDigest` takes a file as a root); the forms shape store is kept under the identity of the scope typer its
  answers are typed by (`ScopeValueTyper::codeVersion()` and the PHPStan configuration salt), the
  `callInjects()` index under the code version of `Dic/Inject` and the parser's PHP version, the token facts under a
  digest of `Tracing\Support`, and the template facts and the Latte-forms sites under the harvested engine
  (`LatteVersionAdapter::factsSalt()`)
- Tests: a result cache restore PHPStan reports with its duration (past 5 s, on a loaded machine) is read as a restore,
  which made the invalidation scenarios flaky under load
- Tracing: the tracing core's neutral support (file hashes, token digests and facts, the configuration salt,
  installed versions, package type, test paths, the bootstrap files loader, PHPStan's runtime stubs, the runtime class
  guard, the first-party reader contract) moved from `OriPhpstan\Nette\Support` to `OriPhpstan\Trace\Support`;
  the core's public API is pinned by an architecture rule (`TracingApiTest`), its internals are `@internal`; stores of
  every area are rebuilt once
- Bridges: `ControlReference` carries name patterns (a value in a name is the segment `*`), container paths split
  into segments and the `dynamicNames` (line, pattern) of each macro whose value is in the path; the bridge's macro
  cache node is `latteforms-macros-v3`; `FormMacroNameCollector` records what each value in a form macro name is,
  read off the compiled template, and `FormMacroValueRule` judges a component handed to a macro by its type
- Latte: the template property judge scans the first-party files outside the render paths that mention a template
  or control class (`FileUses`, parsed through the shared rich parser only when the store key changes; the key holds
  each file's test-code exclusion, the containers' service types and code and the installed nette/application version;
  `TemplatePropertyJudge::FORMAT_VERSION` 8, a finding at a render of a control not attached to a presenter, a local's attachment at a render by a forward pass over its body (`AttachmentFlow`), a presenter's per-action
  classes judged per entry action, classes judged per concrete class and answered per declaring class, notes, a finding's `kind`, its location class, `line` and `renderer`); a render context carries its render statement
  and the creations of the template object it renders, a presenter's own its entry action (`RenderContextFact::getSite()`,
  `getCreations()`, `getAction()`, `PhpFactsCache::FORMAT_VERSION` 73), `new` of a template class is a template origin of the trace, and
  `TemplatePropertyRule` tracks the answers of every class
- Latte: where the discovery build forks, its workers do the first-party file readers' work on each file
  (`StoringFileReader`: forms' registration facts, the method call and event append indexes) and store it, so the main
  process's pass over the files reads stored entries
- Forms, components and Latte take the content hashes of files from the tracing core's shared `FileHashes`
  (`orisai.trace.fileHashes`), so a run hashes each file once
- Latte: one decorator, `LatteProvenanceTipRule`, wraps every rule, stripping the fixes a template would receive,
  wording the errors by the template (`TemplateWording`) and appending the provenance tips
- Benchmarks: each run is compared with the last successful run of `v1.x`, the job summary warning of every case more
  than ±0.3 % instructions off it; `make bench-accept` writes every case, not only those outside the tolerance; the
  files of the benchmarked corpora are pinned by a list, and the corpora read only the test doubles they use
