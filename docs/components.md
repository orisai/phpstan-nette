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
| A direct call of a `createComponent<Name>()` factory | `orisai.nette.component.directFactoryCall` | the container does not hold what it creates: read `$this['grid']`; not for `parent::` in an override, inside `createComponent()` or where the result is added explicitly |
| `action*()`, `render*()`, `handle*()` returning a value | `orisai.nette.component.magicMethodReturnType` | must return `void` or `never` |
| `dumpComponentAdds()` output | `orisai.nette.component.addsDump` | [debugging](#debugging) |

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
- Code of an installed package that does not depend on `nette/component-model` cannot work with components: handing a
  component to it adds nothing.
- Nette's data getters (a control's `getValue()`, `getValues()`, `getHttpData()`, `Html` and HTTP request getters,
  `getParameter()`) give data, never a component.
- A presenter is the root of the tree, a child of a form is a form control or container, and what `lookup()` finds is
  of the class it looks up. Attaching a presenter as a child, or an application control to something that is no form
  container, is not supported.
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
