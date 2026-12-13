Maintainer documentation; the user-facing guide is ../README.md.

# Component attachment (`Nette\ComponentModel`)

Static analysis of one question: **is this component attached to a parent at this program point?**

The answer is a domain of the [tracing core](tracing.md#the-component-attachment-domain) in
`src/Component/Tracing/`: per path, what each component object may be — detached, attached, unknown — and whether it was
stored where code the trace does not read may reach it. The vendor calls that move a parent are the table of
`src/Component/Model/AttachmentTransitions`. Everything is switched by `orisai.nette.component.enabled`.
The diagnostic below consumes the trace. Forms reads the component model's lazy read
(`ContainerLazyRead`) to decide whether a `getComponent()` read registers a child and whether an
[existence check is constant](forms.md#existence-checks-whose-answer-is-already-known)
(both in [Forms](forms.md#whether-a-call-registers-a-component-at-all)).

The Component area depends on no other feature (only the configuration base); Forms builds on it, never
the opposite. Of it only `src/Component/Tracing/` extends the tracing core and the Nette model
(`NetteTracing`), and Forms does not reach it. `src/Component/Shape/` holds what Forms and Latte share with it: `Certainty`, the
presence vocabulary its answers are expressed in, and `ComponentPath`, the component model's name
syntax (split on `IComponent::NameSeparator`, a segment valid by `Container::NameRegexp`). The walk
of such a path over a form shape is Forms' `ShapePath`. The `LayeringTest` phpat rules pin the
direction. `src/Component/Model/` holds the vendor facts of nette/component-model — the lazy read
(`ContainerLazyRead`) and the attachment transitions (`AttachmentTransitions`) — which the Nette tracing
(`NetteTracing`) may read besides `Component\Shape`, and which depend on nothing of the library but
`Component\Shape`. `FormsCodeVersion` digests `src/Component/Model/` and `src/Component/Shape/`
together with `src/Forms/`, and `LatteCodeVersion` salts `src/Component/Shape/`, so an edit there
rotates the persisted Forms shape cache and the Latte analysis cache (`CodeVersionSaltReachTest`
derives which areas each salt must cover).

Three classes are read by code outside the library. `FixSupport` lives in `src/Latte/` and is the
only public helper. Beyond it, a consuming application's own component rules may read the node
attribute constants of `OriPhpstan\Nette\Component\NullComparisonParentVisitor` and
`OriPhpstan\Nette\Component\StatementExpressionVisitor`; treat those constants as an internal
contract — renaming one breaks such a rule without any error in this library.

## `orisai.nette.component.unattachedParentAccess`

> Component is not attached to a parent here, so `getForm()` always throws `Nette\InvalidStateException`.

`Component::lookup()` walks upward from `$this->parent`. On a component with no parent the walk never
starts and, with `$throw` left at its default, it **raises** rather than answering null. So this is a
guaranteed runtime exception, not a style preference — which is why the rule is **on by default**.

The commonest place to hit it is a factory, where the component being built is attached by the
**caller**:

```php
protected function createComponentEditForm(): AppForm
{
    $form = new AppForm();
    $form->getPresenter()->redirect('this');   // ← throws: nothing has added $form yet
    return $form;
}
```

The subject is always the **created** component, never `$this`. A container's own chain is normally
attached, so a rule that read the container would fire on nearly every factory in a project.

### When it fires

The method (function, closure) holding the call is traced on its own, from a state in which nothing is known of its
parameters (`AttachmentTracer`); `AccessorCallVisitor` names that body on every accessor call. Calls are followed as
the core follows them — methods of the class, other classes and files, vendor bodies, constructors — and a call site
inside a body the trace entered is not judged there: only the calls of the traced body itself are.

1. **the receiver is detached** — on every path reaching the call the receiver is one object (`AttachmentTraceHooks::exactOf()`,
   checked against the core's locals) that a `new` of a component created and nothing has attached since:
   `addComponent()`, `$container['x'] = $c` (the component model's `offsetSet()`), `setParent($parent)` attach,
   `removeComponent()`, `unset($container['x'])` (the component model's `offsetUnset()`, which removes the child it
   reads) and `setParent(null)` detach. A child read back by name (`$container['x']`, `getComponent('x')`) is the one
   object the container holds where every path holds that one (`ComponentTreeModel::heldChildOf()`), so
   `removeComponent($this['x'])` detaches it certainly, and a `foreach` over `getComponents()` (no arguments, or
   `false`) yields the children the container may hold, with a child the trace does not know where it is open
   (`TraceHooks::iterated()`). A constructor is followed like any call, so `new Form($this, 'name')` is attached and
   `new TextInput('Label')` is not;
2. **the accessor provably throws here** — the method resolves (by *declaring* class) to one that reaches `lookup()`,
   and its `$throw` argument at this call site is `true` or absent.

| accessor | declared on | `$throw` | no-throw spelling |
| --- | --- | --- | --- |
| `lookup($type)` | `Nette\ComponentModel\Component` | argument 1 | `lookup($type, false)` |
| `lookupPath($type)` | `Nette\ComponentModel\Component` | argument 1 | `lookupPath($type, false)` |
| `getForm()` | `Nette\Forms\Controls\BaseControl`, `Nette\Forms\Container` | argument 0 | `getForm(false)` |
| `getPresenter()` | `Nette\Application\UI\Component`, `Nette\Application\UI\Form` | argument 0 | `getPresenterIfExists()` |
| `getUniqueId()` | `Nette\Application\UI\Component` | none — always throws | *(none)* |

A second table (`ParentAccessors::THROUGH_ACCESSOR`) holds the public methods that throw because they call an
accessor: `link()`, `isLinkCurrent()`, `redirect()`, `redirectPermanent()` and `flashMessage()` call `getPresenter()`,
`getParameterId()` and `getSnippetId()` call `getUniqueId()`. Whether one throws is the accessor's answer for the
receiver, so a presenter, which answers both itself, is silent; the tip names the accessor and offers no no-throw
spelling. `lazyLink()` defers the call and stays out, as does `getTemplate()`, which reaches `getPresenter()` only
without a template factory. The freshness test re-derives the second table the same way.

A SmartObject magic property reads its getter (`ObjectHelpers::getMagicProperties()`: a `@property`, `@property-read`
or `@property-deprecated` tag of the class, a trait or an ancestor, read through `get…()` or `is…()`), and
`MagicProperties` reads the same tags: `$presenter` (`getPresenter()`), `$linkCurrent` (`isLinkCurrent()`) and the `$form`
of a form control or container (`getForm()`) throw on a detached component like their getter, reported as "Reading
$presenter always throws …". The trace runs the getter where the property is read (`TraceHooks::magicAccessor()`, which the
attachment domain answers and the core does not interpret), so the read is judged as the call is; the freshness test pins
each property's getter and its throw per line.

Nette **overrides** several of these to stop throwing — `Nette\Forms\Form::getForm()` and
`Presenter::getPresenter()` / `getPresenterIfExists()` / `getUniqueId()` all answer themselves — and
resolving by declaring class is what keeps those, and any override of your own, out of the rule.

`Nette\Application\UI\Component::getPresenter()` is the awkward one: nette/application 3.1 **declares no
parameters and takes one anyway**, through `func_get_arg(0)`, so `getPresenter(false)` is legal (with
a deprecation) while reading like an arity error; 3.2 declares `bool $throw = true` again. The whole table is therefore a vendor fact *with a
version*, and every entry is re-derived behaviourally by `ComponentModelApiFreshnessTest`
(`tests/Unit/Component/Attachment/`, part of the ordinary test suite): it detaches a real component,
calls the accessor and asserts it raises. The same test scans the accessor classes for any public
method reaching `lookup()` that the table does **not** hold, so a lookup-backed accessor added by a
future Nette fails the suite rather than going unreported.

### `orisai.nette.component.possiblyUnattachedParentAccess`

> getForm() may throw Nette\InvalidStateException here.

When the receiver is detached on some path reaching the call but not provably on all of them, the call is reported
under this weaker identifier; the tip says why (`AttachmentVerdict`):

- **attached on some paths** — an arm, a `match` arm, a nullsafe call (`$holder?->release($c)`), a later run of a loop
  or a `catch` after an attach in the `try` attaches it;
- **handed to or reachable by code the analysis does not read** — an opaque call (a dynamic name, an internal function
  keeping its argument, a body that cannot be read, the vendor budget), a method a subclass may override (a call on
  `$this` or `static` of a method a scanned subclass of a closed project overrides or a counted test double replaces;
  an open project is read as written, design-rulings.md 2026-12-07), an abstract hook, or a store out of the trace's sight (a property of an object the trace does not keep, an array, a
  static property, a closure stored or kept by such code, a reference) followed by any call; a closure capturing the
  component and invoked in the body attaches it on some paths only, as its captured component is not known to be the
  only one;
- **the receiver may be another component** — the variable holds one of several objects (two `new` a factory may
  return, a reference or a closure that may replace it);
- **not every path has it detached** — another path reaches the call with a receiver that is not.

A store alone does not weaken the answer: nothing can attach a component between the store and the access unless code
runs in between, so `$this->stored = $input; $input->getForm();` still always throws.

### What it does not report

- **`$this`** of the traced body, unless the body itself detaches it (`$this->setParent(null)`): its parent is not known.
- **A receiver no `new` of the traced body (or of a body it calls) created** — a parameter, a property, a child added
  by code the trace does not read. A child a lazy read creates (`$this['form']`) is the object its factory returns,
  attached to the container reading it; the factory runs where the body reads the child, so a factory attaching
  nothing leaves a detached container it is read on detached (`LazyReadFixture`).
- **A closure or arrow-function interior**, relative to the enclosing body's state: it runs at a time the trace does
  not know. Each is traced on its own, so a construction and an access both inside one still report.
- **The type looked up.** The rule answers "attached to *a* parent". A control attached to a bare
  `Nette\Forms\Container` that is itself detached still throws on `getForm()`, and that is beyond
  what attachment answers.
- **A nullsafe call** (`$c?->getForm()`). A project may forbid nullsafe on containers with a rule of its own.

### Cross-file

The trace reads other files, so the rule records each first-party file the trace entered as a file dependency of the
analysed file (`Scope::trackFileDependency()`): a body-only edit of a helper in another file re-analyses the caller
(`AttachmentInvalidationTest`). Nothing is persisted: the traces live for the process, keyed by the traced class, file
and body position, so a warm run computes what a cold run does.

### Known limitations

- A call inside a body the trace entered is judged only where that body is traced on its own, from unknown
  parameters: a helper `check(TextInput $input) { $input->getForm(); }` is not reported for a caller passing it a
  detached component.
- The top level of a script is not traced; only the bodies of functions, methods and closures are.
- A recursive call already on the stack is not entered again, so what it would attach makes the answer possible, not
  attached.
- A `catch` starts from the states after every statement and call of the `try` in the traced body, not from those inside
  the bodies the `try` calls.
- A `foreach` over `getComponents()` yields every child the container may hold in each run of the loop, so a child an
  earlier run removed is possibly detached in a later one.
- An object created at one `new` in a loop is one object for every run: a variable still holding an earlier one may
  be reported as possibly detached.
- The callbacks the component model runs when a component is attached (`monitor()`) are taken as not attaching it.

## `orisai.nette.component.noSuchComponent`

> Component 'nope' does not exist on App\Presenters\HomePresenter.

A read of a child by a literal name — `$c['x']`, `$c->getComponent('x')`, `$c->offsetGet('x')` — on a container that is
no form and no form container (the Forms shape answers those, [forms.md](forms.md#existence-checks-whose-answer-is-already-known))
is judged from the component tree (`ComponentExistenceRule`), as the read runs: a child held before, or one a
`createComponent<Name>()` factory of the receiver creates (`ucfirst()` of the name, so `$this['Grid']` finds no
`createComponentGrid()`), exists. Two sources answer, in this order:

1. **The body holding the read.** Its trace (the attachment domain's, `AttachmentTraceHooks::observeRead()`) records,
   on every path reaching the read, whether each container the receiver may be holds the child once the lazy read has
   run (`ComponentTreeModel::readPresence()`). A container the body creates (`new Control()`) starts closed and empty,
   so a name no path adds is certain, one added on some paths possible; a child the body itself added to `$this`
   before the read exists.
2. **The class.** Otherwise the receiver's class is asked (`ComponentChildren::childOf()`, `$this` through literal
   names as one path, so `$this['grid']['inner']` asks `grid-inner` of the presenter): what its constructor and the
   factories leave. The class's own map is open after its constructor (a later method, a lifecycle step, an outside
   `addComponent()` may add a child); for a single name whose only openness is that, the adds of first-party code
   decide ([below](#outside-adds)): where nothing can add the name to an object of the class, the read is judged as
   if the map closed after the constructor, so a factory-less name the constructor does not add is
   `noSuchComponent`, and otherwise `possiblyNoSuchComponent` names in the tip what may add it. A class that is not
   final may get the factory from a subclass outside first-party code in a library, which the tip says.

The class answers first, and only a read it does not prove present asks the trace of the body, which costs a trace
per body: a child the constructor adds and the body itself removes before reading it is therefore not reported (an
existence check asks the body first and is). The body is the method or function the scope is in, read again by the
method summaries; a read inside a closure is answered by the class. On the DumpType fixtures of the Forms suite (one
process, runs interleaved, load below 2) the analysis took 5.7–5.8 s of CPU before T5 and 5.8 s after; asking the body
first took 10.4 s. The cold pre-analysis build of `tests/Unit` took 19.4–19.5 s and 303 MB before and 19.4–19.6 s and
304 MB after; naming the body of every read with a node attribute instead had cost 31 MB of the build's peak.

A read with a name that is not a literal is not judged, and its type is not narrowed to the children the tree knows:
the analysis treats a container's children as closed (a name it does not know is reported, though Nette only throws
at runtime), while at runtime any package may add a child, and a computed name is likely to read one of another type.
The read is the component model's declared type — `IComponent` for `$c[$name]`, `offsetGet($name)` and the throwing
`getComponent($name)`, `IComponent|null` for `getComponent($name, false)` — on every container, form or not, and
`instanceof` narrows it. A finite union of literal names is a set of explicit keys, each answered. This is a
deliberate trade-off: Nette's component model has no visibility scope, like friends in C++, that would say which code
may add a child ([design ruling](design-rulings.md#component-access) of 2026-11-23).

Other reads the rule does not judge: a receiver
that may be anything but a container, a class reading its children its own way (an `offsetGet()` or `getComponent()`
other than the component model's), and a read in a template, which the component–Latte bridge judges per renderer
([reads in templates](#reads-in-templates)). An integer offset
(`$c[0]`) is the name `'0'`, as the `ArrayAccess` trait casts it.

The rule and `ComponentReadTypeResolver` read the same answers: a certain finding has no class in the tree, so the read
is not narrowed to one; a guarded read narrows to the child's class. phpstan-nette's own type of a capitalised name
still finds the factory (`$this['Grid']` is `createComponentGrid()`'s return type, as PHP's method names ignore case),
although the read throws at runtime; the tree does not widen it.

### Outside adds

`Component\Adds\ComponentAddIndex` keeps, per project file (`%paths%`), plain facts of every write that may add a child
to a container, anywhere in the file (methods, closures, functions, the top level): `addComponent()`, `offsetSet()`
(also as a static call, `parent::addComponent()`, which adds to `$this`), an element write (`$x['name'] = …`,
`$x[] = …`, `??=`, destructuring and `foreach` targets), a dynamic method call and a callable array that may name
either; each with the name it spells (a literal, a class constant, or none), the classes a `new` written there creates,
and where its receiver may come from (`$this`, a `new`, a declared type, a property, a call's declared result, a child of `$this`,
an element, an iterated value, a constructor's parameter, a static property, or unknown; an increment or decrement
is never an object, and a two-element array whose second element cannot be a string — a number, an array, a closure,
`null`, an operator's result other than a concatenation — is a list, no callable, as is the array a destructuring
assigns into).

A write whose value cannot be a component is no fact: `addComponent()` takes an `IComponent`, and `offsetSet()` passes
its value to it, so a closure, an arrow function, an array, a literal (an interpolated string included), `null`, a
boolean, an operator's result other than `??` and `|>`, a cast other than `(object)`, and a variable of the body every
assignment of which is one of those (or a parameter of a scalar type, or one no statement assigns) throw a `TypeError`
and add nothing; a `new` keeps its classes, and the judgement drops the fact where none of them implements
`IComponent` (`new static`, a trait's `new self` and a class it does not know may). An operator writing back into a
child (`$c['x'] .= 'y'`, `$c['x']++`) adds nothing either. Anything else — a call's result, a property, a parameter of
a class type, a variable of a script (the including code may set it), a variable a reference, a by-reference call or
`extract()` may set — may be a component (`ComponentAddsRuntimeParityTest` pins the runtime on every line). The hops of one expression — a call chain, a
property, an element — are followed to its end; six assignments are followed back from a value, and only what lies
beyond them is unknown. `$this` of a trait is, in a project, an object of a first-party class using
it, directly or through another trait (in a library any object); a variable no statement assigns is undefined, and so an array once written, unless a call
may write it by reference (one of PHP's own functions where its reflection says so, any other call it is passed to), a
closure captures it by reference, or a variable variable, `extract()`, `include` or `eval()` may set it; a destructuring
or a reference makes it unknown. It also keeps every argument that may be an object handed to a call, with the callee
(and, for a constructor, the names the call's arguments spell), and the classes, interfaces and traits the file declares
with the supertypes and traits they name and the methods they declare. A fact equal to an earlier one of the file is
kept once (the line is not part of a fact). Each body is walked once for what it assigns and what may set its variables,
so a script of thousands of element writes costs as much as its parse, not its square. A file a run analyses is
extracted by its worker from the syntax tree PHPStan parsed ([below](#judged-at-the-end-of-the-run)), a PHP file's
extraction kept in PHPStan's cache directory under the file's path and content hash
(`TypedAddsCollector::FORMAT_VERSION`), so a run analysing an unchanged file does not walk it again; every other file
is extracted at the end of the run when a judgement needs it, and kept in one entry of PHPStan's cache directory, each
file's under its content hash (`ComponentAddIndex::FORMAT_VERSION` and the PHP version salt both), as JSON with a run of
facts of one class and member under one head (a file spelling a name that is not valid UTF-8 serialised), so an edited
file is read again.

`ComponentAdds` answers, for a class C and a name N, what may add N to an object that may be of C after its
constructor, resolving the facts on demand through reflection (declared types, PHPDoc included) and, for a child of
`$this`, `Component\Tree\ComponentChildren`. It reads the facts in the order of their files and stops at the fourth
reason (`allReasons()`, which `dumpComponentAdds()` reports, reads them all and keeps every site), so it decodes a file only when a judgement reaches it and types a value only when the fact may answer: an add
under another literal name stays encoded, a fact whose value cannot be an object or that hands it to no code that may
take an object is dropped for every later judgement, and a call on `$this`, `self` or `static` of a method the class
declares (a class declared once) runs first-party code without the class being reflected. The first-party classes a
reason may name — a subclass, a user of a trait — are found in the declarations first (`DeclaredHierarchy`: a class
is a candidate only if a declaration of its name or of a first-party supertype names C, or a class outside first-party
code it reaches is C or a subclass by reflection; a subclass also only if a declaration in its hierarchy or a class
outside first-party code it reaches declares the factory or `createComponent()`, a trait outside first-party code
counting as declaring anything), and only a candidate is reflected:

- an add of N, or of a name that is no literal, whose receiver may be of C (an ancestor or a subtype of C; an object a
  `new` creates only when its class is C or a subclass); an add to `$this` in the constructor of C or an ancestor is
  the construction the tree traced and does not count, one in a closure there does;
- in a project, a parameter of a first-party class's own constructor is what the calls of that constructor in
  first-party code pass at its position, by its name or unpacked (`new`, a subclass's `parent::__construct()`, `new static`
  in an ancestor), narrowed to the parameter's declared type: a grid forwarding its `?IContainer $parent` to a vendor
  grid's constructor adds itself only to the containers the calls name, and a call passing nothing, `null` or a value
  of another class adds it to none. A call the index cannot resolve (`new $class($x)`) hands its arguments to unread
  code on its own, and the facts of constructor calls are kept for this however a judgement treats them;
- an object that may be of C handed to code the index does not read: a constructor, method or function outside
  first-party code and outside nette/* whose parameter accepts C, a call it cannot resolve (a dynamic call, a method a
  class does not declare where neither a subtype nor a trait outside first-party code declares it,
  `MethodImplementations`, rule 10 below), and nette/application's form constructor, which adds the form to the container it is
  given under the name it is given (`new Form($this, 'name')`). Code of an installed package that does not relate to
  the component model takes nothing either (ruling 2026-11-25, [below](#packages-that-cannot-work-with-components)). PHP's own functions and classes add nothing, but a
  closure bound to the object (`Closure`) and the reflection methods that may run any code or write the object
  count as handing it: `invoke()`, `invokeArgs()`, `getClosure()`, `newInstance()`, `newInstanceArgs()`,
  `setValue()`, `setRawValue()` and anything of lazy objects; `setValue()` may write a container's children storage
  (`Container::$components`) directly, so it counts whatever property it names (the fact does not keep the name). A
  reflection constructor and a read (`getValue()`, which runs at most the object's own hooks and magic methods, whose
  adds are facts of their own or of an unread ancestor) do not. A method nette/* declares — `__call()` included, also
  through a trait such as `Nette\SmartObject` (an event `$x->onClick(…)`, `Html::title()`) — and a class of the
  library itself (the Latte runtime models `OriPhpstan\Nette\Latte\Runtime\*`, whose bodies never run) add
  nothing. "Handed" is decided at the call, by the
  argument's type: an object stored somewhere first (an array, a property of another object) and reached by unread
  code later is not followed. A value whose type the index knows is no reason for an unrelated class: a string read
  from a typed array, a vendor event array written with `$grid->addAction('x')->setIcon('i')->onClick[] = …`; a
  receiver of a nette/* method is handed nothing (`$this->presenter->flashMessage('Saved.')`), while an untyped or
  `mixed` value handed to unread code may be any object (`ComponentAddsReasonsSpawnTest`);
- a first-party subclass declaring `createComponent<N>()` or overriding `createComponent()`;
- an ancestor or trait of C outside first-party code and nette/*, whose methods may add to the object itself.

`ComponentAddsRuntimeParityTest` pins on the installed lines that an element write adds under the name it spells, one
without a name under the child's own name, that the form constructor adds itself, that `setParent()` alone adds
nothing, and that no other method of nette/component-model, nette/application and nette/forms adds a child to a
container it is handed.

The rule asks it where the tree's only reason is `LATER` (`ChildAnswer::getPresenceIfClosed()`, a single name): nothing
found, the presence is the one the constructor leaves, and the subclass reason stays only for a class that is not final
in a library (`Tracing\Support\PackageType`, following the ruling on uncalled public methods: in a project nothing outside
first-party code can extend the class); something found, the tip names up to three (class and method, or a function's or
script's file) and "others". An anonymous class is not asked: it is known only where its declaration is analysed, not at
the end of the run.

#### Judged at the end of the run

Such a read depends on every file, so it is not judged in the analysis of the file holding it (ruling 2026-11-24). The
existence rules (`ComponentExistenceRule`, `TemplateComponentExistenceRule`, the forms' unknown access rule, the
template's form macros (`PendingFormMacroRule`), and `dumpComponentAdds()`) emit it as a
pending entry (`PendingExistenceCollector`, `PendingTemplateExistenceCollector`: what is read or checked, the name, the
class or type named in the message, the line, the tree's partial answer of each class or renderer, `ChildExistence::partial()`,
and for a template the provenance tip of the line); a finding that does not depend on the adds stays in the analysis.
`ComponentAddsJudgementRule`, a `CollectedDataNode` rule, runs in the coordinator over the cached and the fresh data of
every run and judges each pending entry through the area's `Component\Tree\PendingJudgement` (tag
`orisai.nette.component.pendingJudgement`), with the same verdicts the analysis uses (`ExistenceVerdict`,
`TemplateExistenceVerdict`), joined per renderer and deduplicated by file, line, variable and name, in file and line
order. The facts it judges (`CollectedAddFacts`) are, for every file the run analysed, what its worker read
(`TypedAddsCollector`: the syntactic facts of the file's own syntax tree, no second parse, with the position of each
expression a fact was read from) refined by the types PHPStan gave those expressions (`TypedAddsSiteCollector`), and for
every other first-party file the syntactic facts of the index, read on demand and kept per content hash
(`ComponentAddIndex::entriesExcept()`; the read-ahead pass is gone, and a run that analysed every file reads no entry
and hashes no file). A worker sends only the facts that may give a reason for an object of some class
(`ComponentAdds::mayGiveReason()`, the judgement's own drops decided without the other files: a value that cannot be an
object, a written value that cannot be a component, a call on `$this` running no code the index does not read, a call no code of
which may take an object at the position unless a receiver PHPStan may type as `mixed` of a component may widen it; a
fact whose answer needs the other files — a constructor's parameter, `$this` of a trait — is sent, and so is a
constructor's call that may pass a value to a constructor whose facts the run reads), the types of their sites only, and
of each declaration only the methods a judgement asks about (`createComponent*()`, the methods of its own class a sent
call names); a file with none of them sends an empty array, which tells the end of the run it was analysed. Each
distinct fact is judged once per worker.

The end of the run judges those facts without typing a fact or reflecting a class: a read is pending only on a
container, so a fact whose value is no object of one (a trait, a final class that is no container) is not sent, and
`dumpComponentAdds()` of a class that is no container says so in the analysis. For every sent fact the worker resolves
what the judgement asks (`ComponentAdds::resolvedOf()`): whether its value may be any object, the classes it may be an
object of (a union by its members, a type resolved late by what it resolves to, `ClassProfiles`), the name an add adds,
the code a hand's call runs with whether the parameter at its position may take an object and of which classes, and
it profiles each class named — its name, whether it is an interface, final by keyword, a trait or a container, and its
ancestors that are containers (`ClassProfiles::of()`; an anonymous class is unknown, as it is to the end of the run).
The site collector profiles the classes PHPStan types a site as, and for a call on a receiver the syntax cannot type
what the method of each class runs; the worker of a pending read sends the container's profile with every ancestor,
its ancestors outside first-party code and what each of its methods runs (`PendingClassCollector`), and the worker of
a container's file what a subclass reason needs of it. ObjectType::isSuperTypeOf() asks of two classes only these
(`ClassProfiles::related()`, `isA()`), so a judgement is set membership over strings, and a pair reads only the facts
whose typed sites or values name a class related to its class (`ComponentAdds::candidatesOf()`).

What a fact's own worker cannot tell is resolved by the workers that can, so the end of the run reflects nothing on a
run of every file (2026-11-24):

- **A constructor's parameter** (`passedTo()`) is a reference (`Ref`: the class, the position, the parameter's name and
  the declared type it narrows to, with the class's first-party parents); the worker of every call of a first-party
  constructor sends, for each parameter the call passes to and each type the parameter declares, the value narrowed to
  that type (`Passes`, `passesOf()`, the declared types read from the constructor's reflection as `AddContext::typeOrigins()`
  reads them from the syntax). The end of the run joins those of the calls running the constructor. A call whose own
  value is a constructor's parameter (a chain of forwarding constructors), `new static`, `$x->__construct()` and a
  file no worker analysed still make the judgement reflect.
- **`$this` of a trait** (`traitUsers()`): the worker of each first-party class using a first-party trait, itself or
  through an ancestor, reads the trait's facts (extracted as the trait's own worker extracts them, from the same
  cache entry or the shared rich parse; PHPStan analyses the class again when the trait changes) and resolves those
  whose value or callees `$this` decides with `$this` an object of the class (`traitResolutions()`); a class whose
  parent uses the trait sends only what differs from the parent's. The end of the run joins them
  (`joinedForUsers()`): the classes' values, the code their calls run.
- **A value or callees still not known** (a type ClassProfiles cannot describe, a call on a constructor's parameter) are
  marked unknown rather than the whole fact: the judgement asks first what the worker did tell — the name, the sites,
  the value before callees whose parameters ClassProfiles cannot describe (a template type), the callees before an
  unknown value — and reflects only where those do not settle it.

`JudgementStatistics` counts the facts typed, the classes reflected and the judgements that fell back to reflection;
`ComponentExistenceResolvedTest` and `ComponentAddsWorkerResolvedTest` pin all three at zero. What a worker sends is
one string per file (`Packed`: JSON, serialised where a name is not valid UTF-8). A reading file is therefore not analysed again when
an add appears, changes or goes away elsewhere: its entry comes from the result cache and is judged anew
(`ComponentAddsInvalidationTest`); `ComponentAddValues` is deleted. The tree's answer still depends on the files it read
(`ComponentTreeValueExtension`). Line ignores, `ignoreErrors` and baselines apply to these findings as to any
(`ComponentAddsJudgementSpawnTest`).

A type refines a fact only by removing it: a site counts where its syntax counts and its type does not exclude it — a
receiver or handed value PHPStan types as classes none of which may be the class, a written value that cannot be an
`IComponent`; a call on a receiver the syntax cannot type, or types as a class that does not declare the method (a
select box read through `IComponent`), runs the methods of the classes PHPStan types it as: the syntax's call gives a
reason whatever its value, so the types can only remove it. Typed
facts are a subset of the syntactic ones by construction (`TypedAddsParityTest` lists what the types remove), so a run
of some files only is never more certain than a run of all. A body reaching its variables in a way PHPStan does not
model (`extract()`, a variable variable, `eval()`, `parse_str()` without a target, `get_defined_vars()`, and in a
function-like an `include`) keeps its syntactic facts unrefined (`UntypedScope`); the top level of a script is refined,
the types PHPStan gives its variables, `@var` included, being trusted (ruling 2026-11-24). A trait's body is never
refined: PHPStan analyses it in each class using it, with `getFile()` and the collected data of the class's file, while
the positions of its facts are those of the trait's file. Refining it would need the types of every context it runs in,
joined: every first-party user analysed (an anonymous class and a user outside `%paths%` are not declarations the
judgement knows) and the trait's sites asked for in the worker of each user's file; not done.

#### Untyped values outside components (ruling 2026-11-24)

Like closed shapes, an add made through a value the analysis has no reason to connect with components is not counted;
code doing that gets a false "does not exist" and must type the value. Both tiers apply the same rules
(`ComponentAdds`), the syntactic one more conservatively where it cannot tell:

1. A receiver or handed value whose type may be the class — a declared type related to it, `$this` of its hierarchy,
   `new` of it, a union with one — counts as before; so do wide declared types that are not `mixed` (`IContainer`,
   `IComponent`, `object`, `ArrayAccess`). A collection is no container, its elements are judged by their type: an
   array parameter whose PHPDoc names anything a value of no scalar type (`array<IContainer>`, `list<Control>`, a
   shape, an alias, a recursive type) is read by its declared type (origin `declared`, typed by reflection), so an
   element of it read by an offset or a foreach counts where it may be the class, and the array itself does not
   (ruling 2026-12-06, [design rulings](design-rulings.md#collections-of-components-coordinators-defaults-of-2026-12-06-owner-to-confirm)).
2. An untyped (`mixed`) value counts only in component context: produced by a call, a property or an element of a
   receiver typed as an `IComponent` (`$this->getComponent($n)`, a `mixed` getter of a control) — a declared untyped
   property only where a write of the code allowed to write it gives it a component (ruling 2026-12-06,
   [design rulings](design-rulings.md#untyped-properties-owners-ruling-of-2026-12-06)) —, or — in the
   syntactic tier, which cannot tell where a value it cannot follow comes from — inside a method of a component class.
   A `mixed` parameter of a service, a variable of a legacy script (`$db->query($sql, $params)`), a database row is no
   container: it is no receiver of an add and handing it to unread code opens nothing. The typed tier leaves a
   variable holding `mixed` to the syntax, which follows its assignments. An untyped parameter of the body, other
   than a constructor's, is what the callers pass (origin `untyped`): it counts only where the body shows component
   evidence (ruling 2026-11-25, `ComponentAdds::untypedEvidence()`), in both tiers alike — the body creates a component
   (`new` of a class implementing `IComponent`), calls a method or function whose declared return type, PHPDoc
   included, is a component type (a child read `$this['x']` or `getComponent()` too), or another parameter or the
   return is of a component type (`object` included). `$this` being a component is no evidence, or every method of a
   control would qualify. The extractor records the evidence with the origin (`['untyped', E]`, E the classes the body
   creates, the origins of the calls and element reads it makes, the native class types of its signature, `d` where a
   doc comment may declare more), and the judgement types it by reflection, in the worker of an analysed file; where
   the syntax cannot tell (`*`: a class named by an expression, a receiver it lost, a closure's PHPDoc, more than 64 atoms) and
   for a known callee declaring no return type, the parameter counts. A dynamic call — a method or a static method named
by an expression, a static call on a class named by an expression, a call of a value (`$condition($item)`, a captured
`use` variable included) — is no evidence (ruling 2026-11-26): it declares no type the rule could read, and the rule's
evidence is a created class, a declared return type or a parameter type. `*` stays only where a declared type cannot
be read: `new` of a class named by an expression, a call whose receiver the syntax lost, an `object` in the signature,
a closure's doc comment and more than 64 atoms. A variable a closure captures by value, and one an arrow function
reads from its creator, is what the creating body's variable may be (any of its origins there), so a call on a
captured typed parameter (`use ($presenter)` … `$presenter->link(…)`) shows what that call returns; one captured by
reference stays unknown. A declared return type of the body — native or `@return` — is evidence
unless every `return` of the body gives `$this`, a scalar (a literal, `true`, `false`) or `null`, a bare `return;`
included (`FunctionReturns::returnsNothingElse()`, ruling 2026-11-26): such a body returns no component it got from
elsewhere, so `/** @return static */ setItemId($id) { $this->itemId = $id; return $this; }` and
`none($x): ?Control { return null; }` show none, while `find($name): ?Control { if (…) { return null; } return
$this->other; }` does. A body the extractor cannot read keeps its declared type as evidence; the doc comment then
counts with its `@param` tags only (atom `p`). A parameter declared `mixed`, by `@param mixed` included, is data
whatever the body shows (rule 5). So `attachTo($parent)` adding `new Control()` to
   `$parent` counts, and `handleRemove($id)` passing `$id` to a database call does not
   (`$this->connection->delete('t')->where('id = %i', $id)->execute()`), and `function ($item, Html $el) use ($condition)
{ $condition($item); }` does not either, while the same closure with a `Control $el` does (`ComponentAddsUntypedSpawnTest`,
both tiers). An untyped parameter of a method or a function that shows no component is what the analysed calls proved
   to give it a component give it (owner's ruling of 2026-12-06, design-rulings.md "Adds follow call sites into an
   untyped parameter"): `attach($parent) { $parent['x'] = $this->child; }` called with a presenter makes the read on the
   presenter possible, the tip naming the caller's file (`ComponentAdds::fedsOf()`, judged at the end of the run from
   `ComponentArgumentCollector`'s data); with no such call it adds nothing, and a value fed through an untyped variable,
   a framework callback or reflection is not seen — the fix is to type it. The receiver of an element write, an assignment's target that PHPStan
   visits as no expression, is typed from the assignment.
3. A call on an untyped receiver is relevant to the class only where both hold: the receiver has component context
   and the class has the method (or `__call()`); it is then judged as a call of the class's own method (its body if
   first-party, the vendor rules otherwise). A dynamic call stays a reason (its method is not known). A static call on
   a class an expression names (`$grid::create($parent)`) is, in the syntax, a call it cannot type
   (`ComponentAdds::CLASS_RECEIVER`, a reason for every class as a dynamic call is); the typed tier runs the method of
   the classes PHPStan types the expression as (ruling 2026-11-26, the site kind `s`): an object of a class, or a
   `class-string<T>` naming `T`, resolved as a call on a receiver of those classes is; any other string may name any
   class and stays the reason.
4. An element write on an untyped receiver follows rule 2 for the receiver; the value filter stays.
5. A type declared `mixed` explicitly — a native `mixed`, `@param mixed`, `@return mixed`, `@var mixed`, so also nette's
   own `mixed` getters such as `getParameter()` — is data (ruling 2026-11-25, `ComponentAdds::isData()`): such a value,
   and a call or a property read on it, is no container in either tier (the syntax drops a parameter whose native type
   or every `@param` tag says `mixed`, origin `none`; the types read it from reflection and from PHPStan's scope,
   `TypedAddSites::UNRELATED`), and a vendor parameter declared `mixed` takes nothing. A template type is not data. A
   value with no type at all is a missing type and follows rules 2–4.
6. Nette's data getters (`NetteDataGetters`, ruling 2026-11-25) give data whatever they declare: a call resolving to a
   listed method nette declares on a listed class or a nette subclass of one (`getValue()`, `getRawValue()`,
   `getHttpData()`, `getValues()` — `object|array` — and the other values getters, `Html`'s text, attribute and magic
   `get*()` getters, `IRequest`'s accessors, `getParameter()` of a component and of an application request) and the
   magic `$control->value` are data, in the syntax's reflection (`returnType()`, `propertyType()`) and in the types
   (`TypedAddSites::describe()` asks the classes PHPStan types the receiver as). A first-party override is judged by
   its own declared type. `NetteDataGettersParityTest` runs each getter on the installed line for absent and submitted
   values and checks each listed method exists and declares no component return type, so an upgrade changing one
   fails it.
7. A value every origin of which is a child read from a container (`child`, a `getComponent()`, `offsetGet()` or
   `createComponent*()` call or an element on a receiver that is an `IContainer`, an iteration of its `getComponents()`
   or `getControls()`) is never a presenter (ruling 2026-11-25, `ComponentAdds::readsChild()`): the value carries the
   mark (`typeOf()`'s third element, a `Value`'s fourth, `Resolved`'s index 12), and a judgement for a class that is an
   `IPresenter` drops it, in both tiers. A presenter attached as a child, which Nette allows, is not supported: an add
   through it is not seen. A call on a child keeps the mark where the method every class of its receiver resolves to
   returns `$this` on every `return` (ruling 2026-11-26, `ComponentAdds::returnsThis()`, the body read from its file
   through the shared rich parse, vendor and first-party alike, `FunctionReturns::everyReturnsThis()`): `$form['x']->
   setOption('a', 1)` (nette's `BaseControl::setOption()`) and a chain of such calls stay a child, `clone $this`
   returned under the same declared type does not. A nullsafe call (`getComponent('x', false)?->setOption(…)`) and
   `?? null` keep it too: the other outcome is `null`, no component. A receiver whose class is unknown (an element read
   typed `IComponent`), a method without a body and an internal one do not qualify. An override the analysis knows is
   checked (ruling 2026-11-26): each class and method the mark relied on is a hop (`Value`'s sixth element,
   `Resolved`'s index 13), and a first-party class deriving from the hop's class that overrides the method without
   returning `$this` on every return — `clone $this`, an abstract redeclaration — breaks it, the mark is lost and the
   value is a reason again (`ComponentAdds::hopsBroken()`). The worker of each first-party component class's file sends
   the methods it overrides so, those whose parent's method returns `$this`, with the class's ancestors
   (`fluentOverridesOf()`, the packed element 4 of `TypedAddsCollector`), so the end of the run checks the hops by set
   membership; a class no worker read is reflected, as the other facts of such a file are. Both tiers check the same
   universe: the classes first-party code declares, the one the subclass reasons use. An override the analysis does
   not know — a subclass in a package, or outside `%paths%` — is taken to return `$this` too, the same kind of assumption
   as the presenter root: the trade-off is that a fluent method overridden in vendor code to return another object is
   not supported. A first-party body read is a value dependency of the worker's file (`ComponentTreeValueExtension`), so
   an edit making it return something else re-analyses the file; an edit of an override changes its own file's
   collected data, which the end of the run judges anew.
8. A value every origin of which is a child read from a `Nette\Forms\Container` — `$form['x']`, `getComponent()`,
   `offsetGet()`, `getComponents()`/`getControls()` iterated, a `$this['form']['x']` path whose container the tree knows
   as a form container, a fluent call on such a child as in rule 7 — is a form part, a form control or a form
   container (ruling 2026-11-26, `readsChild(…, true)`, the value's fifth element, `Resolved`'s index 12): a judgement
   for a class that is a `Nette\Application\UI\Component` (a control, a presenter) and no `Nette\Forms\Container`
   drops it, in both tiers (`ComponentAdds::isApplicationComponent()` over the profile, `mayBe()` over a type). A
   pending read on a form container subclass is not excluded (such reads are the Forms shape's anyway). An `addX()`
   result is not marked: its declared type, a form control, already relates to no application component. The
   limitation, as for the presenter root: Nette does not forbid adding an arbitrary `IComponent` (an application
   control) to a form container; the analysis does not support it, and an add through such a child is not seen. A
   class that is an application component and implements `Nette\Forms\Control` without being a form container is
   taken as an application component. A value typed as a form part needs no mark: a form container (a replicator
   included) and a form control are classes, and no class is both one of them and an application component, so a
   handed value or receiver PHPStan or the syntax types as one relates to no presenter or control in either tier
   (`ComponentAddsReasonsSpawnTest::testACallOfACallableHandsItsArgumentsByTheirTypes`); a value typed as the
   interface `Nette\Forms\Control` does relate, since such an application component may implement it. The parent of a
   form part is marked the same way (ruling 2026-11-26, `ComponentAdds::parentIsFormPart()`): `getParent()` or the
   magic `->parent` on a
   receiver whose declared type is a form control that can be neither an application component nor a form container
   (every `BaseControl` subclass; the `Control` interface alone does not qualify), on a child read from a form container,
   and on a form container that cannot be a form (`Nette\Forms\Form` is no supertype of it; `Nette\Forms\Container`
   itself, `Form` and `UI\Form` do not qualify); the parent of a parent is not marked, as the first may be the form.
   `lookup(X::class)` with a literal class keeps the class in the call's
   origin (`lookup:X`, `ComponentAdd::LOOKUP_SEPARATOR`) and is typed as X where the receiver is a
   `Nette\ComponentModel\Component`, whose `lookup()` is final and gives an instance of its argument; any other argument
   keeps the declared type. A chained call on a nullable declared return (`$button->getForm()->getParent()`, a
   conditional return type included) is typed by the classes of the non-null part
   (`ComponentAddsReasonsSpawnTest::testTheParentOfAFormPartIsAFormPart`, both tiers).
9. A call of a value (`$callback($replicator, $parent)`, a `callable` or `Closure` parameter, a captured variable)
   contributes one hand fact per argument that may be an object and nothing else: the callable itself is not handed.
   Each argument is judged by its own type, as for any call the analysis cannot resolve; a declared signature
   (`callable(A, B): void`, `Closure(A, B): void`) does not narrow it, since a callee compatible with it accepts at
   least the declared parameter types, so a parameter declared `IContainer` still takes a presenter.
10. A call of a method the receiver's type does not declare, nor `__call()`, runs the methods of that name the subtypes
    of the type and the traits outside first-party code declare (`ComponentAdds::implementationsOf()`): the files the
    registered Composer autoloaders load — class map, PSR-4, PSR-0 and fallback directories — less first-party paths,
    packages that do not relate to the component model and the `Nette\`/library prefixes, read once per process by a
    plain search for the names they declare (`MethodImplementations`; 731 files and 33 ms on a consumer application);
    a final class has none. The worker marks such a call (`Resolved`'s index 14), so a typed receiver decides among them
    as for an untyped receiver (`typedReceiverDecides()`), and the typed facts stay a subset of the syntactic ones: an
    implementation of a subtype is one of the supertype. Not seen: a class only a non-Composer autoloader or a
    bootstrap file loads, and a class implementing an interface receiver that inherits the method from an ancestor not
    implementing it (`class Picker extends Vendor\Base implements IComponent`, `Base::setItems()`).
11. `func_get_args()` in a function-like is an array of its parameters' current values and of what its callers pass
    beyond them (`['untyped', E]`, the body's evidence); an element read, an iteration and an unpacked argument give
    those values, the array itself is no object (`ComponentAddExtractor::argumentOrigins()`); `func_get_arg()` gives
    them directly. A variadic or by-reference parameter keeps them unknown.

Cost of 10 and 11 (2026-11-28, profiling generator `120 200 60 120 2000`, 2,960 PHP files, 8 processes, interleaved
three rounds under load 14–120): cold and warm walls equal within noise (warm 5.4 s both), result cache +0.6 kB,
findings identical. The generated application has no call reaching the enumeration, so its cost there is the extra
check per unresolved call only; `ComponentAddsWorkerResolvedTest` pins that the end-of-run judgement records no class
lookup for the new shapes.

A variable whose assignments read the variable itself (`$values = $values['filter']`, a loop reassigning it) is no
longer followed around its cycle until the six assignments run out (ruling 2026-11-26,
`ComponentAddExtractor::selfDependent()`): a cycle reaching the variable again through element reads and iterations
only is any number of them applied to its other origins (`dims`, typed by joining the element and iteration types
until they stop growing, `mixed` after eight rounds), so the values of a form stay data however deep a `foreach` goes
into them; a cycle through a call or a property (`$x = $x->getParent()`), or a variable with no other origin, stays
`unknown`, as does a chain of different variables longer than the limit.

Pinned in both tiers by `TypedAddsParityTest` (`Doubles/Component/TypedAdds`) and `ComponentAddsReasonsSpawnTest`. A
value reassigned in a loop of calls keeps at most 16 origins (`ComponentAddExtractor::MAX_ORIGINS`), beyond which it is
unknown: the facts of the library's own `src/` were 183 MB before, 2.3 MB after.

#### Packages that cannot work with components

`Support\ComponentModelPackages` reads the analysed project's `vendor/composer/installed.json` (the install listing
this extension, as `ProjectInstalledVersions` finds it) once per process: a package relates to the component model
where it, or a package replacing or providing it (a monorepo's subpackage), names `nette/component-model` in
`require`, `require-dev` or `conflict`, or reaches it over `require` transitively. A file belongs to the installed
package whose install path holds it (the deepest one). A constructor, method, `__call()` or function declared in a
file of a package that does not relate runs no code the judgement counts, and an ancestor or trait there is no reason
of its own; the root package, a file of no package and PHP's own code are not judged by it. Both tiers apply it, as
both ask `callees()`. On the library's dev vendor `nette/application`, `nette/forms` and `nette/component-model`
relate, `nette/utils`, `nette/di`, `nette/http`, `latte/latte` (its conflict names nette/application, not the
component model), `phpunit/phpunit` and `nikic/php-parser` do not (`ComponentModelPackagesTest`). Every worker's facts
depend on the relation (`ComponentAddsValueExtension`, a digest of the packages that do not relate), so a
`composer update` changing it re-analyses them.

#### Test code

`component.adds.fromTests` (ruling 2026-11-25) decides whether the facts of test code are reasons: `null` reads
`Tracing\Support\PackageType` (PHPStan's `projectType`, `closed` a project) — a project's tests are probes and do not count, a library's exercise its API and do — and
`true`/`false` overrides. Test code is `testPaths` (shared with the DI area), or by default the `autoload-dev` `psr-4`, `psr-0`,
`classmap` and `files` paths of the root `composer.json` (the file `COMPOSER` names, beside the install's root path),
resolved to real directories (`Tracing\Support\TestCode`). The worker of an excluded test file sends what an empty file
sends (no facts, no declarations: a subclass or a trait user declared in tests is no candidate either), and the end of
the run skips the index entry of one it did not analyse, so a run of some files is as certain as a run of all. Each
worker's facts depend on whether its file is excluded (`ComponentAddsValueExtension`, keyed by the file): a
`composer.json` changing the type or the paths re-analyses the files whose status flips, and a changed parameter
changes PHPStan's configuration hash. The limitation, in the owner's words: a test modelling regular usage is treated
like a probe. `ComponentAddsTestCodeSpawnTest` pins both defaults and both overrides, warm and on a run of the reading
file alone; `TestCodeTest` the paths and the value.

#### Outside adds by instance

The rulings R1–R3 of 2026-11-26 ([design rulings](design-rulings.md#outside-adds-by-instance)), in
`Component\Adds\Instances`, applied by `ComponentAdds::actsElsewhere()` to every fact before its reason is judged.

**The instance of a nested read.** A read of a path of several names — `$this['grid']['x']`, `{control grid-x}` —
whose child before the last name the tree holds as an object the trace created or an unreadable call returned, closed
after the read (`TracedComponentChildren`), was certain where that object lacked the name, whatever later code added
to it (`handleFoo() { $this['grid']['x'] = …; }` read in an action gave a false "does not exist"). Its answer is now
`maybe` for "a method running after the constructor may add a child" with the closed presence and the instance's
classes (`ChildAnswer::getInstanceClasses()`), so it is pending like a read on `$this` (partial element 6) and judged
at the end of the run by `ComponentAdds::reasons($root, 'grid-x', $classes)`: the facts of each instance class for
`x`, less those acting elsewhere. A body's own trace answering `never` for such a read defers to the pending
judgement (`ComponentExistenceRule::judged()`): the child may have got the name in an earlier step.

**What a fact acts on** (`Instances::tokensOf()`, from the fact's origins, class and member): `t` `$this` of its
class (any object of it), `c` a child of `$this` by its path, `f` an object a `createComponent<Name>()` factory
creates (a closure in the factory capturing it included), `a` what the method's calls hand it at a position (a
parameter of a method other than a constructor, tagged `#position` in the origin by the extractor), anything else any
object. A fact acts elsewhere for the child at path P of an object of root class R where each of its origins is a
child under another path or of a class unrelated to R, an object another factory creates (a factory no first-party
code calls directly, other than `createComponent()`), or a parameter every call of which hands such an object.

**Which methods run** (`Instances::happens()`). The worker of each class's file sends the methods only a call the
analysis sees can enter (`ComponentAdds::methodEntries()`: no constructor or magic method, none an ancestor or
interface outside first-party code declares, no `action*`/`render*`/`handle*`/`createComponent*` of a component, no
`inject*`, none with an attribute, none of test code, in a library only private ones), with the class and its
ancestors; the extractor records per file every method name a call names (on `$this` by the class making it,
elsewhere by the name), every other naming (a first-class callable, a string literal that is an identifier — also the
part after `::` —, a property, as its `get`/`is`/`set` accessors) and every marker (a call, a property or a two-element
array whose method an expression names), and the worker resolves each marker's receiver to the classes it may be
(`ComponentAdds::markerClasses()`, null for any). A method that nothing names and no marker may reach does not run:
none of its facts — and none of the constructor calls it makes (`passedValues()`, `passedTo()`) — is a reason. The
calls each fact hands (`Instances::handOf()`) give the `a` instances. Compiled templates are analysed as files, so a
method a template calls is named. Packed element 5 of `TypedAddsCollector` (format 11).

**Completeness.** `CollectedAddFacts::instances()` judges instances only where the run analysed every first-party file
(`ComponentAddIndex::covers()`); otherwise `Instances::incomplete()` keeps every fact a reason, as it was per class, so a
run of the reading file alone stays possible (`ComponentAddsInstancesSpawnTest`). A call appearing or going away in
another file changes that file's collected data, which the end of the run judges anew without analysing the reading
file again (`ComponentAddsInvalidationTest::testACallOfAMethodNothingCalledOpensTheReadAndItsRemovalClosesIt`).

**Cost** (2026-11-26, a generated application of N presenters each reading five names of three children — a
generated factory's, a factory's `new`, one a service fills through a chain of five helper methods — with a signal
adding to one child and a private helper filling another, 16 workers, interleaved, load 1.3–2.2). The nested reads,
which were certain from the tree before, are now pending: N = 60, 900 reads, cold 2.36–2.40 s before and 2.40–2.55 s
after, warm 1.02–1.04 s and 1.19–1.21 s, result cache 2.9 MB and 3.1 MB; N = 150, 2,250 reads, cold 2.40–2.42 s and
2.62–2.71 s, warm 1.08–1.10 s and 1.31–1.35 s, main process 184 MB and 216 MB warm. The 120 and 300 reads that became
possible are exactly the children the signal and the helper add to. A judgement of an instance filters the reasons of
its class, computed once per class and name, and the instances a method's calls hand are joined once per method and
position: judging each instance from the facts again took 10.2 s cold at N = 60.

**A method a DI configuration may call** runs (refinement (c) of R2, 2026-11-26): `CollectedAddFacts::instances()` adds
to the named methods every name `Support\ConfiguredCalls` answers — with `dic.containerLoader` the methods the compiled
containers call on the objects they create, without it every identifier of a `.neon` file under the analysed and the
first-party paths (`Dic\Metadata\ConfiguredMethodNames`). The judgement declares the value
`ComponentAddsValueExtension::CONFIGURED`, the hashes of the compiled containers or of those `.neon` files, so an edit
of a configuration judges again on a warm run (`FormInstanceExistenceSpawnTest` pins both sides).

**`add*()` calls and created instances.** A call of a method named `add<Something>()` other than `addComponent()` is an
add fact of its first argument's name (`ComponentAdd::FORMS_ADD` as its callee), counted only for a class that is a
`Nette\Forms\Container`; a call on a `new` of the same body is the builder's own form, whose adds the trace reads, and a
first-party `add*()` method adding through `$this` under its own parameter is no fact (its calls name the child). An
instance whose classes are those of objects the trace created with `new` (`ChildAnswer::isCreated()`,
`ChildExistence::createdClasses()`) is judged without the reasons of subclasses (`ComponentAdds::reasons($root, $path,
$classes, true)`).

**Forms** ([forms.md](forms.md#a-read-of-a-form-instance)): a read of a form instance whose shape is open only for
outside mutations is judged by these adds.

**Not built.** A read through a variable holding the child (`$grid = $this['grid']; $grid['x']`) is judged per class,
every instance's adds counting. The trace does not enumerate an interface's first-party implementations: a child handed
to `$this->decorator->decorate($grid)` is open for that child ("the container is handed to code the trace does not
read", R3), and the tip names no site. A handler the DI container registers is not followed; the instance a DI
configuration hands a method is not typed (its parameters may be handed any object).

#### Soundness

A finding is certain only where no fact of either tier gives a reason and the tree's presence, were the map closed
after the constructor, is that no path holds the child. A run of some files judges the others from their syntax, which
gives a superset of their typed reasons: it is never wrong, at most less certain than a run of all. A run with internal
errors skips `CollectedDataNode` rules, so these findings are missing from a run that already failed. With PHPStan's
`reuseCollectedDataRuleErrors` toggle (off by default in 2.3.6, on with `bleedingEdge.neon`) PHPStan replays the
rule's errors while its collected data are unchanged and every value dependency it recorded still has its value. A
judgement that reflects nothing records none, so a warm run replays it at the cost of hashing its collected data;
one that has to reflect, or reads a file from the index, declares `RerunValueExtension` before its first lookup
(`ComponentAdds::withFacts()`'s callback): PHPStan evaluates the recorded values in their order and stops at that one,
instead of reflecting, locating and parsing every class the judgement looked up (and their ancestors), only to run
it again ([PHPStan engine](phpstan-engine.md#result-cache)). What the workers resolved changes with the files it was
resolved from, which PHPStan analyses again when a class they reflected or a trait they read changes.

`constantExistenceCheck` follows: `isset($this['nope'])` where nothing can add `nope` never holds.

The index's cost, measured interleaved against the commit before it (bf86aab) and the first version of the index
(3fc6272), two runs each of 16 workers at load 1–4. A consumer application of 2,960 files (read, not analysed: the
extractor and the encoding alone in one process) held 36,080 facts in 2,960 entries (12.8 MB) and took 90 s to extract,
and a PHPStan baseline file of 58,541 lines another 1,042 s; it holds 29,051 in one entry of 4.85 MB, extracted and
encoded in under 2 s beside its 5.2 s parse (the baseline file 0.3 s). On `tests/Unit` as one project (1,602 files) the
entry is 2.68 MB, the PHPStan cache directory 50 MB before, 61 MB with the first version and 53 MB now; an analysis with
an empty cache directory took 9.57–9.69 s before, 10.44–10.46 s and 9.92–9.96 s; an analysis with the caches warm
4.19–4.22 s, 4.27–4.33 s and 4.28–4.31 s, the largest worker 174–180 MB, 220–227 MB and 182–186 MB. On a generated
application of 304 files (150 presenters with forms and grids, 120 services of array writes and calls on their own
methods, four scripts of 1,500 element writes each) the entry is 0.62 MB (3.67 MB in 628 entries with the first
version); an empty cache directory took 10.89–11.00 s, 26.57–26.63 s and 11.04–11.14 s; warm caches 4.88–5.05 s,
5.32–5.66 s and 4.84–4.94 s, the median worker 149 MB, 365 MB and 151 MB. The judgements kept 229 MB in a worker of that
application with the first version, its subclass sweep and the calls on the services' own methods reflecting every
class, and keep 2.7 MB now. Findings and tips are the same on both corpora, cold and warm.

The value filter (format 6), on the same consumer application (2,949 files, the extractor and the encoding alone, two
runs each, load below 1): 28,748 facts (1,139 adds) in 5.17 MB before, 28,209 (600 adds) in 5.12 MB after, extracted
and encoded in 1.75–1.78 s before and 1.81–1.82 s after, beside a parse of 4.6–4.7 s. Every opener of a read there
(`dumpComponentAdds()`, the judgement alone over the application's files) is listed in the
[follow-ups](follow-ups.md#component-tree).

The end-of-run judgement's cost (2026-11-24). Its first version (749196f) sent every fact of every file to the end of
the run: on the consumer application 11.4 MB of collected data (7.7 MB of facts and declarations of 3,371 files,
34,000 of the facts handing a value to a call, and 3.7 MB of 51,639 types of sites) for 25 pending reads, a judgement
reflecting what those facts name in the main process, and an extractor walking every file in every run where the
index had kept its facts per content hash. Measured on a generated application of 3,000 PHP files (2,290 scripts of
untyped calls and element writes, 560 services writing arrays, 100 presenters with 300 factories, adders of ten
children read elsewhere, among them a constructor's parameter) and 441 templates, 16 workers, interleaved, medians of
two to eleven runs at a load of 5–12 (another agent's), against 417c187, which read the index ahead:

| | 417c187 | 749196f | c52e6cc | a87b5b2 | a4b4db9 |
|---|---|---|---|---|---|
| cold (result cache deleted, library caches warm) | 11.40 s | 12.36 s | 11.77 s | 11.48 s | 11.60 s |
| CPU of a cold run | 125.6 s | 134.1 s | 129.6 s | 125.8 s | 126.9 s |
| warm (nothing analysed) | 3.16 s | 3.52 s | 3.07 s | 3.08 s | 3.10 s |
| main process peak, cold / warm | 312 / 310 MB | 514 / 536 MB | 316 / 302 MB | 316 / 302 MB | 316 / 302 MB |
| collected data of the judgement | — | 22.9 MB | 0.24 MB | 0.24 MB | 0.16 MB |
| result cache | 45.0 MB | 67.9 MB | 45.5 MB | 45.5 MB | 45.4 MB |

c52e6cc sends only what may give a reason (`ComponentAdds::mayGiveReason()`): of 53,836 facts 7 are sent, and the types
of the sites of 3 files; a run of every file hashes and reads no index entry. a87b5b2 keeps a PHP file's extraction per
content hash, which takes the workers' extraction from 3.5 s to 0.3 s of CPU, and judges each distinct fact once per
worker (0.85 s of CPU, mostly reflecting the services' property types). a4b4db9 sends a declaration as one line; in
its last interleaved pair it took 11.60–11.65 s cold for 417c187's 11.74–11.80 s, and 3.10–3.12 s warm for
3.11–3.18 s. The run's collected data is then 0.47 MB above 417c187's, the header PHPStan writes for each file's
entry included. On `tests/Unit` as one project (1,675 files of components handed to PHPUnit and to the library's own
classes, read as vendor code there) the judgement's data is 1.29 MB and 0.53 MB of types, 3.19 MB and 1.24 MB before.
The consumer application's declarations alone, one line each, are 0.38 MB (computed from its collected data); what
its workers keep of its facts is measured by a run of it. Findings and tips are the same cold, warm and with empty
caches, on both corpora.

The application kept about 5,100 hands its tests make of objects to PHPUnit and other vendor code, and 312923b typed
each of them at the end of the run, reflecting what their origins name in the main process (warm 14.9–15.0 s for
417c187's 9.6–10.2 s); 4d75fbe resolves them in the workers. The generated application with 1,000 PHPUnit tests
added (presenters, controls and services from `getByType()` and `getService()` handed to asserts, mocks, controls
handing `$this` to a Latte chain) and 25 reads pending in 10 files, measured the same way: warm 3.52–3.64 s with
417c187, 4.65–4.76 s with 312923b and 3.41–3.44 s with 4d75fbe, the main process peaking at 376, 451 and 363 MB; cold
13.31–13.61 s, 14.43–15.01 s and 13.13–14.82 s, at 376, 469 and 390 MB. The judgement took 1.49 s with 312923b,
typing 3,159 facts and reflecting the classes of 25 judgements, and takes 58 ms with 4d75fbe (28 ms of it reading
the collected data), typing none and reflecting none: 127 facts judged of 543 candidates. The collected data of the
judgement is 4.1 MB there (2.5 MB with 312923b, which judged by reflection what it did not send).

That run still reflected on the consumer application, and its warm runs stayed about 2 s above 417c187's (12.1 s for
9.3–10.9 s, cold 36.7–39.1 s for 33.2–34.3 s, measured by the coordinator): with `reuseCollectedDataRuleErrors` (its
configuration includes `bleedingEdge.neon`) PHPStan re-evaluates, before running a rule on `CollectedDataNode`, every
value dependency the rule recorded in the previous run, and every class a rule looks up through the reflection
provider is one (`ClassResultCacheValueExtension`: the exported nodes of the class and its ancestors, so a lookup,
locating and parsing each file). Its result cache held 992 such dependencies of the judgement (988 classes — the
facts' and their constructors' — 3 functions and `RerunValueExtension` last), left by 185 constructors forwarding a
parameter, 43 facts of traits and 29 calls taking a template-typed entity in 44 files: unresolved, each was a
candidate of every pending read and was judged by reflection, `passedTo()` reflecting the class of every constructor
call of the project. A warm run therefore reflected and parsed those classes in `canReuse()`, found `RerunValueExtension`
changed, ran the judgement with the same reflection, and evaluated the values again for the next run; a cold run did
the last two. The Latte rules that always run (`LatteFormsRule` and `LatteTemplateGraphRule`, `RerunValueExtension` first, 139 and
240 classes) cost a warm run only the evaluation after they ran, with 417c187 as now.

e0c1c48 and 78d75d5 resolve those facts in the workers ([above](#judged-at-the-end-of-the-run)). On the generated
application of 400 services forwarding their constructors' parameters to their parents and to vendor code, 40
presenters with 3 reads pending each, 40 controls using a trait that hands `$this` and calls services on `$this`, a
grid forwarding `?IContainer $parent` to a vendor grid (16 workers, interleaved, three runs each, load 3–5):

| | 417c187 | 6ba1372 | 78d75d5 |
|---|---|---|---|
| value dependencies of the judgement | — | 1,306 | 0 |
| judgement in the main process (cold) | — | 2.58–2.64 s | 57 ms |
| cold (result cache deleted) | 5.64–5.72 s | 4.98–5.06 s | 2.15–2.19 s |
| warm (nothing analysed; the judgement replayed) | 4.00–4.03 s | 4.12–4.20 s | 1.17–1.19 s |
| main process peak, cold / warm | 240 / 278 MB | 298 / 278 MB | 249 / 193 MB |
| `TypedAddsCollector` data / its workers' CPU (cold) | — | 0.91 MB / 0.98 s | 1.54 MB / 1.08 s |

417c187 read the index ahead in every run. The collected data grows by what the calls of forwarding constructors
pass, which this application exaggerates (2,400 such facts for the consumer application's 185). Findings and tips are
the same with 6ba1372 and 78d75d5, cold, warm and with empty caches, on that application, on `tests/Unit` as one
project (15 dependencies before, none after) and on applications of the remaining cases (chains, `new static`, named
and unpacked arguments, union and `object` parameters, `$x->__construct()`, which still reflect).

### Reads in templates

`src/LatteComponent/` is the component–Latte bridge (ruling 2026-11-23, [layering](README.md#architecture)): a
template's read of a child of its renderer is answered per class rendering the template, not once for the class the
template's `$control` and `$presenter` are typed as (the renderers' deepest common class ancestor, see
[latte.md](latte.md#templatefactory-provided-variables)). The reads are `$control['x']`, `$presenter['x']`,
`getComponent('x')` and `offsetGet('x')` on either, a path of literal names (`$control['grid']['filter']`), and
`{control x}` and `{control x:part}`, which the compiled template reads through the control provider
(`Helpers::component('x')`). The classes are those
`Latte\Includes\FactoryProvidedVars::rendererClassesFor()` answers: for `$control` every renderer handing itself to
the template factory, for `$presenter` every such renderer that is a presenter. In a closed project an abstract one is
left out, as its concrete subclasses render the template as renderers of their own; in an open project a renderer
extending another renderer of the same template is left out instead, the parent (abstract or not) read as it declares
for every subclass ([ruling of 2026-12-13](design-rulings.md#a-read-on-an-abstract-class-is-what-its-factory-declares-or-what-its-subclasses-give-coordinators-defaults-of-2026-12-13-owner-to-confirm)),
renderers not related by inheritance joined as in a closed project. A read is answered only where the variable is of a
type each of them is (not reassigned in the template) and not nullable.

- **Types** (`RendererReadTypeResolver`, an `ExpressionTypeResolverExtension` defined before the component area's own
  so it answers a template's read first): the type of the same read with the renderer variable narrowed to each
  renderer class (`$scope->filterByTruthyValue()` of an `instanceof`, so the read keeps its variable root, which the
  Forms shape needs; a read rebuilt on a `TypeExpr` lost it), as the component area's `ComponentReadTypeResolver`, the
  Forms resolvers and phpstan-nette type it, joined. A subclass's override of a factory, and a factory only some
  renderers declare, are seen. The bridge keeps what the rest of the analysis gives otherwise: a read whose receiver
  may be a form or a form container is the Forms shape's, a renderer whose read is the component model's own
  `IComponent` (or no class) leaves the read to the rest of the analysis, and a join of the classes that type already
  has is that type with its carrier (a form's shape); a narrower join narrows it as `ComponentReadTypeResolver` does
  (`Component\Type\ReadNarrowing`, shared by both). The join is wider than that type only where a renderer overrides
  the factory of the class the template's variable is typed as, whose own read does not see the override.
  `TemplateReadNarrowingSpawnTest` pins every difference to the types without the bridge. A read narrowed in the
  template (`instanceof`, `isset()`) keeps the scope's narrowing; a name that is not a constant string is not answered
  here and is `IComponent` (ruling 2026-11-23, [component access](design-rulings.md#component-access)).
- **Existence** (`TemplateComponentExistenceRule`): the same judgement as a read on `$this` in PHP, per renderer
  class (`Component\Tree\ChildExistence`: the tree's presence, the outside adds, a subclass of a class that is not
  final), joined: a name no renderer holds and nothing can add is `orisai.nette.component.noSuchComponent`, a name
  some renderers hold or that is held on some paths only `orisai.nette.component.possiblyNoSuchComponent`. The tip
  says first which renderers lack the child — how many of how many hold it and those it is missing on (up to three
  and how many others), or that none of them declares its factory — and only then what else may add it to those
  lacking it (the outside adds of those classes, each a reason only where it may reach them); a certain finding names
  every renderer (`TemplateComponentTipsSpawnTest`). `{ifset $control['x']}`, `n:ifset`, `isset()`, a checked
  `getComponent('x', false)` and `getComponent('x', false)` itself guard it, as in PHP, and in a presenter's template
  `{ifset $presenter['x']}` guards `{control x}`; a nested path is judged only where its outer hops certainly exist on
  every renderer and the receiver is no form (the Forms shape's, as in PHP). The certain judgement relies on the
  renderer set being the classes that really render the template — a subclass of a renderer rendering it is a
  renderer of its own in the discovery store, judged on its own in a closed project and through its parent in an open
  one. A template analysed in several contexts (a layout extended by views
  with different variables, [latte.md](latte.md#cross-file-model--includes-layout-import-embed)) is a clone of its
  body per context; the renderers and each class's answer belong to the template, not to the context, so every context
  reaching the judgement answers the same and a read is reported once (`TemplateComponentContextsSpawnTest`).
- The `{form x}` family is the Latte–Forms bridge's: whether the child is a form and the controls inside
  (`orisai.nette.latteForms.unknownForm`, `unknownControl`, …). A `{form x}` naming a child no renderer holds is
  reported by neither bridge: nette/forms 3.3's `{form scope x}` nested in another form reads a container of the outer
  form, and it compiles to the same `Helpers::form('x')` as an opener reading the control's child.
- Each renderer's answer declares its read files (`ComponentTreeValueExtension`) to the template's scope, and a read
  the outside adds decide is judged at the end of the run ([above](#judged-at-the-end-of-the-run)), as a PHP read is; the renderer set is the template's discovery
  records (`LatteTemplateValueExtension`), so a factory added to one renderer in another file re-analyses the template
  (`TemplateComponentReadsTest`).

### `orisai.nette.component.possiblyNoSuchComponent`

> Component 'conditional' may not exist on App\Presenters\HomePresenter.

The weaker identifier (ruling 2026-11-22): a name held on some paths only, or a child set that may hold children the
trace does not name — added under a dynamic name, handed to code the analysis does not read, an unreadable
`createComponent()` override, a later method or a subclass. The tip says which. It is also the Forms rule's identifier
for a field an open form shape does not know (formerly `orisai.nette.forms.unknownAccess`).

### `orisai.nette.component.constantExistenceCheck`

> Component 'grid' in isset() always exists on App\Presenters\HomePresenter.

`isset($c['x'])` and `$c->offsetExists('x')` run the lazy read themselves, so a check the same judgement answers is
constant: always true where the child is held after it on every path — a `createComponent<Name>()` factory makes it so —
and never true where no path holds it on a closed container (a container the method creates) or on a class nothing
can add it to ([outside adds](#outside-adds)). A check the tree answers
`maybe` is the user's guard and is silent. Forms keep their own check (`FormExistenceCheckConstantRule`), under the same
identifier.

### Guards

`isset($c['x'])`, `$c['x'] ?? …`, `empty($c['x'])` mark the read as an existence check (`ExistenceCheckMarkingNodeVisitor`,
shared with Forms), and PHPStan's own narrowing of `isset()` — around the read or before it with an early return —
guards `$c['x']` and `$c->getComponent('x')` after it. The non-throwing `getComponent('x', false)` is never reported:
its `null` is the answer. `isset()` runs the factory itself (`ComponentTreeRuntimeParityTest`).

A read inside the statements of a `try` whose `catch` catches what the component model throws for a child it does not
hold — `Nette\InvalidArgumentException` on every supported line (`ExistenceGuard::THROWN`, pinned by
`ExistenceGuardRuntimeParityTest`) or a supertype of it, `InvalidArgumentException`, `LogicException`, `Exception`,
`Throwable` — handles the failure (ruling 2026-11-26): `CaughtReadNodeVisitor` marks each read inside a `try` with its
catches, up to a closure, an arrow function or a class declared inside it, which run at another time, and
`ExistenceGuard::caught()` resolves their names in the read's scope. Such a read is not `possiblyNoSuchComponent`; a
certain `noSuchComponent` stays, as the read can never succeed and the code after it in the `try` never runs. A read in
a `catch` or a `finally` is not guarded. The pending entry of a read the outside adds decide keeps the mark (kind
`caught read`), so the end of the run drops the possible verdict too. In a template `{try}` compiles to a `try`
catching `Throwable`, so it guards the reads inside it in both Latte lines the same way.

## The component tree

`Component\Tree\ComponentChildren` answers what a read of a child path (`a-b` is `['a']['b']`) gives on an object of
a class after its constructor — the classes the child may be, its presence (`Certainty`), the reasons the container
may hold children the trace does not name, and the first-party files the answer was read from (`ChildAnswer`: the
bodies the trace read, the class's ancestors and traits, and the files declaring a property or a method whose
declared type named a container on the path, with that class's own). It
names no tracing type; its implementation `Component\Tracing\TracedComponentChildren` (service
`orisai.nette.component.children`) traces the class on the [component tree](tracing.md#the-component-tree): the
constructor, then the read of the path a name at a time as the component model runs it, the factory entered on the
class asking (an override in a subclass wins) and an overriding `createComponent()` followed as any body. A call in a
factory that may return a container (`$this->formFactory->create()`, `$this->builder->setLang('cs')->create()`) is
followed into its body on the class its receiver declares; when the body cannot be read (a generated factory's
interface) its result is an open container of the class the call declares, so the children the factory adds to it
are known. A child whose object the trace still does not know is of the classes its factory declares (PHPDoc
included), and what it holds is read for those classes. After the constructor the class's own map is open (a later
method may add a child), so a name with no factory and no add in the constructor is `maybe`, never `never` (the
answer also gives the presence the constructor leaves, which the existence rule takes where nothing else can add the
name, [outside adds](#outside-adds)); a container the trace keeps in sight (one a factory creates) is closed, and a child removed from it is `never`.

The answers are kept across runs and processes (`Component\Tracing\ChildAnswerStore` in PHPStan's cache directory,
one entry per class and path): an entry holds the answer, the content hash of every file the trace read (vendor files
included) and the classes the trace or a read first-party file names (`new`, a static call, a constant or property
fetch, `instanceof`) that the reflection did not know; it is valid while every hash matches and every such class is
still absent, and salted by the format version, `ComponentTracingCodeVersion` and `PhpstanConfigSalt`. An answer built
on an inner answer (a child of a child whose object the trace does not know) depends on the inner one's files too; an
answer computed while a question re-entering itself was cut short is not kept, since it depends on what asked first.
The answer depends on nothing outside those files: the tree trace runs no handlers other classes append
(`ComponentTreeTraceHooks::eventHandlers()` answers none) and outside adds are judged apart (`ComponentAdds`).
`ComponentTreeStoreSpawnTest` pins it: a run with the stores kept traces no tree, an edit of a factory's body, of a
parent class or of the class (a signal that adds) traces again only the answers that read the file, a new class an
answer found absent only those that named it, and every run reports what a run with every store deleted reports. In
the [profile of 2026-11-27](profile-2026-11-27.md) the tree was the only trace a cold run with the stores kept still
ran (3.4 s of about 102 s, 892 traces over 8 workers and 120 in the coordinator).

nette/forms is read from a tested model ([tracing.md](tracing.md#the-component-tree), `Component\Model\FormFactories`):
`$form->addSelect('kind')` adds a `SelectBox` named `kind` and returns it, `addContainer('box')` a closed container,
fluent calls (`setRequired()`, `setHtmlAttribute()`, `setCurrentGroup()`) return their receiver, and `addRule()`,
`addCondition()`, `toggle()` change nothing, so a form factory of any size costs no vendor budget for the package and
every field it adds keeps its class. An override of a factory (`addText()` in your form or a library's) is still
followed; a class overriding a method the package calls on itself (`setValue()`, `addComponent()`, `getForm()`, …)
has every nette/forms body followed, as before. The attachment domain reads the same model: a control or container
a factory creates is attached to its container, nette/forms' `addComponent()` attaches its argument, and no modelled
body is entered (`UnattachedParentAccessTracingRuleTest`; on `tests/Unit/Component` the attachment traces entered
888 vendor bodies before, 818 of them nette/forms', and 268 after, 198 of them the constructors of controls the
fixtures create).

### Component types from the tree

`Component\Tree\ComponentReadTypeResolver` types every read of a child with a literal name — `$c['x']`,
`$c->getComponent('x')`, `$c->offsetGet('x')` — on a container. It is an `ExpressionTypeResolverExtension`, not a
dynamic return type extension: PHPStan unions the answers of every dynamic return type extension of a method, and
phpstan-nette already types `offsetGet()` ([workarounds](phpstan-workarounds.md#several-return-type-extensions-are-unioned)).
It takes the type the rest of the analysis gives the read (phpstan-nette, the Forms resolvers, a narrowing of the
scope) and narrows it to the classes the tree answers: for a read on `$this` through literal names the tree is asked
for the scope's class and the whole path, so an override in the asking subclass answers; on any other receiver per
class of the receiver, joined. It only narrows: where the tree knows no class, the name is not a literal or the
arguments are unpacked it does not answer, and where the tree's classes are no narrower it answers the type it was
given, so that a resolver running after it does not take its own answer back (`ComponentReadNarrowingTest` pins every
difference to the type without the tree over the fixtures). The Forms resolvers stay the fallback: the declared
return type of a `createComponent<Name>()` factory (`createComponentFallback()`), the shape of a form a factory or a
constructor builds (`ComponentAccessTypeResolver`, `ComponentClassResolver`); the tree replaces neither, since an
answer it does not know falls back to them, and it reads no Forms shape.

```php
protected function createComponentList(): Control
{
    return $this->listFactory->create();   // ListFactory::create(): Control returns new SortedList()
}

$this['list'];                      // SortedList, was Control
$this->getComponent('list', false); // SortedList, as Control was
```

An area plugs into it through `Component\Type\ComponentTypeNarrowing` (tag `orisai.nette.component.typeNarrowing`):
Forms narrows its own carriers to the subclass the tree proves ([forms.md](forms.md#which-machinery-answers)).
Presence decides the null of `getComponent('x', false)`: not null where the tree holds the child on every path (a
factory's child included: a factory creating nothing throws without `$throw` too, `ComponentTreeRuntimeParityTest`),
nullable elsewhere; on a form the Forms shape's definite presence decides it the same way, and a null check of the read
keeps the scope's narrowing (`GetComponentPresence`). Otherwise the nullability of the read is the one it was given,
and a name the Forms shape proves absent keeps its `*ERROR*`. A factory's returns are joined by the Forms shape as well: every return outside a
closure is an arm (one the walk cannot read is an open shape of the declared class), and arms of unrelated classes
join to their deepest common class, which the tree narrows to the classes the returns create (`TreeTypedChildren`).
Each first-party file the answer was read from is a value dependency of the reading file
(`ComponentTreeValueExtension`, valued by its tokens without layout), so an edit of a factory or a body it calls
re-analyses the readers and a comment does not (`ComponentTreeInvalidationTest`). Answers are kept per process,
per class and path.

`ComponentTreeParityTest` reads every literal `$this[…]`/`$this->getComponent(…)` read of the fixtures in one
PHPStan process (primary profile only) and pins where the type is not the tree's class: only a field the Forms shape
proves absent at the read (`MCallbackInvocationTiming`). The next slices are in the
[follow-ups](follow-ups.md#component-tree).

### Handlers other classes append

The tree also names the object a handler is appended to: `$this['grid']->onReload[] = [$this, 'refresh']` in a
presenter is an append to the class the tree answers for the presenter's `grid`, so the grid's own trace runs
`refresh()` where it fires `onReload` ([tracing.md](tracing.md#handlers-other-classes-append),
`Component\Tracing\Events`, which reads the tree only through `ComponentChildren`, a phpat rule pins it).

### Event senders

A handler receives the object it was registered on (owner's ruling of 2026-11-28, [design rulings](design-rulings.md)).
`Component\Model\EventSenders` answers at which argument positions an event passes that object: read from the code
firing it, every `$this->onFoo(…)` (SmartObject's magic call) and `Arrays::invoke($this->onFoo, …)` in the object's
class and its ancestors up to the class declaring the property, their traits included, passing `$this` at the same
positions, the property read nowhere else but by `count()`, `isset()`, `empty()`, `??` and writes (a `foreach` over it, or two
sites passing `$this` at different positions, give none). The events nette/forms dispatches by the handler's
parameter types (`Container::resolveHandlerArguments()` on 3.3, `Form::invokeHandlers()` and `Container::validate()`
before) are a table, and of such an event a handler's parameter receives the object only where the dispatch gives it
to it (`EventSenders::handlerPositions()`, one decision for the forms trace and the component tree): an untyped first
parameter or one whose declared class the object is; any other gets the values (`array $values`, an `ArrayHash`, a
mapped class, an untyped second parameter), pinned by `HandlerSenderValues` and `HandlerSenderFormSecond33`. A button's
`onClick` checks the form first (`Form::invokeHandlers()`): a parameter of a type the form is an instance of, or of a form
subclass, gets the button's form, never the button (`EventSenders::formPositionsFor()`, `givesForm()`), pinned against
the running dispatch per line by `EventSendersTest::testNetteFormsGivesAClickHandlerTheFormBeforeTheButton()`. Vendor
code is read like first-party code; a vendor event its code fires in another way has no
sender, and a body model (`models/`) of the firing method that spells `Arrays::invoke($this->onFoo, $this, …)` is how a
model declares one. Pinned against the installed packages by `EventSendersTest`, the type dispatch by running it.

The inventory, read from the vendor source of the supported lines (nette/forms 3.1.15, 3.2.10, 3.3.1; nette/application
3.1.15, 3.2.13, 3.3.1; nette/component-model 3.x, 4.0.2; nette/security, nette/http, Latte 2.11/3.0/3.1,
kdyby/forms-replicator 2.0/3.0). nette/database and nette/mail are not dependencies and not installed; Ublaboo's
datagrid is not in the catalog.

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

kdyby/forms-replicator declares no event (its `attached()` empties `onSuccess`, `monitor()`s the form and the
presenter); the models need no sender declaration.

What uses the senders:

- the forms domain: a handler's own form parameter (`FormShapes::handlerParam()`) at any position an event of the
  object passes it at (`onRender`, `onAnchor`, a first-party form's own events), the type dispatch applied to the
  handler's declared parameter types; and the call graph a helper is handed the form by
  (`TracedFormShapes::handedByCall()`): a method of the class the factories register as a handler starts the trace
  with its sender parameters bound to the objects it was appended to, after the factory, as its own reads take them
  (a handler on a non-factory method keeps `REGISTERED_OUTSIDE_FACTORY`); its in-class callers are followed as a
  private method's are; a method named anywhere the trace does not see an append also runs unbound; and the builder's
  trace, firing the events of its forms once after the builder (`TracedFormShapes::fired()`), hands each stored handler
  the object at the same positions (`FiredHandlerArguments`, a per-handler argument list of Composer's event dispatch),
  a button's `onClick` handler its form at the positions `formPositionsFor()` names (the nearest form holding the button
  in the trace's tree, `ComponentTreeModel::ancestorsOfClass()`; `MEventFiredButtonForm`, `MEventFiredButtonSecond33`,
  `MEventFiredButtonSecond31`), and nothing at the others;
- the component tree's read typing (`Component\Tree\HandlerSenders`, `ComponentReadTypeResolver`): a handler's
  parameter is read as the path of the object it was appended to (`$this`, a child read by literal names, the local a
  `createComponent<Name>()` assigns once and returns), where every append in the class is on one path, the class names
  it nowhere else (no direct call, no callable handed elsewhere) and the method writes the parameter nowhere, whatever
  its visibility and whether or not its class is final (owner, 2026-11-29: a subclass's registrations are not read,
  unsupported, [user guide](../README.md)). A parameter passed by reference to
  a callee taking it by reference is not seen as written.

### Known limitations

- A static call in a factory (`return Maker::make()`) is not followed for what it returns: the child is of the class
  the factory declares.
- A child a nette/forms factory adds under a name that is no string literal (an integer for `addContainer(0)`, a value
  the trace does not know) opens the container instead of naming the child. A claimed nette/forms method does not run
  an override of a method it calls on another object it is handed (a control a `Validator` checks), and an extension
  method (`Container::extensionMethod()`, Kdyby's `addDynamic()`) is not modelled: its callback is not read and the
  container opens.
- A receiver whose class the call's receiver does not declare through `$this`, a property or a method chain (a local
  variable, a parameter) is not followed into for a container it may create.
- Existence is judged from the tree for every container but a form (`ComponentExistenceRule`, in a template the bridge's
  `TemplateComponentExistenceRule`); inside forms the Forms shape decides. In a template only a read on the renderer
  variable is judged: a read on another template value (`$grid['filter']` of a variable assigned the grid) and an
  `isset()` whose answer the tree proves (`constantExistenceCheck`) are not. A factory-less name read on `$this` is certain only where no first-party code can add it
  ([outside adds](#outside-adds)): a parameter of a method or function counts for every class its type admits (only a
  constructor's is resolved through its calls, in a project); a constructor's call outside first-party PHP — a DI
  service definition passing the parameter, a factory the container generates — is not seen; an object reaching
  unread code through an array or a property of another object, and a callee writing into a by-reference argument,
  are not followed; a path of more than one name and an anonymous class keep the open answer.

## `orisai.nette.component.directFactoryCall`

> Call to createComponentDatagrid() creates a component App\Grids\UserGrid does not hold; reading component 'datagrid'
> creates another one.

`DirectFactoryCallRule` reports a call of a method named by Nette's factory convention — exactly the names a lazy read
resolves (`ContainerLazyRead::childNameOfFactory()`, the inverse of `factoryMethodFor()`: `createComponent` and a
suffix whose `lcfirst()` is a valid name `ucfirst()` changes, so `createComponent_x()` and `createComponent0()` are no
factories) — on a receiver every class of which is a `Nette\ComponentModel\Container` whose `createComponent()` is
the convention's (`ContainerLazyRead::factoryOf()`) and whose method may return a component: `$this->…()`,
`$other->…()`, `$maybe?->…()`, `self::`, `static::`, `parent::`, a class name, a first-class callable and a callable
array (`[$this, 'createComponentGrid']`, PHPStan typing it callable). The pins are in `ComponentTreeRuntimeParityTest`:
a direct call runs the body and attaches nothing, the container does not hold the child, a later read runs the
factory again and holds another object, and the first one has no parent; an element write or `addComponent()` of the
result attaches it.

Not reported: `parent::createComponentX()` inside `createComponentX()` (extending a factory); any call inside an
override of `createComponent()`, which is the lazy read's own dispatch; a call whose result the same expression adds
explicitly (`DirectFactoryCallVisitor`: `$c['x'] = …`, a chain of assignments ending in it, `addComponent()`,
`offsetSet()`, positional or named, on a receiver that may be a container — an element write into an array is
reported); a callable array checked by `is_callable()`; a method so named on a class that is no container, a
`void` factory (it must add the child itself), and a receiver overriding `createComponent()` (its body decides what
a read creates). The generic `createComponent('x')` called directly is not reported.

Known limitations: a factory that both adds what it creates and returns it attaches the child on a direct call too,
and is reported; a callable string (`'Class::createComponentX'`) is not recognised.

The traces treat the call as any call of a first-party method: the factory's body runs (its writes to the template
are made, `LazyReadFactoryTest`), and nothing attaches the object it returns. The attachment trace used to name the
object a later read of the child creates with the same identity as the one the direct call returned (one abstract
object per `new`), so the read attached both and `$direct->lookup(…)` after `$this['datagrid']` was silent; an object a
body creates while a model calls it back (the lazy read running the factory) is now another object than the same
`new` reached by an ordinary call (`Composer::calledBack()`), and the call is reported as always throwing
(`UnattachedParentAccessTracingRuleTest`).

## The nullable return types that are not nullable

`getForm(): ?Form`, `getPresenter(): ?Presenter` and `lookupPath(): ?string` all describe the call
site that passes `false`. On the default path they cannot answer null — `lookup()` throws instead —
so the extension removes the null **per call site**, wherever `$throw` reads as true or is absent:

```php
$form->getPresenter()->flashMessage('saved');   // no "on Presenter|null" any more
$path = $this->lookupPath();                    // string, not string|null
```

`getPresenterIfExists()` is untouched: it is the honestly nullable member of the family and the one
the rule's tips point at.

**Known limitation:** `lookup()` itself is left to phpstan-nette's own
`ComponentLookupDynamicReturnTypeExtension`, which is registered for the same class and answers
unconditionally, so whichever of the two the container ordered first would win. Standing aside makes
the outcome deterministic; the cost is that `lookup($type)` keeps its declared `|null` while
`lookup($type, true)` does not, although both throw.
