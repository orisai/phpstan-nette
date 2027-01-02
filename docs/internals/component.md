Maintainer documentation; the user-facing guide is [../components.md](../components.md).

# Components (`Nette\ComponentModel`)

The component area answers two questions statically: is a component attached to a parent at this program point, and
does a container hold a child of a name. Everything is switched by `orisai.nette.component.enabled`.

## Layering

- The area depends on no other feature (only the configuration base); Forms builds on it, never the opposite. The
  `LayeringTest` phpat rules pin the direction.
- `src/Component/Tracing/` is the only part extending the [tracing core](tracing.md) and the Nette model
  (`NetteTracing`); Forms does not reach it. The attachment answer is a domain of the core: per path, what each
  component object may be (detached, attached, unknown) and whether it was stored where unread code may reach it.
- `src/Component/Shape/` holds what Forms and Latte share with it: `Certainty` (the presence vocabulary) and
  `ComponentPath` (the name syntax: split on `IComponent::NameSeparator`, a segment valid by `Container::NameRegexp`).
  The walk of such a path over a form shape is Forms' `ShapePath`.
- `src/Component/Access/` holds the scopes, their tags and the rules of [outside actions](#scopes-and-outside-actions).
- `src/Component/Model/` holds the vendor facts of nette/component-model: the lazy read (`ContainerLazyRead`), the
  attachment transitions (`AttachmentTransitions`), the nette/forms model and the event senders. It depends on nothing
  of the library but `Component\Shape`; the Nette tracing may read it. Forms reads `ContainerLazyRead` to decide
  whether a `getComponent()` read registers a child and whether an existence check is constant ([forms.md](forms.md)).
- `FormsCodeVersion` digests `src/Component/Model/` and `src/Component/Shape/` with `src/Forms/`, and
  `LatteCodeVersion` salts `src/Component/Shape/`, so an edit there rotates the Forms shape cache and the Latte
  analysis cache (`CodeVersionSaltReachTest` derives which areas each salt must cover).
- Code outside the library reads the node attribute constants of
  `OriPhpstan\Nette\Component\NullComparisonParentVisitor` and
  `OriPhpstan\Nette\Component\StatementExpressionVisitor`, which a consuming application's own rules may read. Treat
  those constants as an internal contract: renaming one breaks such a rule without any error in this library.

## Attachment and `unattachedParentAccess`

> Component is not attached to a parent here, so `getForm()` always throws `Nette\InvalidStateException`.

`Component::lookup()` walks upward from `$this->parent`; on a component with no parent and `$throw` at its default it
raises instead of answering null. The finding is a guaranteed runtime exception, which is why the rule is on by
default. The commonest place is a factory, where the caller attaches the component being built:

```php
protected function createComponentEditForm(): AppForm
{
    $form = new AppForm();
    $form->getPresenter()->redirect('this');   // throws: nothing has added $form yet
    return $form;
}
```

The subject is always the created component, never `$this`: a container's own chain is normally attached, so a rule
reading the container would fire on nearly every factory.

### When it fires

The body (method, function, closure) holding the call is traced on its own from unknown parameters
(`AttachmentTracer`; `AccessorCallVisitor` names the body on every accessor call). Calls are followed as the core
follows them (methods of the class, other classes and files, vendor bodies, constructors); only the calls of the
traced body itself are judged, not call sites inside bodies the trace entered. What the types answer comes first
(condition 2): no body is traced for a presenter's `link()` or another class's `redirect()`. It fires when both hold:

1. **The receiver is detached**: on every path the receiver is one object (`AttachmentTraceHooks::exactOf()`) that a
   `new` created and nothing attached since. `addComponent()`, `$container['x'] = $c` (`offsetSet()`) and
   `setParent($parent)` attach; `removeComponent()`, `unset($container['x'])` (`offsetUnset()`, removing the child it
   reads) and `setParent(null)` detach. A child read back by name is the one object the container holds where every
   path holds that one (`ComponentTreeModel::heldChildOf()`), so `removeComponent($this['x'])` detaches it certainly.
   A `foreach` over `getComponents()` (no arguments or `false`) yields the children the container may hold, an unknown
   child open (`TraceHooks::iterated()`). Constructors are followed, so `new Form($this, 'name')` is attached and
   `new TextInput('Label')` is not.
2. **The accessor provably throws**: the method resolves by declaring class to one reaching `lookup()`, and its
   `$throw` argument is `true` or absent.

The accessors (`ParentAccessors`):

| accessor | declared on | `$throw` | no-throw spelling |
| --- | --- | --- | --- |
| `lookup($type)`, `lookupPath($type)` | `Nette\ComponentModel\Component` | argument 1 | `lookup($type, false)`, `lookupPath($type, false)` |
| `getForm()` | `Nette\Forms\Controls\BaseControl`, `Nette\Forms\Container` | argument 0 | `getForm(false)` |
| `getPresenter()` | `Nette\Application\UI\Component`, `Nette\Application\UI\Form` | argument 0 | `getPresenterIfExists()` |
| `getUniqueId()` | `Nette\Application\UI\Component` | none, always throws | none |

A second table (`ParentAccessors::THROUGH_ACCESSOR`) holds public methods that throw because they
call an accessor: `link()`, `isLinkCurrent()`, `redirect()`, `redirectPermanent()`, `flashMessage()` (through
`getPresenter()`), `getParameterId()`, `getSnippetId()` (through `getUniqueId()`). Whether one throws is the
accessor's answer for the receiver, so a presenter, answering both itself, is silent; the tip names the accessor and
offers no no-throw spelling. `lazyLink()` defers the call and is left out, as is `getTemplate()`, which reaches
`getPresenter()` only without a template factory.

A SmartObject magic property reads its getter (`ObjectHelpers::getMagicProperties()`: a `@property`,
`@property-read` or `@property-deprecated` tag of the class, a trait or an ancestor, through `get…()` or `is…()`);
`MagicProperties` reads the same tags. `$presenter`, `$linkCurrent` and a form part's `$form` throw on a detached
component like their getter ("Reading $presenter always throws …"). The trace runs the getter where the property is
read (`TraceHooks::magicAccessor()`, answered by the attachment domain, not interpreted by the core), so the read is
judged as the call is.

Nette overrides several accessors to stop throwing: `Nette\Forms\Form::getForm()` and `Presenter::getPresenter()` /
`getPresenterIfExists()` / `getUniqueId()` answer themselves. Resolving by declaring class keeps those, and any
first-party override, out of the rule.

The table is a vendor fact with a version: nette/application 3.1's `UI\Component::getPresenter()` declares no
parameters and reads one through `func_get_arg(0)` (so `getPresenter(false)` is legal, with a deprecation); 3.2
declares `bool $throw = true`. `ComponentModelApiFreshnessTest` (`tests/Unit/Component/Attachment/`, ordinary suite)
re-derives every entry behaviourally: it detaches a real component, calls the accessor and asserts it raises. It also
scans the accessor classes for a public method reaching `lookup()` the table lacks, so a lookup-backed accessor added
by a future Nette fails the suite; it re-derives `THROUGH_ACCESSOR` the same way and pins each magic property's getter
and its throw per line.

### `possiblyUnattachedParentAccess`

> getForm() may throw Nette\InvalidStateException here.

The receiver is detached on some path but not provably on all; the tip says why (`AttachmentVerdict`):

- **attached on some paths**: an arm, a `match` arm, a nullsafe call (`$holder?->release($c)`), a later run of a loop,
  a `catch` after an attach in the `try`, an attach a body it calls undoes included (`CaughtCalleeAttachment`);
- **put back by a detached callback** ([below](#what-a-detach-runs));
- **handed to or reachable by unread code**: an opaque call (a dynamic name, an internal function keeping its argument,
  an unreadable body, the vendor budget), a method a subclass may override (a call on `$this`/`static` of a method a
  scanned subclass of a closed project overrides or a counted test double replaces;
  [closed and open projects](principles.md#closed-and-open-projects),
  [an open project is read as written](principles.md#where-an-open-project-is-read-as-written)), an abstract hook, or
  a store out of the trace's sight (a property of an object the trace does not keep, an array, a static property, a
  stored closure, a reference) followed by any call. A closure capturing the component and invoked in the body
  attaches it on some paths only, as its captured component is not known to be the only one;
- **the receiver may be another component**: the variable holds one of several objects (two `new` a factory may
  return, a reference or a closure that may replace it);
- **not every path has it detached**.

A store alone does not weaken the answer: nothing can attach between the store and the access unless code runs, so
`$this->stored = $input; $input->getForm();` still always throws.

### What a detach runs

`removeComponent()`, an `unset()` of a child and `setParent(null)` call the detached callbacks (`monitor()`'s third
argument) of the component and of everything below it before the parent goes. On nette/component-model 4 a callback
that moves the component wins: the component stays where the callback put it. On 3 the move throws or is undone, except
of a component below the one removed, so the trace takes the weaker answer on every line.

- `AttachmentTraceHooks::monitored()` keeps the callables on the object (`AttachmentTraceState::listeners()`); one the
  trace cannot read makes a later detach possible only.
- `listening()` has the composer run them before the transition, each as an arm the path may skip, as the monitored
  ancestor may not be there. What they add to the component between the two calls standing for them (attached, reachable
  by unread code) stays after the detach, and the container may still hold the child.
- A callback changing no component leaves the detach certain.
- `addComponent()` and `setParent()` return the component they are called on, so a chain moves the same one.

Pinned by `MonitoredAttachment`, `ChainedAttachment` and `PutBackChildControl`.

### What it does not report

- **`$this`** of the traced body, unless the body itself detaches it (`$this->setParent(null)`): its parent is unknown.
- **A receiver no `new` of the traced body (or a body it calls) created**: a parameter, a property, a child added by
  unread code. A child a lazy read creates (`$this['form']`) is the object its factory returns, attached to the
  container reading it; the factory runs where the body reads the child, so a factory attaching nothing leaves a
  detached container it is read on detached (`LazyReadFixture`).
- **A closure or arrow-function interior** relative to the enclosing body: it runs at an unknown time. Each is traced
  on its own, so a construction and an access both inside one still report.
- **The type looked up**: the rule answers "attached to a parent". A control attached to a detached bare
  `Nette\Forms\Container` still throws on `getForm()`.
- **A nullsafe call** (`$c?->getForm()`); a project may forbid nullsafe on containers with a rule of its own.

### Cross-file

The rule records each first-party file the trace entered as a file dependency of the analysed file
(`Scope::trackFileDependency()`), so a body-only edit of a helper in another file re-analyses the caller
(`AttachmentInvalidationTest`). Nothing is persisted: traces live for the process, keyed by class, file and body
position, so a warm run computes what a cold run does.

### Known limitations

- A call inside a body the trace entered is judged only where that body is traced on its own, from unknown
  parameters: `check(TextInput $input) { $input->getForm(); }` is not reported for a caller passing a detached one.
- The top level of a script is not traced.
- A recursive call already on the stack is not entered again; what it would attach makes the answer possible.
- A `foreach` over `getComponents()` yields every child the container may hold in each run, so a child an earlier run
  removed is possibly detached in a later one; a deep or filtered `getComponents()` (component-model 3) and
  `getComponentTree()` yield nothing the trace knows.
- An object created at one `new` in a loop is one object for every run: a variable holding an earlier one may be
  reported as possibly detached.
- A component a closure captures, or a by-reference parameter writes, is not exact, so an attach through it is weak.
- The callbacks the component model runs on attach (`monitor()`) are taken as not attaching.
- A detached callback counts only where the trace runs the `monitor()` registering it: not one unread code registers,
  nor one of a constructor that ran before the traced body. The component tree's and the forms' own traces run none at
  a removal.

## The component tree

`Component\Tree\ComponentChildren` answers what a read of a child path (`a-b` is `['a']['b']`) gives on an object of a
class after its constructor (`ChildAnswer`): the classes the child may be, its presence (`Certainty`), the reasons the
container may hold children the trace does not name, and the first-party files the answer was read from (the bodies
read, the class's ancestors and traits, the files declaring a property or method whose declared type named a
container on the path). It names no tracing type; `Component\Tracing\TracedComponentChildren` (service
`orisai.nette.component.children`) implements it on the core's component tree ([tracing.md](tracing.md)): the
constructor, then the read of the path a name at a time as the component model runs it, the factory entered on the
asking class (a subclass's override wins), an overriding `createComponent()` followed as any body.

- A factory call that may return a container (`$this->formFactory->create()`, `$this->builder->setLang('cs')->create()`)
  is followed into its body on the class its receiver declares; an unreadable body (a generated factory's interface)
  gives an open container of the declared class, so the children the factory adds to it are known.
- A child whose object the trace does not know is of the classes its factory declares (PHPDoc included), and what it
  holds is read for those classes.
- After the constructor the class's own map is open (a later method may add a child), so a name with no factory and no
  add in the constructor is `maybe`, never `never`. The answer also gives the presence the constructor leaves
  (`ChildAnswer::getPresenceIfClosed()`), which the existence rule takes where nothing else can add the name
  ([outside adds](#outside-adds)). A container the trace keeps in sight (one a factory creates) is closed, and a child
  removed from it is `never`.
- `unset()` of a name the container does not hold follows the runtime: with a factory for the name, the factory runs
  and the child it creates is removed.

### Answers kept across runs

`Component\Tracing\ChildAnswerStore` keeps one entry per class and path in PHPStan's cache directory: the answer, the
content hash of every file the trace read (vendor included), the classes the trace did not find and the classes,
functions and constants a read first-party file names that do not exist (the core's `AbsentSymbols`). An entry is valid
while every hash matches and every such symbol is still absent; it is salted by its format version,
`ComponentTracingCodeVersion` and the core's `PhpstanConfigSalt`.

- An answer built on an inner answer (a child of a child whose object is unknown) depends on the inner one's files.
- An answer computed while a question re-entering itself was cut short is not kept: it depends on what asked first.
- The answer depends on nothing outside those files: the tree trace runs no handlers other classes append
  (`ComponentTreeTraceHooks::eventHandlers()` answers none) and outside adds are judged apart (`ComponentAdds`).
- `ComponentTreeStoreSpawnTest`: a run with the stores kept traces no tree; an edit of a factory's body, a parent class
  or the class (a signal that adds) traces again only the answers that read the file; a new class an answer found
  absent re-traces only those naming it; every run reports what a run with every store deleted reports.
- Measured in a cold run with the stores kept (the cold/warm profile in [performance.md](performance.md)): the tree was
  the only trace still run, 3.4 s of about 102 s, 892 traces over 8 workers and 120 in the main process.

Each first-party file an answer was read from is a value dependency of the reading file
(`ComponentTreeValueExtension`, valued by its tokens without layout), so an edit of a factory or a body it calls
re-analyses the readers and a comment does not (`ComponentTreeInvalidationTest`). Answers are also kept per process,
per class and path.

### The nette/forms model

nette/forms is read from a tested model (`Component\Model\FormFactories`): `$form->addSelect('kind')` adds a
`SelectBox` named `kind` and returns it, `addContainer('box')` a closed container, fluent calls (`setRequired()`,
`setHtmlAttribute()`, `setCurrentGroup()`) return their receiver, `addRule()`, `addCondition()` and `toggle()` change
nothing. A form factory of any size costs no vendor budget and every field keeps its class.

- An override of a factory (`addText()` in a first-party or library form) is still followed.
- A class overriding a method the package calls on itself (`FormFactories::SELF_CALLED`: `setValue()`,
  `addComponent()`, `getForm()`, …) has every nette/forms body followed.
- The attachment domain reads the same model: a control or container a factory creates is attached to its container,
  nette/forms' `addComponent()` attaches its argument, and no modelled body is entered
  (`UnattachedParentAccessTracingRuleTest`). On `tests/Unit/Component` the model takes the vendor bodies the attachment
  traces enter from 888 (818 of nette/forms) to 268 (198 of them constructors of controls the fixtures create).

### Known limitations

- A static call in a factory (`return Maker::make()`) is not followed for what it returns: the child is of the class
  the factory declares.
- A child a nette/forms factory adds under a name that is no string literal (`addContainer(0)`, an unknown value)
  opens the container instead of naming the child.
- A claimed nette/forms method does not run an override of a method it calls on another object it is handed (a control
  a `Validator` checks); an extension method (`Container::extensionMethod()`, Kdyby's `addDynamic()`) is not modelled:
  its callback is not read and the container opens.
- A receiver whose class the call's receiver does not declare through `$this`, a property or a method chain (a local
  variable, a parameter) is not followed into for a container it may create.
- A joined `isset($this['a']['b'])` is answered only when the outer hop is certain; a joined name in one argument
  (`getComponent('a-b')`) is split only where every hop is held.
- A component an override of `offsetGet()` gave is known as such through locals, their items and closures, not through a
  property, a parameter or a method's return, which are read by their declared type
  ([through an override](#orisainettecomponentchildreadopaque)).
- A read in a body after a certain throw falls back to the class answer. Inside forms the Forms shape decides presence,
  not the tree.

## `orisai.nette.component.noSuchComponent`

> Component 'nope' does not exist on App\Presenters\HomePresenter.

A read of a child by a literal name (`$c['x']`, `$c->getComponent('x')`, `$c->offsetGet('x')`) on a container that is
no form and no form container (the Forms shape answers those, [forms.md](forms.md)) is judged from the tree
(`ComponentExistenceRule`) as the read runs: a child held before, or one a `createComponent<Name>()` factory of the
receiver creates, exists. The factory is `ucfirst()` of the name, so `$this['Grid']` finds no `createComponentGrid()`.
Two sources answer:

1. **The class**: the receiver's class is asked (`ComponentChildren::childOf()`, `$this` through literal names as one
   path, so `$this['grid']['inner']` asks `grid-inner` of the presenter): what its constructor and factories leave. For
   a single name whose only openness is "a later method may add it", the [outside adds](#outside-adds) decide: where
   nothing can add the name to an object of the class, the read is judged as if the map closed after the constructor,
   so a factory-less name the constructor does not add is `noSuchComponent`; otherwise `possiblyNoSuchComponent` names
   what may add it. A class that is not final may get the factory from a subclass outside first-party code in a
   library, which the tip says.
2. **The body holding the read**, asked only for a read the class does not prove present. Its trace
   (`AttachmentTraceHooks::observeRead()`) records on every path whether each container the receiver may be holds the
   child once the lazy read ran (`ComponentTreeModel::readPresence()`). A container the body creates starts closed and
   empty, so a name no path adds is certain, one added on some paths possible; a child the body added to `$this`
   before the read exists. A body's own `never` for a nested read on an instance defers to the pending judgement
   (`ComponentExistenceRule::judged()`, [by instance](#outside-adds-by-instance)): the child may have got the name in
   an earlier step.

The class answers first because asking the body costs a trace per body: a child the constructor adds and the body
removes before reading it is therefore not reported (an existence check asks the body first and is). The body is the
method or function the scope is in, read again by the method summaries; a read inside a closure is answered by the
class. Measured on the DumpType fixtures of the Forms suite (one process, runs interleaved, load below 2): 5.7–5.8 s of
CPU without the rule, 5.8 s class first, 10.4 s body first; the cold pre-analysis build of `tests/Unit` 19.4–19.6 s and
303–304 MB either way, while naming the body of every read with a node attribute cost 31 MB of the build's peak.

Not judged: a receiver that may be anything but a container, one typed as an interface or a class whose `offsetGet()` or
`getComponent()` is its own and overrides none of the component model's, a read in a template (the bridge judges those per
renderer, [reads in templates](#reads-in-templates)). An integer offset (`$c[0]`) is the name `'0'`, as the
`ArrayAccess` trait casts it.

The rule and `ComponentReadTypeResolver` read the same answers: a certain finding has no class in the tree, so the read
is not narrowed; a guarded read narrows to the child's class. phpstan-nette's type of a capitalised name still finds the
factory (`$this['Grid']` is `createComponentGrid()`'s return type, PHP's method names ignore case) although the read
throws at runtime; the tree does not widen it.

### Names that are not literals

A read with a name that is not a constant (`$c[$name]`, `getComponent($name)`, `offsetGet($name)`) is not judged and is
the component model's declared type on every container, form or not, closed or open: `IComponent` for the throwing
reads, `IComponent|null` for `getComponent($name, false)`, never the union of the known children; `instanceof` narrows
it. Reason: shapes are treated as closed (a name the analysis does not know is reported, though Nette throws only at
runtime) because a component another package adds is handled by that package explicitly; but any package may add a
child, so a computed name is likely to read one of another type. Nette's component model has no visibility scope (like
C++ friends) that would say which code may add a child, so this trade-off cannot be resolved. A finite union of
constant strings is a set of explicit keys, each answered and joined. A replicator row read by a computed
index keeps its row type ([forms.md](forms.md)).

### `orisai.nette.component.possiblyNoSuchComponent`

> Component 'conditional' may not exist on App\Presenters\HomePresenter.

A name held on some paths only, or a child set that may hold children the trace does not name (added under a dynamic
name, handed to unread code, an unreadable `createComponent()` override, a later method, a subclass); the tip says
which. It is also the Forms rule's identifier for a field an open form shape does not know: a literal name on a shape
open because components are added dynamically is possibly missing in the builder, its handlers and any other method
reading the form.

**A child of a multiplier exists where it is read** (`$this['rows'][5]`, `getComponent('rows-5')`, `{control rows-5}`):
`Multiplier` hands any valid name to its factory. The trace runs a model of the class
(`models/NetteApplicationMultiplier.php`, [body models](tracing.md#body-models)), so the factory's result is held under the
name like a child a `createComponent<Name>()` gives. `MultiplierFactories` says how sure that is:

| The factory | A read of the child | Below the child |
|---|---|---|
| gives a component for every name: a declared return, or every return of the closure | exists | judged by what the factory builds: a missing name is `noSuchComponent` or `possiblyNoSuchComponent` as on any component of the class; a form's fields by its shape |
| declares or returns null | `possiblyNoSuchComponent`, the tip names the factory | the same, what the child holds being no more certain than the child |
| not known to do either (a callable from elsewhere, an untyped result) | trusted, not reported; `getComponent('5', false)` keeps its null and no check is constant | judged where the trace knows the class, else not |

- Reason to trust an unknown factory: it is written to give the children, as the `createComponent()` of a row-creating
  replicator ([forms.md](forms.md)).
- A factory that declares null is possible on every nette/application: where `createComponent()` declares a non-null
  return ([supported versions](supported-versions.md)) the read throws a `TypeError` instead.
- A factory giving no component throws a `TypeError` for every read and check.
- An invalid name stays `shapeInvalidComponentName`, a multiplier held on some paths is reported itself, and a computed
  name is not judged, as on any container.
- `MultiplierRowCheckIgnoreExtension` drops PHPStan's own missing offset errors on a multiplier, of a read
  and of a check.

### `orisai.nette.component.childReadOpaque`

> Component 'nope' of App\Grid is read through App\BaseGrid::offsetGet(), which overrides the component model's: the
> read is not checked.

A class that overrides `offsetGet()`, or inherits an override, may give a child the tree does not hold. That is a gap of
the analysis, not a condition of the code, so such a read is neither `noSuchComponent` nor `possiblyNoSuchComponent` but
has an identifier of its own, which can be ignored alone.

- It is reported once per read, exactly where the read would be certain or possible without the override (the same
  guards, `try` and end-of-run judgement apply), or where the name is no valid component name. A child a factory gives,
  or the traced body added before the read (`AttachmentTraceHooks::observeOverriddenRead()` records what the model's own
  read would find), stays unreported.
- Of a receiver of several classes one overriding is enough; the first one's method is named.
- `getComponent()` is final in every supported nette/component-model, so a read by it is judged as on any class, and so
  is `isset()`: the model's `offsetExists()` does not run `offsetGet()`. An overridden `offsetExists()` leaves the check
  unreported, as every check the tree does not answer.
- `childReadOpaque` is only for a read that goes through an override for certain. That a subclass may answer differently
  is a condition of the code, not a gap of the analysis: an override in a scanned subclass only is a reason of the
  subclass ([outside adds](#outside-adds)), and the read is `possiblyNoSuchComponent`. A read from the component such a
  read gives is the same in either project type (`OverriddenReads::SUBCLASS`), an invalid name included, and silent in a
  `try` catching the failure. The read of the subclass's own container by an invalid name (`$this['a b']`) stays
  `shapeInvalidComponentName` in both, and by a missing name certain in an open project, as a class is read as written
  there. A form macro reports its own possible finding ([latte-forms.md](latte-forms.md#the-diagnostics)). An object
  `new` creates is of its class, so no subclass counts. Where a read passes both kinds, the certain override decides.

**A read from a component an override gave** (`$this['grid']['x']`, a local holding `$this['grid']`) asks
`Tree\OverriddenReads`, which walks the receiver's reads, the calls returning their receiver and the values the writes
reaching the read gave a local (`AttachmentTracer::valuesOf()`). With *F* the child of the tree or factory and *D* the
return type the override declares for the name (PHPDoc and a conditional type included; ignored where it says no more
than `IComponent`, or where the receiver may be of several classes):

| D | Type of `$this['grid']` | A child of it the tree does not hold for certain |
|---|---|---|
| none, or wider than F | F | `childReadOpaque`: "is read from a component given by …" |
| F | F | judged as on any value of the class |
| narrower than F or unrelated, or the tree holds no child | D | judged as on any value of D, nothing of F holds |

- What F holds for certain stays held in the first two rows. A type the scope narrowed the read to wins over D.
- A declared class is a promise of the code, so a finding certain on every object of it is certain here too.
- `isset($this['grid']['x'])` is silent: the tree does not say what the given component holds.
- A read of a form's child follows the same rule for what gave the form ([forms.md](forms.md#a-read-of-a-form-instance)),
  a template's per renderer ([reads in templates](#reads-in-templates)).

### `orisai.nette.component.constantExistenceCheck`

> Component 'grid' in isset() always exists on App\Presenters\HomePresenter.

`isset($c['x'])`, `empty($c['x'])` and `$c->offsetExists('x')` run the lazy read themselves, so a check the same judgement answers is
constant: always true where the child is held after it on every path (a factory makes it so), never true where no path
holds it on a closed container (one the method creates) or on a class nothing can add it to
(`isset($this['nope'])`). A check the tree answers `maybe` is the user's guard and is silent, and so is an
`empty()` on a class overriding `offsetGet()`, which it runs. Forms keep their own
check (`FormExistenceCheckConstantRule`) under the same identifier.

**A row of a multiplier is created by its check** (`Multiplier::createComponent()` runs the factory on
`offsetExists()`, `CreatedRowRuntimeParityTest`), so `isset()`, `empty()`, `??` and `offsetExists()` on a constant valid
name of it are always true, in PHP and in templates (`MultiplierRowCheckRule`; `MultiplierRowCheckIgnoreExtension`
drops PHPStan's own answer to the same check, which knows no lazy creation).

- The check is constant only where the factory never gives null: `Multiplier::createComponent()` declares a non-null
  return, so null is a `TypeError` (nette/application up to 3.2.3), or `MultiplierFactories` proves it of the factory of
  every object the multiplier may be (a declared return, or every return of the closure). A factory that may give null
  is what the check asks, so the check is silent, and so is one below the row.
- Silent too: a multiplier held on some paths, a computed or invalid name, a joined path (`rows-5`), and a multiplier
  the reading method adds itself unless its creation is seen.
- A multiplier in a local is the child of `$this` the one assignment reaching the check reads
  (`AttachmentTracer::assignedTo()`); with another write reaching it, or inside a closure, the check is silent.
- Assumption: the multiplier under a name is the one the factory or the constructor of its class gives; another
  multiplier added under the name from elsewhere is not looked for.
- `Multiplier` is final, so no override of `createComponent()` is to be read.

## Guards

- `isset($c['x'])`, `$c['x'] ?? …` and `empty($c['x'])` mark the read as an existence check
  (`ExistenceCheckMarkingNodeVisitor`, shared with Forms); PHPStan's narrowing of `isset()`, around the read or before
  it with an early return, guards `$c['x']` and `getComponent('x')` after it. `isset()` runs the factory itself
  (`ComponentTreeRuntimeParityTest`).
- `getComponent('x', false)` is never reported: its `null` is the answer.
- **A `try` catching what a missing child throws is a guard.** A read inside the statements of a `try` whose `catch`
  catches `Nette\InvalidArgumentException` (`ExistenceGuard::THROWN`, what every supported line throws, pinned by
  `ExistenceGuardRuntimeParityTest`) or a supertype (`InvalidArgumentException`, `LogicException`, `Exception`,
  `Throwable`) is not `possiblyNoSuchComponent`. `CaughtReadNodeVisitor` marks each read with its catches, up to a
  closure, an arrow function or a class declared inside (they run at another time); `ExistenceGuard::caught()` resolves
  the names in the read's scope. A read in a `catch` or `finally` is not guarded. Trade-off: a `try` meant for another
  failure of the same statement also guards the read.
- A certain `noSuchComponent` inside such a `try` stays reported: the read can never succeed, so the code after it in
  the `try` is dead.
- The pending entry of a read the outside adds decide keeps the mark (kind `caught read`), so the end of the run drops
  the possible verdict too. In a template `{try}` compiles to a `try` catching `Throwable` and guards the same way on
  both Latte lines.
- A correlated condition is no guard: a child added under a condition and read under the same condition stays
  possible ([forms.md](forms.md)); such code needs an `isset()`. Recognising the correlation within one body is neither
  easy nor cheap; across methods it is not supported.

### A read already passed

`$c['x']` and `getComponent('x')` return the component or throw, so where the code gets past one, the component
exists. The first read of a component that may not exist is reported; a later one of the same component, on a path every
way to which passed a read of it, is not reported as possible. What the component holds is then judged by its
contents, as [after a check of it](latte-forms.md#a-check-of-a-container).

**How.** The scope after the read holds the fact, so branches, loops, `&&`, `??`, a ternary, `match` and an early return
are PHPStan's own merging of scopes. `PassedReadHandler` wraps PHPStan's handlers of an offset, a method call and a
static call ([workaround](phpstan-workarounds.md#reads-already-passed)) and `PassedReads` writes and asks the fact: the
type of a `PassedRead`, an expression made of the receiver and the name that no code has. The offset itself is not
narrowed, since that is a check's narrowing: it would change types and make a later `isset()` constant. A rule sees the
scope before the expression, so the read that proves is still judged.

- **A fact is kept only where a read may ask for it:** `AskedReadNodeVisitor` marks the reads whose name shares a component
  with another read of the function, or which stand beside a read by a name that is no literal; the others leave the scope
  as it is. The tags of a template are compared over the whole template, as `PassedTags` counts them.
- **Writing a fact asks for no type.** A tag's receiver is an expression PHPStan has not evaluated, so its type costs a
  whole resolution. The fact says only how the component was read; whether an override answered is asked by the read
  that needs to know.
- **Every mark of the component rules is set by one visitor**, `ComponentNodeVisitor`, which hands a node to the marks
  of its class (a new class of nodes a mark is read from joins its table, `ComponentNodeVisitorTest`): PHPStan calls each visitor for every node of every file it parses, a file only reflected or traced included.
- **Invalidation is that of a check** (`isset($c['x'])` before the read): PHPStan forgets the fact with the receiver, by
  another value, a call given it, `unset()` or `removeComponent()` on it, and keeps it over an add, an offset write, a
  call on something else, and in a closure created after the read. `testAPassedReadIsForgottenAsACheckIs()` runs the two
  side by side.
- **The same object** is the same expression as PHPStan spells it. A joined name (`'a-b'`) passes each component it leads
  through and is found by the split spelling; `$c->getComponent('a')['b']` and `$c['a']['b']` do not know of each other,
  nor do a local and the read it was assigned from, except as PHPStan links them.
- **A name** that is not constant counts by its expression where it is a variable, a property or an offset of them, until
  the scope forgets it; a call in a name proves nothing. `$c[$name]` proves nothing of `$c['x']`, unless `$name` is known
  to be `'x'`.
- **Not a proof:** what does not throw (`isset()`, `empty()`, `??`, `getComponent('x', false)` or with a throw argument
  that is not known, `?->` on the receiver) and an `unset()` target.
- **Not a proof: a read in a `try` whose `catch` catches a missing child**, by the test the guard above uses, also for the
  code after a `catch` that leaves. PHPStan enters a `catch` from the calls declaring the exception where there are any
  (`getComponent()` does), not from the reads that do not declare it, so the scope in and after the `catch` would hold
  facts of reads that failed. A tag of a form in such a `try` stays reported each time, as it is not guarded either.
- **An overridden `offsetGet()`** may give a component the container does not hold. A read by an offset that may run an
  override, of the class, a scanned subclass or a renderer, proves the next reads by an offset only, not `getComponent()`
  or `{control}`; `PassedReads` keeps every read and, apart, the reads by `getComponent()`, and asks
  `OverriddenReads` where only the first is known.
- **A certain `noSuchComponent` is reported at each read**, as before: the fact drops only the possible verdict, in the
  pending entries of the end of the run too.
- `render()` proves nothing for the template it renders: the template is analysed on its own, and no other narrowing of
  the renderer's code reaches it either.

## Scopes and outside actions

`src/Component/Access/` judges what code does with the inside of a component of another class
([guide](../components.md#what-of-a-component-is-public)). The shape of a form reads the tags in place of the code
outside its scope ([forms.md](forms.md#fields-added-from-outside-the-builder)); an outside add stays a reason of the
reads the [outside adds](#outside-adds) decide.

- **A scope is an `IContainer` class that is neither Nette's nor generic** (`ComponentScopes`). A class of Nette says
  nothing about whose component it is: `Form` and `Container` are filled from outside, a value typed `Control` may be of
  any class. A position keeps such a class (`Positions::held()`), as a check may narrow it to a scope. `Nette\*` classes
  declare no public interface of a scope, so `addText()` on an `OrderForm` is judged while a method of a first-party
  class or a trait of it is free. Events of Nette's components that are no forms (`onAnchor`, `onRender`) are free.
- **Nette's classes are recognised by their namespace, not tagged in a stub.** PHPStan does not
  merge two stubs of a class: `Form`, which phpstan-nette stubs without a docblock, has none in either order of the files,
  and of `Nette\Forms\Container` the later stub wins whole, so a tag there costs the types of `$onSuccess`, `$onValidate`
  and `getComponents()`. Stubs outside of `vendor` are reported as declared multiple times, those of packages clash
  silently.
- **A tag on a class of Nette is reported and allows nothing** (`ComponentScopes::writtenLinesOf()`): its lines would be
  inherited by every component of the project.
- **The position is read from the expression, not looked up** (`Positions`): the scope a component is in, the actor
  the code is for it, the path from the scope, and the scopes crossed on the way, each read of which is judged first. A
  variable stands for what the function assigns to it by position in the file (`FileBindings`). A parameter has no
  position: its caller is the actor. A closure's is told apart from the one of the method around it, which may have the
  same name.
- **A parameter of a callable is judged by its class** (`Positions::parameter()`), as nothing says who calls it with
  what. A method counts as a callable only where its own file uses it as one: a use in another file would make the
  findings of a method depend on files that do not name it.
- **An event's own object is free in its handler** (`EventHandlers`): the event gives it to whoever registered. The
  object is recognised by the class of the one registered on, as the arguments an event passes are not declared; where
  that class is not known (a parameter, `$this` of a static closure) every parameter of the handler is free. Free is a
  position of no scope for `anyone`, so a scope below it is entered as by other code.
- **A check names the scope the tree does not** (`Positions::narrowed()`): under a computed name `$c = $this[$name]` is
  of no known class, and the check of `$c` proving a scope enters it, so what is done inside is an outside action.
- **A component without a sign of where it is attached is judged by its class** (`Positions::found()`): a value of a
  collection, a list, a reference, `static` or `global`. The code is its parent where its class creates such a child by
  a factory, else anyone. A value known only as a class of Nette may be of any component and is not judged.
- **A getter gives a part of its object** (`Positions::ofMember()`): the path is read from the `return`s
  (`GivenComponents`), a property of the object is a component inside of no known name, and a component the method creates
  or gets elsewhere is the caller's. The way to it is not judged, as the class offers it; what is done with it is.
- **A callable a component was given is not followed** (`Callbacks`): handing it a part of its own is
  `outsideActionOpaque` unless a line allows the parent to add, remove and change it. What a factory builds is the child
  of its name already. The code a closure is of is the class of `$this` in it, so a bound one is of the bound class.
- **The creator is the parent until the component is attached**, so a component created, cloned, or held in a property
  or a script's unassigned variable is at the position `parent`.
- **One finding per action**: a read the code goes on from, hands over or assigns to a variable it uses is judged as a
  part of that (`JudgedReadNodeVisitor`, marked at parse time).
- **`changeNotFollowed` is found by the same walk** (`OutsideActionRule::ofUnfollowed()`): an add inside the scope of the
  code, which no scope finding speaks about, whose way from `$this` starts by a name `WrittenNames` does not give
  (`Position::getStart()`). The index of the forms reads the names by the same class, so what the finding leaves out is
  followed; a name only its type knows (a checked parameter) is not. A loop over `$this->getComponents()` starts so too
  and has a wording of its own, but the same identifier: the cause and what it hides are the same, and a renderer
  walking the tree adds nothing. A name below a literal one opens its container
  ([forms.md](forms.md#fields-added-from-outside-the-builder)) and is not reported. Removals and changes are not either:
  the shape does not follow those of another method under a literal name.
- **A getter and a hand-over are walked for the same finding**, on demand only: a position keeps the call of the getter
  (`Position::getGetter()`), whose body is read (`GivenComponents::startOf()`) once something is added to what it gives.
  An add of a callee is reported at the add by `UnfollowedAddRule` at the end of the run, once whoever hands the
  component over, so a method called with literal names too has one finding, and the literal ones stay followed. The
  caller depends on the text of the adding file (`HandedAddValueExtension`), as the finding names its line; an add in
  code that is not first-party is reported at the call. A parameter of a class that is a scope enters it, so handing it
  over is the scope finding. Code without a readable body is no finding: nothing says it adds.
- **A callee acts for the call** (`HandedUses`): its body is read for what it does with the parameter, a bounded number
  of calls deep, and the files read are declared as dependencies through `ComponentTreeValueExtension`. A callee without a
  readable body is `outsideActionOpaque` only for a component inside a scope: a scope handed over whole is taken to be
  used through its own methods.
- **A template is judged by the same rule, as code of every class rendering it** (`TemplateActors`): `$control` is a
  position per renderer, a read is outside for the renderers that are not of the scope, and some of them allowing it makes
  the finding possible only. A read whose type is the renderers' common class is followed by the component tree
  (`ScopeWalk`). Nothing is handed over in a template: a component given to a filter or a tag is a read. Names of form
  tags are known at the end of the run only, so `LatteFormsRule` judges them (`FormScopeReads`), by the classes in the
  form's shape, and stays silent where the tag opening the form is reported.
- **A line is inherited and adds up** (`ComponentScopes::linesOf()`), unlike the other class tags: the tag says what is
  allowed, and an object of the subclass is passed where the parent class is expected. `generic` is read from the class
  alone: it says how this one class is meant.
- **The name of a class in a line is resolved as PHPStan resolves names in PHPDoc**, by the name scope of the docblock
  (`ComponentScopes::namesOf()`), a stub's own for a class described by one.
- **`subclassRemove` and `subclassChange` need a certain answer of the tree**: the parent class holds the component on
  every path.
- **A replaced factory is compared with the one it replaces** (`ReplacedFactoryRule`, `ReplacedFormRule`), each traced for
  an object of exactly its class, so that neither answer is joined with the other. `ChildAnswer::getContents()` lists
  what the one trace holds below the component, which takes no trace per path. Required is what the parent class's one
  has on every path; missing is a name a container closed in the replacement lacks on some path; a container open there,
  a class or a value type not known is not judged. The forms rule compares only fields the tree finds of the class
  expected, so a path is reported once. An override returning what the parent's factory gave is no replacement: its
  actions have findings of their own.
- **A forbidden read keeps its type, in an open project too.** A project using the library gets the finding for what it
  does against the scope, so the component's own code decides what is inside. What a line lets others do weakens no type:
  the traces count it as they count any code.
- **A tag's path is checked at the end of the run** (`ScopeTagPathRule`, `ExistencePendingJudgement::TAG`), as other code
  may add the component; only a certain "never" is reported.
- **A line is used where the judge asks for what it allows** (`ScopeUses`, noted by `AccessJudge` and
  `ReplacedFactory`), so a part is unused exactly where removing it brings no finding. A forbidden action counts too: the
  lines answering a part of it stay. What the analysis does not know counts as a use: a name chosen at runtime is any
  name, and unread code given a component does every action to it and below it. The class of an `add` is not compared: a
  wrong one is a finding at the add.
- **Uses are credited to the class declaring the line**, so a line of a parent class is used through any subclass and
  reported once. `any` and `anyone` are never narrowed: they name no part to take away.
- **Nothing asks for a `subclass` to add, write, read or handle**, as it needs no line, so such a line counts as used
  once the class has a subclass.
- **Unused lines are judged at the end of the run** (`UnusedScopeTagRule`) from the lines and uses each file sends, so a
  warm run sees a removed last use. It runs after `LatteFormsRule`, which judges form tags at the end of the run and
  leaves their uses in memory; the order is the order of definition in `extension.neon`. A line reported for another
  reason is not reported again, and a run over some files reports none.

## Outside adds

`Component\Adds\ComponentAdds` answers, for a class C and a name N, what may add N to an object that may be of C after
its constructor. The existence rules ask it where the tree's only reason is "a later method may add a child"
(`ChildAnswer::getPresenceIfClosed()`, a single name): nothing found, the presence is the one the constructor leaves,
and the subclass reason stays only for a class that is not final in a library (the core's `PackageType`, as for
[uncalled methods](principles.md#uncalled-methods): in a project nothing outside first-party code can extend the
class); something found, the tip names up to three adders (class and method, or a function's or script's file) and
"others". An anonymous class is not asked: it is known only where its declaration is analysed, not at the end of the
run.

The facts come in two tiers: the syntactic index (`ComponentAddIndex`) for files the run did not analyse, so a run of
one file is as certain as a run of all, and facts the workers of analysed files refined by PHPStan's types, which are
trusted (`@var` and PHPDoc included, as for template values). Every judgement depending on the adds runs at the end of
the run, one code path ([below](#judged-at-the-end-of-the-run)).

### The index

`Component\Adds\ComponentAddIndex` keeps, per project file (`%paths%`), plain facts of every write that may add a child
to a container, anywhere in the file (methods, closures, functions, the top level):

- **The writes**: `addComponent()`, `offsetSet()` (also static, `parent::addComponent()` adding to `$this`), an element
  write (`$x['name'] = …`, `$x[] = …`, `??=`, destructuring and `foreach` targets), a dynamic method call and a callable
  array that may name either. Each keeps the name it spells (a literal, a class constant, none), the classes a `new`
  written there creates, and where its receiver may come from (`$this`, a `new`, a declared type, a property, a call's
  declared result, a child of `$this`, an element, an iterated value, a constructor's parameter, a static property,
  unknown). An increment or decrement is never an object; a two-element array whose second element cannot be a string
  (a number, an array, a closure, `null`, an operator's result other than a concatenation) is a list, no callable, as is
  the array a destructuring assigns into.
- **The value filter**: `addComponent()` takes an `IComponent` and `offsetSet()` passes its value to it, so a write
  whose value cannot be a component throws a `TypeError` and is no fact: a closure, an arrow function, an array, a
  literal (an interpolated string included), `null`, a boolean, an operator's result other than `??` and `|>`, a cast
  other than `(object)`, a variable every assignment of which is one of those (or a scalar-typed parameter, or one no
  statement assigns). A `new` keeps its classes and the judgement drops the fact where none implements `IComponent`
  (`new static`, a trait's `new self` and an unknown class may). An operator writing back into a child
  (`$c['x'] .= 'y'`, `$c['x']++`) adds nothing. Anything else may be a component: a call's result, a property, a
  class-typed parameter, a script variable (the including code may set it), a variable a reference, a by-reference call
  or `extract()` may set. `ComponentAddsRuntimeParityTest` pins the runtime on every line.
- **Following values**: the hops of one expression (a call chain, a property, an element) are followed to its end; six
  assignments are followed back from a value, beyond them it is unknown. `$this` of a trait is, in a project, an object
  of a first-party class using it, directly or through another trait (in a library any object). A variable no
  statement assigns is undefined, and so is an array once written, unless a call may write it by reference (one of
  PHP's functions where its reflection says so, any other call it is passed to), a closure captures it by reference, or
  a variable variable, `extract()`, `include` or `eval()` may set it; a destructuring or a reference makes it unknown.
- **Hands and declarations**: every argument that may be an object handed to a call, with the callee (for a
  constructor also the names the arguments spell), and the classes, interfaces and traits the file declares with the
  supertypes and traits they name and the methods they declare.
- **Cost bounds**: a fact equal to an earlier one of the file is kept once (the line is not part of a fact). Each body
  is walked once for what it assigns and what may set its variables, so a script of thousands of element writes costs
  its parse, not its square. A variable reassigned in a loop of calls keeps at most 16 origins
  (`ComponentAddExtractor::MAX_ORIGINS`), beyond which it is unknown: without the cap the facts of the library's own
  `src/` took 183 MB, with it 2.3 MB.

A file a run analyses is extracted by its worker from the syntax tree PHPStan parsed, the extraction kept in PHPStan's
cache directory under the file's path and content hash (`TypedAddsCollector::FORMAT_VERSION`), so an unchanged file is
not walked again. Every other file is extracted at the end of the run when a judgement needs it, kept in one entry of
the cache directory, each file under its content hash (`ComponentAddIndex::FORMAT_VERSION` and the PHP version salt),
as JSON with a run of facts of one class and member under one head (serialised where a name is not valid UTF-8), so an
edited file is read again.
Loaded PHP extensions are no salt input: what they could change in the facts (PHP's functions writing by reference)
is covered by the core's `PhpstanConfigSalt` rule for runtime-only symbols.

### What gives a reason

`ComponentAdds` reads the facts in file order and stops at the fourth reason (`allReasons()`, which
`dumpComponentAdds()` reports, reads them all). It decodes a file only when a judgement reaches it and types a value
only where the fact may answer: an add under another literal name stays encoded; a fact whose value cannot be an object
or that hands it to no code that may take an object is dropped for every later judgement; a call on `$this`, `self` or
`static` of a method the class declares runs first-party code without reflecting the class. The first-party classes a
reason may name (a subclass, a user of a trait) are found in the declarations first (`DeclaredHierarchy`: a candidate
only if a declaration of its name or of a first-party supertype names C, or a class outside first-party code it reaches
is C or a subclass by reflection; a subclass also only if a declaration in its hierarchy or a reached class outside
first-party code declares the factory or `createComponent()`, a trait outside first-party code counting as declaring
anything); only a candidate is reflected. A reason is:

- **an add of N, or of a name that is no literal, whose receiver may be of C** (an ancestor or a subtype; an object a
  `new` creates only when its class is C or a subclass). An add to `$this` in the constructor of C or an ancestor is
  the construction the tree traced and does not count; one in a closure there does.
- **a constructor's parameter**, in a project, is what the calls of that first-party constructor in first-party code
  pass at its position, by name or unpacked (`new`, a subclass's `parent::__construct()`, `new static` in an ancestor),
  narrowed to the declared type: a grid forwarding its `?IContainer $parent` to a vendor grid's constructor adds itself
  only to the containers the calls name; a call passing nothing, `null` or a value of another class adds it to none. A
  call the index cannot resolve (`new $class($x)`) hands its arguments to unread code.
- **an object that may be of C handed to unread code**: a constructor, method or function outside first-party code and
  outside nette/* whose parameter accepts C; a call it cannot resolve (a dynamic call; a method the class does not
  declare where no subtype nor trait outside first-party code declares it, [the call index](#untyped-values) rule 10);
  nette/application's form constructor, which adds the form to the container it is given under the given name
  (`new Form($this, 'name')`). PHP's own functions and classes add nothing, except the functions calling a callable
  they are given (`call_user_func()`, `call_user_func_array()`, `forward_static_call*()`, `iterator_apply()`,
  `register_shutdown_function()` and the array functions with a callback), which hand the callable what they pass it
  (the arguments after it, the items of the array of arguments, the elements walked) as a call of that callable: a
  string or `[$object, 'name']` naming a function or a method, a first-class callable, any other value a call it cannot
  resolve; a closure written in the call is read instead (`ComponentAddExtractor::invoked()`). Excepted also are a
  closure bound to the object (`Closure`) and the reflection methods that may run code or write the object: `invoke()`, `invokeArgs()`,
  `getClosure()`, `newInstance()`, `newInstanceArgs()`, `setValue()`, `setRawValue()`, anything of lazy objects.
  `setValue()` may write `Container::$components` directly, so it counts whatever property it names. A reflection
  constructor and `getValue()` (which runs at most the object's own hooks and magic methods, whose adds are facts of
  their own) do not. A method nette/* declares (`__call()` included, also through `Nette\SmartObject`: an event
  `$x->onClick(…)`, `Html::title()`) and a class of the library itself (the Latte runtime models
  `OriPhpstan\Nette\Latte\Runtime\*`, whose bodies never run) add nothing; nor does code of a package that does not
  relate to the component model ([below](#packages-that-cannot-work-with-components)). "Handed" is judged at the call,
  by the argument's type and by what the value holds (`ComponentAddExtractor::contents()`, position
  `ComponentAdd::HELD`: unread code may reach it, a parameter of a first-party constructor is never it):
  the items of an array written in the call, at any depth, and of a local the elements and properties the body writes
  into it (`$list[] = $c`, `$box->c = $c`, `array_push()`), the items of the arrays assigned to it and what a local
  assigned to it holds; an unpacked argument or an array whose items a PHP function passes on spreads what the
  body puts into it, the items of what gives it, and the unknown where neither tells them all (a parameter without a
  PHPDoc of its items, an array another call may write, a cast: `spreadsUnknown()`). PHPStan's type of the items decides
  where it knows them (`TypedAddSites::ITEMS`), so data passed on in arrays opens nothing in a component; `mixed` items
  of a variable, of a function's result and of a receiver of no known type are left to the syntax, and undocumented
  items of an array a component gives count (`ComponentAdds::itemsOfComponent()`). Not followed: an object a
  constructor or a method stores in another object (`new Box($c)` handed on), and a local written in another body. A
  value of a known type is no reason for an unrelated class (a string read from a typed array, a
  vendor event array written by `$grid->addAction('x')->setIcon('i')->onClick[] = …`); a receiver of a nette/* method
  is handed nothing (`$this->presenter->flashMessage('Saved.')`), while an untyped or `mixed` value handed to unread
  code may be any object (`ComponentAddsReasonsSpawnTest`).
- **a first-party subclass** declaring `createComponent<N>()` or overriding `createComponent()`, `getComponent()` or
  `offsetGet()` (either may give a child under any name; an `offsetGet()` override counts for a `getComponent()` read
  too).
- **an ancestor or trait of C outside first-party code and nette/***, whose methods may add to the object itself.

`ComponentAddsRuntimeParityTest` pins on the installed lines that an element write adds under the name it spells, one
without a name under the child's own name, that the form constructor adds itself, that `setParent()` alone adds
nothing, and that no other method of nette/component-model, nette/application and nette/forms adds a child to a
container it is handed.

### Judged at the end of the run

A read the adds decide depends on every file, so it is not judged in the analysis of the file holding it. The existence
rules (`ComponentExistenceRule`, `TemplateComponentExistenceRule`, the forms' unknown access rule, the template's form
macros `PendingFormMacroRule`, and `dumpComponentAdds()`) emit a pending entry (`PendingExistenceCollector`,
`PendingTemplateExistenceCollector`: what is read or checked, the name, the class or type named in the message, the
line, the tree's partial answer of each class or renderer `ChildExistence::partial()`, and for a template the
provenance tip); a finding not depending on the adds stays in the analysis. `ComponentAddsJudgementRule`, a
`CollectedDataNode` rule, runs in PHPStan's main process over the cached and fresh data of every run and judges each entry
through the area's `Component\Tree\PendingJudgement` (tag `orisai.nette.component.pendingJudgement`), with the verdicts
the analysis uses (`ExistenceVerdict`, `TemplateExistenceVerdict`), joined per renderer, deduplicated by file, line,
variable and name, in file and line order.

The facts it judges (`CollectedAddFacts`) are, for every analysed file, what its worker read (`TypedAddsCollector`:
the syntactic facts of the file's own syntax tree, no second parse, with each expression's position) refined by the
types PHPStan gave those expressions (`TypedAddsSiteCollector`); for every other first-party file the index's facts,
read on demand and kept per content hash (`ComponentAddIndex::entriesExcept()`). A run that analysed every file reads no
entry and hashes no file.

**What a worker sends**: only facts that may give a reason for an object of some class (`ComponentAdds::mayGiveReason()`,
the judgement's own drops that need no other file: a value that cannot be an object, a written value that
cannot be a component, a call on `$this` running no unread code, a call no code of which may take an object at the
position unless a receiver PHPStan may type as `mixed` of a component may widen it). A fact whose answer needs other
files (a constructor's parameter, `$this` of a trait) is sent, as is a constructor's call that may pass a value to a
constructor whose facts the run reads. Of the types, only those of the sent sites; of each declaration only the methods
a judgement asks about (`createComponent*()`, the own methods a sent call names). A file with none sends an empty
array, which tells the end of the run it was analysed. Each distinct fact is judged once per worker. One string per
file (`Packed`: JSON, serialised where a name is not valid UTF-8).

**The end of the run reflects nothing on a run of every file.** A read is pending only on a container, so a fact whose
value is no object of one (a trait, a final class that is no container) is not sent. For every sent fact the worker
resolves what the judgement asks (`ComponentAdds::resolvedOf()`: whether the value may be any object and of which
classes, the name an add adds, the code a hand's call runs and whether its parameter may take an object of which
classes) and profiles each class named (`ClassProfiles::of()`: interface, final by keyword, trait, container, its
container ancestors; an anonymous class is unknown). The site collector profiles the classes PHPStan types a site as;
the worker of a pending read sends the container's profile, its ancestors outside first-party code and what each of its
methods runs (`PendingClassCollector`), the worker of a container's file what a subclass reason needs. Two classes are
then related by set membership over strings (`ClassProfiles::related()`, `isA()`, what `ObjectType::isSuperTypeOf()`
would ask), and a pair reads only the facts naming a related class (`ComponentAdds::candidatesOf()`). What a fact's own
worker cannot tell is resolved by the workers that can:

- **A constructor's parameter** (`passedTo()`) is a reference (`Ref`: class, position, parameter name, the declared
  type it narrows to, the class's first-party parents); the worker of every call of a first-party constructor sends,
  per parameter it passes to and per declared type, the value narrowed to that type (`Passes`, `passesOf()`, declared
  types from the constructor's reflection as `AddContext::typeOrigins()` reads them from the syntax). The end of the
  run joins those of the calls running the constructor. A chain of forwarding constructors, `new static`,
  `$x->__construct()` and a file no worker analysed still make the judgement reflect.
- **`$this` of a trait** (`traitUsers()`): the worker of each first-party class using a first-party trait, itself or
  through an ancestor, reads the trait's facts (as the trait's own worker extracts them, from the same cache entry or
  the shared rich parse; PHPStan analyses the class again when the trait changes) and resolves those `$this` decides
  with `$this` an object of the class (`traitResolutions()`); a class whose parent uses the trait sends only what
  differs. The end of the run joins them (`joinedForUsers()`).
- **A value or callees still unknown** (a type ClassProfiles cannot describe, a call on a constructor's parameter) is
  marked unknown rather than the whole fact: the judgement asks first what the worker did tell (the name, the sites,
  the value before callees whose parameters ClassProfiles cannot describe, the callees before an unknown value) and
  reflects only where those do not settle it.

`JudgementStatistics` counts the facts typed, the classes reflected and the judgements that fell back to reflection;
`ComponentExistenceResolvedTest` and `ComponentAddsWorkerResolvedTest` pin all three at zero. A reading file is not
analysed again when an add appears, changes or goes away elsewhere: its entry comes from the result cache and is judged
anew (`ComponentAddsInvalidationTest`). The tree's answer still depends on the files it read
(`ComponentTreeValueExtension`). Line ignores, `ignoreErrors` and baselines apply to these findings as to any
(`ComponentAddsJudgementSpawnTest`).

**PHPStan's follow-up error stays beside the finding.** A read the end of the run decides keeps the component model's
type (`IComponent`) while the workers analyse: the verdict needs every file's facts, a type from the traced shape could
disagree with it, and an answer at index time would make a warm run compute. So PHPStan's own error on the same line
(`method.notFound` on `IComponent`, an offset or a property on it) stands beside a certain `noSuchComponent`, whose tip
says that error follows from it (`ReadFollowUpNodeVisitor`; `WarmRunCostSpawnTest`'s `HelperFormControl`: a helper's
read where another class adds to a component of the same name).

### Typed facts

A type refines a fact only by removing it: a site counts where its syntax counts and its type does not exclude it (a
receiver or handed value PHPStan types as classes none of which may be the class, a written value that cannot be an
`IComponent`). A call on a receiver the syntax cannot type, or types as a class not declaring the method (a select box
read through `IComponent`), runs the methods of the classes PHPStan types it as: the syntax's call gives a reason
whatever its value, so the types can only remove it. Typed facts are therefore a subset of the syntactic ones by
construction (`TypedAddsParityTest` lists what the types remove), and a run of some files is never more certain than a
run of all.

- A body reaching its variables in a way PHPStan does not model (`extract()`, a variable variable, `eval()`,
  `parse_str()` without a target, `get_defined_vars()`, in a function-like an `include`) keeps its syntactic facts
  unrefined (`UntypedScope`).
- The top level of a script is refined, the types PHPStan gives its variables (`@var` included) trusted.
- A trait's body is never refined: PHPStan analyses it in each using class, with `getFile()` and the collected data of
  the class's file, while its facts' positions are the trait file's. Refining it needs the types of every context it
  runs in, joined (every first-party user analysed, the trait's sites asked for in each user's worker).

### Untyped values

An add through a value the analysis has no reason to connect with components is not counted, as closed shapes apply to
outside adds: code doing that gets a false "does not exist" and must type the value. A call on a `mixed` value outside
component context is likely irrelevant; inside an `IComponent` it may matter. Both tiers apply the same rules
(`ComponentAdds`), the syntactic one more conservatively where it cannot tell. Pinned in both tiers by
`TypedAddsParityTest` (`Doubles/Component/TypedAdds`), `ComponentAddsReasonsSpawnTest`, `ComponentAddsUntypedSpawnTest`.

1. **Typed values.** A receiver or handed value whose type may be the class (a related declared type, `$this` of its
   hierarchy, `new` of it, a union with one) counts; so do wide declared types that are not `mixed` (`IContainer`,
   `IComponent`, `object`, `ArrayAccess`). **A collection is no container; its elements are judged by their type**, for
   the adds and the removals alike: an array (`array<IComponent>`, `list<Control>`, a shape, nested arrays, an alias, a
   recursive type) is no receiver, so `unset($components[0])` detaches nothing and `$components['x'] = $c` adds nothing;
   an `ArrayAccess` object is judged by its object part. An element (`$c[0]`, a foreach, a callback of
   `array_map()`/`array_walk()`, a destructuring, `current()`/`reset()`/`array_pop()`, a generator's yield) counts where
   its type may be the class. An array parameter whose PHPDoc names a non-scalar type (a class, an alias, a shape key's
   type) is read by its declared type (origin `declared`, typed by reflection), so an add through
   `foreach ($containers as $c) $c['x'] = …` of an `array<IContainer>` parameter counts; a PHPDoc of scalars and arrays
   of them keeps it data. Walking what an iterable may hold (`ComponentTypes::mayContainComponent()`) keeps the types
   seen, by cache description, and stops at 16 levels of different types answering "may", so recursive types
   (PHPStan's `RecursiveType`, a recursive alias) end ([phpstan-workarounds.md](phpstan-workarounds.md)). Pinned by
   `ComponentAddsUntypedSpawnTest::testAnElementOfACollectionOfComponentsIsAComponent`, `ComponentTypesTest`,
   `InferenceFormCloneRuleTest::testCollectionsOfComponentsAndTheirElements`.
2. **An untyped (`mixed`) value counts only in component context**: produced by a call, a property or an element of a
   receiver typed as an `IComponent` (`$this->getComponent($n)`, a `mixed` getter of a control), or, in the syntactic
   tier, which cannot tell where a value it cannot follow comes from, inside a method of a component class. A `mixed`
   parameter of a service, a legacy script's variable (`$db->query($sql, $params)`), a database row is no container: no
   receiver of an add, and handing it to unread code opens nothing. The typed tier leaves a variable holding `mixed`,
   and an expression PHPStan types as an error (`$button->parent->parent`), to the syntax, which follows its
   assignments. The receiver of an element write (an assignment's target PHPStan visits
   as no expression) is typed from the assignment.
   - **An untyped property is data unless proven a component** (`ComponentAdds::propertyMayHold()`, one judgement for
     adds and removals, both tiers); calls keep their component context. It judges a property declared on every class
     the receiver may be, with no native or PHPDoc type, not static, not of a trait or an anonymous class; a dynamic or
     magic property and a property of a trait's `$this` keep the rules above. Proven by a write of the code allowed to write it (the declaring class, its traits, for a protected
     property its first-party ancestors; on any object, closures in them included), each value judged by the origins
     the adds follow (`ComponentAddExtractor::propertyWrites()`): a `new` of a component class, a value whose object
     part is a component class, an unknown class or `object`, an untyped value in component context. `stdClass` or a
     service class is no proof, a `Control` is. A write into an element (`$this->items[] = $c`, `array_push()`) proves
     the elements only. A promoted constructor parameter is a write of its value; PHPStan's own inferred type of the
     property (a private property written in the constructor) decides as any type. It counts as possibly a component
     where a write cannot be judged or seen: a public property, a protected property of a class not final by keyword, an
     unreadable file of that code, a reference (`=&`, `foreach (… as &$v)`, `[&$x->items]`), a destructuring or foreach
     target, a property named by an expression, the property handed to a call that may take it by reference. The
     functions that only reorder or remove (`sort()` and the like, `array_pop()`, `array_shift()`, `array_splice()`
     without a replacement, the pointer functions) are no write; a default value is never an object. The files read are
     value dependencies of the analysed file (`ComponentTreeValueExtension`, through `bodiesRead()`); writes reading one
     another are judged to a fixpoint. Pinned by
     `ComponentAddsUntypedSpawnTest::testAnUntypedPropertyIsDataUnlessItsWritesShowAComponent` and
     `InferenceFormCloneRuleTest::testAnUntypedPropertyIsDataUnlessItsWritesShowAComponent`,
     `testAnUntypedPromotedPropertyOfAComponentCounts`.
   - **The items of an undocumented array property are uncertain**: a property declared `array` or `iterable`, or whose
     inferred type is one, that no type says the items of is judged as an untyped one for what it holds. Beside the
     writes that prove a component, an item no declaration types counts: one of an undocumented array parameter
     (`__construct(array $items) { $this->items = $items; }`), an untyped parameter written as an element. Items its
     writes show as data, and documented ones (`array<string>`, `array<mixed>`), do not count. What could be typed and
     is not stays uncertain: nothing more is traced only to make up for a missing type, the fix is to type it. Pinned by
     `ComponentAddsUntypedSpawnTest::testTheItemsOfAnUndocumentedArrayPropertyAreUncertain`.
   - **An untyped parameter** of the body, other than a constructor's, is what the callers pass (origin `untyped`). It
     counts where the body shows component evidence (`ComponentAdds::untypedEvidence()`, both tiers): the body creates
     a component (`new` of an `IComponent` class), calls a method or function whose declared return type, PHPDoc
     included, is a component type (a child read `$this['x']`/`getComponent()` too), or another parameter or the return
     is of a component type (`object` included). `$this` being a component is no evidence, or every method of a control
     would qualify. The extractor records the evidence with the origin (`['untyped', E, method, position]`, E the
     classes created, the origins of the calls and element reads, the native class types of the signature, `d` where a
     doc comment may declare more); the judgement types it by reflection in the worker of an analysed file. Where the
     syntax cannot read a declared type (`*`: `new` of a class named by an expression, a receiver it lost, an `object`
     in the signature, a closure's doc comment, more than 64 atoms) and for a known callee declaring no return type, the
     parameter counts. **A dynamic call is no evidence** (a method, static method or function named by an expression,
     a call of a value such as `$condition($item)` or a captured `use` variable): it declares no type the rule could
     read. A variable a closure captures by value, or an arrow function reads from its creator, is what the creating
     body's variable may be, so `use ($presenter)` … `$presenter->link(…)` shows what that call returns; one captured by
     reference stays unknown. **A declared component return is evidence only where a return may give a component from
     elsewhere**: not where every `return` gives `$this`, a scalar or `null`, a bare `return;` included
     (`FunctionReturns::returnsNothingElse()`); so `/** @return static */ setItemId($id) { …; return $this; }` and
     `none($x): ?Control { return null; }` show none, `find($name): ?Control { if (…) { return null; } return
     $this->other; }` does. An unreadable body keeps its declared type as evidence, its doc comment counting with its
     `@param` tags only (atom `p`). Examples: `attachTo($parent)` adding `new Control()` to `$parent` counts;
     `handleRemove($id)` passing `$id` to a database call does not; `function ($item, Html $el) use ($condition) {
     $condition($item); }` does not, the same closure with a `Control $el` does. Trade-offs: a method whose only sign of
     a component is a dynamic call returning one, or a fluent setter receiving a container untyped and adding to it,
     gets a false "does not exist" until the parameter is typed. A parameter showing no evidence is
     [followed from its call sites](#adds-follow-call-sites-into-an-untyped-parameter).
3. **A call on an untyped receiver** counts for the class only where the receiver has component context and the class
   has the method (or `__call()`); it is then judged as a call of the class's own method (its body if first-party, the
   vendor rules otherwise). A dynamic call stays a reason (its method is unknown). A static call on a class an
   expression names (`$grid::create($parent)`) is, in the syntax, a call it cannot type (`ComponentAdds::CLASS_RECEIVER`,
   a reason for every class); the typed tier (site kind `s`) runs the method of the classes PHPStan types the
   expression as (an object, or a `class-string<T>` naming `T`); any other string may name any class and stays a
   reason, so typed facts stay a subset.
4. **An element write on an untyped receiver** follows rule 2 for the receiver; the value filter stays.
5. **An explicit `mixed` is data; a missing type is not** (`ComponentAdds::isData()`). A value, parameter, return or
   property declared `mixed` (native, `@param`, `@return`, `@var`, so also nette's `mixed` getters such as
   `getParameter()`), and a call or property read on it, is no container in either tier; a vendor parameter declared
   `mixed` takes nothing. The syntax drops a parameter whose native type or the `@param` tag PHPStan takes says `mixed` (origin
   `none`); the types read it from reflection and PHPStan's scope (`MixedType::isExplicitMixed()`,
   `TypedAddSites::UNRELATED`). A template type is not data. Reason: an explicit `mixed` means data (scalars, null,
   recursive arrays, `stdClass`) PHPStan cannot express well; an implicit one is a missing type that may be a
   component. Trade-off: code declaring `mixed` where it means "any object" gets a false "does not exist".
6. **Nette's data getters give data** whatever they declare (`NetteDataGetters`): a call resolving to a listed method
   nette declares on a listed class or a nette subclass (`getValue()`, `getRawValue()`, `getHttpData()`, `getValues()`
   (`object|array`), `getUntrustedValues()`, `getUnsafeValues()`, `Html`'s `getText()`, `getHtml()`, `getAttribute()`,
   `getName()` and magic `get*()` getters, `IRequest`'s accessors, `getParameter()`/`getParameters()` of a component
   and of an application request) and the magic `$control->value`, in the syntax's reflection (`returnType()`,
   `propertyType()`) and in the types (`TypedAddSites::describe()`). A first-party override is judged by its own
   declared type. `NetteDataGettersParityTest` runs each getter on the installed line for absent and submitted values
   and checks each listed method exists and declares no component return type.
7. **A presenter is the root of the tree.** A value every origin of which is a child read from a container (`child`, a
   `getComponent()`, `offsetGet()` or `createComponent*()` call, an element on an `IContainer` receiver, an iteration
   of `getComponents()`/`getControls()`) is never a presenter (`ComponentAdds::readsChild()`, a mark the value
   carries): a judgement for an `IPresenter` class drops it, in both tiers. Trade-off: Nette allows attaching a presenter as a child; the analysis does not support it.
   - **A fluent call on a child keeps the mark only where the callee returns `$this`**: on every `return` of the
     method each receiver class resolves to (`ComponentAdds::returnsThis()`, `FunctionReturns::everyReturnsThis()`,
     the body read through the shared rich parse, vendor and first-party alike). `$form['x']->setOption('a', 1)`
     (nette's `BaseControl::setOption()`) and a chain of such calls stay a child; `clone $this` under the same declared
     type does not. A nullsafe call (`getComponent('x', false)?->setOption(…)`) and `?? null` keep it: the other
     outcome is `null`. A receiver of unknown class (an element read typed `IComponent`), a method without a body and an
     internal one do not qualify.
   - **A known override is checked**: each class and method the mark relied on is a hop, and a first-party class deriving from the hop's class that overrides the method without
     returning `$this` on every return (`clone $this`, an abstract redeclaration) breaks it (`ComponentAdds::hopsBroken()`).
     The worker of each first-party component class's file sends the methods it so overrides whose parent's method
     returns `$this`, with the class's ancestors (`fluentOverridesOf()`), so the end of the run checks the hops by set
     membership; a class no worker read is reflected. Both tiers check the
     classes first-party code declares (the subclass reasons' universe). An unknown override (a package's subclass, a
     class outside `%paths%`) is taken to return `$this`; trade-off: a vendor subclass overriding a fluent method to
     return another object is not supported. A first-party body read is a value dependency of the worker's file
     (`ComponentTreeValueExtension`); an edit of an override changes its own file's collected data.
8. **A child of a form is a form part.** A value every origin of which is a child read from a `Nette\Forms\Container`
   (`$form['x']`, `getComponent()`, `offsetGet()`, `getComponents()`/`getControls()` iterated, a `$this['form']['x']`
   path whose container the tree knows as a form container, a fluent call on such a child as in rule 7) is a form
   control or form container (`readsChild(…, true)`): a judgement for
   a `Nette\Application\UI\Component` that is no `Nette\Forms\Container` (a control, a presenter) drops it, in both
   tiers (`ComponentAdds::isApplicationComponent()` over the profile, `mayBe()` over a type). A pending read on a form
   container subclass is not excluded (it is the Forms shape's anyway). An `addX()` result is not marked: its declared
   form control type already relates to no application component. A class that is an application component and
   implements `Nette\Forms\Control` without being a form container is taken as an application component. A value
   typed as a form container (a replicator included) or a form control relates to no presenter or control by its class
   (`ComponentAddsReasonsSpawnTest::testACallOfACallableHandsItsArgumentsByTheirTypes`); one typed as the interface
   `Nette\Forms\Control` does relate. Trade-off: Nette does not forbid adding an application control to a form
   container; the analysis does not support it.
   - **The parent of a form part is a form part** (`ComponentAdds::parentIsFormPart()`): `getParent()` or magic
     `->parent` on a receiver declared as a form control that can be neither an application component nor a form
     container (every `BaseControl` subclass; the `Control` interface alone does not qualify), on a child read from a
     form container, and on a form container that cannot be a form (`Nette\Forms\Form` is no supertype of it;
     `Nette\Forms\Container` itself, `Form` and `UI\Form` do not qualify). The parent of a form and the parent of a
     parent are not marked: the first parent may be the form. `lookup(X::class)` with a literal class keeps the class
     in the call's origin (`lookup:X`, `ComponentAdd::LOOKUP_SEPARATOR`) and is typed as X where the receiver is a
     `Nette\ComponentModel\Component` (its `lookup()` is final); any other argument keeps the declared type. A chained
     call on a nullable declared return (`$button->getForm()->getParent()`, a conditional return type included) is
     typed by the non-null part (`ComponentAddsReasonsSpawnTest::testTheParentOfAFormPartIsAFormPart`). Trade-off: a
     form control attached to something that is no form container is not supported.
9. **A call of a value** (`$callback($replicator, $parent)`, a `callable` or `Closure` parameter, a captured variable)
   contributes one hand fact per argument that may be an object; the callable itself is not handed. Each argument is
   judged by its own type; a declared signature (`callable(A, B): void`) does not narrow it, since a compatible callee
   accepts at least the declared types, so a parameter declared `IContainer` still takes a presenter.
10. **The call index: a method the receiver's type does not declare, nor `__call()`, runs its implementations** in the
    subtypes of the type and the traits outside first-party code (`ComponentAdds::implementationsOf()`): the files the
    registered Composer autoloaders load (class map, PSR-4, PSR-0, fallback directories) less first-party paths,
    packages that do not relate to the component model and the `Nette\`/library prefixes, read once per process by a
    plain search for the names they declare (`MethodImplementations`: 731 files, 33 ms on a consumer application).
    First-party ones are read; a final class has none. The worker marks such a call, so a typed receiver decides among them as for an untyped one (`typedReceiverDecides()`); an implementation of a subtype is one
    of the supertype, so typed facts stay a subset. Counting every non-final class declaring the method or `__call()`
    instead would keep such calls reasons on real applications (libraries with a magic `__call()` model class). Not
    seen: a class only a non-Composer autoloader or a bootstrap file loads.
11. **`func_get_args()` is the parameters**: an array of the function-like's parameters' current values and of what
    its callers pass beyond them (`['untyped', E]`, the body's evidence); an element read, an iteration and an unpacked
    argument give those values, the array itself is no object (`ComponentAddExtractor::argumentOrigins()`);
    `func_get_arg()` gives them directly. A variadic or by-reference parameter keeps them unknown. So
    `function () use ($cb) { $args = func_get_args(); $cb(...$args); }` passed to a vendor grid's `setCondition()` gives
    no reason; with `$args[] = new Form()` in the body it does.

**An item read from a local array, or iterated**, is what the body puts into the array under that key, or under one the
syntax does not know: its literals, `$list['a'] = …`, `$list[] = …`, `array_push()`, an array copied from another local
or given back by `array_filter()`, `array_merge()` and alike (`ComponentAddExtractor::elementOrigins()`, `contents()`).
An array an item of which is written from another of its items counts every item under every key. What the body puts
into a parameter is no evidence of what the parameter is.

**A variable whose assignments read itself** (`$values = $values['filter']`, a loop reassigning it) is not followed
around its cycle until the six assignments run out (`ComponentAddExtractor::selfDependent()`): a cycle reaching the
variable again through element reads and iterations only, with at least one other known origin, is any number of them
applied to its other origins (`dims`, typed by joining the element and iteration types until they stop growing, `mixed`
after eight iterations), so the values of a form stay data however deep a `foreach` goes. A cycle through a call or a
property (`$x = $x->getParent()`), a variable with no other origin, and a chain of different variables longer than the
limit stay unknown.

Cost of rules 10 and 11 (`tools/profiling/generate.php 120 200 60 120 2000`, 2,960 PHP files, 8 processes, three
interleaved runs): cold and warm walls equal within noise (warm 5.4 s), result cache +0.6 kB, findings identical. The
generated application has no call reaching the enumeration, so this is the extra check per unresolved call only;
`ComponentAddsWorkerResolvedTest` pins that the end-of-run judgement looks up no class for these shapes.

#### Adds follow call sites into an untyped parameter

An implicit type is followed, an explicit `mixed` is data and is not. An add through an untyped parameter of a method
or a function whose body shows no component evidence (`attach($parent) { $parent['x'] = $this->child; }`,
`function fill($form) { $form->addText('x'); }`) waits for an analysed call proved to give the parameter a component,
as the removals do (`ComponentArgumentCollector`, registered with the component tree for the adds and with the forms
for the clone proof). Matching: the method the call resolves to and its position, an override or an interface's
implementation in the class holding the add through the declaring class's ancestors, a static method, a function, a
setter's untyped parameter written to an untyped property, an element of the parameter (a foreach, `$p[0]`) given a
collection of components or a component. A parameter declared `array` or `iterable` whose PHPDoc names no items is
untyped in this sense, a constructor's too. The reason names both sites: "`Helper::attach()` adds it (an untyped
parameter given a component in `src/Caller.php`)". A parameter no analysed call gives a component adds nothing; a value
fed through an untyped variable, a framework callback or reflection is not seen; the fix is to type it.

- **The fact**: the untyped origin carries the method and the position; the worker marks such an add "fed" (method,
  position, the declaring class's ancestors, element, deep) instead of dropping it, and
  the end of the run matches it against the collected arguments (`AddFacts::arguments()`,
  `ComponentAdds::resolvedFedGiven()`), so the judgement stays free of reflection and a warm run computes nothing. The
  reflection fallback (`fedGiven()`) reads the same arguments and, for files no worker analysed, the hand facts of the
  index (a call whose argument types reach the parameter, an array literal's items as elements, origin `arr`), so the
  syntactic tier keeps parity. `Instances` keeps the untyped origin's token unknown (the add may act on any instance).
- **What the collector keeps**: an argument that may be a component, or whose value type one level deep may be one
  (`array<IComponent>`, `iterable<Control>`; not `array<mixed>`), marked as elements with the classes of that part; a
  component given gives the parameter its children as elements, of any class. Where a call gives an untyped parameter a
  component or a collection, what the code reads of the parameter beyond its value or elements counts conservatively
  ("possibly", the tip naming both sites): a deeper level (the collector also keeps an argument that may contain a
  component deeper, and a removal or add two or more levels below waits for any such call), a variable copied from the
  parameter (the origins follow the assignment), a callback of an array function over it (`array_map()`,
  `array_filter()`, `array_walk()`, `array_walk_recursive()`, `array_reduce()`, `usort()`, `uasort()`: the callback's
  parameter is an element). The tips: "(an untyped parameter given a component in …)", "(an untyped parameter given a
  collection of components in …)".
- **Every consumer of the adds is judged at the end of the run** (component existence, `{control}`, the Latte forms,
  the forms instance reads), so a fed add reaches each; the form shapes open on the hand-over site as before. The clone
  proof reads the removals, not the adds.
- **A parameter that is passed on opens the component it is given.** Calls are followed one hop. Where the code an
  untyped parameter is given to passes it on to another untyped parameter of first-party code, or to a constructor,
  what happens there is not followed, so any child may be added to the component or removed from it: a read of a child
  not known is possible ("`Helper::forward()` passes it on to `Helper::attach()`, which the analysis does not follow
  (an untyped parameter given a component in `src/Caller.php`)"), and a removal of kind `PASSED_ON` makes a certain
  clone finding possible (`ComponentAdds::passedOn()`, `ComponentRemovalCollector::passedOn()`).
  - Only the classes the calls give the first parameter are open, and only once a call gives it a component or a
    collection of them; component evidence in the body proves nothing here. The classes behind an element of a
    component, or behind a call or a property read from the parameter (`$this->attach($parent->getParent())`), are not
    known, so such a value opens every class.
  - The value counts through an array written in the call or held by a local, a closure capturing it and a property a
    setter writes.
  - Not passed on: to a parameter with a declared type or an explicit `mixed` (the rules on
    [untyped values](#untyped-values) judge it; a constructor's typed parameter does count, as only its calls say what
    it takes), to PHP's functions, to the same parameter in a recursion, and a value a check gives a known class, which
    the call then gives as any argument.
  - A constructor passing a component on to another constructor is followed for the adds (`passedTo()`), one passing a
    collection opens every child of its components; in a library it may be any container, since any caller may construct
    the class (`componentContext()`), so passing it on to a method opens every class there. The removals follow no
    constructor.
  - A child the tree holds stays existing: removals by other code count for the clone proof only
    ([C5](principles.md#c5-a-removal-by-code-the-analysis-does-not-read-is-ignored-assumes)).

Pins (the differential of following call sites, so a change to the rule shows which expectations move):

- `ComponentAddsUntypedSpawnTest::testAnUntypedParameterIsWhatTheCallsGiveIt`, both tiers, without and with the call
  sites of `FedCaller.php`: a method `attach($parent)`, a function, a static method, an override (call on the base, add
  in the override), an interface (call on the interface), a setter of an untyped property and an element (a collection
  given) move from certain to possibly, the tip naming `src/FedCaller.php`; an explicit `@param mixed` and no call site
  stay certain.
- `ComponentAddsUntypedSpawnTest::testAParameterPassedOnOpensTheComponentItIsGiven`, both tiers, one and more processes:
  a presenter for each way of passing on, and for each that opens nothing.
- `InferenceFormCloneRuleTest::testAParameterPassedOnMayRemoveFromWhatItIsGiven`: the clone is possible where the
  forwarding helper is given its class, certain where it is given another class, or passes it on as data.
- `FormInstanceExistenceSpawnTest::testAFormFilledThroughAnUntypedParameterOfAnotherClass`: a form a signal handler
  hands to `FedFiller::fill($form)` adding `fed` makes `$this['form']['fed']` possible and silences `{input fed}`;
  `unfed` stays certain.
- `InferenceFormCloneRuleTest::testWhatARemovalReadsOfAnUntypedParameterCounts`: the clone of a final class stays
  certain with the helper alone, and is possible with `GivesDeep` (a component, a list, a nested
  list given), naming the copy's removal and counting the deeper level's and `array_map()`'s.
- `ComponentAddsCallSiteInvalidationTest` (collected-data errors run and reused): a call added in another file makes the
  read possible re-analysing only that file, a second run re-analyses nothing, removing it makes the read certain again.
- `WarmRunCostSpawnTest` (forked and spawned workers, project and library): warm runs compute nothing with a fed add.
- The generated benchmark (`make findings` from empty stores against `expected/`) has one untyped parameter, a name, so
  it does not exercise the rule.

### Removals

The Forms typed-clone proof ([forms.md](forms.md)) asks whether a removal may hit a class; the removals are the
component area's (`Component\Tree\ComponentRemovalCollector`, `ComponentRemovals`). `FormCloneRule` emits the clone
site (`PendingTypedCloneCollector`) and `TypedCloneJudgementRule`, a collected-data rule, reports it once at the clone's
file and line, identifiers unchanged: a per-node error could not be withdrawn later by a collected-data rule.

- Removals are keyed by the classes PHPStan's types allow for the receiver and, for `removeComponent()`, the removed
  child, each class described with its ancestors, so the end of the run decides without reflection.
- A removal may hit X where its receiver may be X: a generic helper typed `IContainer`/`Control`; `unset()` of an
  element of a value PHPStan types as an object; a `mixed` receiver by the [untyped values](#untyped-values) rules
  (declared `mixed` is data, an untyped one counts in component context, an untyped parameter with no component
  evidence where an analysed call gives it a component). Names are not compared.
- Assumed not to remove: `Closure::bind()` into the container, reflection on `components`, `eval()`; `__unset()`
  is no removal of a child.

### Packages that cannot work with components

`Support\ComponentModelPackages` reads the analysed project's `vendor/composer/installed.json` (as the core's
`ProjectInstalledVersions` finds it) once per process. A package relates to the component model where it, or a package
replacing or providing it (a monorepo's subpackage), names `nette/component-model` in `require`, `require-dev` or
`conflict`, or reaches it over `require` transitively (a direct dependency on nette/application is an indirect one on
the component model). A file belongs to the installed package whose install path holds it (the deepest). A
constructor, method, `__call()` or function declared in a package that does not relate runs no code the judgement
counts, an ancestor or trait there is no reason, and handing a value to it opens nothing; the root package, a file of
no package and PHP's own code keep the other rules. Both tiers apply it, as both ask `callees()`. Trade-off: a package
working with components through a dependency it does not declare (a callback it is handed, reflection) is not seen.

On the library's dev vendor `nette/application`, `nette/forms` and `nette/component-model` relate; `nette/utils`,
`nette/di`, `nette/http`, `latte/latte` (its conflict names nette/application, not the component model),
`phpunit/phpunit` and `nikic/php-parser` do not (`ComponentModelPackagesTest`). Every worker's facts depend on the
relation (`ComponentAddsValueExtension`, a digest of the packages that do not relate), so a `composer update` changing
it re-analyses them.

### Test code

`orisai.nette.component.adds.fromTests` decides whether add and hand facts of test code are reasons: `null` reads the
core's `PackageType` (PHPStan's `projectType`): a project's tests are probes and do not count, a library's exercise its
API and do; `true`/`false` override. Test code is `testPaths` (the tracing core's option, shared with the DI area), by
default the `autoload-dev` `psr-4`, `psr-0`, `classmap` and `files` paths of the root `composer.json` (the file
`COMPOSER` names, beside the install's root path), resolved to real directories (the core's `TestCode`). The worker of
an excluded test file sends what an empty file sends (no facts, no declarations: a subclass or trait user declared in
tests is no candidate), and the end of the run skips the index entry of one it did not analyse, so a run of some files
is as certain as a run of all. Each worker's facts depend on whether its file is excluded (`ComponentAddsValueExtension`,
keyed by the file): a `composer.json` changing the type or the paths re-analyses the files whose status flips, and a
changed parameter changes PHPStan's configuration hash. Limitation: a test modelling regular usage is treated like a
probe. `ComponentAddsTestCodeSpawnTest` pins both defaults and both overrides, warm and on a run of the reading file
alone; `TestCodeTest` the paths and the value.

### Outside adds by instance

`Component\Adds\Instances`, applied by `ComponentAdds::actsElsewhere()` to every fact before its reason is judged.
Other components than forms are used at several places with different configurations, so an add belongs to the
instance it acts on, not to every object of the class.

- **An add belongs to the instance it acts on.** A read of a path of several names (`$this['grid']['x']`,
  `{control grid-x}`) whose child before the last name the tree holds as an object the trace created or an unreadable
  call returned, closed after the read (`TracedComponentChildren`), answers `maybe` for "a method running after the
  constructor may add a child", with the closed presence and the instance's classes (`ChildAnswer::getInstanceClasses()`,
  partial element 6). It is pending like a read on `$this` and judged by `ComponentAdds::reasons($root, 'grid-x',
  $classes)`: the facts of each instance class for `x`, less those acting elsewhere. Without it `handleFoo() {
  $this['grid']['x'] = …; }` read in an action gives a false "does not exist". A read on `$this` of a class may run on
  any instance and keeps every add.
- **What a fact acts on** (`Instances::tokensOf()`, from the fact's origins, class and member): `t` `$this` of its
  class (any object of it), `c` a child of `$this` by its path, `f` an object a `createComponent<Name>()` factory creates
  (a closure in the factory capturing it included), `a` what the method's calls hand it at a position (a parameter of a
  method other than a constructor, tagged `#position` in the origin), anything else any object. A fact acts elsewhere
  for the child at path P of an object of root class R where each of its origins is a child under another path (one
  ending in P is no other: `list-form` of a presenter may be `form` of R, whichever class its `list` is) or of a class
  unrelated to R, an object another factory creates (a factory no first-party code calls directly, other than
  `createComponent()`), or a parameter every call of which hands such an object. The calls each fact hands
  (`Instances::handOf()`) give the `a` instances.
- **A method nothing calls adds nothing** (`Instances::happens()`; what cannot be seen called may be dead, so it is
  treated as not called for that instance). The worker of each class's file sends the methods only a call the analysis
  sees can enter (`ComponentAdds::methodEntries()`: no constructor or magic method, none an ancestor or interface
  outside first-party code declares, no `action*`/`render*`/`handle*`/`createComponent*` of a component, no `inject*`,
  none with an attribute, none of test code, in a library only private ones), with the class and its ancestors. The
  extractor records per file every method name a call names (on `$this` by the calling class, elsewhere by the name),
  every other naming (a first-class callable, a string literal that is an identifier, also the part after `::`, a
  property as its `get`/`is`/`set` accessors) and every marker (a call, a property or a two-element array whose method
  an expression names); the worker resolves each marker's receiver to the classes it may be
  (`ComponentAdds::markerClasses()`, null for any). A method nothing names and no marker may reach does not run: none
  of its facts, nor the constructor calls it makes (`passedValues()`, `passedTo()`), is a reason. Compiled templates
  are analysed as files, so a method a template calls is named. Packed element 5 of `TypedAddsCollector`. Assumption:
  a name assembled at runtime anywhere but a two-element array marker (`[$o, 'handle' . $x]`, counted where its
  receiver may be of the class) is not seen, and such a method counts as not called.
- **A method a DI configuration may call runs**: `CollectedAddFacts::instances()` adds every name
  `Support\ConfiguredCalls` answers: with `dic.containerLoader` the methods the compiled containers call on the objects
  they create (`setup:`, a factory `@x::make()`), without it every identifier of a `.neon` file under the analysed and
  first-party paths (`Dic\Metadata\ConfiguredMethodNames`, conservative). Its parameters may be handed any object. The
  judgement declares `ComponentAddsValueExtension::CONFIGURED`, the hashes of the compiled containers or of those
  `.neon` files, so an edit of a configuration judges again on a warm run (`FormInstanceExistenceSpawnTest` pins both
  sides). Assumption: a configuration outside those paths, and with a loader one it does not compile, is not read.
- **A hand-over the analysis cannot follow keeps only that instance open**: a child handed to unread code (a callable
  held in a property and invoked, a callback registered on a vendor object, an interface's method, a cut) keeps its
  reads possible; another instance of the class is not affected. The tip says "the container is handed to code the
  trace does not read".
- **`add*()` calls and created instances**: a call of a method named `add<Something>()` other than `addComponent()` is
  an add fact of its first argument's name (`ComponentAdd::FORMS_ADD` as its callee), counted only for a
  `Nette\Forms\Container`; a call on a `new` of the same body is the builder's own form, whose adds the trace reads, and
  a first-party `add*()` method adding through `$this` under its own parameter is no fact (its calls name the child). An
  instance whose classes are those of objects the trace created with `new` (`ChildAnswer::isCreated()`,
  `ChildExistence::createdClasses()`) is judged without the reasons of subclasses (`ComponentAdds::reasons($root, $path,
  $classes, true)`). A read of a form instance whose shape is open only for outside mutations is judged by these adds
  ([forms.md](forms.md)).
- **Completeness**: `CollectedAddFacts::instances()` judges instances only where the run analysed every first-party file
  (`ComponentAddIndex::covers()`); otherwise `Instances::incomplete()` keeps every fact a reason, as per class: a run
  of some files may report "possibly" on a nested read a run of all proves certain, never the reverse
  (`ComponentAddsInstancesSpawnTest`). A call appearing or going away in another file changes that file's collected
  data, judged anew without analysing the reading file
  (`ComponentAddsInvalidationTest::testACallOfAMethodNothingCalledOpensTheReadAndItsRemovalClosesIt`).

Cost: a generated application of N presenters each reading five names of three children (a generated factory's, a
factory's `new`, one a service fills through a chain of five helper methods), a signal adding to one child and a
private helper filling another; 16 workers, interleaved, load 1.3–2.2. The nested reads, certain from the tree without
instances, become pending:

| | N = 60 (900 reads) without / with | N = 150 (2,250 reads) without / with |
| --- | --- | --- |
| cold | 2.36–2.40 s / 2.40–2.55 s | 2.40–2.42 s / 2.62–2.71 s |
| warm | 1.02–1.04 s / 1.19–1.21 s | 1.08–1.10 s / 1.31–1.35 s |
| result cache | 2.9 MB / 3.1 MB | |
| main process, warm | | 184 MB / 216 MB |

The 120 and 300 reads that became possible are exactly the children the signal and the helper add to. A judgement of an
instance filters the reasons of its class, computed once per class and name, and the instances a method's calls hand
are joined once per method and position; judging each instance from the facts again took 10.2 s cold at N = 60.

### Soundness

A finding is certain only where no fact of either tier gives a reason and the tree's presence, were the map closed
after the constructor, is that no path holds the child. A run of some files judges the others from their syntax, a
superset of their typed reasons: never wrong, at most less certain than a run of all. A run with internal errors skips
`CollectedDataNode` rules, so these findings are missing from a run that already failed.

With PHPStan's `reuseCollectedDataRuleErrors` (off by default in 2.3.6, on with `bleedingEdge.neon`) PHPStan replays
the rule's errors while its collected data are unchanged and every value dependency it recorded still has its value. A
judgement that reflects nothing records none, so a warm run replays it at the cost of hashing its collected data. One
that has to reflect, or reads a file from the index, declares `RerunValueExtension` before its first lookup
(`ComponentAdds::withFacts()`'s callback): PHPStan evaluates the recorded values in order and stops there, instead of
reflecting, locating and parsing every class the judgement looked up (every class a rule looks up is a
`ClassResultCacheValueExtension` dependency: the exported nodes of the class and its ancestors) only to run it again
([phpstan-workarounds.md](phpstan-workarounds.md)). What the workers resolved changes with the files it was resolved
from, which PHPStan analyses again when a class they reflected or a trait they read changes.

### Cost

Measured interleaved, 16 workers; findings and tips identical cold, warm and with empty caches on every corpus.

**One index entry instead of one per file** (two runs each, load 1–4). On a consumer application of 2,960 files
(extractor and encoding alone) per-file entries held 36,080 facts in 12.8 MB and took 90 s plus 1,042 s for a
58,541-line baseline file; one entry holds 29,051 facts in 4.85 MB, built in under 2 s beside a 5.2 s parse.

| | no index | per-file entries | one entry |
| --- | --- | --- | --- |
| `tests/Unit` (1,602 files): cache directory | 50 MB | 61 MB | 53 MB |
| `tests/Unit`: empty cache / warm | 9.57–9.69 s / 4.19–4.22 s | 10.44–10.46 s / 4.27–4.33 s | 9.92–9.96 s / 4.28–4.31 s |
| generated 304 files: empty cache / warm | 10.89–11.00 s / 4.88–5.05 s | 26.57–26.63 s / 5.32–5.66 s | 11.04–11.14 s / 4.84–4.94 s |
| generated 304 files: median worker | 149 MB | 365 MB | 151 MB |

The generated application: 150 presenters with forms and grids, 120 services of array writes and calls on their own
methods, four scripts of 1,500 element writes. Reading the declarations before reflecting took its judgements' memory
in a worker from 229 MB to 2.7 MB. The value filter on the consumer application: 1,139 adds of 28,748 facts become 600
of 28,209, extraction 1.75–1.78 s → 1.81–1.82 s.

**Sending only what may give a reason**, on a generated application of 3,000 PHP files (2,290 scripts of untyped calls
and element writes, 560 services writing arrays, 100 presenters with 300 factories, adders of ten children read
elsewhere) and 441 templates, medians of two to eleven runs at load 5–12:

| | index read ahead | every fact sent | only what may give a reason, kept per hash |
| --- | --- | --- | --- |
| cold / its CPU | 11.40 s / 125.6 s | 12.36 s / 134.1 s | 11.48–11.60 s / 125.8–126.9 s |
| warm | 3.16 s | 3.52 s | 3.08–3.10 s |
| main process peak, cold / warm | 312 / 310 MB | 514 / 536 MB | 316 / 302 MB |
| collected data of the judgement / result cache | none / 45.0 MB | 22.9 MB / 67.9 MB | 0.16 MB / 45.4 MB |

Of 53,836 facts 7 are sent. Keeping a PHP file's extraction per content hash takes the workers' extraction from 3.5 s
to 0.3 s of CPU; judging each distinct fact once per worker costs 0.85 s.

**Resolving in the workers.** With 1,000 PHPUnit tests added (services from `getByType()` handed to asserts and mocks,
controls handing `$this` to a Latte chain) and 25 pending reads, typing each hand at the end of the run cost 1.49 s
(3,159 facts typed) and a warm run of 4.65–4.76 s against 3.52–3.64 s read ahead; resolved in the workers the judgement
takes 58 ms (127 facts judged of 543 candidates, none typed or reflected), warm 3.41–3.44 s. Constructor parameters
and trait `$this` judged by reflection left value dependencies PHPStan re-evaluates before reusing the rule's errors
(`canReuse()`), so a warm run reflected and parsed every class only to find `RerunValueExtension` changed: on a
consumer application 992 dependencies from 185 forwarding constructors, 43 trait facts and 29 calls taking a
template-typed entity kept warm runs about 2 s slower. On a generated application of 400 services forwarding their
constructors' parameters, 40 presenters with 3 pending reads, 40 controls using a trait handing `$this` and a grid
forwarding `?IContainer $parent` to a vendor grid (three runs, load 3–5):

| | read ahead | judged by reflection | resolved in workers |
| --- | --- | --- | --- |
| value dependencies / judgement in the main process | none | 1,306 / 2.58–2.64 s | 0 / 57 ms |
| cold / warm | 5.64–5.72 s / 4.00–4.03 s | 4.98–5.06 s / 4.12–4.20 s | 2.15–2.19 s / 1.17–1.19 s |
| main process peak, cold / warm | 240 / 278 MB | 298 / 278 MB | 249 / 193 MB |
| `TypedAddsCollector` data / workers' CPU | none | 0.91 MB / 0.98 s | 1.54 MB / 1.08 s |

The collected data grows by what forwarding constructors' calls pass (exaggerated here: 2,400 such facts for the
consumer application's 185).

## Reads in templates

`src/LatteComponent/` is the component–Latte bridge ([architecture](README.md)): a template's read of a child of its
renderer is answered per class rendering the template, not once for the class `$control` and `$presenter` are typed
as (the renderers' deepest common class ancestor, [latte.md](latte.md)). The reads are `$control['x']`,
`$presenter['x']`, `getComponent('x')` and `offsetGet('x')` on either, a path of literal names
(`$control['grid']['filter']`), and `{control x}` / `{control x:part}`, which the compiled template reads through the
control provider (`Helpers::component('x')`). A read is answered only where the variable is of a type each renderer is
(not reassigned in the template) and not nullable. `{control x}` is judged also where the variable does not say
(`{sandbox}`, another value under the name): by the classes whose object the provider is
(`TemplateRenderers::controlClassesOf()`).

**The renderers** are those of the template and of every template handing it the variable
(`TemplateContext::getRenderers()`; for `$control` every renderer handing itself to the template factory, for
`$presenter` every such presenter), filtered by `TemplateRenderers::classesOf()`:

- **closed project**: an abstract renderer is left out, its concrete subclasses render the template as renderers of
  their own, joined;
- **open project**: a renderer extending another renderer of the same template is left out; the parent, abstract or
  not, stands for every subclass and is read as it declares, as a read on `$this` in its PHP is (the declaration is the
  contract, [an open project is read as written](principles.md#where-an-open-project-is-read-as-written), L4).
  Renderers not related by inheritance are joined as in a closed project. A final class rendering a template through an
  inherited `render()` only it reaches (the file named by its own method) is the renderer, with its precise read.
  Consequence: template checks resting on the subclasses' types are silent, a name every scanned subclass declares is
  `possiblyNoSuchComponent` on the base, a name nothing declares on an abstract base is possibly missing, and the tips
  name the class's reasons instead of the renderers. The Latte–Forms bridge's `FormPairing` reads the discovery records
  itself and does not apply this ([latte-forms.md](latte-forms.md)).
- Pinned by `AbstractRendererReadSpawnTest` (abstract with an abstract factory, a non-final class whose concrete
  factory a subclass overrides, a name only the subclasses declare, a final class naming the file through an inherited
  `render()`, unrelated renderers, both project types), `TemplateComponentReadsTest`, `TemplateComponentTipsSpawnTest`.

**An override of `offsetGet()`** in a renderer makes its answer `childReadOpaque` where the child is not held, by the
rules of [PHP reads](#orisainettecomponentchildreadopaque); one such renderer makes the finding of the read. A renderer
extending another concrete renderer of the template that has no override is a subclass by those rules
(`OffsetGetOverride::ofAny()`), and the read is `possiblyNoSuchComponent`; an abstract one renders nothing itself and
does not count. `{control x}` calls `getComponent()`, which is final, so it stays judged. `RendererOverrides` (an `OverrideSource`) tells the component
area which object `$control`, `$presenter` and the form macros read from, since their types name only the renderers'
common class, and gives it the compiled body, which the tracing does not read.

**Types** (`RendererReadTypeResolver`, an `ExpressionTypeResolverExtension` defined before the component area's own so
it answers a template's read first): the type of the same read with the renderer variable narrowed to each renderer
class (`$scope->filterByTruthyValue()` of an `instanceof`, so the read keeps its variable root, which the Forms shape
needs; a read rebuilt on a `TypeExpr` loses it), as `ComponentReadTypeResolver`, the Forms resolvers and phpstan-nette
type it, joined. A subclass's override of a factory, and a factory only some renderers declare, are seen.

- The bridge keeps what the rest of the analysis gives otherwise: a read whose receiver may be a form or form container
  is the Forms shape's; a renderer whose read is the component model's `IComponent` (or no class) leaves the read to the
  rest of the analysis; a join of the classes that type already has is that type with its carrier (a form's shape).
- A narrower join narrows as `ComponentReadTypeResolver` does (`Component\Type\ReadNarrowing`, shared). The join is
  wider than that type only where a renderer overrides the factory of the class the template's variable is typed as,
  whose own read does not see the override: the union is kept on purpose. A Forms answer narrower than the tree's
  classes is widened to them (`ReadNarrowing::widened()`), in PHP and in a template.
- A read narrowed in the template (`instanceof`, `isset()`) keeps the scope's narrowing; a non-constant name is not
  answered and is `IComponent` ([names that are not literals](#names-that-are-not-literals)).
- `TemplateReadNarrowingSpawnTest` pins every difference to the types without the bridge.

**Existence** (`TemplateComponentExistenceRule`): the judgement of a read on `$this` in PHP, per renderer class
(`Component\Tree\ChildExistence`: the tree's presence, the outside adds, a subclass of a class that is not final),
joined. A name no renderer holds and nothing can add is `noSuchComponent`; a name some renderers hold, or held on some
paths only, is `possiblyNoSuchComponent`. The tip says first which renderers lack the child (how many of how many hold
it and those it is missing on, up to three and how many others, or that none declares its factory), then what else may
add it to those lacking it (each outside add a reason only where it may reach them); a certain finding names every
renderer (`TemplateComponentTipsSpawnTest`).

- `{ifset $control['x']}`, `n:ifset`, `isset()`, a checked `getComponent('x', false)` and `getComponent('x', false)`
  itself guard it, as in PHP; in a presenter's template `{ifset $presenter['x']}` guards `{control x}`.
- A nested path is judged only where its outer hops certainly exist on every renderer and the receiver is no form.
- The certain judgement relies on the renderer set being the classes that really render the template: a subclass of a
  renderer rendering it is a renderer of its own in the discovery store.
- A template reached by several include sites (a layout extended by views with different variables) is analysed once;
  the renderers and each class's answer belong to the template, so a read is reported once
  (`TemplateComponentContextsSpawnTest`).
- `{form x}` is judged as `{control x}` is, but reads by `offsetGet()`, so an override of it counts; `{form scope x}` is
  not judged, as it may read a container of an outer form. What the component is and the names in the form are the
  [Latte–Forms bridge's](latte-forms.md).
- Where only a tag computing its target may render the template
  ([latte.md](latte.md#computed-include-targets)), every finding is the possible one.

**Checked exceptions** (`ComponentCheckedExceptionRule`): a read creating the child throws what its factory declares,
which neither `getComponent()` nor an offset read says. Each factory of the path on each renderer is asked
(`Component\Tree\FactoryThrows`; `createComponent()` of the class itself where it has no factory of the name), and for
`{control}` the render method of the component. A read of a child checked or read before creates nothing, so only its
render method counts. The findings are [Latte's](latte.md#checked-exceptions). It is no throw type extension: one is
asked per method, so it would change every PHP read too.

**Invalidation**: each renderer's answer declares its read files (`ComponentTreeValueExtension`) to the template's
scope; a read the outside adds decide is [judged at the end of the run](#judged-at-the-end-of-the-run); the renderer set
is the template's discovery records (`LatteTemplateValueExtension`), so a factory added to one renderer in another file
re-analyses the template (`TemplateComponentReadsTest`).

## Component types from the tree

`Component\Tree\ComponentReadTypeResolver` types every read of a child with a literal name (`$c['x']`,
`getComponent('x')`, `offsetGet('x')`) on a container. It is an `ExpressionTypeResolverExtension`, not a dynamic return
type extension: PHPStan unions the answers of every dynamic return type extension of a method, and phpstan-nette
already types `offsetGet()` ([phpstan-workarounds.md](phpstan-workarounds.md)). It takes the type the rest of the
analysis gives (phpstan-nette, the Forms resolvers, a narrowing of the scope) and narrows it to the classes the tree
answers: for a read on `$this` through literal names the tree is asked for the scope's class and the whole path, so an
override in the asking subclass answers; on another receiver per class of the receiver, joined.

It only narrows: where the tree knows no class, the name is not a literal or the arguments are unpacked it does not
answer, and where the tree's classes are no narrower it answers the type it was given, so a resolver running after it
does not take its own answer back (`ComponentReadNarrowingTest` pins every difference over the fixtures). The Forms
resolvers stay the fallback: the declared return type of a factory (`createComponentFallback()` of
`ComponentModelAccessDynamicReturnTypeExtension`), the shape of a form a factory or constructor builds
(`ComponentAccessTypeResolver`); the tree replaces neither and reads no Forms shape.

```php
protected function createComponentList(): Control
{
    return $this->listFactory->create();   // ListFactory::create(): Control returns new SortedList()
}

$this['list'];                      // SortedList, not Control
$this->getComponent('list', false); // SortedList (a factory child is never null), not Control
```

- An area plugs in through `Component\Type\ComponentTypeNarrowing` (tag `orisai.nette.component.typeNarrowing`): Forms
  narrows its own carriers to the subclass the tree proves ([forms.md](forms.md)).
- Presence decides the null of `getComponent('x', false)`: not null where the tree holds the child on every path (a
  factory's child included: a factory creating nothing throws without `$throw` too, `ComponentTreeRuntimeParityTest`),
  nullable elsewhere; on a form the Forms shape's definite presence decides; a null check keeps the scope's narrowing
  (fixture `GetComponentPresence`). Otherwise the read keeps the nullability it was given, and a name the Forms shape
  proves absent keeps its `*ERROR*`.
- A factory's returns are joined by the Forms shape too: every return outside a closure is an arm (one the walk cannot
  read is an open shape of the declared class), arms of related classes join to the wider one and arms of unrelated
  classes to their deepest common class, which the tree narrows to the classes the returns create (fixture
  `TreeTypedChildren`). A traced local an `instanceof` narrows takes the scope's subclass
  (`FormAccessExpressionTypeResolver::narrowerClass()`).
- `ComponentTreeParityTest` reads every literal `$this[…]`/`$this->getComponent(…)` read of the fixtures in one PHPStan
  process (primary profile, both project types) and pins where the type is not the tree's class: only a field the Forms
  shape proves absent at the read (`MCallbackInvocationTiming`).
- **A read on an abstract class** whose factory is abstract (declared, required by an interface or a trait) or not
  declared: in an open project it is what the declaration says (a forms container class is an empty shape open for a
  subclass, anything else the declared type: `IComponent`, `mixed` for an undeclared name; the scanned subclasses
  narrow nothing). In a closed project it is the union of what the concrete subclasses' factories give, the forms
  keeping their shapes: the forms join with every class the tree proves beside it related to none of its classes
  (`ReadNarrowing::widened()`), e.g. `Form{}|TextInput`. A class the Forms answer names that the tree does not (a
  `@orisai-nette-form-adds` tag's class) is kept. A join with a branch whose class the tree does not know (a subclass's
  factory returning what an interface factory declares as `IComponent`) is any component: the tree answers
  `IComponent` beside the known classes (`ReadNarrowing::joinsUnknown()`), so the read is `IComponent`, not the Forms
  answer of the forms branches alone. The Forms side is in [forms.md](forms.md).
- A read the scope narrowed (`instanceof`, `isset()`) keeps that narrowing: it is narrowed to the tree's classes but
  never widened by a class of another branch.

The tree also names the object a handler is appended to: `$this['grid']->onReload[] = [$this, 'refresh']` in a
presenter is an append to the class the tree answers for the presenter's `grid`, so the grid's own trace runs
`refresh()` where it fires `onReload` ([handlers other classes append](tracing.md#handlers-other-classes-append);
`Component\Tracing\Events` reads the tree only through `ComponentChildren`, a phpat rule pins it).

## Event senders

A handler receives the object it was registered on. `Component\Model\EventSenders` answers at which argument positions
an event passes that object, read from the code firing it: every `$this->onFoo(…)` (SmartObject's magic call) and
`Arrays::invoke($this->onFoo, …)` in the object's class and its ancestors up to the class declaring the property, their
traits included, passing `$this` at the same positions, the property read nowhere else but by `count()`, `isset()`,
`empty()`, `??` and writes. A `foreach` over it, or two sites passing `$this` at different positions, give none. Vendor
code is read like first-party code; a vendor event fired another way has no sender, and a body model (`models/`) of the
firing method spelling `Arrays::invoke($this->onFoo, $this, …)` is how a model declares one.

- **Dispatch by parameter type**: the events nette/forms dispatches by the handler's parameter types
  (`Container::resolveHandlerArguments()` on 3.3, `Form::invokeHandlers()` and `Container::validate()` before) are a
  table; a handler's parameter receives the object only where the dispatch gives it (`EventSenders::handlerPositions()`,
  one decision for the forms trace and the component tree): an untyped first parameter or one whose declared class the
  object is; any other gets the values (`array $values`, an `ArrayHash`, a mapped class, an untyped second parameter).
  Pinned by the fixtures `HandlerSenderValues`, `HandlerSenderFormSecond33`.
- **A button's `onClick` checks the form first** (`Form::invokeHandlers()`): a parameter of a type the form is an
  instance of, or of a form subclass, gets the button's form, never the button (`EventSenders::formPositionsFor()`,
  `givesForm()`), pinned against the running dispatch per line by
  `EventSendersTest::testNetteFormsGivesAClickHandlerTheFormBeforeTheButton()`.
- `EventSendersTest` pins the senders against the installed packages, the type dispatch by running it, and reads the
  inventory below as its reference: keep it complete.

The inventory, read from the vendor source of the supported lines (nette/forms 3.1.15, 3.2.10, 3.3.1;
nette/application 3.1.15, 3.2.13, 3.3.1; nette/component-model 3.x, 4.0.2; nette/security, nette/http, Latte
2.11/3.0/3.1, kdyby/forms-replicator 2.0/3.0). nette/database and nette/mail are not dependencies and not installed;
Ublaboo's datagrid is not in the catalog.

| Event | Fired by | Arguments | Sender | Tracked |
|---|---|---|---|---|
| `Form::onSuccess` | `Form::fireEvents()` → `invokeHandlers()` | by parameter type: an untyped first parameter or one the form is an instance of gets the form (3.3: either of the first two), a button-typed one the button, any other the values (`getValues($type)`); 3.1/3.2: second parameter always the values | form, position 0 (3.3: 0 or 1 by type) | forms |
| `Form::onError` | `fireEvents()`, `Arrays::invoke($this->onError, $this)` | form | 0 | forms |
| `Form::onSubmit` | `fireEvents()`, `Arrays::invoke($this->onSubmit, $this)` | form | 0 | forms |
| `Form::onRender` | `fireRenderEvents()`, `Arrays::invoke($this->onRender, $this)` | form | 0 | forms |
| `Container::onValidate` | `Container::validate()`, by parameter type as `onSuccess` with the untrusted values | container (a form included) | 0 (3.3: 0 or 1 by type) | forms |
| `SubmitButton::onClick` | `Form::fireEvents()` → `invokeHandlers(onClick, $button)`; `click()`, `Arrays::invoke($this->onClick, $this)` | by parameter type, the form checked first: one of a type the form is an instance of (`Form`, `IComponent`, a form subclass) gets the button's form, an untyped first one or one only the button is an instance of the button, any other the values (`invokeHandlers()` only; `click()` passes the button); 3.3: the first two parameters so, 3.1/3.2: the second always the values | button, 0 (3.3: 0 or 1 by type); its form by `formPositionsFor()` | forms (`buttonForm`, the builder's fire) |
| `SubmitButton::onInvalidClick` | `fireEvents()`, `Arrays::invoke($button->onInvalidClick, $button)` | button | 0 | forms |
| `UI\Form::onAnchor` | the presenter monitor in the constructor, `Arrays::invoke($this->onAnchor, $this)` | form | 0 | forms, component tree |
| `UI\Component::onAnchor` | the presenter monitor in the constructor, `Arrays::invoke($this->onAnchor, $this)` | component | 0 | component tree |
| `Presenter::onStartup` | `run()`, `Arrays::invoke($this->onStartup, $this)` | presenter | 0 | component tree |
| `Presenter::onRender` | `run()` before the render, `Arrays::invoke($this->onRender, $this)` | presenter | 0 | component tree |
| `Presenter::onShutdown` | `run()` at the end, `Arrays::invoke($this->onShutdown, $this, $this->response)` | presenter, the response | 0 | component tree |
| `Application::onStartup/onShutdown/onError/onRequest/onPresenter/onResponse` | `run()`, `processRequest()` | application, then null/the exception/the request/the presenter/the response | 0 | no (inventory only) |
| `User::onLoggedIn/onLoggedOut` | `login()`, `logout()` | user | 0 | no |
| `Session::onStart/onBeforeWrite` | `start()`, `clean()` before the session is written | session | 0 | no |
| `TemplateFactory::onCreate` | `createTemplate()` | the template | none | no |
| `Schema\Processor::onNewContext` | `createContext()` | the context | none | no |
| `Latte\Engine::onCompile` (Latte 2) | `compile()`, `foreach` calling `$cb($this)` | engine | none (not an invocation the rule reads) | no |
| `Component::monitor($type, $attached, $detached)` | `attached`/`detached` of the ancestor chain, `$attached($found[0])` | the monitored ancestor of `$type`, not the monitoring component | none | no |

kdyby/forms-replicator declares no event (its `attached()` empties `onSuccess` and `monitor()`s the form and the
presenter); the models need no sender declaration.

What uses the senders:

- **The forms domain**: a handler's own form parameter (`FormShapes::handlerParam()`) at any position an event of the
  object passes it at (`onRender`, `onAnchor`, a first-party form's own events), the type dispatch applied to the
  handler's declared parameter types; and the call graph a helper is handed the form by
  (`TracedFormShapes::handedByCall()`): a method of the class the factories register as a handler starts the trace with
  its sender parameters bound to the objects it was appended to, after the factory (a handler on a non-factory method
  keeps `REGISTERED_OUTSIDE_FACTORY`); its in-class callers are followed as a private method's are; a method named
  anywhere the trace does not see an append also runs unbound. The builder's trace fires the events of its forms once
  after the builder (`TracedFormShapes::fired()`) and hands each stored handler the object at the same positions
  (`FiredHandlerArguments`), a button's `onClick` handler its form at the positions `formPositionsFor()` names (the
  nearest form holding the button in the trace's tree, `ComponentTreeModel::ancestorsOfClass()`; fixtures
  `MEventFiredButtonForm`, `MEventFiredButtonSecond33`, `MEventFiredButtonSecond31`), and nothing at the others.
- **The component tree's read typing** (`Component\Tree\HandlerSenders`, `ComponentReadTypeResolver`): a handler's
  parameter is read as the path of the object it was appended to (`$this`, a child read by literal names, the local a
  `createComponent<Name>()` assigns once and returns), where every append in the class is on one path, the class names
  the method nowhere else (no direct call, no callable handed elsewhere) and the method writes the parameter nowhere,
  whatever its visibility and finality. A subclass's registrations are not read (unsupported, documented in the user
  guide). A parameter passed by reference to a callee taking it by reference is not seen as written.

## `orisai.nette.component.directFactoryCall`

> Call to createComponentDatagrid() creates a component App\Grids\UserGrid does not hold; reading component 'datagrid'
> creates another one.

`DirectFactoryCallRule` reports a call of a method named by Nette's factory convention (exactly the names a lazy read
resolves: `ContainerLazyRead::childNameOfFactory()`, the inverse of `factoryMethodFor()`, `createComponent` plus a
suffix whose `lcfirst()` is a valid name `ucfirst()` changes, so `createComponent_x()` and `createComponent0()` are no
factories) on a receiver every class of which is a `Nette\ComponentModel\Container` whose `createComponent()` is the
convention's (`ContainerLazyRead::factoryOf()`) and whose method may return a component: `$this->…()`, `$other->…()`,
`$maybe?->…()`, `self::`, `static::`, `parent::`, a class name. A callable of the method
(`$this->createComponentX(...)`, `createComponentX(?)`, `[$this, 'createComponentX']` where PHPStan types it callable)
is reported where it is created, as its later calls are not followed: "Calling the callable of createComponentX()
creates …", a call only where it is called in place (`$this->createComponentX(...)()`). `ComponentTreeRuntimeParityTest`
pins the runtime: a direct call runs the body and attaches nothing, the container does not hold the child, a later read
runs the factory again and holds another object, the first has no parent; an element write or `addComponent()` of the
result attaches it.

Not reported: `parent::createComponentX()` inside `createComponentX()` (extending a factory); any call inside an
override of `createComponent()` (the lazy read's own dispatch); a call whose result the same expression adds explicitly
(`DirectFactoryCallVisitor`: `$c['x'] = …`, a chain of assignments ending in it, `addComponent()`, `offsetSet()`,
positional or named, on a receiver that may be a container; an element write into an array is reported); a callable
array checked by `is_callable()`; a method so named on a class that is no container; a `void` factory (it must add the
child itself); a receiver overriding `createComponent()` (its body decides what a read creates); the generic
`createComponent('x')` called directly.

The traces treat the call as any call of a first-party method: the factory's body runs (its template writes are made,
`LazyReadFactoryTest`) and nothing attaches the returned object. An object a body creates while a model calls it back
(the lazy read running the factory) is another object than the same `new` reached by an ordinary call (the core's
`Composer::calledBack()`), so a later read of the child does not attach the directly returned one and
`$direct->lookup(…)` after `$this['datagrid']` is reported as always throwing (`UnattachedParentAccessTracingRuleTest`).

Known limitations: a factory that both adds what it creates and returns it attaches the child on a direct call too and
is reported; a callable string (`'Class::createComponentX'`) is not recognised.

## A catch of what a factory throws

`FactoryExceptionCatchIgnoreExtension` drops PHPStan's `catch.neverThrown` where the `try` reads a component whose
factory declares an exception the catch takes (`Tree\FactoryThrows`, each factory of a path): PHPStan knows only what
`getComponent()` itself declares. What an earlier catch or a `try` inside takes does not count, nor a read in a closure. A
throw type extension cannot do it: it is asked per method, and its answer for every other name either makes a later
`catch (Throwable)` dead or hides the implicit throws of the same `try`.

## The nullable return types that are not nullable

`getForm(): ?Form`, `getPresenter(): ?Presenter` and `lookupPath(): ?string` describe the call site passing `false`. On
the default path they cannot answer null (`lookup()` throws), so the extension removes the null per call site wherever
`$throw` reads as true or is absent:

```php
$form->getPresenter()->flashMessage('saved');   // no "on Presenter|null"
$path = $this->lookupPath();                    // string, not string|null
```

`getPresenterIfExists()` is untouched: it is the honestly nullable member and the one the rule's tips point at.

Known limitation: `lookup()` itself is left to phpstan-nette's `ComponentLookupDynamicReturnTypeExtension`, registered
for the same class and answering unconditionally, so whichever of the two the container ordered first would win.
Standing aside keeps the outcome deterministic; the cost is that `lookup($type)` keeps its declared `|null` while
`lookup($type, true)` does not, although both throw.

## Known limitations

Of the existence judgement and the outside adds (those of attachment and the tree are under their topics):

- Existence is judged from the tree for every container but a form; inside forms the Forms shape decides.
- In a template only a read on the renderer variables and the control provider is judged: a read on another template
  value (`$grid['filter']` of a variable PHP assigned a grid) is typed per class of its type and not judged; an
  `isset()` whose answer the tree proves (`constantExistenceCheck`) is reported for a row of a multiplier only; a `{control x:part}` naming a
  `render<Part>()` the child does not declare is not reported; `getComponent('x', false)` on a renderer without the
  factory is phpstan-nette's `mixed`, so a union with it is `mixed`.
- A factory-less name read on `$this` is certain only where no first-party code can add it: a parameter of a method or
  function counts for every class its type admits (only a constructor's is resolved through its calls, in a project); a
  constructor's call outside first-party PHP (a DI service definition passing the parameter, a container-generated
  factory) is not seen; an object reaching unread code inside another object a constructor or a method stored it in,
  and a callee writing into a by-reference argument, are not followed; a path of more than one name the tree does not hold as an
  instance, and an anonymous class, keep the open answer.
- A filter call of a compiled template (`($this->filters->name)($value)`) counts as unread code where the value handed
  to it is untyped, so the read stays possible; whether the filter adds a child is not read.
- The items of an array whose type names none (`function run(callable $callback, array $args) { $callback(...$args); }`)
  are unknown, which outside component context is data.
- What a local array holds is followed two locals deep: an item copied through a third array gives nothing.
- By instance: a read through a variable holding the child (`$grid = $this['grid']; $grid['x']`) is judged per class,
  every instance's adds counting; a first-party interface's implementations are not enumerated, so a child handed to
  `$this->decorator->decorate($grid)` is open and the tip names no site; the tree's open reasons name no site; a handler
  the DI container registers is not followed and the instance a configuration hands a method is not typed; a method
  called only by dead methods still counts as called (names are per file, not per caller); an event fired with a
  component whose handlers only the container registers hands it to nothing.
- A class implementing an interface receiver that inherits the method from an ancestor not implementing it
  (`class Picker extends Vendor\Base implements IComponent`, `Base::setItems()`) is not seen by the call index.
- A trait's body is never refined by types, and a fact through a constructor's parameter or `$this` of a trait the
  workers cannot resolve is typed at the end of the run by reflection; a value of a non-final class that is no
  container is sent, as PHPStan relates it to an interface container and to a subclass that may be one.
- A fed untyped receiver (`$parent->attachChild($x)` where `attachChild()` adds) stays a call the syntax cannot type,
  counting for any class with the method; an array of components built in a variable before the call
  (`$items = [$a, $b]; $helper->each($items);`) is seen by the typed tier only.
