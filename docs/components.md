# Components

The component tree of presenters and controls is traced: which children exist, of which class, and whether a component
is attached when it asks for its parent. Needs `orisai.nette.component.enabled` (on by default). Back to the
[guide](README.md).

## What is typed

- `getPresenter()`, `getForm()`, `lookupPath()` with the default `$throw`, `$presenter`, `$form` – not nullable
- `$this['grid']`, `getComponent('grid')` – the class the factory or the add gives, per object
- in templates, `$control['x']`, `$presenter['x']` and `{control x}` – the union of every renderer's answer
  ([Latte](latte.md#components-in-templates))

These classes are proven by your code, not guaranteed by PHP: PHPStan treats them as PHPDoc types. A wrong `@var` above a
read is reported with `reportWrongPhpDocTypeInVarTag: true` (phpstan-strict-rules sets it), and checks which always hold
because of them are not reported with `treatPhpDocTypesAsCertain: false`.

## Findings

| What is reported | Identifier | Notes |
|---|---|---|
| `getPresenter()`, `getForm()` and similar on a component not attached yet | `orisai.nette.component.unattachedParentAccess` | always throws |
| The same where some path reaching the call leaves it unattached | `orisai.nette.component.possiblyUnattachedParentAccess` | the tip says why |
| A child read by name no path holds | `orisai.nette.component.noSuchComponent` | throws; certain where the method creates the container, or where no code can add the child to an object of the class (a final class, any class in a project) |
| A child held on some paths only, a container that may hold unknown children, or a container a subclass overriding `offsetGet()` may give | `orisai.nette.component.possiblyNoSuchComponent` | the tip names what may add it; guarded by `isset()`, `offsetExists()`, a checked `getComponent('x', false)`, a `try` catching `Nette\InvalidArgumentException` or a supertype (not inside a closure of it); only the first read on a path is reported; a child of a `Multiplier` only where its factory may return null |
| A child read by `$c['x']` or `offsetGet('x')` of a class that itself or whose parent overrides `offsetGet()`, or read from a component such an override gives (`$this['grid']['x']`), where no factory and no path adds it for certain | `orisai.nette.component.childReadOpaque` | the read is not checked; read by `getComponent('x')`, which is, declare the class the override returns, or ignore the identifier where the override gives the child |
| `isset($this['x'])`, `empty($this['x'])`, `offsetExists('x')` the tree answers | `orisai.nette.component.constantExistenceCheck` | |
| The same or `??` on a row of a multiplier (`$this['items'][5]`), in templates too | `orisai.nette.component.constantExistenceCheck` | drop the check: it creates the row; silent where the factory may return null |
| `getComponents()` with a recursive flag or a filter type | `orisai.nette.component.getComponentsArguments`, `orisai.nette.component.possiblyGetComponentsArguments` | nette/component-model 4 throws; use `getComponentTree()` |
| A direct call or a callable of a `createComponent<Name>()` factory | `orisai.nette.component.directFactoryCall` | the container does not hold what it creates: read `$this['grid']`; not for `parent::` in an override, inside `createComponent()` or where the result is added explicitly |
| `action*()`, `render*()`, `handle*()` returning a value | `orisai.nette.component.magicMethodReturnType` | must return `void` or `never` |
| Adding to a form or a container of one reached under a name that is not constant: `$this[$name]->addText('x')` | `orisai.nette.component.changeNotFollowed` | reads of `x` are judged as if it was not added; write the name, or loop over a written list of up to eight |
| The same where a method of the class returns the component (`$this->one($name)->addText('x')`) or a method takes it (`$this->fill($this[$name])`) | `orisai.nette.component.changeNotFollowed` | reported once, at the add; the tip names who hands the component over |
| Adding to each form or container a loop over `$this->getComponents()` gives | `orisai.nette.component.changeNotFollowed` | the same; loop over the names written in an array |
| Code of another component doing something with what is inside this one | `orisai.nette.component.outside*`, `subclass*` | [what is public](#what-of-a-component-is-public) |
| `dumpComponentAdds()` output | `orisai.nette.component.addsDump` | [debugging](#debugging) |

## What of a component is public

Code outside a component calls the methods its class declares, and nothing else. What is inside it is its own.

```
OrderPresenter                       parent of OrderControl
 |-- order : OrderControl            <- a scope
 |    |-- form : Form                   part of OrderControl
 |    |    `-- note : TextInput         part of OrderControl
 |    `-- items : ItemsControl       <- another scope, its parent is OrderControl
 `-- menu : MenuControl                 a sibling of OrderControl

OrderControl      $this['form']['note']                 inside, free
OrderPresenter    $this['order']->reload()              a method OrderControl declares, free
OrderPresenter    $this['order']['form']                orisai.nette.component.outsideRead
MenuControl       $presenter['order']['form']           orisai.nette.component.outsideRead
OrderPresenter    $this['order']['items']['form']       orisai.nette.component.outsideRead
```

- Every class holding components is a scope: a control, a presenter, `OrderForm extends Form`. Nette's own `Form`,
  `Container` and `Multiplier`, and Kdyby's replicator, are not: they are a part of the component holding them. What is
  known only as Nette's `Control` is not judged either: type it as your class.
- A component that holds no others has no inside, so no scope: on `class MoneyInput extends TextInput` the tags have no
  meaning, and code of the control holding it may do what it needs with it.
- An anonymous class extending a Nette class directly (`new class extends Presenter {}`) is no scope either: it takes no
  tag, and the code around wrote it.
- Methods, properties and events the class (or a parent class of yours) declares are free.
- The parent is the component above in the tree, and the code creating the component until it is attached. It is not the
  parent class.
- Getting a component from a method of another one is free, and it stays a part of that one:
  `$this['order']->getForm()->addText('x')` is `outsideAdd`.
- A function or method the component is handed to acts for the code calling it: the finding is at the call.
- A closure acts for the class it is written in, whoever runs it. One bound by `Closure::bind()` or `call()` acts for the
  class of the object it is bound to, as its `$this` is that object; `bindTo()` is not seen.
- A component calling a callable it was given, or firing its event, with its own form does not know what is done to it:
  allow it to the `parent` by a tag, or hand over something else.
- What a closure, or a method the class uses as a callable (`[$this, 'process']`, `$this->process(...)`), takes as a
  parameter is judged by its class: `function (OrderControl $order) { $order['form']->addText('x'); }` is `outsideAdd`.
- An event handler is free to work with the object the event belongs to. It is known by where it is registered, not by
  the name of the parameter:

  ```php
  $this['orderForm']->onSuccess[] = function (OrderForm $form): void {
  	$form->setDefaults([]); // free
  };
  $this['orderForm']->onSuccess[] = [$this, 'process']; // $form of process() is free
  $form->addSubmit('save')->onClick[] = function (OrderForm $form): void {}; // the form of a button too
  $this->factory->create(function (OrderForm $form): void {}); // judged: registered elsewhere, if at all
  ```

  Any property named `on<Name>` is an event. A handler may be added by `[]`, a key, an array, `array_push()` or
  `array_unshift()`, and be in a variable or an argument of a call written there (`Closure::fromCallable()`). A component
  inside the object that is a scope of its own is judged still, and so is a parameter of another class.
- A template acts for the component rendering it, a layout or an included template too: `{control order}` is free,
  `{control order-form}`, `{form order-form}`, `{$control['order']['form']}` and `{input}` of a field of `OrderForm` read
  what is inside another component. Render it in the template of the component itself.
- Test code is judged like other code.

| What the code does | Identifier |
|---|---|
| Adds a component | `orisai.nette.component.outsideAdd` |
| Removes one | `orisai.nette.component.outsideRemove` |
| Changes what decides the shape or validation: disabled, omitted, required, rules, items | `orisai.nette.component.outsideChange` |
| Writes a value: `setDefaults()`, `setValue()` | `orisai.nette.component.outsideWrite` |
| Reads a component or a value | `orisai.nette.component.outsideRead` |
| Handles an event: `onSuccess[]` | `orisai.nette.component.outsideHandle` |
| One of these where the component is of several classes and only some forbid it | `orisai.nette.component.possiblyOutsideAction` |
| Hands something inside to a call the analysis does not read, or its own to a callable it was given | `orisai.nette.component.outsideActionOpaque` |
| A subclass removes what its parent class defines | `orisai.nette.component.subclassRemove` |
| A subclass changes what its parent class defines, or replaces it by something its code does not expect | `orisai.nette.component.subclassChange` |

A read reported here keeps its type and its other findings.

### Replacing a component in a subclass

A subclass may override `createComponentForm()` and create another form. Code of the parent class works with it, so all
the parent's form certainly has must be there:

```php
class OrderControl extends Control
{
	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');
		$form->addText('phone');

		return $form;
	}
}

class SmallOrderControl extends OrderControl
{
	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note')->setNullable(); // subclassChange: string|null, the parent class has string
		$form->addText('email');               // fine, more is allowed

		return $form;                          // subclassRemove: 'form-phone' is missing
	}
}
```

- Compared are the components inside, their classes (the same or a subclass is fine) and, for form fields, the type of
  the value and whether it is in the values at all. What is inside another scope is compared by that scope's class.
- What the parent class adds on some paths only is not required. What the new form may get from code the analysis does
  not follow is not reported as missing.
- An override changing what `parent::createComponentForm()` returned is judged where it changes it.

### Allowing more

Prefer a method of the component. Where outside code is meant to work with the inside, say so on the class:

```php
/**
 * @orisai-nette-component-scope parent write|handle form
 * @orisai-nette-component-scope subclass|parent add form-note TextInput
 * @orisai-nette-component-scope anyone read form
 */
class OrderControl extends Control
```

`@orisai-nette-component-scope <actor>[|<actor>...] <action>[|<action>...] [<path> [<class>]]`

| Part | Values |
|---|---|
| actor | `parent`, `subclass` (code of a class extending this one), `anyone` |
| action | `add`, `remove`, `change`, `write`, `read`, `handle`, `any` (all of them, `remove` included) |
| path | names joined by `-`, everything below included; without it anything inside |
| class | with `add` only: the class of the component to add, resolved as in PHPDoc: by the namespace and the imports of the file |

- A path never leads into another scope. `parent read items` allows `$this['order']['items']`; what is inside `items`
  its own class allows.
- Reading on the way is implied: `parent write form` allows `$this['order']['form']->setDefaults()`, not `getValues()`.
- Subclasses inherit the lines and can only allow more.
- A coding standard that does not know the tag may remove an import only the tag uses. Exclude the tag there, or write
  the class as `\Nette\Forms\Controls\TextInput`.
- Without a `subclass` line a subclass may add components and [replace](#replacing-a-component-in-a-subclass) one by a
  compatible one.
- A `subclass` line covers what the parent classes of its class define too: with `subclass remove form` on `OrderControl`
  its subclasses may remove the form `BaseControl` creates.

A class whose whole purpose is to be filled from outside, such as a base form of the project, is marked generic. It is
a part of the component holding it, as Nette's `Form` is, and that component may remove what the class itself adds. A
subclass meant the same way repeats the tag:

```php
/** @orisai-nette-component-generic */
class BaseForm extends Form
```

A class of a package without tags is closed like any other. Open it in a
[PHPStan stub file](https://phpstan.org/user-guide/stub-files). The docblock there replaces the one of the
class, so repeat its other tags, and leave `extends` out:

```php
namespace Vendor\Grid;

/** @orisai-nette-component-scope parent any */
class DataGrid
{
}
```

### What the analysis assumes

A form is what the code of its component makes of it, its parent classes and subclasses included, and what the `scope`
tags of the component say its `parent` and `anyone` may do to it. The outside code itself is reported, not read. For a
reader inside the component:

| Action allowed | The form |
|---|---|
| `add` with the path of the component to add | may hold it, of the class the tag names |
| `add` without a path or with the path of a form or container | may hold any other name in it |
| `remove` | may miss what it holds there |
| `change` | has fields of any state there: disabled or not, of any type their class gives |
| `write`, `read`, `handle` | is not affected |

So allow as little as you need: `parent add form-note TextInput` keeps the rest of the form known, `parent any` makes
every field uncertain.

With many findings to go through, for example after installing the package, `component.scopes.traceOutside: true` reads
the outside code too, whatever the tags say. Findings are still reported and the analysis is slower. Turn it off once the
outside code is gone or allowed.

A tag that has no effect is reported at the class:

| Problem | Identifier |
|---|---|
| Not on a class or interface of a component, on a component that holds no other, or on a class of Nette | `orisai.nette.component.misplacedTag` |
| Not written as above, a name written twice, a class without `add` | `orisai.nette.component.invalidTag` |
| An unknown class, or one that is no component | `orisai.nette.component.invalidTagClass` |
| A line another line or an inherited one allows already, `scope` beside `generic` | `orisai.nette.component.redundantTag` |
| A path the class has no component at, or one leading into another scope | `orisai.nette.component.unknownTagPath` |
| A `scope` line, or an actor or action of it, no code uses | `orisai.nette.component.unusedTag` |

The last one is reported in a closed project only, as code using your package may need the line, and only by a run over
every file:

- Code of the tests counts, and so does code of any subclass for a line of its parent class.
- `any` and `anyone` are used by one action or one actor, and a `subclass` allowed only what it may do anyway by any
  subclass.
- A component handed to code the analysis does not read may be used there in every way.
- Used only by code the analysis does not see, such as a file outside your paths? Ignore the error at the line's class.

### What is not reported

- A component a method receives as a parameter, in that method, unless its own file uses the method as a callable. The
  call handing it over is judged where the analysis sees it.
- Another component of the same class given to an event handler beside the one the event belongs to, and any component
  given to a handler registered on an object whose class is not known.
- `setRenderer()` on the form of another component, which `getRenderer()` in that component does not know of either.
- A component from a collection, a reference or a `static` variable that is known only as a class of Nette.
- `OrderForm` handed over as a `Form`, where only `Form` is known.
- A subclass overriding a method the parent class's `createComponentForm()` calls, instead of the factory itself.

## What may add a child

A child read after the constructor is judged by everything that may add a child of that name to an object of the class:
every add, hand-over and subclass factory of your code, on a run over every file (a run over some files judges per class
and reports such reads as possible). A read of a factory's child (`$this['grid']['x']`) counts only what may reach that
child after the factory created it.

- In a project a method nothing calls adds nothing. A call, a string, a first-class callable or a property spelling
  its name counts as a call; methods the framework calls by name (actions, renders, signals, factories, inject methods),
  overrides of vendor methods and methods your DI configuration may call (with `dic.containerLoader` every method the
  containers call, without it every name a `.neon` file of your paths spells) always run. A method called only by a
  name built at runtime is not seen.
- A parameter without a type is a possible container only where its method shows a component (creates one, reads one,
  has another component-typed parameter or a return of a component type other than a fluent `$this`); a dynamic call
  shows none. A value declared `mixed` is data, never a container: leave the type out, or declare `object` or the class,
  where any object may come.
- The items of an array property without a documented item type (`private array $items`) may be containers unless every
  value written to it is known data: document them (`@var array<string>`), or a read elsewhere is only possible.
- Code of an installed package that does not depend on `nette/component-model` cannot work with components: handing a
  component to it adds nothing.
- Nette's data getters (a control's `getValue()`, `getValues()`, `getHttpData()`, `Html` and HTTP request getters,
  `getParameter()`) give data, never a component.
- A presenter is the root of the tree, a child of a form is a form control or container, and what `lookup()` finds is
  of the class it looks up. Attaching a presenter as a child, or an application control to something that is no form
  container, is not supported.
- What is added to a form reached under a name that is not constant is reported as `changeNotFollowed` and not followed.
  A name counts as constant where it is written: a literal, a class constant, either arm of a condition, an item or a key
  of a written array a loop goes through, up to eight names.
- Test code counts with `component.adds.fromTests`.

Attachment is traced along the paths of the method holding the call, into the methods, classes and files it calls,
vendor code included: a component a helper of another file attaches is not reported. A call that cannot be read, an
attach on some paths only, a loop, a `catch` or a `monitor()` callback putting a removed component back make the access
possible rather than certain.

## Debugging

```php
use function OriPhpstan\Nette\Component\Testing\dumpComponentAdds;

dumpComponentAdds(HomePresenter::class, 'grid');
```

Lists everything that may add a child of the name to an object of the class after its constructor, one reason per
line; a `possiblyNoSuchComponent` tip names at most three. Of a class that is no container it says so.

## Limitations

- In a library a non-final class is read as written
  ([what a subclass elsewhere may break](internals/principles.md#where-an-open-project-is-read-as-written)): read only
  the children your class or its parents define (see [project or library](README.md#project-or-library)).
- A removal by code the analysis does not read is not counted.
