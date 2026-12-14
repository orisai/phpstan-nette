Maintainer documentation; the user-facing guide is ../README.md.

# Forms static analysis

You write normal Nette forms and components; this layer makes PHPStan understand them. It infers the **shape** of every
component — which children it has, which classes they are, and (for form controls) what value each one carries — so that
`$form['email']` resolves to the actual control class, `$form->getValues()` returns an `ArrayHash` with typed fields,
`onSuccess` callbacks get the right `Form` and typed `$values`, and writing a wrong value or reaching a child that does
not exist is caught before your tests run. It augments PHPStan and phpstan-nette; you don't annotate your forms, and
the only configuration it needs is switching off phpstan-nette's competing dynamic-return extensions (see the user
guide's quick start). The code lives in `src/Forms/`; component attachment, which it consumes, in `src/Component/`
(see [component.md](component.md)).

"Shape" just means the child-by-child type picture of a component. Everywhere a component is reachable — the
`createComponentX` that builds it, an event callback, a presenter that nests it, a helper, a Latte template — the same
shape is projected onto whatever you ask.

The documentation has two parts. **[Components](#components)** is about how the engine understands any Nette component —
reaching, removing and navigating children. **[Forms](#forms)** is about the form-specific layer on top — values,
per-control value types, validation narrowing, and the form constructs (containers, replicators, wizards, DTO mapping).

---

# Components

A component is built in a `createComponentX` method (or a factory, or by hand) and the engine infers its **shape**: the
set of named children and, for each, the concrete class. This applies to any `Nette\ComponentModel\Container` — a form,
a form container, a control that nests sub-controls, a presenter — not just forms.

## Adding a child

Three ways of adding a child are seen and treated identically — an `add*` method, an offset assignment, or
`addComponent()` — so they all contribute the same shape:

```php
$form->addText('a');                        // add* method
$form['b'] = new TextInput();               // offset assignment
$form->addComponent(new TextInput(), 'c');  // addComponent
```

The equivalence covers containers and replicators too: `$form['rep'] = new CustomRepeaterContainer($factory)` and
`$form->addComponent(new CustomRepeaterContainer($factory), 'rep')` project the item shape exactly like
`$form->addDynamic('rep', $factory)` does (the factory closure is read from the constructor call — see
[Replicators](#replicators)). Adding under a non-literal name opens the shape, the same as a dynamic `add*`.

A modifier applied in a **later statement** reaches the same slot however you get back to the control — chained
(`$form->addText('a')->setRequired()`), through a bound variable (`$c = $form->addText('a'); $c->setRequired();`), or
re-accessed by offset or `getComponent()` (`$form['a'] = new TextInput(); $form['a']->setNullable();` or
`$form->getComponent('a')->setNullable();`).

## Conditionally-added fields

An `add*` reached only when a runtime condition holds is **maybe-present**: optional in the component shape (`?`) and
widened to nullable in the values (a missing key reads as `null`). This covers a statement-level `if` / `switch` / loop
as well as an add nested in a conditional **expression** — a ternary arm, the short-circuited right of `&&` / `||`, a
`??` / `??=` fallback, a `match` arm, or a call guarded by a nullsafe `?->` receiver:

```php
$field = $c ? $form->addText('a') : $form->addText('b'); // both optional
$c && $form->addText('d');                               // d optional
$form?->addText('e');                                    // e optional (nullsafe receiver)

$form->getValues(); // => Nette\Utils\ArrayHash{a: string|null, b: string|null, d: string|null, e: string|null}
```

The same holds for a helper the form is handed to inside such an arm (`if ($c) { $this->addFields($form); }`): what
it adds is maybe-present. A compound statement contributes only the calls in its own header; the calls inside its arms
are maybe-present with the arm.

A modifier **chained onto** such an add still shapes the same maybe-present slot (`$c && $form->addText('a')->setRequired()`),
and so does an unconditional later-statement modifier through a bound variable — modifying the control never proves the
add ran (`$field = $form?->addText('a'); $field->setRequired();` keeps `a` maybe-present).

An `add*` hidden in a compound statement's **header** — an `if` / `switch` / `while` / `do` / `foreach` condition or
expression, or a `for`'s init/condition — is captured too, present or optional by whether that header always runs when the
statement is reached: an `if`/`switch`/`do`/`while`/`for` condition, a `foreach` expression and a `for` init all run at
least once (present), while a `for`'s step and an `elseif` condition may not (optional):

```php
if (($x = $form->addCheckbox('f')) !== null) { … } // f present
for ($form->addText('a'); $c; $form->addText('b')) { … } // a present, b optional
```

Maybe-presence widens the **value**, not the component: `$form['a']` still resolves to the plain control type, because
that spelling is the *throwing* access — it raises an exception for a name that is not attached rather than returning
`null`. Existence lives on its own axis, and you read it with the no-throw spellings:

```php
if ($c) {
	$form->addText('a');
}

$form['a'];                    // => Nette\Forms\Controls\TextInput   (not …|null)
$form['a'] ?? null;            // => Nette\Forms\Controls\TextInput|null
$form->getComponent('a', false); // => Nette\Forms\Controls\TextInput|null
isset($form['a']);             // => bool, and narrows inside the branch
$form->getValues();            // => Nette\Utils\ArrayHash{a: string|null}   (the value IS widened)
```

The same holds for a conditionally-added container or replicator. Only a name the shape can **prove** absent is
reported, and it is reported once, by `orisai.nette.component.noSuchComponent` — never as a `null` arm you then have to guard
against on every `setDefaultValue()`, `getLabel()` or `addConditionOn()` below.

Maybe-presence is **stable**: nothing later in the body promotes it back to definite. A further `if` / `switch` /
`try` / loop anywhere below forces another branch join, and a join only ever widens presence — the only thing that
makes a maybe-present name definite again is adding it unconditionally.

## Reaching a child

`$form['name']` resolves to the child added under that name:

```php
$form = new AppForm();
$form->addText('email');

$form['email']; // => Nette\Forms\Controls\TextInput
```

`getComponent()` resolves the same way for any component the engine has a shape for (the usual case — built in a
`createComponentX`, returned by a factory, reached through `$this[...]`, or received as a callback parameter). The
no-throw overload adds `null` where the name may be missing, and is exactly `null` where the throwing read would be
reported as certainly missing (`FormReadJudge::judgeLookup()`, the same decision):

```php
$form->getComponent('email');        // => Nette\Forms\Controls\TextInput
$form->getComponent('email', false); // => Nette\Forms\Controls\TextInput (|null where it is added on some paths only)
$form->getComponent('absent', false); // => null (a closed shape), Nette\ComponentModel\IComponent|null (an open one)
```

(On a freshly-built local form variable, prefer array access — it always resolves; `getComponent()` specialises only for
components already in the shape store.)

These mirror `Nette\ComponentModel\ArrayAccess`, so the method and offset forms are interchangeable: `$form['x']`,
`$form->getComponent('x')` and `$form->offsetGet('x')` are the **throwing** access — each is reported when `x`
provably does not exist. `isset($form['x'])`, `$form->offsetExists('x')` and `$form->getComponent('x', false)` are the
**no-throw existence checks** — never reported as a read, the no-throw `getComponent` resolving to `…|null`. A hop of
an existence check `orisai.nette.component.constantExistenceCheck` reports as never existing (`isset($form['nosuch']['inner'])`)
is PHPStan's error type, decided by the rule's own `ExistenceCheckHop`, so PHPStan adds no
`offsetAccess.nonOffsetAccessible` beside it (`ReadTypeAgreementSpawnTest`).

A name two branches fill with two *different* controls resolves to the union of both classes, because either one can be
the component attached at runtime:

```php
if ($c) {
	$form->addText('note');
} else {
	$form->addTextArea('note');
}

$form['note']; // => Nette\Forms\Controls\TextArea|Nette\Forms\Controls\TextInput
```

A control whose **value** type could not be read still resolves as a component. Handing a control to another control's
`addConditionOn()`, or assigning one in from outside, lets it escape the analysis, and the field's value becomes
unknown — but which control was added is not in doubt, so the offset keeps the control class and only the value side
degrades:

```php
$a = $form->addText('a');
$form->addText('c')->addConditionOn($a, $form::EQUAL, true)->setRequired();

$form['a'];                  // => Nette\Forms\Controls\TextInput
$form['a']->setRequired();   // fine — it is a TextInput
$form->getValues()->a;       // the VALUE side stays unknown
```

Reaching such a name — as a component or as a value — is reported once, so the unreadable value is never silent:

```
Form value 'a' has an unknown type.  [orisai.nette.forms.partiallyUnknown]
```

Nested children and cross-component hops chain the same way:

```php
$form['a']['b']['c'];            // => Nette\Forms\Controls\TextInput
$this['reports']['form']['q'];   // => the control in ReportControl::createComponentForm
```

### Closed shapes and dynamic access

Shapes are treated as closed: what the analysis sees added is all a form has. Components are dynamic at runtime —
any package may add, change or remove a component of any form, and a project analysis never sees a form of library A
modified by library B. Changing and removing that way almost never happens, so every component possibly missing and
every type `mixed` would be impractical; adding does happen, and the package that adds a component handles it by name.
So a key the analysis does not know is an error statically, though not at runtime, and a read with a computed name —
`$form[$name]`, `getComponent($name)`, `getComponent($name, false)`, `offsetGet($name)`, `$values[$name]`,
`$values->$name` — is not narrowed to the union of the known children, because the component actually read is likely
one of another type somebody added. It is the component model's declared type (`IComponent`, `IComponent|null` for the
no-throw `getComponent()`), and `mixed` (or PHP's own dynamic property type of a mapped object) for the values. A
finite union of literal names is a set of explicit keys, each resolved. A replicator row read by a computed index is
the row its factory creates. The trade-off cannot be resolved without a visibility concept in Nette's component model,
like friends in C++ ([design ruling](design-rulings.md#component-access) of 2026-11-23).

A literal name on a shape the analysis could not close (names from data, a dynamic method name, any reason that loses
fields, a component added under a name the analysis cannot read) is `possiblyNoSuchComponent` wherever the form is
read — the builder, handlers, other methods — unless an `isset()`, `getComponent('x', false) !== null`, an early return
or `??` guards it (`Component\Shape\ExistenceGuard`, shared with the component tree's rule), as does a `try` catching
`Nette\InvalidArgumentException` or a supertype ([component.md](component.md#guards), ruling 2026-11-26), which also
guards a name held on some paths only; on a closed shape it is `noSuchComponent`, inside such a `try` too. A receiver typed by its class alone — an event handler's `Form $form`, `$form = $this['form']` in a
signal — is judged against the shape `ContainerModel::resolveFormShapeFromExpression()` resolves for it (a variable
through its last assignment before the read); where nothing resolves, nothing is judged.

Such a read runs later than the builder, so a certain `noSuchComponent` needs a shape complete for the object read:
the builder at the time it runs, a component read or the handler of a `createComponent<Name>()` factory returning the
form (the adds of other code folded in). A handler registered by any other method — a factory method returning the
form, `addComponent()`, a property — gets the name reason `registered_outside_factory`, and a read inside a closure
capturing the form the rule's own `deferred_read`: both are at most `possiblyNoSuchComponent` (and
`possiblyMissingValue` for a value read), the values keep their type. A form class building itself is read with what
its parent's constructor adds (Nette's own form constructors add nothing but the tracker `_form_` of a named form,
which is never reported) and with its buttons (`componentTypes`), so `$form['save']` of an `addSubmit('save')` in the
constructor exists. Every certain finding of the fixtures is pinned with its reason by
`CertainMissingComponentGuardTest`. A read of the values by a name the shape lacks is a missing value
(`orisai.nette.forms.missingValue`, `possiblyMissingValue` on an open shape).

### Which machinery answers

`$form['x']` is resolved by two independent pieces of machinery, and which one answers is not a property of the
expression:

- **the shape projector**, for a form held in a local PHPStan types as a form — `$form = new AppForm(); …;
  $form['x']`, `$form = $this->formFactory->createForm(); …; $form['x']`;
- **the component-access walk**, for everything else — every `.latte`, every presenter or control that only consumes a
  form, and any `$this['xxxForm'][…]` access even inside a builder.

A name the rule reports as certainly missing **at the read** — `Form component 'nope' does not exist.`, or an invalid
path segment — is `*ERROR*` whichever machinery would answer it, and `noSuchComponent` is the one and only report you get
for it: an `IComponent` in its place makes core report the same mistake a second time as a `Call to an undefined method
Nette\ComponentModel\IComponent::getValue()`, an undefined property, or a `Cannot access offset`, on top of ours. The
`*ERROR*` is not a second computation of the absence: `Forms\Rule\FormReadJudge` decides the read once, for
`FormShapeUnknownAccessRule`'s findings and for `FormAccessExpressionTypeResolver`'s type, which asks it before any other
answer for an offset, `getComponent()` or `offsetGet()` read; neither the projector nor the walk mints an `*ERROR*` for a
read of their own (an absence the judge does not report, a read in a closure say, is `IComponent`, so PHPStan's own error
on what follows it stands). `ReadTypeAgreementSpawnTest` walks every read of the fixtures and finds no certain read typed
otherwise and no `*ERROR*` without a certain finding. A read decided at the end of the run (a handler's read of a form
whose names other code may add) stays `IComponent` while the workers analyse, and its certain `noSuchComponent` names
PHPStan's error in its tip (`ReadFollowUpNodeVisitor`), as does the component rule's certain read on any path.

```php
$control['form'];                     // => AppForm{name: string, sub: FormContainer{inner: string}}
$control['form']['sub']['nope'];      // => *ERROR*
$control['form']['nope'];             // => *ERROR*
$control['form']['sub-nope'];         // => *ERROR*
```

The **form itself** carries its shape, which is what puts every name on it within reach of the diagnostic — the first
line is the `{var $form = $control['form']}` a template writes, and everything below it reads off that one carrier.
Anything the walk merely could not resolve — an **open** shape, a factory it cannot follow, a `createComponent<Name>()`
lookup that finds nothing — still degrades to `IComponent`, as it always has, and a form whose own origin was never read
is open by construction, so nothing is ever proven absent on it.

Both answers then pass the component area's `Component\Tree\ComponentReadTypeResolver`
([component.md](component.md#component-types-from-the-tree)), which narrows them to the classes the component tree
proves and never widens them: a `FormShapeType` or `FormReplicatorType` keeps its shape and takes the subclass
(`FormComponentTypeNarrowing`, `withClass()`), and an `*ERROR*` the shape proves stays. With
`orisai.nette.forms.enabled: false` the tree narrows the declared types. The tree reads nette/forms' own factories
from its tested model (`Component\Model\FormFactories`, independent of the Forms catalog), so a field the Forms shape
leaves unknown after a long builder (`mixed`) is still typed by the class its factory creates.

**A name two branches fill differently resolves to the union of both, on either channel.** One branch adding
`addContainer('bag')` and the other `addText('bag')` leaves the name in two channels of the shape at once, and nothing
afterwards decides which component was actually attached — so both are the answer:

```php
if ($flag) { $form->addContainer('bag')->addText('inner'); } else { $form->addText('bag'); }
$form['bag'];   // => TextInput|FormContainer{inner: string}
```

An arm that cannot name a class contributes nothing to that union rather than widening it to `mixed`: a container whose
reference escaped joins as its bare class (`TextInput|FormContainer`), and a slot whose *value* type could not be read
(an `addConditionOn()`-escaped control) contributes nothing at all, so the container beside it answers alone. The
**replicator** channel is not part of the union on either channel — a name it holds is only reached once the other two
have declined.

**An unresolvable container or replicator degrades identically on both.** A row factory the analysis cannot enumerate
(`addDynamic('rep', [$this, 'fillRow'])`) or a container whose reference escapes into a callee leaves a child shape with
no children *and* no way to learn any, and neither channel wraps that: the answer is the bare component class, never
`FormContainer{}` / `array<int|string, FormContainer{}>`. An empty shape says "this component owns nothing", which is a claim
only a **closed** shape has earned — `$form->addContainer('sub');` as a whole statement really does own nothing, keeps
its `FormContainer{}`, and is what lets `$form['sub']['nope']` be reported.

A replicator is the exception since 2026-11-30: its rows exist for every name whatever its row factory is (the
replicator row rule), so a row the trace cannot enumerate is still the row — the open shape of the class the
replicator's `createContainer()` declares (`FormShapeProjector::isRowShape()`, `rowClassOf()`), with the reason
`unresolved_row_factory` (`FormShapeProjection`) — and the replicator is a `FormReplicatorType` over it, not the bare
replicator class whose `ArrayAccess<string, IComponent>` stub would answer an integer offset "does not exist".

### Component paths (`a-b`)

Nette's `Container::getComponent()` splits a name on `IComponent::NameSeparator` (`-`) and descends
(`vendor/nette/component-model/src/ComponentModel/Container.php:116`), and `ComponentModel\ArrayAccess::offsetGet()`
delegates straight to it. All four spellings below are therefore **one** runtime lookup, and the extension resolves and
reports them identically — through a single shared walk (`OriPhpstan\Nette\Forms\Shape\ShapePath`, over the component
model's name syntax in `OriPhpstan\Nette\Component\Shape\ComponentPath`) that every consumer uses, whether it is
asking for a type, for definite existence, or about absence:

```php
$form['a-b'];
$form['a']['b'];
$form->getComponent('a-b');
$form->getComponent('a')->getComponent('b');
```

Paths mix freely with the lexical nesting a `{formContainer}` chain adds in a template, and with a replicator's own
children and rows:

```php
$form['outer-mid-a'];      // three container hops
$form['rows-addNode'];     // a control added straight onto addDynamic()'s return value
$form['rows-0-x'];         // row 0's 'x' — see below
```

A **decimal** segment past a replicator is a dynamically created **row**, never one of the replicator's own children:
Nette casts an int offset to a string before looking it up and `NameRegexp` accepts digits, so `$rep[0]`, `$rep['0']`
and the `0` inside `$rep['0-x']` are the same component. Which row it is stays unknowable, so a *name* looked up
underneath it is resolved against the row shape and never reported absent.

Because the row is created on demand, a decimal segment is also a **definite existence** claim, not merely a
non-absence one: `$rep['0']`, `$form['rows-0']` and `$form['rows-0-x']` (the last one when `x` is unconditionally in
the row) answer **Yes** to PHPStan's own offset-existence question, so `$form['rows-0-x'] ?? null` keeps the control's
type and is not widened with `null`. That claim rests on the replicator really creating an absent row rather than
failing — true for Kdyby, whose `createComponent()` builds a container for **any** name not already registered
(`vendor/kdyby/forms-replicator/src/Replicator/Container.php:124`), and *assumed* for any other class reached through
the same `addDynamic()` / `addMultiplier()` / `@form-replicator` tagging. A replicator whose factory declined for some
row names would make that Yes too strong. The unconditional Yes for an **integer** offset (`$rep[$i]`) has always
rested on the same assumption; the decimal-string spelling merely says the same thing about the same component.

An **empty** segment — what a leading, trailing or doubled separator produces (`'a-'`, `'-a'`, `'a--b'`, a bare `'-'`) —
can never name a component: `addComponent()` applies the same `NameRegexp` that `getComponent()` checks, so the lookup
throws whatever the container holds. That is the one diagnostic here which does not need the shape to be closed:

```php
$form['outer-'];
// Form component path 'outer-' has an invalid segment '';
// a component name must be a non-empty alphanumeric string.  [orisai.nette.component.shapeInvalidComponentName]
```

**A bug this closed, worth knowing about:** before the shared walk, the template channel (`$control['form'][…]`, which
every `.latte` goes through) did not merely fail to report such a path — it actively **resolved** it to a bogus type.
An unmatched segment falls back to looking for a `createComponent<Name>` factory, and `ucfirst('')` is `''`, so an
empty segment found `Nette\ComponentModel\Container::createComponent()` *itself*: `$control['form']['outer-']` typed
as that method's own shape (`\mixed`) rather than degrading, and every method call and offset on the result then
type-checked against nothing. It now degrades to `IComponent` and is reported by the diagnostic above. Note that the
name is only ever validated on the **reading** side — see [Known limitations](#known-limitations).

A path whose intermediate segment is provably **absent** is reported exactly like an absent leaf, since Nette throws the
same `Component with name 'nope' does not exist` for both:

```php
$form['nope-x'];  // Form component 'nope-x' does not exist.  [orisai.nette.component.noSuchComponent]
```

A path whose intermediate segment **exists but is not a container** (a control, or a value-less component known only by
class) degrades instead — the shape carries no reflection to prove that a control class is not itself an `IContainer`.

A dynamic offset (`$form[$var]` where the key is not a literal) is the component model's `IComponent`, on every
channel — the component the form hangs off and the form variable itself — and never the union of the known children
([closed shapes](#closed-shapes-and-dynamic-access)); `getComponent($var, false)` adds `null`. Code reaching control
methods through it narrows with `instanceof` first. A replicator row read by a computed index is still the row its
factory creates. The answer is given by `Component\Type\DynamicChildRead`, asked by `ComponentReadTypeResolver` (an
expression type resolver, ahead of phpstan-nette's `mixed` for `getComponent()`) and by
`ComponentModelAccessDynamicReturnTypeExtension`:

```php
$form = new Form();
$form->addText('a');
$form->addCheckbox('b');

$this['form'][$name]; // => Nette\ComponentModel\IComponent
$form[$name];         // => Nette\ComponentModel\IComponent
```

A key that is one of several **literal** names — a `foreach` over a literal array, a ternary of two
names — is one of exactly those children, so the offset is the union of what each of them resolves to,
on every channel (the builder's own variable, `$this['form'][$n]`, a bound `$form[$n]`):

```php
foreach (['first', 'second'] as $name) {
    $form[$name]; // => Nette\Forms\Controls\Checkbox   (not the union of every child)
}
```

When one of the names resolves to nothing, the offset is `IComponent`.

## Iterating children

`getComponents()` (no arguments) types as a collection of the **immediate** children — a union of their types — so a
method shared by all of them, or an `instanceof` check, type-checks inside the loop:

```php
$form = new AppForm();
$form->addText('name');
$form->addText('email');

foreach ($form->getComponents() as $control) {
    $control; // => Nette\Forms\Controls\TextInput
}
```

A child container is included as its own type. `getControls()` instead descends the whole tree and yields every **leaf
control** — containers and replicators are flattened away:

```php
$form->getControls(); // => iterable<string, Nette\Forms\Controls\TextInput> (nette/forms 3.3)
```

Both narrow only when the shape is **closed** and reached directly — through `$this[...]`, an `onSuccess` (or other
callback) form parameter, a factory return, or a value PHPStan types as a traced shape. On an open shape, or on a bare
local form variable (whose type is just the form class — the same caveat as `getComponent()`), they keep their declared
type: the union of the children joined with the declared `IComponent` is `IComponent`. `getComponents(false, $class)`
(component-model 3; on 4 any argument throws) yields the children the class filter admits; the deep flag
(`getComponents(true, …)`) is left to Nette's own typing.

The rule (2026-11-29): `getComponents()` of **any** traced container yields the union of its children, a container as
its shape. Two containers of one class are two shapes in the union (`FormShapeType::isSuperTypeOf()` answers maybe for
another shape of its class, as it does for a validated form; the owner's ruling of 2026-11-30, [design
rulings](design-rulings.md#owners-rulings-of-2026-11-30)), so a value narrowed from it by `instanceof Container` is
the union of the containers, each with its shape, and its own `getComponents()` yields the children of each
(`ContainerModel::shapesForIterator()` reads a union of shapes). A local's trace never types such a value: an element
of `getComponents()` may be a control as well as a container, which the trace does not tell apart and PHPStan's
narrowing does, so a local that may hold a component other than a container on some path keeps PHPStan's type
(`TracedFormShapes::held()`). Typing it as the join of every child the loop may yield lost the controls of the nested
loop (`$cmp` became `IComponent`, 213a9953). Pinned by `CmGetComponentsContainers{Iterator,Iterable,Array}`.

Of a replicator, `getComponents(false, …)` on nette/component-model 3 yields the rows (the row shape) and the own children
(`ComponentModelAccessDynamicReturnTypeExtension::replicatorComponents()`). A closed own shape with no children has none
(`ContainerModel::immediateChildrenOf()` answers `never`), not "any component", which joined with the class filter
`Container` used to swallow the rows into `Nette\Forms\Container`. A row Kdyby's own code creates — a read by a name
the own children lack (`$form['rows'][0]` runs Kdyby's `createComponent()`, which adds a `containerClass` object under
the name), a default row — is a child of the replicator in the component tree, and the projection leaves it out of the
own children (`FormShapeProjection::kdybyRows()`: every object the name holds was created in Kdyby's replicator file),
by "Kdyby's replicator code changes rows only" ([design rulings](design-rulings.md), D3, confirmed by the owner on
2026-11-30); before, such a read added an
own child `0` of class `Nette\Forms\Container`, which swallowed the rows the same way. Found on the latte2 profile as an
"order-dependent" read (follow-ups of the local-shapes round); it was not one: before the fix a run of the file alone
and one with the method holding the call placed before the builder gave the same wrong answer, and so did a replicator
without own children and without the read (`ReplicatorGetComponentsAfterRowRead`, Kdyby 2).

The narrowed type keeps the collection type the installed method declares, with the children as its value type:
`ComponentModelAccessDynamicReturnTypeExtension` reads the native return type of the called `getComponents()` or
`getControls()`. `array` gives `array<int|string, …>`, `iterable` gives `iterable<int|string, …>` and `\Iterator` gives
`Iterator<int|string, …>`; any other declaration is not narrowed. nette/forms 3.3's `getControls(): iterable` yields
each control under its name from a generator (`Iterables::repeatable()`), so a numeric name stays a string key there:
`iterable<string, …>`, as 3.3.2 declares it. A collection type the method does not declare would
be unsound — nette/forms 3.3 declares `getControls(): iterable` and returns an `IteratorAggregate`, so a narrowed
`Iterator` let `->current()` through. The lines differ:

| Installed                      | `getComponents()` | `getControls()` |
|--------------------------------|-------------------|-----------------|
| component-model 3.0, forms 3.1 | `Iterator`        | `Iterator`      |
| component-model 3.2, forms 3.2 | `iterable`        | `Iterator`      |
| component-model 3.2, forms 3.3 | `iterable`        | `iterable`      |
| component-model 4, forms 3.3   | `array`           | `iterable`      |

On component-model 4 the unnarrowed `getComponents()` is `array<int|string, Nette\ComponentModel\IComponent>` too, with
Forms analysis on or off: phpstan-nette's `Container.stub` declares `Iterator`, which PHPStan drops against the native
`array`, leaving the children `mixed`. Composer can install component-model 3.2 with forms 3.3, but no profile does, so
that row follows from the declarations without a test. `CmGetComponentsControls`, `CmGetComponentsIterable` and
`CmGetComponentsArray` pin one of the other rows each (the last also pins `->current()` being reported);
`CmGetComponentsFormsDisabled` pins the fallback with Forms analysis off.

## Navigating across `createComponentX`

Navigation works across any `createComponentX`, not just forms — controls, presenters, factories, and sub-components all
hop:

```php
// a control that builds a form via an injected factory
protected function createComponentEdit(): AppForm
{
    $f = $this->factory->create();
    $f->addText('email');
    return $f;
}
// ...
$this['edit']['email']; // => Nette\Forms\Controls\TextInput

// reaching through one control into another control's form
$this['child']['form']['id']; // => Nette\Forms\Controls\HiddenField
```

## Forms held in a property

A form does not have to live in a component slot. One held in an object property is shaped too, so `$this->form` reads
like any other form — `getValues()`, offset access and per-control `getValue()` all resolve:

```php
final class Wizard
{
    private AppForm $form;

    public function __construct()
    {
        $this->form = new AppForm();
        $this->form->addText('email');
        $this->form->addSelect('kind', null, ['a' => 'A', 'b' => 'B']);
    }

    public function go(): void
    {
        $this->form->getValues();      // => Nette\Utils\ArrayHash{email: string, kind: 'a'|'b'|null}
        $this->form['email'];          // => Nette\Forms\Controls\TextInput
        $this->form['kind']->getValue(); // => 'a'|'b'|null
    }
}
```

**Which methods build it.** Every method of the class that binds the property with a plain assignment
(`$this->form = …`) is a builder — sorted by name, so the answer never depends on declaration order. `__construct` is
the usual one but nothing is keyed to it: a lazy `build()`, an `init()` called from a presenter's `startup()`, or a
`setUp()` in a trait are all read the same way, and each is folded through exactly the machinery a `createComponentX`
goes through, so factory returns, parent-constructor fields, followed helpers and rebind markers behave identically.
With **two or more** builders the shape opens (reason `rebind_unproven`) and their fields join per branch — a field
only one of them adds becomes optional — because which one ran last is not a static fact.

**Whether it closes is decided by visibility**, and this is the part worth understanding:

| declared | shape | why |
|---|---|---|
| `private` | may close | PHP lets no body outside the declaring class touch it, and every body of that class is read here |
| `protected` | always open | any subclass, in any file, can write to it |
| `public` | always open | any caller anywhere can write to it |

This is not caution for its own sake. External writes to a property are **not modelled** in this version (for a
component slot they are, see [Fields added from outside the builder](#fields-added-from-outside-the-builder)): nothing
collects `$holder->form->addText('extra')` from the rest of the project, so a `public` property whose builder reads cleanly would
close over a field set that is missing whatever the outside added — and a closed shape is what makes
`Form component 'extra' does not exist` fire on correct code. Closing without having seen every write is exactly how a
false "this field does not exist" is born, so the shape says so instead: it renders with the usual `...<mixed>` tail and
carries the reason `property_write_unmodelled`.

That reason is one of the **lost-field** reasons, so reaching an unlisted name on such a shape is never certain: a value
read is only possibly missing (see [Reaching a field on an open shape](#whats-checked)), and so is a component read
(`possiblyNoSuchComponent`) — an unread write can have added `extra` as easily as removed something, so the open shape
is a statement that fields were lost, not that the name you asked for is wrong. What you
keep is everything the shape does list: the visible controls, their classes, and their value types.

The same reason opens a **private** property whenever the per-class fold meets a write it cannot attribute:

* a method other than a builder **mutates** the form (`$this->form->addText('late')` in an `attached()`); a method that
  only *reads* it — `getValues()`, an offset access, a `setRequired()` on a control it pulled out — does not open it,
  which is what keeps the channel useful at all, since the consumer is nearly always a method of the same class;
* the property is **returned** (`return $this->form;`) — that hands a mutable reference to a caller, whatever the
  visibility says;
* it is reached on **another instance** (`$other->form`, legal between two instances of the declaring class);
* it is reached through a **dynamic name** (`$this->$name`), which no per-class fold can attribute;
* it is bound or aliased **by reference** (`$this->form =& $f`, `$f =& $this->form`), or bound **compoundly**
  (`$this->form ??= …`), rather than by the plain assignment the fold reads;
* a builder's body could not be read at all — its adds are missing from the join, so the surviving builders must not
  close over them.

When no method binds the property, when its declared type could never hold a `Nette\ComponentModel\Container`, or when
what it is bound to is not one, there is no shape at all and the declared type simply stands.

**`$other->form` is a non-goal here.** Reading a form off a property of *another* object resolves to nothing — the
declared types stand, `getValues()` is a bare `ArrayHash` and `$other->form['x']` a bare `IComponent`. Its owner would
have to come from the receiver's type, and every write through every other holder of that object sits outside the
per-class fold: the same question the property's own visibility answers, asked again about a receiver, and
half-answering it is a false close. Lifting both restrictions is one piece of work — an index of external write sites
for properties, the counterpart of the one the component slot already has for
`$ctrl['form']->addText(…)`. With that, a `public` or `protected` property with no external writer could close, and a
foreign receiver could be resolved from its type.

## Fields added from outside the builder

A component's shape is its `createComponentX()` builder, but other code can reach the built component and add to it —
the class creating a control, a signal of the control itself:

```php
final class UsersPresenter extends Presenter
{
    protected function createComponentSupplier(): SupplierControl
    {
        $control = new SupplierControl();
        $control['supplierForm']->addInteger('user_supplier_id');

        return $control;
    }
}

final class SupplierControl extends Control
{
    protected function createComponentSupplierForm(): Form { /* addText('name'), onSuccess[] = [$this, 'saved'] */ }

    public function saved(Form $form): void
    {
        $form->getValues('array'); // => array{name: string, user_supplier_id?: int|null}
    }
}
```

`RegistrationIndex` already records every such site (the *mutation surface* in
[latte-forms.md](latte-forms.md#the-mutation-surface)); each `componentMutation` fact also carries the mutating
method and whether the site spells the access directly (`via`: the access is the receiver of an `add*` call or the
target of an offset write) or reaches it some other way. `TracedFormShapes::withOutsideAdds()` folds the sites of the
queried `(owner class, component name)` into the traced answer, so `$this['supplierForm']` reads, `[$this, 'saved']`
handler parameters and template pairing all see it.

- **Which sites belong.** A site's owner is the class the fact names (`$this['x']`), the class of the component it
  hops through (`$this['ctrl']['x']`), or, for a local root (`$control['x']`), the class `LocalVariableClassTracker`
  proves the local holds in the mutating method. It belongs when it matches the queried class up or down the
  hierarchy, the same rule the bridge's mutation gate uses; a site of an unrelated class is ignored.
- **What it adds.** Each site is traced on the instance the builder's trace built, so `add*` classes, modifiers and
  conditional adds are read as in a builder.
- **Always maybe-present.** Nothing proves the mutating code runs for every instance — another creator of the control
  adds nothing, a signal fires on some requests only — so every name a site adds is joined against an empty branch:
  optional in arrays (`extra?: int|null`), nullable in a crate, and never proven absent.
- **Otherwise open.** A belonging site the fold cannot read opens the shape with `external_mutation_unmodelled`, a
  lost-field reason, whose reads the instance judgement decides.

A hand-over (`$this->fill($this['form'])`) and an element write
(`$this['form']['x'] = $control`) are traced like the direct adds, and the names only they add are marked
(`FormShape::getOutsideNames()`): the shape stays open with `external_mutation_unmodelled`, the values never list a
marked name (`FormShape::withoutOutsideNames()` in `FormValuesProjector`), and a read of a marked name, or of a name a
shape with marked names lacks, is judged by the instance judgement.

The fold records the `mut:<name>` contributor fingerprint and every mutating file it read, so adding or editing a site
re-analyses the shape's readers (`ExternalMutationInvalidationTest`). A nested container mutated from outside
(`$ctrl['form']['address']->addText()`) is keyed to the container's name, not the form's, and is not folded.

## Removing a child

`removeComponent()` and `unset()` drop the child from the shape, with a literal name. Reaching it afterwards is then
reported as `Form component '…' does not exist`:

```php
$form->addText('a');
$form->addText('b');

$form->removeComponent($form['a']); // or: $form->removeComponent($form->getComponent('a'));
unset($form['b']);

$form['a']; // Form component 'a' does not exist.
$form['b']; // Form component 'b' does not exist.
```

A removal under a condition makes the field **optional** (it may or may not be present). A removal by a non-literal name
(`unset($form[$key])`, `removeComponent($this->widget)`) **opens** the shape — the engine can't tell which child went,
so it stops treating the component as closed:

```php
if ($cond) {
    unset($form['a']);
}
$form->getValues(true); // => array{a?: string}
```

## Aliasing and escaping

A variable that merely aliases the tracked form (`$alias = $form;`, a chained assignment `$form = $alias = new Form();`,
or an array-destructuring `[$alias] = [$form];` / `list($alias) = [$form];`) keeps the shape **closed** as long as the
alias is only read. A component-adding or -removing call **through the alias** opens the shape, since the engine no
longer knows every place that can still reach the same object:

```php
$form = new AppForm();
$form->addText('a');
$alias = $form;
$alias->addText('b');

$form->getValues(); // => Nette\Utils\ArrayHash{a: string, ...<mixed>}
```

Pulling a **child** out of the form into a local — `$probe = $form['a'];`, or the `$form->getComponent('a')` spelling of
the same runtime lookup — is decided by what the handle *is* and by what is *done* with it, never by the assignment
alone. `$form->addText('a')->setDisabled()` and `$probe = $form['a']; $probe->setDisabled();` are one component set
written two ways, and both keep the shape **closed**:

```php
$form = new AppForm();
$form->addText('a');
$probe = $form['a'];
$probe->setDefaultValue('x');

$form['nope']; // Form component 'nope' does not exist.
```

Two things have to hold, and they are proofs rather than absences of evidence:

* **the child resolves to a single class.** A **container** or replicator handle keeps opening the shape, whatever is
  called on it, because its own later children are the half that is not read (`$section = $form['section'];
  $section->addText('late');` is the pattern this protects) — and it is this condition that refuses them, since a child
  whose own shape the form carries resolves to no single child class at all;
* **every use registers nothing.** The recognised uses are a re-read of the tracked form under the same local name, an
  `instanceof` probe (`assert($probe instanceof BaseControl);`), and a **bare-statement** call chain whose every hop is
  a name that neither registers nor creates a component — the same `add*` vocabulary that decides an add on the form
  itself, so `addRule`/`addCondition`/`addFilter` are inert and `addText` is not, **plus** `getComponent`, which that
  vocabulary passes (it names a read) while the container method of that name creates and attaches whatever it does not
  find. Every hop is checked rather than only the first, because the receiver of a later hop is whatever the earlier one
  returned and `$probe->getForm()->addText('late')` registers on the form; the trace adds `late` to the form since
  2026-11-28 (`getForm()` of a held child is the form, `PulledChildHandle::aRegisteringHopThroughTheHandleAddsToTheForm`).

The second condition used to be paired with a third — that the resolved class be no `Nette\Forms\Container` — a
hardcoded pair of class names whose only job was to keep the `getComponent` hole above out of reach. The hole is closed
where it belongs now, inside the use predicate, so it holds for every caller instead of for the one that remembered to
ask about the class.

Anything else is not proven inert, it is unanswered, and the shape opens exactly as before: a non-literal offset
(`$form[$name]`), a handle handed to a callee or stored anywhere, a `use ($probe)` capture, a dynamic method name, an
assignment that is not a statement of its own, and a chain whose **result is captured** (`$v = $probe->getValue();` —
the captured value could be the form itself, so the coarse rule refuses it). What remains trusted is exactly what the
chained spelling above has always trusted: that a leaf control's setter does not reach back through `getParent()` to
register on the form.

Passing the tracked form into `$this->helper($form)` or `Some\Class::helper($form)` is **followed**: the callee's body
is read, what it attaches to that parameter is folded in at the call site, and the shape stays closed. The helper's
contribution belongs to the helper alone, so two forms routed through one helper each get it added to their own field
set and neither can see the other's:

```php
protected function createComponentA(): AppForm { $f = new AppForm(); $f->addText('a'); $this->common($f); return $f; }
protected function createComponentB(): AppForm { $f = new AppForm(); $f->addText('b'); $this->common($f); return $f; }
private function common(AppForm $form): void { $form->addText('shared'); }

// A => array{a: string, shared: string}      B => array{b: string, shared: string}
```

The call **opens the shape** — the pre-existing behaviour — whenever it cannot be followed all the way, and the list is
deliberately conservative because a wrongly-closed shape is what turns into a false report:

* a receiver that is not `$this` and not a literal class name (`$this->helper->fill($form)`, `$helper->fill($form)`,
  `self::`/`static::`/`parent::`) — typing it would need the live scope, and the shape is cached across consumers;
* a plain function call, a `new`, a named or unpacked argument, a by-ref or variadic parameter, an untyped parameter or
  one that is not a `Nette\Forms\Container` subtype, an abstract/interface method, a method whose file is unreadable;
* a callee that **subtracts** — `$form->removeComponent(…)`, `unset($form['x'])`, or a `@form-disabler` method called on
  the parameter. What is folded in at the call site is additive, so a removal has nowhere to go, and a shape closed over
  one would keep claiming a control that is gone by render time;
* a callee that is itself incomplete — its own unknown reasons come across to the caller;
* recursion — a helper reached while already being followed.

A followed helper's own `return` — `if (!$flag) { return; }` — is an exit with the form as it stands
there: the parameter outlives the call, so every return point of the helper joins, not only its
fall-through end. What the helper adds after such a return is MAYBE in the caller's form, exactly as
if the caller had written the `if` itself.

A build method called **on** the tracked form (`$form->buildEverything();`, declared on the form and registering into
its own `$this`) is followed by the same machinery, under one extra gate: the callee's OWN BODY has to register on
`$this`, read syntactically by the registration detector. That is the whole bound. A method whose body registers
nothing (every setter and accessor, project or vendor) and one whose body cannot be read at all leave the state exactly
as they found it, so nothing that reports today stops reporting because of a method call. Within the gate the ordinary
rules apply: the name is resolved when the callee's body states it, and the shape opens when it does not. A call
spelled `add*` is not routed here at all — the tagging pass already accounts for it, and folding it twice would
double-count. The gate reads the callee's own body only, so a build method that merely delegates
(`buildEverything() { $this->fillContact(); }`) registers nothing itself and is not followed.

The one body that registers and must still not be followed is Nette's own lazy read. `Container::getComponent()`
creates and attaches inside an `if` guarding a component that is not there yet, and it is exactly the read the absence
rule exists to judge — following it downgrades a correct `$form->getComponent('nope')` report to "may not exist".
That used to be kept out by demanding a registration *every path* through the callee reaches, which excluded it for the
wrong reason and excluded honest conditional builders with it. It is now decided **per call**, from the two conditions
the vendor body states:

* the child is one the state proves the container already holds — `isset($this->components[$name])` is true and the
  whole lazy block is skipped;
* or the receiver declares no `createComponent<Ucname>` for the name — `createComponent()` hands back null and nothing
  is added (the read then throws, which is the absence rule's business). This holds only for the convention's own
  `createComponent()` (`ContainerLazyRead::CONVENTION_CLASSES`); a receiver overriding it (`Multiplier`, a replicator,
  an application's generic factory) creates whatever its unread body decides, so its factory is UNKNOWN and the read
  is descended into, and an existence check on it is not reported.

Either one alone PROVES the call attaches nothing, and the call is not followed. Anything else — a name the call does
not spell literally, a class reflection cannot resolve, a child a factory really could create — is descended into and
degrades the shape OPEN, which is the honest answer for a read that may create. A `-`-joined name is split first and
answered for its first segment, because that is the only child the receiver itself can gain.

A builder whose registrations are all conditional is therefore followed now: the descent never assumed the branch ran,
it walks the callee and meets presences at the callee's own joins, so `build() { if ($c) { $this->addText('x'); } }`
comes back with `x` present **Maybe** instead of leaving it proven absent.

A callee whose contribution is **empty** does *not* open the shape. A helper that only calls `setItems()`,
`setDefaults()` or `setPrompt()` on controls already there is read in full, found to attach nothing, and the form closes
— which is the common real case, and the one that makes helper-heavy builders checkable at all.

That conclusion is only safe because "the body attaches nothing" is kept distinct from "the body could not be read".
PHPStan hands every file outside its CLI-narrowed analysed set to a parser that rewrites method bodies, and a rewritten
body is an empty one; the callee resolver therefore proves the statements it holds are the ones the source contains —
every top-level statement must carry a source position (a rewritten body's are synthesised and carry none), and an empty
statement list is believed only when the source between the method's own braces really is empty. A body it cannot
vouch for is left unfollowed, i.e. the shape opens exactly as before.

### An include

An `include`/`require` exposes the locals its `IncludeResolver` answer names, every local and `$this` without an
answer ([tracing.md](tracing.md#includes)); a form no named local reaches stays closed after it, so a name it lacks is
a certain `noSuchComponent` and `getValues()` stays closed:

```php
$form = new Form();
$form->addText('email');
include __DIR__ . '/banner.html'; // a resolver answers: no variables
$form->getValues('array'); // => array{email: string}
$form['nope']; // Form component 'nope' does not exist.
```

## Callback invocation timing

A closure handed to a call, capturing the form and mutating it, raises a question the shape cannot dodge: has it run by
the time the form is returned? The answer comes from PHPStan's own `@param-immediately-invoked-callable` /
`@param-later-invoked-callable` phpdoc on the parameter the callable lands on, and the three answers are not symmetric:

| parameter | meaning | shape |
|---|---|---|
| `@param-immediately-invoked-callable` | the callback has run | its adds are in the shape |
| `@param-later-invoked-callable` | it has not run | the render-time shape — the control is genuinely absent, and the shape stays closed |
| neither (PHPStan answers MAYBE) | unknowable | the shape **opens**, reason `callback_timing` |

```php
/** @param-immediately-invoked-callable $cb */ private function now(callable $cb): void { $cb(); }
/** @param-later-invoked-callable $cb */      private function later(callable $cb): void { $this->deferred[] = $cb; }
private function whenever(callable $cb): void { $this->deferred[] = $cb; }

$this->now(function () use ($form) { $form->addText('a'); });       // => array{a: string}
$this->later(function () use ($form) { $form->addText('b'); });     // => array{} — b is not there yet
$this->whenever(function () use ($form) { $form->addText('c'); });  // => array{...<string, mixed>}
```

Claiming absence is the dangerous direction — absence is what becomes a report — so an unknown timing may never produce
one. A closure whose **parameter** is named like the tracked variable is not a capture at all (the replicator-factory
shape `addDynamic('x', function (Container $container) {…})` when the walk is resolving a container called
`$container`); those bodies are read as before.

### Callables stored on an event property

`$form->onSuccess[] = …` is a **store**, not a call, so there is no parameter for the trinary above to read an answer
off. The walk recognises the assignment grammar instead, and the answer it reaches is always the **MAYBE** row: the
shape opens with reason `callback_timing`, the deferred name degrades and nothing is reported.

MAYBE and never NO, for two independent reasons. Nette fires `onSuccess` during form **processing**, which precedes
rendering, so the registration is deferred relative to the *factory* and not relative to every reader. And the reader
is any method on the class — including one reached from inside the handler itself, or under `if ($form->isSuccess())`,
by which time the control is attached. Proving absence would need the reader set to be enumerable, which a `public`
method's is not; `private`, or `protected` in an effectively final class, is a *necessary* condition for such a proof
and still not a sufficient one, since a private method is reachable from a closure defined in the same class.

Only a callable whose body is **read** and seen to register a component reaches this arm. A handler that merely
processes submitted values — which is what nearly every one of them does — leaves the shape closed, so the absence
findings a closed shape exists to produce are kept. On a real project nearly every event-property store resolves to a
body that registers nothing, so real forms stay closed.

```php
$form->onSuccess[] = function (MyForm $f) { $f->addText('a'); };          // opens — the event's own form
$form->onSuccess[] = function () use ($form) { $form->addText('b'); };    // opens; b is dropped from the shape
$form->onSuccess[] = [$this, 'register'];                                 // opens when register() adds on its form param
$form->onSuccess[] = [$this, 'processValues'];                            // stays CLOSED — nothing is registered
```

These spellings are read: a closure or arrow-function literal, a local variable bound to one, `Closure::fromCallable()`
around either, an array callable `[$this, 'm']` / `[Foo::class, 'm']`, the first-class-callable forms `$this->m(...)`
and `Foo::m(...)`, and a whole-list assignment `$form->onSuccess = [ … ]` (every item). The event property may be any
`on<Event>` name and may live on any receiver — a captured form's registration is deferred whichever control's event
carries it (`$button->onClick[] = …`). A registration on the callable's **parameter** counts only when the store's
receiver is the tracked form itself, since that is the object the event hands its handler.

What is not read: a string callable, a callable arriving as a parameter or read off a property, one produced by a call,
and a method named on `parent::`. There the store is invisible and the shape stays closed — see
[Known limitations](#known-limitations).

A captured form's registrations are **dropped** from the walk as well as opening the shape, exactly as a proven-later
callable argument's are: a shape that listed them would be claiming a control the render-time reader cannot see.

A **by-ref closure** capturing the form (`function () use (&$form) { $form->addText('x'); }`) is only absorbed — its
body's effect on the shape applied in place — when it is provably run in the same scope: assigned to a local variable
and later invoked (`$build = function () use (&$form) {…}; $build();`), or invoked immediately
(`(function () use (&$form) {…})();`). Every other case opens the shape, since the closure may run later, elsewhere,
or never:

```php
$build = function () use (&$form): void {
    $form->addText('fromClosure');
};
$this->register($build);   // assigned, but escapes before any local invoke — opens

$this->register(function () use (&$form): void {  // never assigned — opens
    $form->addText('x');
});
$this->builders[] = function () use (&$form): void {  // stored to a property/array — opens
    $form->addText('x');
};
```

An uninvoked, non-escaping by-ref closure (assigned to a variable, never called, never passed, stored, or returned)
adds nothing — its mutations are simply dropped, and the shape stays closed.

Inside an absorbed closure body, a modifier argument that reads an outer variable captured **by value**
(`function () use (&$form, $nullable) { $form->addText('b')->setNullable($nullable); }`) is trusted only when the
outer function assigns that variable exactly once. If the outer function rebinds it — as in
`$nullable = true; $cb = function () use (&$form, $nullable) {…}; $nullable = false; $cb();` — the capture snapshots
the earlier value while the analysis reads the later one, so the argument is distrusted and the field degrades
(`setNullable($nullable)` widens to `…|null`, `setRequired`/`setDisabled` drop their narrowing). An arrow function's
implicit captures are by value too and follow the same rule. A **by-reference** capture (`use (&$nullable)`) and a
closure **parameter** keep their scope typing — the reference shares the outer variable, and a parameter is re-bound
on each call.

The same distrust applies to the **receiver** of a custom add method inside an absorbed body: when the receiver
variable is rebound in the body (or is a multi-assigned by-value capture), the receiver's reflected class may follow
a stale same-named outer binding, so only method-name catalog resolutions (`addText`, `addContainer`, a
`@form-replicator` add method, …) keep their type; a custom `add*` whose control class would come from reflecting
the receiver degrades to an unknown-typed slot and the container opens.

A container variable rebound **inside** a closure body is a fresh binding: adds on it inside the body belong to the
container it was rebound to, not to a same-named container bound outside — `$v = $form->addContainer('a');
(function () use (&$form) { $v = $form->addContainer('b'); $v->addText('x'); })();` puts `x` only under `b`.
If the closure also captured the old container by value (`use ($v)`) before rebinding it, the records inside can
refer to either binding, so the shape opens instead.

Storing the tracked form itself into a property or static property (`$this->form = $form;`), into an array
(`$arr[] = $form;`, `$this->forms[] = $form;`), or into an array literal that is then handed elsewhere
(`$pair = [$form, $meta];`) opens the shape for the same reason: the walk can no longer account for every place still
holding the object. The one offset assignment that does not open is attaching the tracked container into a form or
container the engine is composing (`$parent['sub'] = $container;` under a literal name) — that is the child-attach
`addComponent()` equivalence already models.

A **first-class callable** on the tracked receiver (`$form->addText(...)`, `$form->setDefaults(...)`,
`$form['a']->setValue(...)` — PHP 8.1 syntax, relevant once `phpVersion` moves past 7.4) is an escape too: the
resulting Closure closes over the receiver and may invoke the method later with arguments the walk cannot see, so
the shape opens. The same applies inside a modifier chain — `$form->addText('x')->setNullable(...)` /
`$c->setNullable(...)` on a bound control never folds the modifier: the control's slot opens, and where the walk sees
the chain rooted at the tracked receiver the whole shape opens with it — to a constructor-built shape whose statement
contains one, and to `$build(...)` on a by-ref-closure variable, which aliases the closure rather than invoking it. Pure pattern-matchers
(pass-through recognition, origin tracing, `setMappedType()` detection, `getComponent`/`offsetGet` access keys)
treat a first-class callable as a non-match — the call does not happen at that site. The behavior is pinned by unit
tests over synthetically-built AST nodes, so no 8.1 syntax is parsed anywhere.

## Rebinding the tracked variable

Aliasing copies a reference; **rebinding** repoints the tracked name itself at a different object. Once that happens the
fields added before the rebind no longer describe the variable, so the engine drops them. A rebind whose new value is a
provably fresh `new Form()` resets **clean** — the shape simply starts empty again:

```php
$form = new AppForm();
$form->addText('a');
$form = new AppForm();   // fresh instance — clean reset
$form->addText('b');
$form->getValues(); // => Nette\Utils\ArrayHash{b: string}
```

Every other rebind points the name at an object the walk cannot prove empty, so it resets **and opens** the shape (the
pre-rebind fields are dropped, later additions are recorded, and `...<mixed>` is appended). This covers a reassignment
from a method call / property / variable / clone (`$form = $this->build();`), a reference rebind (`$form =& $other;`),
a `foreach ($xs as $form)` value or key binding, a `catch (\Throwable $form)` handler, a non-literal destructure
(`[$form] = $pair;`), and a rebind buried in a condition or expression subtree (`while (($form = next()) !== null)`):

```php
$form = new AppForm();
$form->addText('a');
foreach ($this->forms() as $form) {   // $form now holds a loop element
    $form->addText('b');
}
$form->getValues(); // => Nette\Utils\ArrayHash{b?: string, ...<mixed>}
```

The one exception is the interprocedural boundary: when the form is bound from a factory or a parent `createComponentX`
(`$form = $this->factory->create();`, `$form = parent::createComponentForm();`), the shape opens in the local walk but
that source is resolved by the `createComponentX` / factory-return machinery, which supplies the cross-method fields and
clears the rebind marker — those forms stay **precise**. The clear is coupled to that resolution actually succeeding,
transitively: a rebind whose target the machinery cannot follow (an unlocatable method, an undetectable builder chain)
leaves the marker in place, and a factory that *does* resolve but whose own form comes from an unresolved source — a
`return $this->prebuilt;` property fetch, or a further factory hop that fails — contributes an **open** shape, so the
openness survives the compensation instead of being stripped with the outer marker. A fresh construction resolves through the constructor whichever
way the caller holds it — returned (`return new SomeForm();`), reached as a `createComponent*` child, or bound to a
plain local (`$form = new SomeForm();`): fields added in `SomeForm::__construct` are carried over, Nette's own bare
`Form`/`Container` constructors are known to add nothing, and a constructor the resolver cannot fully read (or a class
name no static read resolves, `new $class`) keeps the shape **open** rather than closing over the controls it never
saw. The compensation also requires an unambiguous source: with more than one
binding of the same variable — of any rebind family (a later assignment `$form = $this->b->create();` or
`$form = $this->prebuilt;`, a by-ref rebind, a destructure, a `foreach` value/key binding), sequentially or in branch
arms — the final binding is control-flow dependent, so no assignment is resolved and the earlier binding's fields are
never claimed. The same
rule gates the parent compensation: `parent::createComponentForm()` followed by any other rebind stays open. The
rebind carries its own dedicated marker, so only it is cleared: any other unknown accumulated in the same method
survives the compensation. Pulling a child out of the form after the rebind
(`$form = parent::createComponentForm(); $sub = $form['fromParent'];`) therefore keeps the shape open — the walk's own
state holds no child under that name after a rebind, so the handle resolves to no class and the leaf proof
[a pulled child needs](#aliasing-and-escaping) cannot be made; the parent's fields cannot be claimed complete relative
to the pulled-out child's possible mutations. A rebind from a source the
machinery cannot resolve (e.g. a form read in an `onSuccess` handler off a local factory variable) likewise stays open.

## Non-form subcomponents

A form may contain a non-form subcomponent; it is tracked as a known child with its declared type (its inner value is
simply unknown). A control may itself contain a form. Both are visible to `dumpComponent` (see
[Debugging](#debugging)).

---

# Forms

On top of the component model, the form layer types each control's value and the form's projected values.

## Values

`getValues()` returns an `ArrayHash` whose fields are typed, and the same value is also assignable wherever a plain
`ArrayHash` is expected:

```php
$form->addText('name');
$form->addCheckbox('agree');

$values = $form->getValues();
$values;        // => Nette\Utils\ArrayHash{name: string, agree: bool}
$values->name;  // => string
```

The fields come off the receiver's shape, so the projection happens wherever the form carries one — including a
template's `{var $form = $control['form']}`, where `getValues()` used to hand back a flat `ArrayHash`. A form the
analysis could not read carries no shape and stays flat: there is nothing to project.

`$form->values` is SmartObject's read of `getValues()` and is typed exactly as the call, wherever the call is typed - on
a tracked local, on an event handler's form parameter, in a template.

`getValues(true)` (and `getUntrustedValues()` / the deprecated `getUnsafeValues()`) give you a typed array instead;
nette/forms 3.3 removed the `true` spelling, `getValues('array')` is the same call on every version:

```php
$form->getValues(true); // => array{name: string, agree: bool}
$form->getValues(true)['name']; // => string
```

Naming the crate explicitly is the same call, and `stdClass` is typed exactly as `ArrayHash` is — both are bags Nette
fills with the form's own fields, so the fields are what carries the type:

```php
$form->getValues(ArrayHash::class);       // => Nette\Utils\ArrayHash{name: string, agree: bool}
$form->getValues(stdClass::class);        // => stdClass{name: string, agree: bool}
$form->getValues(stdClass::class)->name;  // => string
```

A **mapped DTO** is not a crate and is deliberately left as the bare class: it declares its own properties, PHPStan
types those natively, and `orisai.nette.forms.mappedTypeWrite` checks the write side instead.

```php
$form->getValues(Dto::class);       // => Dto
$form->getValues(Dto::class)->name; // => string   (from Dto's own declared property)
```

`$form['field']->getValue()` returns exactly the matching field type:

```php
$form['name']->getValue();  // => string
$form['agree']->getValue(); // => bool
$form['count']->getValue(); // => int|null  (from addInteger)
```

## Disabled and omitted fields

A `setDisabled()` or `setOmitted()` control is dropped from `getValues()` — Nette's `isOmitted()` excludes it — but it
stays a reachable component, so array / `getComponent()` access still resolves it:

```php
$form->addText('name');
$form->addText('token')->setDisabled();
$form->addText('note')->setOmitted();

$form->getValues(); // => Nette\Utils\ArrayHash{name: string}
$form['token'];     // => Nette\Forms\Controls\TextInput  (still reachable)
```

`setDisabled()` also clears the value, so whether a default still renders depends on call order (`setDisabled()` then
`setDefaultValue('x')` keeps `'x'`; the reverse clears it) — but either way the field is absent from `getValues()`.
Because `isOmitted()` is `omitted ?? disabled`, `setOmitted(false)` puts a disabled field back into the values and
`setDisabled(false)` never omits:

```php
$form->addText('a')->setDisabled()->setOmitted(false); // back in getValues()
$form->addText('b')->setDisabled(false);               // never omitted
```

nette/forms 3.3.2's `setFixedValue($value)` is `setDisabled()->setOmitted(false)->setValue($value)`, and the trace reads it
so: the control stays among the values (even after an earlier `setOmitted()`), its value is written, and
`FormWriteAccessRule` checks the value as it does a `setValue()` (`MFormFixedValue332`, `WriteFixedValue`). On older
lines a method of that name is not Nette's and is not read.

A custom method that disables the whole container — one tagged
[`@form-disabler`](#supporting-your-own-controls-and-components) — omits every descendant control added before it is
called, so `$form->setDisabled()` empties the projected values.

Presence (is the component attached) and omission (does `isOmitted()` drop it from `getValues()`) are tracked as two
independent axes. A `setDisabled()`/`setOmitted()` reached only on some branch leaves the component **definitely
attached** — the component shape stays `a:` (not `a?:`) and `$form['a']` resolves non-null — while the *value* widens
to nullable, since the field is genuinely absent from `getValues()` on the branch that disabled it:

```php
$control = $form->addText('a');
if ($cond) {
    $control->setDisabled();
}

$form->getValues(); // => Nette\Utils\ArrayHash{a: string|null}
$form['a']; // => Nette\Forms\Controls\TextInput  (still reachable, definite)
```

When the disable flag itself is a value the analysis cannot read — a body-bound variable inside an absorbed closure,
for instance — omission is **unknown** rather than opaque: the control type is kept and the value widens to nullable,
the same conservative result as a conditional disable.

```php
(function () use (&$form): void {
    $disabled = takesUserInput();
    $form->addText('b')->setDisabled($disabled);
})();

$form->getValues(); // => Nette\Utils\ArrayHash{b: string|null}
$form['b']; // => Nette\Forms\Controls\TextInput  (control type kept)
```

## Buttons

Submit-style buttons set `omitted` on themselves, so they're absent from `getValues()`: `addSubmit()`,
`addImageButton()`, `addImage()`, `addProtection()`, and `addReCaptcha()` resolve to their component class with no value.
`addProtection()` takes no name; its control is recorded under `Form::PROTECTOR_ID`, so `$form['_token_']` is
`Nette\Forms\Controls\CsrfProtection`.

Carrying no value means such a button is recorded only in the shape's component-class registry, not in any of the
three channels that hold a value shape — so *reaching* it is a different lookup from reaching a text input, and it
used to be answered by fewer of them. It is now resolved wherever any other child is: as a bare leaf, at the end of a
`-`-joined path, on a replicator holder, and inside a replicator **row**:

```php
$form->addSubmit('save', 'Save');
$rep = $form->addDynamic('rows', static function (FormContainer $row): void {
    $row->addSubmit('removeNode', 'Remove');
});
$rep->addSubmit('addNode', 'Add');

$form['save'];              // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
$form['rows-addNode'];      // => the holder's own button
$form['rows-0-removeNode']; // => row 0's button
```

Existence is a separate axis and deliberately weaker: the registry records a name from **any** branch that added it,
so a conditionally-added button is indistinguishable from an unconditional one and neither answers **Yes** to
PHPStan's offset-existence question (`$form['save'] ?? null` keeps the `|null`). See
[Known limitations](#known-limitations).

A plain `addButton()` does **not** omit itself, so it stays in `getValues()` — the button that submitted the form holds
its value (the caption it was added with, which Nette renders as the button's `value` attribute, a string), and every
other button is `null`, so the field is typed `string|null`:

```php
$form->addButton('act', 'Go');
$form->getValues(); // => Nette\Utils\ArrayHash{act: string|null}
```

## Event callbacks (`onSuccess` and the others)

Both callback styles are typed: the `Form` parameter is the form the callback was registered on, and the
`ArrayHash $values` parameter is **identical** to what `getValues()` returns for that form. This works for a closure, an
arrow function, and a `[$this, 'method']` array callable:

```php
$form->addText('name')->setRequired();

$form->onSuccess[] = function (RawForm $form, ArrayHash $values): void {
    $values; // => Nette\Utils\ArrayHash{name: non-empty-string}
};

$form->onSuccess[] = [$this, 'handleSuccess'];
// ...
public function handleSuccess(RawForm $form): void
{
    $form->getValues(); // => Nette\Utils\ArrayHash{name: non-empty-string}
}
```

`addRule(Form::Filled)` (and `Form::Required`, the same rule) outside a condition requires the control exactly as
`setRequired()` does — Nette stores it as the control's required rule — while inside `addCondition()` it belongs to the
condition (`FormRulesParityTest`).

The handler parameter is shaped as the form **only when the handler is bound on the form that
`createComponentX` returns**. If a factory builds several forms and binds a handler on one it does
not return, that handler's parameter stays open — the analysis never attributes the returned
component's shape to a handler it cannot prove belongs to it:

```php
protected function createComponentMain(): AppForm
{
    $filter = new AppForm();
    $filter->addText('filterField');
    $filter->onSuccess[] = [$this, 'filterSubmitted']; // bound on $filter, not the returned form

    $main = new AppForm();
    $main->addText('mainField');

    return $main;
}

public function filterSubmitted(AppForm $f): void
{
    $f['mainField']; // => *ERROR* — $main's shape does not leak here: 'mainField' does not exist on $filter
}
```

A **button** handler gets the button, not the form, so what is typed is `$button->getForm()`
(`ButtonFormTypeResolver`, through `ContainerModel::resolveButtonFormShape()`), as a `FormShapeType` of the form the button
was added to — so `getValues()`, offsets and a local bound to it all read the shape:

```php
$form->addSubmit('save')->onClick[] = [$this, 'saveClicked'];
$form['box']['delete']->onClick[] = function (SubmitButton $button): void {
    $button->getForm()->getValues(); // => Nette\Utils\ArrayHash{…the form's fields…}
};

public function saveClicked(SubmitButton $button): void
{
    $button->getForm()['name']; // => Nette\Forms\Controls\TextInput
}
```

nette/forms 3.3's `addSubmit('save', 'Save', function (SubmitButton $button) {…})` appends the closure to the button's
`onClick`, and its `$button->getForm()` is typed the same way (`FormButtonsParityTest`).

The receiver of `onClick` is peeled back to the form variable it hangs off (`RegistrationRecognizer::eventReceiverRoot()`:
`add*` calls, literal offsets and `getComponent()` hops, and a local bound once to such a chain). A method handler is
recorded in the registration index like a form-param handler, under its own key (`bf:<class>::<method>`, so the
button parameter is never typed as the form) and only from a `createComponent*()` returning that form; a closure is
resolved from its own registration in the enclosing method. The button must be the handler's first parameter, typed
as a `SubmitButton` (or a subclass) and never reassigned, and `getForm()` must use the default `$throw`.

A handler that **registers a component** on its form parameter is a different question, answered on the builder's side:
the registration is deferred past the factory, so the built form's shape opens instead of claiming the control absent —
see [Callables stored on an event property](#callables-stored-on-an-event-property).

## Multiple returns

A factory (or `createComponentX`) that returns a different form in different branches is shaped as
the **join** of those branches: a field present in only one branch degrades to maybe-present and
reads back as nullable in `getValues()`, exactly like a conditionally-added field.

```php
protected function createComponentThing(): AppForm
{
    if ($this->cond()) {
        $a = new AppForm();
        $a->addText('alpha');

        return $a;
    }

    $b = new AppForm();
    $b->addText('beta');

    return $b;
}
// $this['thing']->getValues(); // => Nette\Utils\ArrayHash{alpha: string|null, beta: string|null}
```

## Read type — the value a control carries

The **read type** is what `getValue()` and the values projection give you. Every control maps to one:

| Control                                             | Read type                           |
|-----------------------------------------------------|-------------------------------------|
| `addText`, `addPassword`, `addEmail`, `addTextArea` | `string`                            |
| `addColor`                                          | `string`                            |
| `addInteger`                                        | `int\|null` when validated          |
| `addFloat`                                          | `float\|null` when validated        |
| `addCheckbox`                                       | `bool`                              |
| `addHidden`                                         | `string\|null`                      |
| `addSelect`, `addRadioList`                         | `int\|string\|null`                 |
| `addMultiSelect`, `addCheckboxList`                 | `list<int\|string>`                 |
| `addUpload`                                         | per version, see below              |
| `addMultiUpload`                                    | per version, see below              |
| `addDate`, `addTime`, `addDateTime`                 | `DateTimeImmutable\|null`           |

An un-submitted form returns `null` for the nullable controls, and
`setRequired()` alone does not strip `null` (it narrows only in a validated context — see
[Validation narrowing](#validation-narrowing)). A nullable text is `non-empty-string|null`, not `string|null`, because
Nette maps an empty submission to `null`.

A value written into a text control (`addText`, `addTextArea`, `addHidden`, `addInteger`, `addFloat`, …) reads back as
written until a submission replaces it — `addText('count')->setDefaultValue(5)` reads `5`, not `'5'`. A
`setDefaultValue()` or `setValue()` on the control where the shape is built, and a `setDefaults()`/`setValues()` with a
literal array on the form or container variable of the builder (`WrittenValues`), add the written type outside a
validated context (`5|string`; a value that is not a literal adds what a text control accepts). A write the shape does
not see — a value array from elsewhere, a write from another method or file — is not modelled. Choice controls and
checkboxes normalize what is written, so they read their usual type.

`FormWriteAccessRule` reports what Nette does with a write (`FormValuesParityTest` pins it on every line): a type the
control rejects, and a choice key it has no item of, throw (`writeType`; `possiblyWriteType` for a type only some of
whose values the control rejects); a scalar or `Stringable` a text control keeps beyond its read type — `5` into
`addText()`, `1` into `addFloat()` — is `writeWiderThanRead` (`possiblyWriteWiderThanRead` when only some values are).
The choice check follows the items the analysis knows: a control whose items are not constant (a list from a
database) or only partly constant (`['a' => 'A'] + $dynamic`) has key types that are not all constant, and a write to
it is not checked — Nette still throws for a key outside the items at runtime, which the analysis cannot see. A
`checkDefaultValue(false)` on the control, or one on some paths only, turns the check off as Nette does (the value
outside the items then reads `null`, already in the read type; `FormValuesParityTest` pins it).

`setDefaults()`/`setValues()` are checked by the PHPStan type of their argument wherever they are called (a builder,
`$this['form']->setDefaults($row)` in an action): an array shape key by key as a literal array is (an optional key, or
a key of only some shapes of a union, the "possibly" variant); an object by the public properties `(array)` casts it to
(a `stdClass` by the properties its type proves; nette/forms 3.3 also deprecates an object that is neither `Traversable`
nor `stdClass`); the argument is checked as if the parameter were a closed array shape of the form's fields, every key optional and
typed by what its control accepts. Values of unknown structure — `array<string, mixed>`, an `ArrayHash`, a
`Traversable`, `iterable`, an object without provable properties — never prove that shape, whatever their value type,
and are `writeUnknownValues` at the call, the tip spelling the shape the form takes. A key of a known shape naming no
control (nor container, replicator or button) of a closed shape is `writeUnknownKey`: Nette ignores it
(`FormValuesParityTest`).
In the builder the written values also widen what the controls read: a value reading a local variable by any scalar,
reported at the write (`possiblyWriteWiderThanRead`), a typed value by its type, values of unknown structure every text
control by any scalar. A write from outside the builder widens nothing: the shape is the builder's.

The uploads read what `UploadControl::getValue()` of the installed nette/forms returns. In a validated context (see
[Validation narrowing](#validation-narrowing)) the form was submitted, so an upload is `Nette\Http\FileUpload` and a
multi-upload `list<Nette\Http\FileUpload>`. Outside it the read type adds what the control holds before a submission
loads it: nette/forms 3.1 reads `null` for both; nette/forms 3.2+ reads one empty `FileUpload` for both, `null` with
`setNullable()` (which makes a submitted upload with no file `null` too). A multi-upload on 3.2+ therefore reads
`list<Nette\Http\FileUpload>|Nette\Http\FileUpload` — a framework difference, not an inference gap: 3.2 replaced the
`null` of an unloaded control with an empty upload, which a single upload expects and a multi-upload does not.
`ParityForms::uploads()` pins each version.

Three controls change their read type through a method — they are covered in their own sections:
[date `setFormat`](#date-formats), choice [`setItems`](#choice-items), and the per-control modifier methods documented
under [custom controls](#supporting-your-own-controls-and-components).

### A control the shape does not know

A processor of a form built from runtime data reads its controls by class (`foreach ($form->getControls() as $c)` with
`instanceof` branches), where no shape names the control. There `$control->getValue()` is what the control's class
may hold in any configuration (`ControlClassValues`, answered by `ControlClassValueTypeResolver` after the shape's
resolver, so a shape's answer wins, and narrowed by the declared return type): a text control or a hidden field
`bool|float|int|string|Stringable|null` — `setValue()` keeps any scalar or `Stringable` as written, a filter and a cast
rule write through it, and a nullable one reads `null` — a checkbox `bool`, a select box or radio list
`int|string|null`, a multi-select or checkbox list `list<int|string>`, an upload `array<FileUpload>|FileUpload|null`,
a date control `DateTimeImmutable|int|string|null`, a colour picker `non-empty-string`. The validated read is the same
set, so the validated context changes nothing there. A class the table does not know — a custom control, a nette
class a subclass outside nette/forms overrides `getValue()` or `setValue()` of — keeps its declared type.

Inside `if ($control->isFilled())` the read excludes what `isFilled()` is false for, by the class declaring it
(`ControlFilledTypeSpecifyingExtension`): `null`, `''` and `[]` for `BaseControl`'s, `false` for a checkbox, `null` for a
choice control, `[]` for a multi-choice control, `null` and `[]` for an upload. The narrowing's root is the call itself,
so PHPStan never takes a check of `isFilled()` as always true, and a write of the value (`setValue()`, marked impure in
the stub) forgets it; PHPStan asks a type-specifying extension only on a receiver of one class, so a union receiver
(`SelectBox|RadioList`) is not narrowed. `isRequired()` narrows nothing: a required control is empty in `onSuccess`
where the submitting button's validation scope leaves it out or it is disabled. `ControlClassValuesRuntimeParityTest`
pins every entry on the installed line (fresh, written in each scalar type, submitted, filtered, cast while validating)
and the two empty required controls; `InferenceDynamicFormSnapshotTest` pins the processor (`DynamicFormProcessor`).

The snapshot shows what a user with both phpstan-nette's component typing and this library gets (coordinator's
decision of 2026-12-04). Since PHPStan 2.4.0 (`TypeCombinator::union()` keeps the later of two types each the other's
supertype) the library's answer for `$this['form']` wins over phpstan-nette's plain class, so `handleSubmitted()` reads
the open shape as the factory does; before 2.4.0 the plain class won there and the mapped-type rule was silent.
`testTheLibrarysAnswerAloneDiffersOnlyInTheReadsPhpstanNetteTypes` runs the same file with
`netteComponentModelDynamicReturnType: false`: only the `getComponent('code')` reads differ (`IComponent` alone,
`mixed~null` with phpstan-nette's extension, `IComponent|null` for `getComponent('code', false)` with the documented
switches off). The two findings at line 179 (`Form field extra|lines has no matching property on mapped type
DynamicFormDto`) are correct: the factory certainly adds the container `extra` and the replicator `lines`, and the DTO
declares only `$title` and `$code`.

### Where these vendor facts live, and how they are kept fresh

Nothing in that table is a hardcoded name switch. It has two halves, from two different sources:

* the **control class** behind each factory is `Nette\Forms\Container::<method>()`'s own **declared return type**, read
  live. `addSelect()` says `Controls\SelectBox`, and that is what the model records — the class is never restated
  anywhere;
* the **read type** — and, for `addInteger()`/`addFloat()`, the write spec — comes from `@form-read-type` /
  `@form-write-spec` tags on `OriPhpstan\Nette\Forms\Catalog\Stub\FormValueTypeCatalog`, a declaration-only interface
  mirroring Nette's factory names.

The value half has to be **method-keyed** rather than class-keyed, which is why that catalog exists at all:
`addText()`, `addPassword()` and `addEmail()` all return a `TextInput` reading `string`, `addInteger()` returns one
reading `int|null` and `addFloat()` one reading `float|null`; `addUpload()` and `addMultiUpload()` are both an
`UploadControl` reading different things. A control class's own `@form-read-type` cannot express that. Carrying a
catalog entry is also what *makes* a vendor method a value factory, as against `addContainer()`, `addSubmit()` and
`addButton()`, which are resolved by the branches below it.

**Why the vendor factories are not delivered as a `Nette\Forms\Container` stub.** Moving these tags onto stubbed
`Container` methods would let vendor and user code share one mechanism, and it does not work — measured, not assumed:

* `phpstan/phpstan-nette` already ships `stubs/Forms/Container.stub`, and a **second** stub of the same class makes
  PHPStan emit a **non-ignorable** `class.duplicate`. Non-ignorable means it can be neither baselined nor ignored, so
  a consumer's analysis could never be green again.
* Four more non-ignorable `class.notFound` errors follow, on the stubbed `addSelect()`/`addRadioList()`/
  `addCheckboxList()`/`addMultiSelect()` return types, which stop resolving once `ChoiceControl` is itself redeclared
  by `stubs/forms-control-value-types.stub`.
* Five non-ignorable `missingType.*` errors follow for the parameters Nette itself leaves untyped — `addHidden()`'s
  `$default` and the four `?array $items` — fixable only by writing `@param` tags that then differ from the vendor
  docblock the stub is supposed to be reproducing verbatim.
* And `StubPhpDocProvider` resets a class's whole method/property/constant map every time a stub file declares that
  class, so the second stub would also silently discard phpstan-nette's own `@property`/`@property-read` tags on
  `Container` unless it copied them, with the winner decided purely by stub-file ordering.

**`VendorCatalogFreshnessTest`** (`tests/Unit/Forms/`, part of the ordinary test suite) — the freshness gate over both
halves. Both are derived from vendor and both rot silently on a dependency update, so a CI run against the newest
allowed `nette/forms` is what catches them:

* `stubs/forms-control-value-types.stub` redeclares vendor control classes, and a stub **replaces** the docblock it redeclares
  rather than merging with it, so a `@property`/`@method` tag Nette adds to a redeclared class is dropped unless the
  stub restates it. The gate reports every vendor member tag the stub does not restate — by **name** only, so the
  deliberate retyping (`array<int|string, mixed>` where Nette writes a bare `array`) stays free. Nette's own
  `@property-deprecated` (nette/forms 3.3 demotes `$selectedItem` and `$selectedItems` to it) is no PHPStan tag, so a
  redeclaring stub drops nothing there and the gate ignores it;
* the catalog is keyed by Nette's factory **method names**, and the control class is read off those methods' return
  types, so a factory Nette renames, drops, or stops giving a control return type turns its entry inert. The gate
  reports each one.

Both sources are read as **source text**. Reflection is used only to locate a vendor file, never to answer a docblock
question: once a stub is applied PHPStan's reflection answers with the stub's own docblock, so a reflection-based check
would be comparing the stub against itself and could never fail. What the gate deliberately does *not* report is a
vendor factory the catalog does not list — Nette gaining an `add*` method is a feature request, not a stale copy, and
the control degrades honestly meanwhile.

## Write type — what `setValue()` accepts

The **write type** is the value `setValue()` (and `setDefaultValue()` / `setDefaults()` / `setValues()`) accept; it is
generally broader than the read type, because Nette coerces scalars on input. Writing a value outside the accepted set
is reported (see [What's checked](#whats-checked)).

| Control                             | Write type (`setValue()` accepts)                       |
|-------------------------------------|---------------------------------------------------------|
| text-like (`addText`, `addInteger`, `addHidden`, …) | `scalar\|Stringable\|null`              |
| `addCheckbox`                       | `scalar\|null`                                          |
| `addSelect`, `addRadioList`         | `BackedEnum\|int\|string\|null` (the key domain); from nette/forms 3.3.2 `scalar\|Stringable\|BackedEnum\|null`, whose string form is compared with the keys |
| `addMultiSelect`, `addCheckboxList` | a scalar or an `iterable` of scalars/`BackedEnum`       |
| `addDate`, `addTime`, `addDateTime` | `DateTimeInterface\|int\|string\|null`                  |
| `addUpload`, `addMultiUpload`       | nothing — `setValue()` is rejected (the value comes only from the submission) |

Two interactions with the read sections above: choice [`setItems`](#choice-items) narrows the **read** type to the item
keys but leaves the write type at the key domain; date [`setFormat`](#date-formats) changes the **read** type and does
not widen the write type.

## Validation narrowing

In a context where the form is known to have passed validation, every **required** field narrows to its filled type —
non-null; a `string` becomes `non-empty-string`; an `int|null` becomes `int`; a single-choice value drops `null`; a
list (multi-choice, multi-upload) becomes a non-empty list. Outside such a context the type stays broad (sound). Three
contexts narrow:

```php
$form->addText('name')->setRequired();
$form->addText('note');
$form->addInteger('age')->setRequired();
$form->addSelect('kind')->setRequired();      // single choice
$form->addMultiSelect('tags')->setRequired(); // multi choice

// 1. inside an onSuccess body / its $values parameter
$form->onSuccess[] = function (RawForm $form, ArrayHash $values): void {
    $values;
    // => Nette\Utils\ArrayHash{
    //      name: non-empty-string, note: string, age: int,
    //      kind: int|non-empty-string, tags: non-empty-list<int|string>
    //    }
};

// 2. after an isValid()/isSuccess() guard
if ($this['form']->isValid()) {
    $this['form']->getValues(); // required fields narrowed
}

// 3. a bare getValues() stays broad
$this['form']->getValues(); // => {name: string, note: string, age: int|null, kind: int|string|null, tags: list<int|string>}
```

`onError`/`onValidate`/`onSubmit` keep the broad type.

`getValues()` where the form is not valid is reported (`GetValuesOnInvalidFormRule`), as the runtime behaves on every
nette/forms line (`FormValuesParityTest`): in a closure handed to `addRule()`, `addFilter()` or `addCondition()` it
throws `InvalidStateException` (`getValuesDuringValidation`); in an `onError` handler — a closure, or a method registered
only there — it warns and returns the values the rules did not convert (`getValuesInvalidForm`); in an `onValidate`
handler, or a method also registered for another event, it does so for an invalid form
(`possiblyGetValuesInvalidForm`; for a method also registered for another event the tip names the methods registering it
for `onError`). A validator named by a callable (`[$this, 'validate']`, `[self::class, 'validate']`, `'Class::validate'`,
`$this->validate(...)`) is a rule callback too.

The form's validity narrows these (`FormValidatedTypeSpecifyingExtension` remembers it as the value of
`$form->hasErrors()`): in a branch where `isValid()` or `isSuccess()` holds, or `hasErrors()` does not (an early
`if ($form->hasErrors()) { return; }` included), the form is valid and nothing is reported; where `hasErrors()` holds or
`isValid()` does not, the warning is certain (`getValuesInvalidForm`). A join of both forgets it. A control's own
`hasErrors()`/`getErrors()` proves nothing about the form, and `isSuccess()` false may be a form not submitted, so
neither narrows. Inside a rule callback nothing helps: Nette throws for `getValues()` whatever the errors are. The same
narrowing makes a mapping a validated one for the mapped-type check. `FormValuesParityTest` pins each condition on
every line.

## Rules and conditions

An unconditional `addRule()` casts the value type the same way the dedicated `add*` method would, but only in a
[validated context](#validation-narrowing): Nette converts the value while it validates the form, so before that (an
unsubmitted form, `onValidate`, `onError`, `getUntrustedValues()`, `getValue()`) the value may still be the submitted
string. Outside a validated context an `:integer` or `:float` rule, `addInteger()` and `addFloat()` included, adds
`string`:

```php
$form->addText('i')->addRule(Form::Integer); // => int|string; ''|int when validated
$form->addText('f')->addRule(Form::Float);   // => float|string; ''|float when validated
$form->addText('i')->setNullable()->addRule(Form::Integer); // => int|string|null; int|null when validated (== addInteger)
$form->addText('i')->setRequired()->addRule(Form::Integer); // => int|string; int when validated
```

The mapped-type check (`setMappedType()`) compares the validated type, the one a mapping in `onSuccess` receives; a
mapping outside a validated context is checked against the unconverted value (see the mapped-type finding below).

A **conditional** rule may not run, so it widens instead of casting; `endCondition()` returns to unconditional:

```php
$form->addText('c')->addConditionOn($form['x'], Form::Equal, 1)->addRule(Form::Integer); // => int|string
$form->addText('c2')->addCondition(Form::Filled)->addRule(Form::Float);                  // => float|string
$form->addText('c')->addConditionOn($form['x'], Form::Equal, 1)->endCondition()->addRule(Form::Float); // => float|string; ''|float when validated
```

`Form::Enum` (nette/forms 3.3) validates without converting: an unconditional one narrows the validated value to the
enum's backing values, keeping the `null` and `''` an empty optional control skips the rule with; a multi-choice
narrows its items. An int-backed enum also admits a numeric string, as `Validator::validateEnum()` reads a string
through `FILTER_VALIDATE_INT`:

```php
$form->addText('colour')->addRule(Form::Enum, null, Colour::class); // validated: ''|'blue'|'red', else string
$form->addSelect('size', null, [1 => 'S', 2 => 'L', 3 => 'XL'])->addRule(Form::Enum, null, Size::class); // validated: 1|2|null
```

A control named as a condition's target (`addConditionOn($has, …)`) is only read, so a bound control passed there
keeps its slot typed; any other argument position still counts as a leak of the binding and opens its value. The same
target position is a passive use of a pulled-out handle, which is what lets a reader helper stay closed:

```php
private function getControl(Form $form, string $name): Control
{
    $control = $form[$name];               // a read under a name the helper does not spell
    assert($control instanceof Control);   // a type probe

    return $control;                       // handed back, and used only as a condition target there
}

$nationality = $this->getControl($form, 'nationality');
$form->addText('birth')->addConditionOn($nationality, Form::Equal, 'CZ'); // the form stays closed
```

Such a call adds nothing when the helper's body touches its container parameter only through reads into handles
used passively (the read, `instanceof`, a condition target, `return`) and the caller discards the result or binds it
to a local used passively as well (`ComponentHandleUses::onlyPassiveReads()`, `everyUseIsPassive()`). A method call on
the handle is not passive here, unlike for a leaf pulled under a literal name: the child is unknown and may be a
container whose values a non-registering call (`setMappedType()`) still changes. A container class declaring any
`createComponent<Name>()` is refused, since a read under an unknown name may create and attach.

These fold identically whether the rule is chained inline, applied as a separate statement on a control variable, or
applied through a `Rules` variable:

```php
$c = $form->addText('c');
$c->addRule(Form::Integer);                  // => ''|int

$rules = $form->addText('c')->getRules();
$rules->addRule(Form::Integer);              // => ''|int

$c = $form->addText('c');
$rules = $c->addConditionOn($form['x'], Form::Equal, 1);
$rules->addRule(Form::Integer);              // => int|string
```

## Date formats

`setFormat()` on a date control changes the (read) value type:

```php
$form->addDate('ts')->setFormat(DateTimeControl::FormatTimestamp); // => int|null
$form->addDate('obj')->setFormat(DateTimeControl::FormatObject);   // => DateTimeImmutable|null
$form->addDate('str')->setFormat('Y-m-d');                         // => string|null
```

## Choice items

`setItems()` on a choice control narrows the (read) value to the item keys (closed). A multi-choice narrows to a list of
keys:

```php
$form->addSelect('s')->setItems(['a' => 'A', 'b' => 'B']);    // => 'a'|'b'|null
$form->addMultiSelect('m')->setItems(['x' => 'X', 'y' => 'Y']); // => list<'x'|'y'>
```

Passing the items inline to `addSelect`/`addMultiSelect` narrows the same way:

```php
$form->addSelect('status', 'Status', ['draft' => 'Draft', 'live' => 'Live']); // => 'draft'|'live'|null
```

With `setRequired()` in a validated context, a closed single choice drops `null` and a closed multi-choice becomes a
non-empty list of keys (`'a'|'b'` / `non-empty-list<'x'|'y'>`).

`$control->items`, and (for a single choice) `$control->selectedItem` / (for multi-choice)
`$control->selectedItems`, read via the vendor's own `@property`/`@property-read` tags declared directly
on `ChoiceControl`/`MultiChoiceControl`. A PHPStan stub that redeclares a vendor class — the extension's
own catalog stub (`stubs/forms-control-value-types.stub`) does, for `ChoiceControl`/`MultiChoiceControl`, purely to carry the custom
`@form-read-type`/`@form-choice` tags those two classes need — replaces that class's resolved docblock
outright rather than merging it with the real one, so a stub with an otherwise-empty body silently drops
any class-level `@property` tag the vendor declares on that same class. `BaseControl`'s own
`@property-read string $error` is unaffected (`BaseControl` isn't itself stubbed); only the two choice
classes needed their vendor tags restored — semantically, not verbatim: the vendor declares plain
`array $items` / `array $selectedItems`, and the stub types them `array<int|string, mixed>` instead,
deliberately, so the property itself doesn't trip `missingType.iterableValue`. nette/forms 3.2 adds
`@property bool|array<bool> $disabled` to both classes (a choice control disables single items); the stub restates
it, which is accurate on nette/forms 3.1 too. That restatement is what
[`VendorCatalogFreshnessTest`](#where-these-vendor-facts-live-and-how-they-are-kept-fresh) gates: a
`@property` Nette adds to a redeclared class later would otherwise be dropped as silently as these were.

## Containers

`addContainer()` nests a typed shape; a conditionally-added field becomes optional (`?`):

```php
$a = $form->addContainer('a');
$a->addText('b');
$form->getValues(); // => Nette\Utils\ArrayHash{a: Nette\Utils\ArrayHash{b: string}}
$form['a']['b'];    // => Nette\Forms\Controls\TextInput

if ($cond) {
    $form->addText('p');
}
$form->getValues(true); // => array{p?: string}
```

A container (or a replicator's item shape) built differently across branch arms doesn't claim every arm's children —
each field seen on only one arm becomes optional, same as a top-level conditional field:

```php
if ($cond) {
    $sub = $form->addContainer('sub');
    $sub->addText('x');
} else {
    $sub = $form->addContainer('sub');
    $sub->addText('y');
}
$form->getValues(); // => Nette\Utils\ArrayHash{sub: Nette\Utils\ArrayHash{x: string|null, y: string|null}}
```

A container built elsewhere and written into an offset keeps its class, read off the builder's own code (the declared
return of a factory method, a typed property or parameter) rather than off the asking scope. A `new X()` is shaped by
`X`'s constructor and may close; any other producer (a generated factory, a helper) contributes the constructor's
fields of its declared class but leaves the container open (`container_reference`), since the producer may add more:

```php
$form['phone'] = $this->phoneFactory->create(true); // => PhoneContainer{number: string, …+unknown(container_reference)}
$form['card'] = new PhoneContainer();               // => PhoneContainer{number: string}
```

An offset write whose value has no resolvable class leaves an opaque field and opens the shape with
`unresolved_origin`, so the `partiallyUnknown` report on it names a reason.

## Replicators

Kdyby's `addDynamic`, contributte's `addMultiplier`, or any tagged replicator (
see [annotations](#supporting-your-own-controls-and-components)) project to a list of item shapes; `createOne()` and
`getContainers()` are typed, and offset access returns one item. The add-method must be a **real, declared method** on a
known/tagged container class — a replicator added through a magic `extensionMethod()` is not seen (see
[magic methods](#magic-add-methods-are-not-supported)):

```php
$form->addDynamic('rep', static function (FormContainer $c): void {
    $c->addText('x');
});

$form['rep'];                  // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
$form['rep'][0];               // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
$form['rep']->createOne();     // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
$form['rep']->getContainers(); // => Iterator<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
$form->getValues()->rep;       // => array<int|string, Nette\Utils\ArrayHash{x: string}>
```

A local holding the replicator (`$rows = $form->addDynamic('rep', …)`) reads the same: `ContainerModel::resolveForRoot()`
reads a chain off a `FormReplicatorType` root (a row for a computed offset, `pathType()` for names), and
`resolveReplicatorInnerObject()` takes a bare `FormReplicatorType` receiver's row (`getRowType()`), so
`ReplicatorMethodReturnTypeExtension` and `replicatorComponents()` answer the local (see "A local's read").

A replicator a method creates and adds without keeping it — `$form->addDynamic('rows', …)` whose result nothing holds,
`$rows = new Replicator(…)` added by `addComponent()` in a helper taking the form, a factory service's `create()` — is
held by the form in the trace's tree, so its rows are the factory closure's shape wherever the form is read
(`$this['form']['rows'][$id]['x']` in another method, a local of `create()`'s result, a handler's form), and a name the
row lacks is `noSuchComponent`. Established 2026-12-11 (`MUnheldLocalReplicator`): no gap was left for this shape. An
offset read straight on a call's result (`$factory->create()['rows']`, `$this->create()['t']`, without a local) is not
typed from the trace at all, for any child (follow-ups.md).

Rows are keyed `int|string` (2026-11-28): Kdyby creates a row under any name its defaults, a read or the submitted
data give — `attached()` runs `loadHttpData()`, which creates a row for every key of the submitted data
(`KdybyReplicatorRowKeysTest`) — and only `createOne()` keys by integer. The dumps spell a replicator
`ReplicatorClass<array<int|string, Row{…}>>`.

A name the replicator's own children lack is a row (owner's ruling of 2026-11-27, [design rulings](design-rulings.md)):
Kdyby's `createComponent()` creates a row for every valid name it does not hold, attached or not, so
`$form['rep']['nope']` is the row factory's shape where the own children are closed (`IComponent` where they are
open), it is never reported as missing, and `isset()` of it is not judged constant (`ShapePath::isRowSegment()`,
`isCertainRowSegment()`, pinned on the package by `KdybyReplicatorUnknownNameTest`). Only a name Nette's name pattern
rejects throws. A tagged replicator is held to the same rule: the tag declares rows created on demand.

Kdyby's `setFactory()` replaces the row factory: on a replicator captured in a variable, the factory of the last
`setFactory()` statement after it builds the rows; one called only on some path (inside an `if`, a loop, …) makes the
rows the join of the rows of each factory that may be the last one.

`getContainers()` follows the installed kdyby/forms-replicator: version 2 declares `getContainers(): Iterator` and
gets `Iterator<int|string, Row>`, version 3 declares `: array` and gets `array<int|string, Row>`
(`ReplicatorMethodReturnTypeExtension` reads the native return type of the `Kdyby\Replicator\Container` ancestor
through PHPStan's reflection, memoised; any other declared type falls back to `Iterator`).

Instantiating the replicator container directly — by offset assignment or `addComponent()` — is equivalent; the factory
closure is read from the constructor:

```php
$form['rep'] = new CustomRepeaterContainer(static function (FormContainer $c): void {
    $c->addText('x');
});
$form['rep'][0]; // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
```

A **bare replicator leaf** — the expression ending at the replicator itself, nothing chained after
it (`$form['rep']`, not `$form['rep'][0]`) — types as the replicator's own class wrapping the item
shape, not as the item shape directly (that is the `array<int|string, …>` rendering above). That distinction
is what keeps `createOne()`/`getContainers()` callable on the bare expression, and it is also why a
runtime int index off that same expression still answers with the item shape: the replicator type
carries an "any offset answers with the item shape" override that a plain item-shape type does not —
the latter would instead answer a string offset with one of the item's own fields, which is the wrong
question for an integer runtime index.

The row class comes from the item factory's own **declared** parameter type. A factory that declares
nothing — `static function ($row) { … }` — leaves it unknown, and an unknown row class is not a row
type: `$form['rep']` then resolves to the replicator's own class alone, and an offset off it falls to
that class's `ArrayAccess<string, IComponent>` — the same answer a factory that cannot be enumerated at
all (`[$this, 'fillRow']`) gets. The row's fields are still collected; they simply have no class to hang
on, and a type over an invented class name would be worse than no type, because PHPStan takes such a
class literally and reports `class.notFound` against every later member access on it.

```php
$form->addDynamic('rep', static function ($row): void { // no declared row type
    $row->addText('x');
});

$form['rep'];    // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer
$form['rep'][0]; // => Nette\ComponentModel\IComponent
```

The same replicator can be reached by genuinely different machinery depending on where it sits. One
added directly on the tracked root goes through the component-access walk (a method-call-shaped
extension resolving `$form->offsetGet('rep')`/`$form['rep']` from the walker's own bare-leaf branch).
One reached through an intermediate container — `$form->addContainer('outer')->addDynamic('rep', …)`,
then read back as `$form['outer']['rep']` — goes instead through the direct array-access resolver, which
types a bracket expression ahead of any method-call extension and builds the replicator type in its own,
separate branch. Both branches read the replicator's own class from the same underlying shape data and
build the same kind of type from it, but they are two independent pieces of code, so the same class of
mistake (pairing the replicator type with the item's class instead of the replicator's own) can exist in
one without the other.

Kdyby Replicator's convention of naming its remove/add buttons `removeNode` and `<name>-addNode` (bound
via `n:name` in the row/holder templates) is ordinary application code, not something the vendor injects
on your behalf: `addRemoveOnClick()`/`addCreateOnClick()` only attach extra `onClick` behaviour to a
button your own `addSubmit()` call already added, so the button is a normal, traceable component like
any other. What actually made these two names notable is unrelated to replicators as such: a control
that contributes no *value* (`addSubmit()`, `addImageButton()`, `addImage()`, `addReCaptcha()` with a
literal name) still **exists as a component** — reaching it (`$form['removeNode']`) is not the same
question as reading its value (`$form->getValues()->removeNode`), and the existence check used to
answer both questions the same way, off containers/replicators/slots alone, never off the registry a
value-less control is recorded in instead. Every named submit-like control in every form misread as
absent under a component-side access; replicator row/holder templates just reference `removeNode`/
`addNode` constantly, which is why it surfaced there first.

A control added straight onto the replicator **container itself** — the value `addDynamic()`/
`addMultiplier()` returns, e.g. `$rep = $form->addDynamic('rep', …); $rep->addSubmit('addNode', …);` —
is a different thing from a control added inside the item-factory closure: the former is the
replicator holder's own child (this is where the `<name>-addNode`/`removeNode` naming convention
described above — ordinary application code, not something Kdyby Replicator injects — lives), the
latter is a child of every row. `FormReplicatorType` resolves both: an integer offset is always a row, a constant
string matching an own child resolves to that child's own type — never the row, never `ErrorType` —
and anything else degrades to whatever the wrapped class alone would answer (`IComponent`).

An offset with **no constant value at all** is a row too whenever PHPStan can prove its *type* is a
decimal-integer string — `$rep[(string) $i]`, or a variable inside a `ctype_digit()` guard, both of
which reach `decimal-int-string` with no annotation. So `$rep[(string) $i]['field']` resolves the
field instead of degrading to `IComponent` (and losing the following offset access with it). Only a
proof counts: a plain `string`, a `numeric-string` (which covers `'1.5'`) and anything else stay at
`IComponent`. The reverse proof — a string PHPStan knows can *not* collapse to an int key,
`non-decimal-int-string` — is deliberately not acted on: knowing an offset is not a row still yields
no *name* to look up among the own children, so there is nothing better to answer.
`FormShapeUnknownAccessRule` classifies existence against the replicator's own-children set, including
through Nette's own `-`-separated path form (`$form['outer']['rep-addNode']`, equivalent to
`$form['outer']['rep']['addNode']`, per `Container::getComponent()`'s own recursive split —
`vendor/nette/component-model/src/ComponentModel/Container.php:116`). Only a directly-assigned capture
of the add call (`$rep = $form->addDynamic(…)`) is tracked for further own-child additions — a
discarded or fluently-chained return value (`$form->addDynamic('rep', fn)->addSubmit('addNode', …);`,
or `$form['rep']->addSubmit('addNode', …);` without ever binding `$form['rep']` to a variable) leaves
the holder's own shape **open** rather than closed: the walk cannot see what, if anything, was added
onto an escaped reference, so the rule degrades (reports nothing) for any name reached through it,
rather than misreporting a real addition as absent. A plain container answers the same uncaptured-
return-value gap the same way: `$form->addContainer('a')->addText('z');`,
`$this->sub = $form->addContainer('a');` and `helper($form->addContainer('a'));` all open the
container instead of closing it empty. The one uncaptured shape that still closes is the add call
that IS the whole statement — `$form->addContainer('a');` drops the reference on the floor, so
nothing can ever have added to it and `$form['a']['nope']` is still reported.

A replicator whose **item factory is not an inline closure** (a callable array, a variable holding a
closure, a first-class callable) opens its ROW the same way — the row's children cannot be enumerated
at all, so `$form['rep'][0]['q']` degrades rather than reporting `q` as absent.

Both of the two machineries above answer that own-child access, but only one of them is available
everywhere. The direct array-access resolver is gated on the file *being analysed* containing tracked
form-building code, so it never runs for a `.latte` (a template only reads a form built elsewhere) nor
for any PHP file that merely consumes a form. Those are served by the component-access walk instead,
which resolves the mid-chain hop — a replicator segment followed by a final own-child name, in either
the `['rep']['addNode']` or the `-`-joined `['rep-addNode']` spelling — by delegating to the same
projector the resolver uses, so the two cannot drift apart. A name that projector cannot prove falls
back to the walk's ordinary arms and ends at `IComponent`, never at an error type.

```php
$rep = $form->addDynamic('rep', static function (FormContainer $c): void {
    $c->addText('field');
});
$rep->addSubmit('addNode', 'Add');

$form['rep']['addNode'];       // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
$form['rep'][0]['field'];      // => Nette\Forms\Controls\TextInput
```

## Wizards

A forms-wizard component projects `getValues()` to its steps, keyed by step number (each step optional):

```php
$wizard->getValues();              // => array{1?: Nette\Utils\ArrayHash{username: string}, 2?: Nette\Utils\ArrayHash{email: string}}
$wizard->getValues()[1]->username; // => string
```

A wizard's step shape comes from its own `createStep1()`, `createStep2()`, … methods, so it is projected wherever the
wizard is reached — a `createComponentWizard()` return, a callback parameter, or even reached as a child it was added to
(`$form['wiz'] = new MyWizard(); $this['form']['wiz']->getValues()`). Unlike a replicator (whose item shape is read from
the factory closure passed at the add site), a wizard needs no add-site handling: the steps are intrinsic to the class.

## DTO mapping

`setMappedType(Dto::class)` (or `getValues(Dto::class)`) returns the DTO, so you read its declared, typed properties
directly. The form-to-DTO mapping itself is validated by a rule (see [What's checked](#whats-checked)):

```php
$form->setMappedType(MappedFormDto::class);
$form->addText('name');
$form->addInteger('age');

$this['form']->getValues();       // => Tests\...\MappedFormDto
$this['form']->getValues()->name; // => string
$this['form']->getValues()->age;  // => int|null

// getValues(true) ignores the mapped type:
$this['form']->getValues(true);   // => array{name: string, age: int|null}
// getUntrustedValues() applies it from nette/forms 3.2, which defaults its return type to null (ArrayHash before);
// an explicit null applies it on every version:
$this['form']->getUntrustedValues();     // => MappedFormDto on 3.2+, ArrayHash{name: string, age: int|null} on 3.1
$this['form']->getUntrustedValues(null); // => MappedFormDto

// A nested container's own setMappedType() maps its part of the crate and of the array view alike (Nette hands the
// child the parent's property type, which a crate has none of):
$person = $form->addContainer('person');
$person->setMappedType(MappedFormDto::class);
$form->getValues()->person;          // => MappedFormDto
$form->getValues('array')['person']; // => MappedFormDto
```

---

# Supporting your own controls and components

To make the engine understand a custom control or component, add a tag to its PHPDoc. No configuration, no rule
changes — the tag is picked up by class. For a third-party class you don't own, ship the same tag via a PHPStan stub for
that class; the engine reads it the same way.

There are eleven tags. Ten are for your own classes; the eleventh, `@form-write-spec`, exists only for the vendor
catalog and is documented last.

**`@form-read-type <type>`** / **`@form-write-type <type>`** — the value a control reads (its `getValue()` / values
projection) and the value `setValue()` accepts:

```php
/**
 * @form-read-type 'a'|'b'|'c'
 * @form-write-type 'a'|'b'|'c'
 */
final class RatingControl extends BaseControl
{
}

// $form['rating']->getValue();  // => 'a'|'b'|'c'
```

**`@form-modifier nullable|required`** — a fluent method on the control that flips its read type to nullable or
required, exactly like `setNullable()`/`setRequired()`:

```php
/** @form-modifier nullable */
public function asNullable(): self
{
    return $this;
}

// $form->addRating('x')->asNullable();  // => 'a'|'b'|'c'|null
```

A full custom control, exercised through a factory method, an offset assignment, and a modifier:

```php
$form->addRating('viaMethod')->setRequired();
$form['viaOffset'] = new RatingControl();
$form->addRating('viaModifier')->asNullable();

$form->getValues();
// => Nette\Utils\ArrayHash{viaMethod: 'a'|'b'|'c', viaOffset: 'a'|'b'|'c', viaModifier: 'a'|'b'|'c'|null}
```

**`@form-read-by-arg <key>=<type>; *=<type>`** — a method whose argument selects the read type (the key may be a
class-constant reference; `*` is the fallback):

```php
/** @form-read-by-arg Sample\ModeControl::ModeInt=int; Sample\ModeControl::ModeJson=array<string, mixed>; *=string */
public function withMode(string $mode): self
{
    return $this;
}

$form->addMode('asInt')->withMode(ModeControl::ModeInt);   // value => int|null
$form->addMode('asJson')->withMode(ModeControl::ModeJson); // value => array<string, mixed>|null
$form->addMode('asFallback')->withMode('whatever');        // value => string|null
$form->addMode('dyn')->withMode($this->dynamicMode);       // non-literal arg => mixed
```

**`@form-rule-cast <ruleId> <readType> <writeSpec>`** — teaches a validation rule the cast it applies (this is how
`Form::Integer` becomes `int`); put it on a method whose tag carries the rule identifier:

```php
/** @form-rule-cast :integer int integer */
public function integer(): void;

/** @form-rule-cast :float float float */
public function float(): void;
```

**`@form-choice <single|multi> <key-domain>`** and **`@form-choice-open <extra-type>`** — make a control behave like a
choice: `setItems()` narrows its value to the item keys (closed). `@form-choice-open` widens that to the keys plus an
extra type (for controls that also accept free input):

```php
/**
 * @form-read-type string|null
 * @form-choice single string
 */
final class ClosedStringControl extends BaseControl {}
// ->setItems(['a' => 'A', 'b' => 'B'])  =>  'a'|'b'|null

/**
 * @form-read-type int|string|null
 * @form-choice single int
 * @form-choice-open string
 */
final class OpenRatingControl extends BaseControl {}
// ->setItems([1 => 'One', 2 => 'Two'])  =>  1|2|string

/**
 * @form-read-type list<int|string>
 * @form-choice multi int
 * @form-choice-open string
 */
final class OpenTagsControl extends BaseControl {}
// ->setItems([1 => 'One', 2 => 'Two'])  =>  list<1|2|string>
```

**`@form-replicator <factoryArgPos> [containerClass]`** — marks a container class as a replicator; `<factoryArgPos>` is
the position of the item-factory callable in the add-method. This is how a third-party multiplier is supported — tag the
container class, and `addMultiplier(...)`/offset/`getValues()` all resolve:

```php
/** @form-replicator 1 */
final class Multiplier extends Container {}

$form->addMultiplier('rep', static function (Container $c): void {
    $c->addText('x');
});
$form['rep'][$i];        // => Nette\Forms\Container{x: string}
$form->getValues();      // => Nette\Utils\ArrayHash{rep: array<int|string, Nette\Utils\ArrayHash{x: string}>}
```

**`@form-wizard [stepPrefix]`** — marks a component as a forms-wizard; its `createStep1()`, `createStep2()`, … methods
become the numbered steps (override the `createStep` prefix with the optional argument):

```php
/** @form-wizard */
final class MyWizard extends Wizard
{
    protected function createStep1(): Form { /* ... */ }
    protected function createStep2(): Form { /* ... */ }
}

/** @form-wizard buildStage */
final class CustomStepPrefixWizard extends Control {} // steps come from buildStage1(), buildStage2(), …
```

**`@form-disabler`** — marks a container method that disables the whole container (typically by looping `setDisabled()`
over `getComponents(true)`); calling it on the form omits every descendant control from `getValues()`, while leaving the
components reachable:

```php
/** @form-disabler */
public function setDisabled(): void
{
    foreach ($this->getComponents(true, BaseControl::class) as $control) {
        $control->setDisabled();
    }
}

$form->addText('a');
$form->setDisabled();
$form->getValues(); // => Nette\Utils\ArrayHash{}
$form['a'];         // => Nette\Forms\Controls\TextInput  (still reachable)
```

**`@form-adds $name [ControlClass]`** — declares what a **generic** `add*` helper registers: a method on a form or
container whose component name arrives as a **parameter** rather than as a literal in the body. This is the one shape
the walk cannot resolve from the declaration alone, because at the declaration site there is no name to record:

```php
final class AppForm extends Nette\Application\UI\Form
{
    /** @form-adds $name */
    public function addThing(string $name): TextInput
    {
        return $this->addText($name);
    }
}

$form->addThing('q');
$form['q'];   // => Nette\Forms\Controls\TextInput
```

- **`$name` names the parameter carrying the component name**, which need not be the first one. At the call site that
  argument is read as a constant string — positionally or as a named argument. A **non-constant** argument degrades
  (the shape opens); it is never guessed at.
- **The class operand is optional.** Omitted, the class comes from the declared return type — the two are two sources
  of one thing, and naming the class a method already returns resolves to exactly the same shape. Spell it out when the
  method **does not return the control**, which is the case the return type cannot cover:

  ```php
  /** @form-adds $name Nette\Forms\Controls\TextArea */
  public function addAttached(string $name): void
  {
      $this->addTextArea($name);
  }
  ```

- **The tag is repeatable**, for a method adding several components under distinct name parameters:

  ```php
  /**
   * @form-adds $first Nette\Forms\Controls\TextInput
   * @form-adds $second Nette\Forms\Controls\SelectBox
   */
  public function addPair(string $first, string $second): void
  ```

- **The value type is not part of this tag.** It follows from the control class's own `@form-read-type`, so an
  annotated helper registering a custom control picks that control's types up unchanged. (Nette's own factories are
  the exception, and the reason the vendor catalog is method-keyed — `addInteger()` and `addText()` are the same
  control class reading different things. See
  [where the vendor facts live](#where-these-vendor-facts-live-and-how-they-are-kept-fresh).)

The class must be written **fully qualified** — a docblock tag is not resolved against the file's `use` statements.

The annotated method must still be **named `add*`**. Whether a call registers anything is decided by the method name,
which this tag does not yet override, so a tag on `attachThing($name)` is accepted as valid and then registers nothing
— and the form's shape stays closed, which proves the component absent. Name the helper `addAttached($name)` and the
tag takes effect.

The tag is valid **only on a method declared on a `Nette\Forms\Container` subclass** (a form or a container). A
form-building helper declared on a Control or Presenter (`$this->addContactInputs($form)`) is out of scope and
carrying the tag there is reported. An invalid tag is always **reported rather than silently ignored** — see
[What's checked](#whats-checked).

**`@form-write-spec <spec>`** — the eleventh tag, and the one you will never write. It names the built-in
accepted-value spec a **vendor** factory's control uses where that is not the spec its control class implies, and it is
read only from `FormValueTypeCatalog`:

```php
/**
 * @form-read-type int|null
 * @form-write-spec integer
 */
public function addInteger(): void;
```

`addInteger()` and `addFloat()` build a `TextInput`, which on its own would be typed `text`; the spec records what the
input really accepts. To declare a custom accepted type on a control **you** own, use `@form-write-type`, which takes a
type rather than a spec name. See [where the vendor facts live](#where-these-vendor-facts-live-and-how-they-are-kept-fresh).

## Where the tag is asked for, and where it is the only channel

The tag matters in two different ways depending on which side of the **analysed paths** the declaration is on, and the
line is drawn from the config's declared `paths` with realpath containment — never from a `vendor/` spelling, and never
from PHPStan's CLI-narrowed file list, so a single-file or IDE run draws it exactly where a whole-project run does.

**Inside the analysed paths — a hint, and nothing opens.** A container method that registers exactly one component
whose name arrives as a **parameter** is reported as `orisai.nette.forms.unannotatedRegistrar`:

```
Acme\Form\ContainerSharedHelpers::addEmail() registers one component under $name and does not declare it
with @form-adds $name; the registration is then visible only while this class stays inside the analysed paths.
```

Nothing is wrong with the shape today — the declaration is right there to be read. What the report is about is the day
the class is extracted into a package: the declaration leaves the analysed paths, nothing can read it any more, and the
registration disappears with no diagnostic at all. One tag makes it survive the move.

Only methods a tag could actually **describe** are reported, which is what keeps a specific form's build method out of
it. A method registering several components, or under a name the declaration already fixes, or on some paths only, is
not annotatable — extraction loses information there too, but no tag could have carried it, so asking would be noise.
Neither finality nor visibility is consulted; both say nothing, a build method being as often non-final and public as a
generic adder. A **trait**'s method is reported against the trait, not against each class using it.

The rule is on by default and switched off with `orisai.nette.forms.reportUnannotatedRegistrars: false`.

**Outside the analysed paths — the tag is the only channel, and its absence opens.** There the body is not the
project's to read, so the walk falls back on its own convention: one component, named by the call's **first argument**.
When that convention is *refuted* — the declaration registers under some other parameter, or registers more than one
component — and no `@form-adds` says what it really does, the component name is dropped and the shape **opens** with
`unannotated_registrar`:

```php
// in a package, unannotated
public function addLabelled(string $label, string $name): TextInput { … }

$form->addLabelled('E-mail', 'email');
$form['email'];   // may not exist; the form shape is open
```

Reading argument 0 there would register a component called `E-mail` and prove `email` absent, which is worse than not
knowing. Annotating the method (or, for a package you do not own, a stub of it) resolves it exactly as an analysed
declaration resolves.

The body is read only to **disprove** the convention, never to resolve the registration — a body the parser cannot see,
or one that registers nothing through `$this[$name] = …`, `$this->addComponent(…, $name)` or an `add*` call on `$this`,
leaves the convention standing and the shape closed. An **undetected** registration in a package therefore still
closes, and that cost is accepted rather than paid by degrading every third-party call.

## An `add*` helper with no declared return type

The control class an `add*` method registers is normally read off its **declared return type**, which is what makes a
custom helper shape like a vendor one. A helper that declares nothing is read off its own **body** instead — PHPStan
reflects the declared return and infers nothing from a body, so the reflected answer there is `mixed`, but the class is
still sitting in the returns waiting to be read:

```php
public function addThing(string $name)      // no declared return type
{
    $control = new TextInput();
    $this[$name] = $control;

    return $control;
}

$form->addThing('q');
$form['q'];   // => Nette\Forms\Controls\TextInput
```

The reading is the scope-free resolution the walk already applies to a form variable's defining site: a `new X()`, a
local bound to one, a typed parameter, `$this`, and another method's declared return (`return $this->addText($name);`)
all resolve. The whole ladder then treats the answer exactly as a declared return — a body returning a
`@form-replicator` container makes the helper a replicator, one returning an annotated custom control picks up its
`@form-read-type`.

A method that names **any** class in its return type is not read this way — natively or in a docblock, precisely or
widened to a base control. A declaration is a statement, and widening one to `BaseControl` is a deliberate act of
imprecision rather than an omission, so the declared answer stands and the field degrades exactly as it did before.

The body has to **prove** it, and proves nothing in these cases, each of which leaves the slot exactly as opaque as it
was — present, `mixed`, one `orisai.nette.forms.partiallyUnknown`:

- returns that disagree on the class (`if ($long) { return new TextArea(); } return new TextInput();`);
- a last statement that is not a return, so some path falls through to `null`;
- a return this cannot read (a property fetch chain, a call on an untypeable receiver);
- a body the parser stripped — every vendor file outside the analysed set, which is why this never invents a class for
  a third-party helper.

Presence is a separate axis, decided by the rule in the next section.

## Whether a call registers a component at all

The name is what puts a call in front of the question — `add*` on a container, or `$form['x'] = …` — and it is not what
answers it. On a method declared by a `Nette\Forms\Container` subclass the answer is read, in order, from:

1. **a `@form-adds` tag**, which registers whatever it declares, under the parameter it names;
2. **the declared return type**, when it names an `IComponent`: the method hands a component back, so it registered one;
3. **the body**, when the declared return type says the method returns no component at all — `void`, `null`, a scalar,
   or an object that is not an `IComponent`.

Step 3 is where a name-only rule used to be wrong in both directions, and the body settles it:

| The body… | The call… |
|---|---|
| registers one component, unconditionally, named by argument 0 | **registers it**, with no value type — a `void` return says nothing about *what* was registered, so the field is present and `mixed` |
| registers nothing | **registers nothing**, and the shape stays **closed**. This is why Nette's own `Form::addError()` and `Form::addGroup()` are inert, and why a project method shaped like them is inert too — no list of names says so |
| registers under a name argument 0 does not carry | **degrades**: nothing is recorded and the shape **opens**. Reading argument 0 would register the error message or the caption and prove the real component absent |
| cannot be read at all | **degrades** the same way — an unreadable body proves nothing in either direction |

Two consequences worth spelling out:

- **Writing `: void` on a helper that really registers no longer hides it.** Before this rule the more informative
  declaration produced the worse answer: the name was dropped from a shape that then closed, so `$form['slot']` reported
  that a component the helper had just added did not exist. It now resolves exactly as the same helper with **no**
  declared return type does — present, `mixed`, one `orisai.nette.forms.partiallyUnknown`.
- **The body only ever disproves.** It is never asked which parameter names the component; that is what `@form-adds`
  is for, and what `orisai.nette.forms.unannotatedRegistrar` asks you to write. A registrar naming its component from some other
  parameter degrades until the tag is there.

The body is read syntactically, by the same detector the analysed/vendor split uses: `$this[$name] = …`,
`$this->addComponent(…, $name)` and an `add*` call on `$this`, with closure interiors excluded. A registration spelled
any other way is not seen, and a body registering only that way reads as registering nothing.

## Existence checks whose answer is already known

The existence identifiers are the component area's (`orisai.nette.component.noSuchComponent`,
`orisai.nette.component.possiblyNoSuchComponent` — formerly `orisai.nette.forms.unknownAccess` —,
`orisai.nette.component.constantExistenceCheck`, `orisai.nette.component.shapeInvalidComponentName`): presenters and
controls are judged from the component tree ([component.md](component.md#orisainettecomponentnosuchcomponent)), forms
and form containers from the Forms shape here. The tree's rule stays silent on a form, so one read is never reported
twice. The shape decides inside a form because it is the more precise of the two where they differ: it orders a
callback's adds after the read (`MCallbackInvocationTiming:104`, `$this['later']['viaLater']`: the shape proves the
field absent at the read, the tree, which joins the callback's add as a possible path, says `maybe`), and reads the
form's annotations and catalogs, which the tree does not.

`isset($form['x'])` is not a passive question. `Nette\ComponentModel\ArrayAccess::offsetExists()` is

```php
return $this->getComponent($name, false) !== null;
```

so it runs the same lazy **create-and-attach** block every read runs. Two things follow, and the
second is the one that reads backwards:

- a child the shape holds makes the check constantly **true**, as it would for a plain array;
- **a `createComponentX()` factory also makes it constantly true**, because the check *builds and
  attaches* the child. `createComponent()` refuses to let a factory neither return nor attach a
  component — it throws instead — so there is no path on which a declared factory leaves the name
  unheld.

The interesting always-**false** case is therefore *neither held nor buildable*, never merely "not
attached". `orisai.nette.component.constantExistenceCheck` reports both:

```php
$form = new AppForm();
$form->addText('a');

isset($form['a']);       // Form component 'a' in isset() always exists.
isset($form['nope']);    // Form component 'nope' in isset() never exists.
                         // 💡 The form declares no createComponentNope(), so the check cannot build one either.
```

and, on a form that declares `createComponentSub()`:

```php
isset($form['sub']);     // Form component 'sub' in isset() always exists.
```

even though `sub` is absent when the check starts — **the check attaches it**. `$form->offsetExists('x')`
spelled out answers identically.

On PHPStan 2.3 the narrowing an `isset()` leaves on `$c['x']` is priced by `Type::getOffsetValueType()`, which
answers the declared `offsetGet()` return — `IComponent` — without asking the dynamic return type extensions, and
later reads of the offset keep that answer. The component area's `Component\Tree\ComponentReadTypeResolver` answers
such a read with the type of the plain read, the `offsetGet()` call's, whenever the scope holds the bare `IComponent`
for it, so
`isset($form['send']) && $form['send']->isSubmittedBy()` and `isset($this['grid'])` keep the control's class. A
narrowing to anything more specific (`instanceof`) is left alone. Pinned by `IssetOffsetControl` and
`IssetOffsetPresenter` (`tests/Unit/Forms/Inference/Fixtures/Type/`).

This is the other half of `orisai.nette.component.noSuchComponent`. An `isset()` marks its access as an existence
*check*, which is exactly why the absence rule stays silent on it (see EC-01), so a name gets at most
one report from the pair and the two can never disagree: both read presence through the same
`ShapePath` authority, whose NEVER is the same closed-and-absent proof.

### What it deliberately does not report

- **A Maybe.** An open shape, a child added on one arm only, a non-constant offset, an unresolvable
  receiver.
- **`empty()` and `??`.** `empty()` is `isset()` plus a truthiness test and `??` is a value read, so
  neither answer is the check's. Both stay marked as existence checks and stay silent.
- **A `-`-joined path.** Nette resolves it hop by hop; the presence this reads describes one child.
- **A `$values` property** (`isset($v->nope)`), which is a data hash, not a component tree.
- **The side effect on its own.** An `isset()` that runs a factory attaches a component, and where
  the answer is provably true that is what the report says. An `isset()` whose *result is discarded*
  is not called out separately — nor does the shape walk model the attachment, exactly as it does not
  for `$form['x']`.

# Magic `add*` methods are not supported

The engine reads the `add*` calls in your form-building code, so the methods must be **real, declared methods** that
PHPStan can see by reflection. Methods registered at runtime via `Nette\Forms\Container::extensionMethod()` (the old
`__call`-based mechanism — e.g. raw Kdyby `addDynamic`/`addRemoveOnClick`) are not real methods: PHPStan reports the
call as undefined and no shape is inferred.

Add the component through a real mechanism instead, so there is no magic method to resolve. Two patterns:

- **Offset assignment** — add the container directly, with no magic `add*` call:

  ```php
  $form['replicator'] = new Kdyby\Replicator\Container($factory, ...);
  ```

  This removes the undefined-method error and tracks the component as a child. Added this way, though, a replicator's
  inner item shape is **not** projected (the constructor's factory argument isn't read — `$form['replicator'][0]` stays
  `IComponent`); for typed item access use the pattern below.

- **Extend and share via a trait** — the shared-trait pattern, which gives full inference. Extend both the form and
  the container, and declare the custom `add*` methods on a shared trait so they are real on both (and on replicator
  containers):

  ```php
  final class AppForm extends Nette\Application\UI\Form { use FormSharedHelpers; }
  final class FormContainer extends Nette\Forms\Container { use ContainerSharedHelpers; }
  // a replicator container that still has every custom add-method:
  final class CustomRepeaterContainer extends Kdyby\Replicator\Container { use ContainerSharedHelpers; }

  // FormSharedHelpers uses ContainerSharedHelpers, which declares addDynamic(): CustomRepeaterContainer,
  // addContainer(): FormContainer, addEmail(), addSubmit(): CustomSendButton, …
  ```

  Because `addDynamic()` (and friends) are declared methods with concrete return types, `$form->addDynamic('rep', …)`
  shapes like any other control. This also keeps presenter-attached forms on `Nette\Application\UI\Form` (see
  [What's checked](#whats-checked)).

# The forms domain on the tracing core

"Forms on core" (ruling "One tracing engine", 2026-11-16, slices 8a–8n): the form shapes are traced on the shared core,
and every read of a form takes the traced shape ([Which answer a read takes](#which-answer-a-read-takes)). The engine
that answered before (an in-file walk and indexed shapes) was deleted on 2026-11-28.

- **The answer.** `Forms\Shapes\FormShapes` names no tracing type: `shapeOf(class, path)` is the form an object of the
  class holds at the component path after its constructor and a read of the path, `handlerParam(class, method, index)` the
  form a method appended to an event of a form or container is given at a position the event passes its object at
  (`onSuccess`, `onSubmit`, `onError`, `onValidate`, `onRender`, an application form's `onAnchor`, a first-party form's
  own `$this->onSelect($this, …)`; [event senders](component.md#event-senders)), joined over the methods of the class
  appending it and over the objects (one form or another, a handler on two forms reads a name only one holds as
  possible) (a method that is no component factory hands the form on: `REGISTERED_OUTSIDE_FACTORY`, a name
  reason, and the return lets it out of sight; appended to an object the trace does not know, the handler is given a
  form open with `UNRESOLVED_ORIGIN`). The answer (`ShapeAnswer`) is a `FormShape` with the first-party files
  it was read from. `Forms\Tracing\TracedFormShapes` traces per class as `TracedComponentChildren` does, keeps answers
  per process, guards re-entry, and is the DI service `orisai.nette.forms.tracedShapes` (not autowired, built only
  when asked). An owner that is no component container holds no component: its `createComponent<Name>()` is a method
  called directly, and the answer is what the first-party factory returns (`computeDirect()`, the factory run as the
  trace's program, so the returned value reaches the program's frame). A private method no event registers but calls on
  `$this` hand the form to (`$this->render($this['form'])`, a helper a builder calls with the form it builds) is given
  what each call hands it at the call (`TracedFormShapes::handedByCall()`: the class's own call graph, traced from each
  method that is not private reaching the call through private callers, after the constructor, `FormsTraceHooks`
  probing the call) with what may be added to it until that method ends, each possibly there
  (`FormShape::withLaterAdds()`: what the form held at the call keeps its presence, so a removal after the call does not
  weaken it), joined over the calls. A method the call graph starts from that the class's factories register as a handler
  (owner's ruling of 2026-11-28: a handler receives the object it was registered on) starts with its sender parameters
  bound to the objects it was appended to (`Composer::invokeBound()`, from the state the factory's trace leaves), so a
  helper it hands its form to — `formSuccess(Form $form)` calling `$this->importByIds($form)` calling
  `$this->import($form, …)` — is given that form with the tier of the handler's own reads; the answer keeps the components
  of the class the handed forms are held at on every call (`ShapeAnswer::getHandedPaths()`, empty where a call hands a
  form no component holds; `TracedFormShapes::FORMAT_VERSION` 33), so `FormReadJudge::instances()` pends a helper's read
  on those instances as a handler's, and an add to a component of the same name of another class leaves it certain
  (`WarmRunCostSpawnTest`'s `HelperFormControl`); the handler's own callers in
  the class are followed as a private method's, and one the class also names where the trace sees no append runs
  unbound too. A method that is not private may also be called by other classes, whose forms the
  trace does not read: it is given the same join over its own class's calls, opened (`UNRESOLVED_ORIGIN`) for names it
  does not hold while what every known call hands it stays as certain as it is (the first version joined it with an
  open form, which made every name of a public helper possible, a regression on a consumer application; follow-ups.md
  names the alternative for the owner). One named as a callable, or reached only through one, has no traced answer. The method's own adds are not in the answer at the read; the read's code proves them
  (`ReadPoint`, below).
- **The domain.** `FormsTraceHooks` runs over the component tree's hooks (`NetteTracing\ComponentTree\
  ComponentTreeTraceHooks`): the tree adds, removes and reads the children; `getParent()`, `lookup(X::class)` and
  `getForm()` of a held child return the container holding it, joined with an unknown object where the child is held
  on some paths only (`ComponentTreeModel::ancestorCall()`, first-party calls only; a `lookup()` the trace cannot read
  opens every ancestor); the condition of a nullsafe hop, `$call !== null`, is decided where the call cannot return
  null — every receiver resolves the method to a native return type without null, or `getComponent($name, false)` of
  a literal name every receiver certainly holds (`ComponentTreeTraceHooks::returnsNull()`), never as "is null"; the
  domain state (`FormsTraceState`) carries
  the tree and, by the tree's identities, a `FieldRecord` per control and container. Before a call, a method call on a
  traced object changes its record: `setRequired()` (not inside a condition; a message PHPStan types a string in
  first-party code, `setRequired(t('…'))`, is taken as not empty and makes it required), `addRule(Form::Filled)`,
  `setNullable()`, `setDisabled()` (handed an array, a choice control disables those items and stays enabled),
  `setOmitted()`, `setDefaultValue()`/`setValue()` (the literal type written, else PHPStan's type of the
  expression in first-party code through `Tracing\Compose\ExpressionTypes`, `ScopeValueTyper`'s per-body scope pass,
  else unknown),
  `setItems()`, `checkDefaultValue()`, `addRule()` with a cast rule or `:enum` (inside a condition chain the rules are
  held as `rules:<depth>:<control>`), `setMappedType()`, `setValidationScope()` (projected per scoped button into a `ScopedSubmitter`),
  `setDefaults()`/`setValues()` on a container (a literal array key by key, each value typed as a `setValue()` argument,
  nested arrays into containers, anything else writes an unknown value to every control below), a `@form-disabler` method (every control below disabled), and
  any other call with its literal first argument (the catalog's `@form-modifier` and read-by-argument methods); a switch
  argument (`setRequired()`, `setNullable()`, `setDisabled()`, `setOmitted()`, `checkDefaultValue()`) PHPStan types
  `true` or `false` in first-party code switches by it, anything else that is no literal stays unknown. A
  factory's record keeps the factory's name, whose catalog entry types the value, and a choice factory's items. Paths
  join facet by facet: a call on some paths only is maybe, an argument the trace cannot read unknown. Reading the
  values (`getValues()` and its siblings) is taken as changing no child. The modelled methods are pinned on the real
  forms by `FormValuesParityTest::testTheModifiersTheFormsDomainModels()` beside the existing value pins.
- **Names held in locals.** The tree's adds and reads take a name from the argument scope-free
  (`ComponentTreeModel::literalsOf()`): a literal, a class constant, a concatenation of them, either arm of a ternary,
  a parameter bound to one through the bodies entered, and a local every write of which in the body gives one — a plain
  assignment, the key or the value (destructured too, `as $name => [$label, $key]`, by the literal keys leading to the
  variable) of a foreach over an array known item by item —, in any order, so an add of a local written with several
  names adds each on some paths only (at most 8, `MAX_NAMES`; more opens the container for `DYNAMIC_NAME` as before),
  and a foreach over an empty array none. An array is known item by item (`ComponentTreeModel::itemsOf()`) as an array
  literal whose keys are literal or implicit (a key written again keeps its place and takes the later value), a class
  constant (its value by native reflection, as a string constant), or a local or a bound parameter every write of
  which is one of them and whose items nothing writes (`writesItems()`: no element assigned, appended, incremented or
  unset, none taken by reference, the array not iterated by reference nor an element made a loop variable, and neither
  the array nor an element handed to a call that may take it by reference — a function by its reflection, any method,
  static call or `new`). A compound or by-reference assignment, a destructuring assignment, a variable variable, a
  closure capturing it by reference and a by-reference argument of a function (by its reflection; `extract()`,
  `parse_str()`) leave the name unknown. The assumption: a method or constructor taking a scalar local by reference
  does not change it (as `DeclaredClasses` takes a local assigned once); an array local handed to one is not read.
- **Names PHPStan types.** An add whose name the scope-free reading does not know takes, in first-party code where the
  forms trace has a scope typer (`ComponentTreeModel::addedNames()`), PHPStan's type of the argument when it is a
  union of at most 8 constant strings, each possibly added (`array_keys(self::PRESETS)`, `'preset' . ucfirst($key)` over
  a literal, a method returning an array shape, `array_map()` PHPStan folds). The type is taken only where every local
  it reads is a parameter the body leaves unchanged or one written by plain assignments and foreach loops over such
  expressions, the items of each iterated local written nowhere (`typable()`): PHPStan 2.4.0 keeps `array{'a', 'b'}`
  after `foreach ($names as &$one) { $one .= '_x'; }`, and an array appended to on some path is not read. The files
  the type rests on join the trace's read set (`getReadFiles()`). The component tree's own trace (presenter and
  control children) has no typer and reads names scope-free only.
- **A loop over a known array runs once per item** (owner-approved 2026-11-26 for an array literal written in the
  loop's head; OWNER-CONFIRMED 2026-12-14 for any array known item by item, design-rulings.md "Names a loop or a
  choice gives"). A `foreach` whose body has no `break`, `continue`, `return`, `throw`, `goto` or `yield` of its own
  and writes no loop variable (no assignment, increment, `unset()`, `global`, `static`, inner `foreach` target or
  function argument) is unrolled by the core (`SummaryBuilder::unrolled()`, `Composer::unrolled()`) over an array
  literal of up to eight items in its head (no unpacking, no reference, keys literal or implicit, a key written again
  run once with the later value), or over the items the domain answers (`ComponentTreeModel::iteratedItems()`, the
  core's `TraceHooks::iteratedItems()`): a class constant's, or the array a parameter the body leaves unchanged is
  bound to, or a local whose only write is a plain assignment of one in the body's own statements before the loop (no
  `goto`, `include` or `eval` in the body) and whose items nothing writes (`writesItems()`); else, in first-party
  code, each constant array PHPStan types the expression as at the loop (`typedItems()`, the foreach's expression
  typed by `ScopeValueTyper`), each combination of its optional keys one array, up to eight, where each local read is
  typable with plain element writes, appends and `unset()` allowed but no reference, by-reference iteration,
  destructuring into it or call argument taking it (`referencesItems()`): `$names[] = 'c'` under a condition, an
  element written by a literal key, `unset()`, `array_merge()` of constants, `[...$a, ...$b]`; an enum's `cases()`
  is known item by item (`EnumCases::cases()`), and a name read off a case bound to the loop variable is the case's
  name, backing value or what a method returns for it (`ComponentTreeModel::enumCasesOf()`, `EnumCases::property()`,
  `EnumCases::method()`: the method's body read through the core's `MethodSummaries`, a single `match ($this)`,
  `switch ($this)` of returns or constant array indexed by `$this->value`/`$this->name`, else the one constant
  PHPStan types its return as). The body runs for each
  item in order with the value and key variables, a value destructured by literal keys too, bound in the body's frame
  (`Frame::withBoundLocals()`; an item's value that is no constant expression is bound to nothing), which
  `ComponentTreeModel::literalsOf()` reads first, also through a parameter a called helper is handed. Each name is
  then added for certain, in the component tree and in the traced shapes; a path after the loop ran every item, so a
  call in the body that may throw keeps the names certain there, while a catch around the loop sees each optional.
  Any other loop adds each name on some paths only (`LiteralLoopAddsSpawnTest`, `KnownLoopAddsSpawnTest`,
  `MatrixAssert/LoopNames`, `MatrixAssert/LoopNamesCertain`, `MatrixAssert/LoopNamesTyped`, `MatrixAssertPhp81/EnumNames`).
- **Container factories.** `NetteTracing\ComponentTree\ContainerFactories` is the tree's extension point for methods
  outside the component model that add a child of a known class: `Forms\Tracing\CatalogContainerFactories` answers a
  vendor method whose only `@form-adds` names a class, a catalog replicator factory (Kdyby's `addDynamic()`, also as an
  extension method, which the core offers to the hooks through `TraceHooks::undeclaredCall()`), and an undeclared
  `add*()` whose `@method` returns one component class. A replicator's row factory (a closure handed to a catalog
  replicator method) is kept by its parent and name and run with a row as its first parameter
  (`Composer::invokeClosure()` binding parameters).
- **The projection.** `FormShapeProjection` turns the tree's children (names, presence, classes, nested containers, a
  replicator's row and own children) and the records (`FieldValues`, the value resolution the walk applies to an
  add-call's chain) into a `FormShape`; why the tree may hold more children becomes the unknown reasons
  (`DYNAMIC_NAME`, `UNFOLLOWED_CALL` for a container handed to unread code, `UNRESOLVED_ORIGIN` for one created by
  unread code or a child whose object the trace does not know).

The core keeps the items of an array literal by key where the array is destructured where it is written, held in a
local only read by a literal key, destructured or returned, or returned to a call consuming it so
(`Tracing\Compose\ArrayLocals`); any other use of such an array lets its items out of sight as before. Kdyby's
replicator code is modelled as changing its rows only (`FormsTraceHooks::inKdybyReplicator()`, pinned against the real
package by `KdybyReplicatorModelTest`): what it hands to code the trace does not read opens nothing, and attaching a
replicator whose `attached()` is Kdyby's keeps its own children.

The trace's answer of a component (`TracedFormShapes`) holds, beyond the builder: the rows of its replicators traced
with the owner as `$this` (`row()`, every spelling of the row factory; a row asked for again while it is traced — a
row factory registering a replicator whose rows it builds itself, a comment tree, or two factories building each
other's rows — is cut by an `OpenQuestions` guard and is open for `CYCLE`, the rows read before the cut keeping their
shape: `ReplicatorRowFactoryRecursion`, which ran out of memory before); the adds the registration index records outside
the builder spelled on the component itself, each site traced on its own and joined as possibly present, the other
sites opening it for `EXTERNAL_MUTATION_UNMODELLED`, whose reads the instance judgement decides
(`withOutsideAdds()`); and the callbacks stored on the events of its forms and
containers, fired once after the builder as arms the path may skip, a handler stored on a control or one the trace
cannot run that may add a component opening it for `CALLBACK_TIMING` (`fired()`). Each handler is handed the object it
is stored on at the positions the event passes it at, by the decision of the handler's own answer
(`EventSenders::handlerPositions()`, through `Forms\Tracing\FiredHandlerArguments`, the core's per-handler
`Tracing\Compose\HandlerArguments`): `$this->onPick($value, $this)` binds a handler's second parameter, a parameter
nette/forms gives the values (`array $values` first, before 3.3 any second one) is unknown, never the form, and a handler
of a type-dispatched event whose parameters the trace cannot read is handed nothing. See follow-ups.md, 8g, for what
each leaves.

`FormReadNarrowingTest` (`tests/Integration/Forms/Narrowing`) analyses every form read of the Forms fixtures and pins
that no finding downgrades an add the read's own code proves, and the template reads through the Latte bridge.

**The cost** (measured while the old engine still answered first). The trace's answers are kept in the shape store,
so a warm run, an ordinary cold run
(the result cache deleted, the store kept) and the coordinator's end-of-run `LatteFormsRule` read them instead of
tracing. A generated application of 150 presenters and 150 grid controls (450 templates paired with their forms through
`{form}`/`{input}`, forms from generated factories, traits, static factories and parent helpers, conditional fields
read guarded in handlers; 16 processes, the variants interleaved ×3, load 3.6–6.9 — the analyses themselves the load),
before 8e, with 8e as first shipped and now (switch on, and off):

| | before 8e | 8e first | now | now, off |
|---|---|---|---|---|
| ordinary cold run | 3.36–3.42 s | 5.03–5.33 s | 3.32–3.42 s | 3.39–3.43 s |
| warm run | 1.87–1.95 s | 3.37–3.44 s | 1.88–2.00 s | 1.87–1.97 s |
| traces, ordinary cold (coordinator / workers) | — | 750 / 1340 | 0 / 0 | — |
| traces, warm (coordinator) | — | 750 | 0 | — |
| coordinator peak, warm | 140 MB | 230 MB | 144 MB | 140 MB |

The store is asked 300 times in the coordinator and 600 in the workers on an ordinary cold run, 300 on a warm one; 450
of the 750 component answers the coordinator's pairing asks are closed and ask nothing. A cold run with an empty store
traces each answer once (the coordinator before the fork, for template values typed by `ScopeValueTyper`, then the
workers read what it wrote): 10.14 s before 8e, 10.92 s first, 10.23 s now. Counted on every run:
`TracedShapeCostTest` (each read path asks the trace once per process; a second analysis with the stores kept and the
result cache gone computes no answer) and `SubclassUniverseTest` (an abstract owner's subclass set reflects only the
declared classes that may derive from it). Where the time of a first, cold and warm run goes on an application:
[the profile of 2026-11-27](profile-2026-11-27.md).

**What bounds a record** (round of 2026-11-28). A path joins a path that went on from it wherever a branch changes a
control on one side (`if ($flag) { $control->setDisabled(); }`): both sides hold the record's values written before the
branch. `FieldRecord::$written` was a list concatenated on join, so it doubled on each such join, and a vendor data grid
building its inner form in many branches (a filter control per column, the remembered filter written in loops, the page
size set on render) took a worker to 4 GB in one allocation (`FieldRecord.php` line 502, 3b809e6). The values are a set
keyed by the type's description (`VerbosityLevel::cache()`), and past `FieldRecord::MAX_WRITTEN` (8) distinct values
the record is written with something the analysis does not know (`writtenUnknown`), as an argument it cannot read: the
read type widens to what the control accepts, nothing becomes more certain. The other facets of a record are keyed by
what the code names (factories, rules, enums, called methods and their literal arguments, the item and click handler
expressions, the scope's paths), the tree's children by name and abstract identity (`ValueId`), so every join of the
domain is a union of finite sets. `FieldRecordTest` counts the values after ten joins with a descendant;
`TraceBoundsTest` traces a builder of 28 such branches and the inner form of a vendor-like grid (`Vendor/`), which
before the fix held one value 36 times. A trace past its budget ends open (tracing.md, "Following is bounded").

**Reads of a large builder** (round of 2026-11-28). A builder reading the form many times (`addConditionOn($form['x'],
…)` per control) resolved every control again at every read position. `TracedFormShapes::positionAnswers()` runs
inside `FieldValues::remembering()`, so each distinct (class, record) is resolved once per body (`FieldValuesMemoTest`
counts `FieldValues::resolved()`, the resolutions computed): 200 controls 15.5 s → 4.5 s under load 28.

**Abstract owners, the cost** (round of 2026-11-27, regressed and fixed the same day). An abstract owner's answer is
the join of its concrete subclasses' and depends on the subclass set, a value PHPStan computes again on every warm run
(`FormsValueExtension`, in the coordinator's restore) and every reader of the answer validates. Two things made that
expensive on an application: `SubclassUniverse` reflected every class a first-party file declares to find the
subclasses (now only those whose declarations may derive from the owner, `DeclaredHierarchy::mayDerive()`), and reads
that are no abstract owner's took its answer: a control created as `new Concrete()` whose constructor an abstract parent
declares was read as the parent (`ConstructedFormShapeResolver` keeps the constructed class), and a factory returning a
subclass of the abstract class the `createComponent<Name>()` declares as the declared class (`ContainerModel` takes the
call's declared return where it narrows the method's). Both made every reader depend on every subclass's file and read
names only some subclasses add as possibly missing. A generated application of 300 presenters, 300 controls with a form
and 300 form controls under an abstract base with a constructor, 3,000 model classes of 25 methods (16 processes), the
round's first commit, its last and now: warm 5.67–5.88 s, 6.18–6.34 s, 5.65–5.86 s (coordinator peak 950 MB, 1.12 GB,
970 MB); the same with 900 small model classes, ordinary cold 4.76–4.82 s, 5.70–5.81 s, 4.81–4.87 s and with an empty
store 9.1–9.3 s, 12.6–12.7 s, 11.6–11.8 s (the abstract owner's join traces its 300 subclasses in the one worker reading
it, and every closed read asks the trace once).

**Roots other than a component** (round of 2026-11-27, second). A form held in a property is `property(class, name)`:
each method of the class binding the property with a plain assignment runs on a new instance, and after it each other
method mentioning the property is an arm the instance may run or not; the binders are joined. The trace keeps what a
statement assigns to a property of the traced object (`FormsTraceHooks::heldInProperties()`), and for this answer only a
container stored there stays in sight (`ComponentTreeTraceHooks::keepProperty()`). A property code outside the class may
write (not private), one read on another object of the class or handed out (`PropertyFormAccess`) is open for
`PROPERTY_WRITE_UNMODELLED`, as before. A container class's own form is `shapeOf(class, '')`, the form a first-party
method of a concrete class returns is `factoryMethod(class, method)` (the factory called directly, as `computeDirect()`
calls a `createComponent<Name>()` of a class that is no container). A local of a method the in-file walk does not track
is the trace's at the read where the method assigns it once and the trace holds a form the body created that no
container holds there (`LocalAnswer::isCreated()`); a read by a closure capturing the local and the target of an
assignment take the form where the body is left.

**Persistence.** `TracedFormShapes` keeps each answer — `shapeOf(class, path)` and `handlerParam(class, method,
index)`, the "no form there" answer included — in the shape store (`FormShapeCache::rememberValidated()`, key
`TracedFormShapes::FORMAT_VERSION` and the question; the version directory carries the code). An entry
is valid while every file the trace and the value resolution read — first-party and vendor — has its recorded content,
every class a read first-party file names in a `new`, a static call, a constant or property fetch or an `instanceof` and
the reflection did not know is still absent, and each recorded contributor fingerprint is unchanged; its value is the
answer's shape (`TypeCanonicalizer::canonicalizeShape()`, fresh and stored alike) with what a reader depends on (the
first-party read files, what the value resolution recorded, the absent classes), replayed into the reader's frame
whichever answer is taken. The value is a function of the key and those dependencies only, never of the process that
computed it: an answer computed while a question re-entering itself was cut short is stored only where that does
not depend on who asked first (`persist()`: cut by itself only, or a member of a cycle stored with the whole cycle,
each entry valid while the files of every member are; a tree question in the cycle keeps it unstored). The cycle is
completed as soon as one member is answered with the others cut: the members this process has no answer for are
computed there as where they are asked first (`OpenQuestions::detached()`: no question open, the cycles known, the open
frames recording nothing of it), every member then answers with the dependencies of every member, and the frame asking
the member takes back the cuts of the cycle that leaving it raised (`OpenQuestions::absorb()`): they are a property of
the member's answer, the same for every asker in every order, so what the frame computes is stored too. Before
(2026-11-29) a cycle was completed only where a member was answered with no question open, which a member asked by a
template's render facts never is, and whatever asked a member had its cuts beneath it and was never stored: a
consumer's warm run recomputed the render facts, scope passes and forms answers of every cycle on every run, in the
main process during the result cache restore (`WarmRunCostSpawnTest` counts every store's computations,
`OpenQuestions::computations()`, in the main process of a first, two warm and a cold run). Within a process the
same holds for the memo (2026-11-28): the answer to a question asked again while it is open (no answer) and an answer
computed while a question it asked was open, other than itself, depend on who asked first, so they are provisional:
kept only until the outermost open question is answered, a frame reusing one is
provisional too (`OpenQuestions::taint()`), and one computed with no question open is computed again at once, the
cycle known by then, so no reader gets it; an answer whose only cut question was itself is kept for the process. A
reader keeps no answer of its own (`ContainerModel`): the trace's memo replays what an answer consulted into the frame
asking it. Every other memo of a value derived from an answer — the traces, a handler's seeds, a replicator's rows,
`LatteForms\FormPairing` — is a `Tracing\Support\QuestionMemo` (a new array property of these namespaces is decided in
`AnswerMemoPropertiesTest`): a value computed with nothing cut beneath it and not
provisional is kept for the process, any other only within its generation and where the questions it consulted are cut
as they were, and taking it asks those questions again, so the asking frame records the cuts as a fresh computation
would. A scope pass, a Latte facts envelope (`PhpFactsCache`), a resolved append or a component-tree answer is stored only
when it is not provisional and nothing but its own question was cut beneath it (`OpenQuestions::lastStorable()`, the one
predicate of every store).
Seen on a consumer as a missing `writeWiderThanRead` on a first run only: a template's `{form}` asked for the form
first, the form's trace typed the closure on `onSuccess` by a scope pass whose `$form->getValues()` asked for the same
form again, and the empty answer of that cut was kept for the rest of the process; a cold run read the pass from its
store and asked nothing again (`FirstRunDeterminismSpawnTest`).
Every store computing again a value provisional with no question open does so through `OpenQuestions::settling()`: at
most twice, the second value the answer whatever it is. Only a provisional value is computed again: one computed with a
question cut beneath it but settled is not stored and, computed with no question open, kept for the process
(`PhpFactsCache`, `ResolvedAppendStore`); computing it again found the same cut every time, without end (2026-11-29, a
consumer's pre-analysis build; `AnswerOrderSpawnTest` renders a template typed by the cycle). A value computed inside a
guard with the guard cut stays unstored: it is computed only where the guard is open, so its value depends on that, and
the answer asking it is stored.
The reader's re-entry guards (`ContainerModel`: an event closure's form parameter, a button's `getForm()`) are guards
of the same bookkeeping (`OpenQuestions::guard()`, ruling of 2026-11-29): a guard re-entering itself
with no question asked in between (the PHPStan walk typing the closure's calls) is cut for itself only and joins no
cycle, and whatever the frames above it computed with it cut is provisional for the reason of that guard — not stored,
and reused (`OpenQuestions::valid()`) only while the guard is open, where a fresh computation would cut it again; the
guard's own frame is not provisional for it. Re-entered through a question (the builder's form the guard asks, whose
trace types the closure again), the guard runs again nested, so that question's answer is the one it has where it is
asked first, its own re-ask cut (`MFormSetDefaultsReadBackAsWritten`); cutting the guard there instead made the
builder's answer provisional under every guard and traced it again for each (`InferenceDynamicFormSnapshotTest` on
nette/forms 3.1: 6 s → 62 s).
The bookkeeping is `Tracing\Support\OpenQuestions`, shared with the component tree's answers and the scope passes
(2026-11-28): a question asked while another question of its cycle is open is cut too, so the questions of a cycle are
computed with each other unknown whichever is asked first (a cut form is an open, empty form with the reason `cycle`,
`UnknownReason::CYCLE`, so a read of it says why), and a scope pass records the questions it consulted, valid
only where they are cut as they were when it ran.
`TracedShapeInvalidationTest` pins an edit of a traced file with the store kept and the result cache gone, with both
kept and with both gone, and that the coordinator alone (`--debug`), forked workers and spawned workers store
byte-identical entries.

## Which answer a read takes

**One engine.** Every form read takes the traced answer (`Forms\Shapes\FormShapes`, the DI service
`orisai.nette.forms.tracedShapes`); the in-file walk, the indexed shapes and the selection between them were deleted
(slice 8i, 2026-11-28). `ContainerModel` asks `shapeOf()` for a component of `$this` or of a variable holding a
component owner (never of a form: a form's components are its own shape), `property()` for a form held in a property,
`handlerParam()` for a handler's form parameter (its class from the answer where the trace knows the form's origin),
`buttonForm()` for a button handler, `factoryMethod()` for a wizard's step and `local()` for a local of a method;
`ComponentAccessTypeResolver` and `LatteForms\FormPairing` ask `shapeOf()`. Each consumer keeps the answers it asked
for the process and replays their dependencies into the reader's frame (`DependencyRecorder::replay()`), so the
result cache's source keys (`FormsValueExtension`) cover every file the answer was read from
(`TracedShapeInvalidationTest`). Each read path asks the trace once per process, and an answer the store holds is never
computed again (`TracedShapeCostTest`). The store's version directory carries the first-party paths (the configured `paths`) and
`earlyTerminatingMethodCalls` (`FormShapeCache`, `AnalysedPathsIdentityTest`).

**First-party only.** The trace reads the code under the first-party paths (the configured `paths`) and nothing else; a
form built only in vendor code, or in code outside those paths, has no answer and its reads keep the declared types.

**A local's read.** `FormAccessExpressionTypeResolver` types a variable read where PHPStan types the variable as a
`Nette\Forms\Container` that is no replicator (one lookup in the scope, nothing on any other variable): the method's,
function's or script's statements traced on their own once (`FormShapes::local()`, `functionLocal()`, `script()`), the
paths reaching each statement and call observed (`Tracing\Compose\PathObserver`, `Forms\Tracing\BodyPositions`), and
the form each read of each local holds there kept per body in the shape store (`TracedFormShapes::bodyAnswer()`). A
method's parameter is the handler's or helper's answer instead. A read by a closure capturing the local and the target
of an assignment take the form where the body is left (`LocalAnswer::isCreated()`). Pinned by
`InferenceTracedLocalFormRuleTest`, `MScriptFormAtRead`, `MNoLocalFormInFile` (a form from
`$this->formFactory->createForm()` in a file with no `new Form()`, parameters, properties and a script) and
`TracedShapeCostTest`.

Locals holding a container, control or replicator (2026-11-29): `FormAccessExpressionTypeResolver::variableType()`
asks for every local PHPStan types as a forms container or a `BaseControl`: a container → `FormShapeType`, a replicator
→ `FormReplicatorType(own class, row class, rows, own)` (only where the rows are usable and the class is within the
declared type), a control → the container slot's `FormControlType` (only within the declared type).
`TracedFormShapes::held()` returns the projection of the identities the local holds (`FormShapeProjection::project()`)
and, where they are all replicators a parent holds, the row the parent builds for them (`FormShapeProjection::rows()`:
the same row callback `container()` runs, under the name and parent the tree holds the replicator at; null where no
parent holds it); `heldControl()` answers a local holding only controls one container holds under one name with that
container's projection and the name. The body answer stores `rows[var][at]` (an index into `shapes`) and
`controls[var][at]` (the name); `LocalAnswer::getRows()` / `getControl()` (`TracedFormShapes::FORMAT_VERSION` 30).
`createdHere()` (`LocalAnswer::isCreated()`): every identity the local holds walks up the tree's holders to a container
no container holds; a holder that is no allocation (the traced object `@this`, an unknown child) or a replicator (a row)
makes the answer not the body's. Before, only an identity no container held counted, so a container of a created form
was never typed from the trace. Clone: the core (`Values::cloneOf()`) gives a `clone` an allocation of its own at the
clone site, which the tree does not track: an add through the clone does not reach the original, nor one through the
original the clone, and the clone's projection is an unresolved-origin empty shape. No tree of the copy is built, as
`Nette\Forms\Container::__clone()` throws `NotImplementedException` ("Form cloning is not supported yet.") on every
supported nette/forms line (3.1.15, 3.2.10, 3.3.1): a clone of a form, of a container of one, of a Kdyby replicator or
of a component-model container holding any of them never completes, so nothing after it runs and every answer there is
vacuous (`FormCloneVendorTest` pins the vendor; `MCloneOfAFormNeverCompletes` the answers: an add to the copy or the
original, a loop, a control handle read before, `clone $form['c']`, a replicator, a prototype cloned in a factory). A
clone of a local, of a property of `$this` or of a child of either read by literal names (`clone $form['c']`, `clone
$this->prototype`) holding only forms containers the trace created, whose class keeps `Container::__clone()`, ends the
path there (`FormsTraceHooks::throwsAt()` over `Values::of()`, no call evaluated again; the core's
`TerminatingOperations`, orisai/phpstan-trace 454d476): it leaves by a throw of `NotImplementedException`, a catch taking
it continues, and what follows has no traced answer (PHPStan's type stands; the copy of a child is typed as its source
by PHPStan's own clone). Any other clone (a property the path holds no creation in, a parameter, a call's result, a
class overriding `__clone()`) completes as a copy that stays open. A control's
clone completes: `Component::__clone()` detaches it (`getParent()` and `getForm(false)` null), it keeps its value and
shares its `Rules` object with the original; the core gives a clone of a tree child no allocation, so the copy is
PHPStan's type of the control. A component-model container (a `Control` without forms) deep-clones: each child cloned
and attached to the copy, the copy leaving its parent; no domain reads a cloned control's children, so that model is not
built (follow-ups.md). The clone itself is reported (`FormCloneRule`, ruling 2026-12-04): a control whose factories may
attach a form possibly, and certainly where the attachment is provable at the clone (ruling 2026-12-04, "Keep it as
possible unless attachment is provable"). The proof is the component trace's (`AttachmentTraceHooks::throwsAt()`, the
attachment domain implementing the core's `TerminatingOperations`; a path it is proven on ends there, by the throw, where every object copied keeps the component model's `Container::__clone()` itself): before the clone's statement
runs, every object the cloned local, `$this`, property of `$this` or literal child of either may be is followed by the
component tree and holds, on that path, a child present for certain whose objects are all forms containers the trace
created and whose class keeps `Container::__clone()`, or a child every object of which is a component-model container
the trace created holding such a child in turn (`$this['grid']['form']`; the classes between are handed to the rule,
which reads their `__clone()` bodies); joined over every path reaching the clone
(`AttachmentTrace::formsClonedAt()`, answered to forms by `Component\Tree\ClonedChildren`, which declares the files the
trace read as value dependencies). The rule takes it where the clone is its statement's whole expression, an assigned
value or a returned value (nothing of the statement runs before it) and every class of the value reaches the component
model's `__clone()`; the tip names the attached classes. The rule also proves, from PHPStan's types and the closure's facts and not from the trace, the clone of the ancestor a
forms container's `monitor()` attached handler receives where that ancestor is the form's parent: `monitor()` called on
`$this['form']` for a class `$this` is of (`FormCloneRule::monitoringForms()`, `ReadPoint::closureHolding()`); through an
unknown chain it is possible, as a child between not cloning its children keeps the form uncloned. Pinned by
`FormCloneMonitored` (a closure and an arrow function on `$this['form']`; possible: a form parameter or a captured form,
a form under a child, another monitored class, a call before, the detached handler, an uncaptured receiver, a control's
monitor, `$this` in the callback). The rule also proves the clone of a value of a final class from the class's construction
(the owner's narrow proof of 2026-12-06, design-rulings.md): `ClonedChildren::formsConstructed()` asks
`AttachmentTracer::construction()` (the trace of `new X()` as a script of its own, followed by a clone of the object; what the
construction reaches and whether the object escapes in it) and reads the class's hierarchy and the children between for
removals. Removals by other code are judged at the end of the run (the full proof, design-rulings.md 2026-12-06): the
rule emits the clone site (`PendingTypedCloneCollector`) instead of an error, `Component\Tree\ComponentRemovalCollector`
collects every operation of the analysed files that may detach a component, with the classes PHPStan's types allow for
its receiver and removed child (`ComponentRemovals`, classes described by their ancestors; a `mixed` one by the rulings
on explicit and implicit `mixed`, owner-confirmed 2026-12-06: declared `mixed` is data, an untyped value counts in
component context, an untyped parameter with no component evidence where an analysed call gives it a component,
`Component\Tree\ComponentArgumentCollector`), in projects and libraries alike (owner-confirmed 2026-12-06), and
`TypedCloneJudgementRule` reports the clone at its line: certain where no removal may concern an object of the class
or a child between, the tip stating what stays assumed (code outside the analysed files, reflection, `eval()`, an object
created without its constructor), possible naming the first removal that may (`ClonedChildren::removedAt()`). The rule
reads only collected data, so PHPStan may reuse its errors. Pinned by `Typed\*` (certain: a
parameter, a property, inside another expression, a parent constructor, a union of final classes, `clone $this`, a clone
outside the class the construction does not reach, removals that cannot reach it in `RemovesUnrelated`: another form,
another child, another final class, an array, a parent given, a known name; possible: not final, a conditional add, a
removal by `removeComponent()`, `unset()` or a trait, a union with a class not final, `clone $this` run by the
constructor before the add, the object handed to an interface in the constructor, and with `Cloning` a removal elsewhere
by the exact type, by a supertype receiver, in a trait, by a name not known, a `setParent(null)` of the form; the
receivers in `testTheReceiverOfARemovalFollowsTheRulingsOnMixed`: certain with `RemovesData` (`@param mixed`,
`?array`, an untyped parameter showing no component, captured into a closure, names in data) and `UntypedHelper` alone;
possible with `RemovesWithEvidence`, `UntypedHelper` given a component by `GivesComponent` (both sites in the tip),
`RemovesByWideTypes` (`object`, `ArrayAccess`, `array|IContainer`; not `iterable`), `RemovesFromComponentProperty` and
`NamesInArray`), `TypedCloneInvalidationTest` (a removal added in another file makes it possible re-analysing only that
file, removed or deleted certain again; so does a call giving a component to an untyped helper, re-analysing only the
caller) and
`FormCloneVendorTest::testTheConstructorOfAFinalClassProvesTheCloneOfEveryObjectOfIt()`,
`::testEveryKeptRemovalChangesTheCloneOfAFormAttachedByAConstructor()`. Pinned by `FormCloneConstructed` (a constructor attaching the form of an object created in the body, the
application form's constructor attaching it to `$this`, and through the final class's construction a parameter of it and `clone $this` in it),
`FormCloneGuarded` (`isset()` and `getComponent(…, false)` run the factory, inside or outside the guard;
possible: a conditional add guarded by `isset()`, `getParent() === $this`, `lookup(…, false) === $this`),
`FormCloneUnderChild` (under a child, through an override calling its parent's; possible: the child only,
a child not cloning its children) and `FormCloneAttached` (`addComponent()`, `$c['x'] = `,
`$c['form']` and `getComponent()` through the factory, a local control; possible: not fetched yet, fetched on some paths,
removed again, inside another expression, inside a closure, a parameter, a `monitor()` callback),
`FormCloneVendorTest::testAControlThrowsOnlyWhileAFormIsAttachedToIt()` and the warm-run project's `CloneControl`. Pinned by `MLocalAliasesShareTheObject` (container, alias, nested,
reassigned, closure by value and by reference, helper handed, control switches through a local and an alias, clone),
`ReplicatorLocalRows` (Kdyby 3), `ReplicatorGetComponentsRows`/`32`/`4` (the local spelling), `AddIndexSaltTest`. The
definitions of variable writes, reads and aliases each part uses are inventoried in
[variable-effects-inventory.md](variable-effects-inventory.md).

**What the trace does not answer:** a method named only as a callable, or reached only through one; a property code
outside the class may write; bare receivers (`$owner['form']` of a parameter); a form built in code outside
the first-party paths (the configured `paths`). Those reads keep the declared types, except a literal child read of a forms container the
add of which certainly ran before it on the same receiver (`ReadPoint::addedBefore()`, or the statements of the closure
holding the read): `$container->addSelect('x'); … $container['x']` (or `getComponent('x')`) is the join of the classes
the adds of the name on that receiver in the enclosing method, function or script declare (`Forms\Inference\
VisibleAdds`, the add method's declared return on the receiver's class, else a forms container's), also where the
trace's shape is open and lacks the name. Without such an add the read stays any component: an add on another
receiver, in another method or after the read is no proof (`MCertainAddTypesUnestablishedRead`).

**A value read again under a condition on it.** PHPStan asks an expression type resolver before the type a condition
specified for the expression, so `FormAccessExpressionTypeResolver` intersects a `getValue()`/`getValues()` answer
with the scope's specified type where the scope holds one: `if ($c['x']->getValue() && isset($items[$c['x']->
getValue()]))` reads the second call without `null` (`MValueNarrowedByCondition`). The projection holds a name held as children of several
kinds (a container on one path, a control on another) as possibly present per kind.

**A name held on some paths only, at the read.** It is `possiblyNoSuchComponent` where it is read
(`FormShapeUnknownAccessRule`, ruling 2026-11-22). A
shape is the form's on every path, not at the read, so the rule also asks the read's own code
(`Forms\Rule\ReadPoint`, `InferenceReadPointRuleTest`), reading the statements that certainly ran before the read —
the statement lists enclosing it (function body, branch arm, loop or closure body) and in each the statements before
the one holding it, nothing inside an earlier branch:

- an add of the name on the read's receiver among them proves it (`if ($c) { $form->addText('x'); $form['x']; }`) on
  every shape, a closed one lacking the name and an open one included, since the add certainly made the name exist
  whatever the form held before (a method handed the form at a call sees the shape of the call): an `add…('x')` call,
  `addComponent($c, 'x')`, a write `$form['x'] = …`, an `if` with an `else` every arm of which adds it or leaves the
  function, and a call `$this->m($form)` of a method of the class that cannot be overridden (private, final, of a final
  class) whose own statements certainly add it to that parameter, write neither the parameter nor remove a child (at
  most three calls deep; there, an arm returning does not count as leaving). Also
  through the variable holding the container (`$box = $form->addContainer('box'); … $box->addText('x'); …
  $form['box']['x']`), unless a variable of the receiver is written (an assignment, `unset()`, `foreach`, a
  destructuring, `catch`, `++`, include, `extract()`; not a property store, not a write in the body of another
  closure), bound by reference anywhere in the function, or a child unset or removed in between (the tracing core's
  variable effects, `Forms\Rule\Effects\Selection`, variable-effects-inventory.md); a closure
  runs after it was created, so an add before its creation proves a read inside it of a by-value capture the closure
  does not write, and a closure handed to the add of the name itself (a replicator's row factory reading the
  replicator) runs only once the add did; components are taken as not removed in between, as the shapes take them
  (ruling 2026-11-23);
- `isset()`/`getComponent($name, false) !== null` of the read a variable is an alias of guards it (`$edit =
  $form['inline_edit']` written once, before the read, from a read on `$this` or on a variable the function never
  writes, inside `isset($form['inline_edit']['submit'])`);
- the `getComponent($name, false)` guard is looked up in both spellings PHPStan keys it by: `false` is `\false` outside a
  namespace, which is how a compiled template spells it, so `{if $form->getComponent('x', false) !== null}` guards
  `{$form['x']}` as `{ifset $form['x']}` does.

A condition correlated with the one the name was added under (`if ($this->isLocal) { $form->addSelect('sk') }` read under
`if ($this->isLocal)`, a template flag) is not read: such a read stays possible (ruling "A correlated condition is no
guard; guard the read with `isset()`", [design rulings](design-rulings.md)). About a fifth of a consumer application's
new findings were of this kind. The spike of 2026-11-26 on the case inside one body, reusing PHPStan's remembered
expressions, found:

- the read side cheap: the scope at the read answers whether the condition's expression is known true there
  (`$scope->getType($cond)->isTrue()`, keyed by the printed expression, `rememberPossiblyImpureFunctionValues` keeping a
  method call's result until an impure call on its object);
- the add side not: the add's condition is not in the shape. `ComponentSlot`'s presence would have to carry the
  printed condition of every path that adds the name, threaded through every construction and join, the shape store,
  `TypeCanonicalizer` and the trace's domain ([a new shape field is threaded everywhere](#a-new-shape-field-is-threaded-everywhere)),
  with a new cache format;
- and the scope alone not sound: after the first `if` without an `else` the merged scope no longer knows the
  condition, so the scope at the read proves the condition true now, not that it had the same value when the add ran.
  A write of the property, an impure call on its object or a by-reference call in between may change it; telling that
  needs a statement-level "unchanged since" check of the condition's operands (a walk over the statements between,
  every call possibly writing), which PHPStan does not expose.

A read in another method is out of reach of both sides.

The in-file walk keeps what was added through a variable holding a container when the variable is rebound
(`$reporting = $form->addContainer('reporting'); … $reporting = $values['reporting']`): the container is read through its
parent, so the rebind lets go of it, and an add through the variable after a rebind, on some paths or on all, opens the
container instead (`WalkContext::isHolder()`, `HolderRebindKeepsAdds`). It used to reset the container to an open, empty
one, which made everything added before possibly missing.

### A read of a form instance

Slice 8f. A read whose form instance the analysis knows — a path of literal names from `$this` in a class
(`$this['form']['x']`), the first parameter of a handler the class's `createComponent<Name>()` factories register
(`FormShapes::handlerFactories()`, unwritten before the read), `{input x}` in `{form form}` per renderer — is judged by
the shape as before, except where the shape lacks the name and is open only for `EXTERNAL_MUTATION_UNMODELLED` (code
outside the builder mutates the form in a way the shape's fold cannot read): there `FormShapeUnknownAccessRule` emits a
pending entry (`FormPendingExistenceCollector`) instead of `possiblyNoSuchComponent`, and the end of the run judges it
through `ChildExistence` with the instance rules R1–R3 ([component.md](component.md#outside-adds-by-instance),
`FormExistencePendingJudgement`): no fact reaching the instance — `Form component 'x' does not exist.`, certain; one —
`may not exist`, the tip naming what may add it. `{input x}` of a renderer's form asks the same adds
(`ResolvedForm::unresolvedOnlyOutside()`): the template's analysis emits it pending (`PendingFormMacroRule`) and the
same end-of-run rule judges it (`FormMacroPendingJudgement`), reporting `unknownControl` where nothing reaches it and
staying silent otherwise. One read gives one finding: the component rule still skips form
containers; the identifiers and messages are the forms ones.

The presence stays the shape's (the selected one, traced or indexed): the component tree alone is less precise on
forms (a callback stored on an event and run later adds nothing in it, `MEventStoredCallbackSpellings` would turn
certain), and a closed shape keeps its answer, because on the library's fixtures the instance judgement makes every
certain read on a form possible — a closure of a test double's submit button hands `$button->getParent()` (a form part,
which may be any form) to a callable, the Kdyby `addRemoveOnClick()` pattern. Owner decision in
[follow-ups](follow-ups.md#forms). Pinned by `FormInstanceExistenceSpawnTest` (a project: a signal's and a helper's
`add*()`, an element write, another presenter's form, a method nothing calls, a delegating `add*()` method, a handler,
a template; per class on a run of the reading file alone).

# Maintainer traps

Invariants the code alone does not make obvious; each has cost a debugging cycle at least once.

## A new shape field is threaded everywhere

`Cache/TypeCanonicalizer::canonicalizeShape()` rebuilds every `FormShape` and `ComponentSlot` through their constructors
before a shape is cached or served. A new field it does not pass is right in a freshly analysed shape and silently lost
after a round trip through the store, and clearing the cache does not show it. Thread the field through
`ComponentSlot::mergeDuplicate()`, `FormShape::merge()` and `FormShape::empty()`, every `with*()` clone helper and
every construction site (`FormShapeProjection`, …). To debug a lost field, log in the
constructor to prove the slot was created with the value; the loss is downstream.

## The shape store

- Every read that uses an entry, in-memory hits included, replays its recorded dependencies into the current recorder
  frame; otherwise a reused sub-shape drops its transitive dependencies and goes stale on the next run. Writes and
  existence checks do not replay. See [PHPStan's result cache](#phpstans-result-cache).
- Some shapes cannot be serialized: an `ObjectType` whose class reflection holds an anonymous-class service makes
  `serialize()` throw. Such an entry is skipped, never a crash.
- The first cold run after an edit of `src/Forms/` rotates `FormsCodeVersion` and recomputes the store
  ([performance](performance.md#measuring)).

## A closed empty shape is a defect until proven

`FormShape::empty()` left closed claims "no children", so every access reports "does not exist" and the `*ERROR*`
answer stops every check downstream. It was found four times (replicator kinds, container placeholders, an early
return of the container composition, a replicator item factory that is not inline). Where the analysis cannot follow
something, it opens the shape with an `UnknownReason`. That one site was unreachable says nothing of its siblings:
probe each. "Empty and open" is the uninformative answer, "empty and closed" a proof
(`FormShapeProjector::isUsableInnerShape()`). The sites still closing empty are listed in
[follow-ups](follow-ups.md#forms).

## The projector and the walk

[Which machinery answers](#which-machinery-answers) describes the two channels from the outside. Inside:

- `FormAccessExpressionTypeResolver` answers a read whose root is a local PHPStan types as a forms container (one
  scope lookup, nothing on any other variable): the access goes through `FormShapeProjector::offsetPath()` to
  `childType()`/`offset()` on the trace's form at the read. Every other access, every `.latte` included, goes through a
  synthesised `offsetGet()` call to `ComponentModelAccessDynamicReturnTypeExtension` and the leaf arm of
  `ContainerModel::walk()`.
- The root of the expression decides: in a `createComponentForm()` building a local, `$form['bag']` takes the
  projector and `$this['form']['bag']` in the same class the walk.
- The two must not be merged. `walk()` answers a component-tree lookup that throws, `offset()` a shape lookup that
  models absence; they diverge deliberately on four axes documented in the leaf arm of `walk()` (the container and
  slot union, the `isUsableInnerShape()` gate, `classHop()`, which the projector lacks, and the root reason). A merge
  with no effect on an application was measured to break six fixture-pinned behaviours.
- `FormShapeProjector` calls `childType() ?? unknownLeaf()` in that order. Calling `offset()` first reopens the blind
  spot of `componentTypes`, because its fall-through is total.
- `$form['x']` throws when the child is absent, so offset types never contain `|null`; `??` and `isset()` correctness
  come from `hasOffsetValueType()`. Offset and existence answers are honest on the positive side only: `Yes` when
  proven, otherwise the parent's answer, never `No`, which would make core report what
  `FormShapeUnknownAccessRule` already reports.

## Landmines

Preserve exactly:

- `Component\Tree\ComponentReadTypeResolver` re-entering `$scope->getType()` on the read under its guard, which must
  stay an expression type resolver registered before the Forms ones (`component.neon` is included first)
  ([several return type extensions are unioned](phpstan-workarounds.md#several-return-type-extensions-are-unioned));
- the `RecursionCtx` caps on `walk()`, `classHop()` and `shapeVendorMethod()`: cyclic vendor chains segfaulted without
  them;
- the `aliasTried` and `$hopped` flags;
- the `phar://` and `is_file()` guards before parsing a vendor file ([engine](phpstan-engine.md#parsing-a-file-other-than-the-scopes));
- the rich parser every analyzer holds: `formShapeRecordingRichParser`, a `RecordingParser` over the shared rich parse
  ([tracing](tracing.md#parses)). A parse site handed `currentPhpVersionRichParser` itself parses the file again for
  every caller (once per helper call and trait lookup, up to 17 times a file before the shared parse) and crashes on a
  file it cannot parse, where the shared parse answers no statements; recording stays above the shared parse so a read
  served from memory is still a dependency;


## Rule gates

- A rule aimed at "a method registering a component" requires the method to return an `IComponent`. Without the gate,
  Ublaboo's `DataGrid::addAction($key, $name, …)` produced 63 false positives on one application.
- `ComponentHandleUses::everyUseIsInert()` is sound only together with that type gate, because `getComponent()`
  registers through `createComponent()`.

## Stubs

- `stubs/forms-control-value-types.stub` restates every vendor `@property` tag of a class it redeclares
  ([the freshness gate](#where-these-vendor-facts-live-and-how-they-are-kept-fresh)).
- `SubmitButton` and `BaseControl` are deliberately not redeclared there; a stub would drop their vendor `@property`
  tags, which differ per line. The `setValue()` of every class declaring one is restated with its PHPDoc and
  `@phpstan-impure`, so PHPStan forgets a remembered `getValue()` once the value is written; `setDefaultValue()`
  (`BaseControl`'s) and `ChoiceControl::setValue()` (its PHPDoc names `BackedEnum`, which PHP 7.4 lacks, so the stub
  would not validate there) are not marked.
- `Nette\Forms\Container` can never be stubbed: phpstan-nette owns its stub
  ([one stub per class](phpstan-workarounds.md#one-stub-per-class)).

# Debugging

`dumpType($expr)` prints the precise inferred type, including the inner shape of a form or container — use it on any
access to see what the engine resolved.

`dumpComponent($component, ?int $depth = null, bool $formValues = true)` prints the **component shape** of any component
— a control containing a form, a container, a replicator, or a wizard — as a PHPStan-shape block: a form/container is
`ClassName{ field: …, … }`, an input is `ControlClass<write-type, read-type>`, a replicator is
`ReplicatorClass<array<int|string, item>>`, and an open shape carries a trailing `...<IComponent>`. Optional children get a `?`.

Two parameters tame deep trees: `$depth` limits nesting (`null` = unlimited; `0` = the root only; a node whose children
are cut off renders as `ClassName{ … }`), and `$formValues = false` drops the `<write, read>` generics, leaving just the
structure (`name: ControlClass`).

```php
dumpComponent($this['form']);          // full shape
dumpComponent($this['form'], 1);       // root + immediate children only
dumpComponent($this['form'], null, false); // structure, no value types
```

A flat form:

```
Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm{
  age: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, int|null>,
  name: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
  save: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton,
}
```

A replicator (its container class with the item list as a generic):

```
Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm{
  items: Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer<array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{
    label: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
  }>>,
}
```

A wizard (an unresolvable step renders open with `...<IComponent>`):

```
Tests\...\MyWizard{
  step 1: Nette\Application\UI\Form{
    username: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
  },
  step 2: Nette\Application\UI\Form{
    email: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
  },
}
```

`assertComponent($component, string $expected, ?int $depth = null, bool $formValues = true)` is the test counterpart of
`dumpComponent` (mirroring PHPStan's `assertType`): it renders the same block and reports an error unless it equals
`$expected`, so a fixture pins a component's shape and any regression surfaces as a failing assertion. `$depth` and
`$formValues` behave exactly as on `dumpComponent`.

```php
assertComponent($this['form'], <<<'OUTPUT'
Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm{
  name: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
}
OUTPUT);
```

`dumpFormValues($component)` and `assertFormValues($component, string $expected)` are the read-values-only pair: they
print/assert what `$component->getValues()` yields — the form's `ArrayHash{field: …, …}` crate with control classes
dropped, nested containers as nested `ArrayHash{…}`, and an open shape carrying `...<mixed>`. Use them when only the
value structure matters; use `dumpComponent`/`assertComponent` when you need the control classes and write types.

```
Nette\Utils\ArrayHash{name: string, address: Nette\Utils\ArrayHash{city: string, zip: string}}
```

All four helpers live in `OriPhpstan\Nette\Forms\Testing` and are no-ops at runtime (they only do anything under PHPStan),
so you can leave them in while iterating. Like `getValues()`, they are context-aware: inside a validated branch
(`if ($form->isValid()) { … }`) or an onSuccess handler the read values narrow to their post-validation form — a
required `addText()` reads `string` normally but `non-empty-string` there.

# Cache invalidation

Two caches sit under this analysis and they answer different questions: the **shape store**, which remembers what a
form resolved to, and PHPStan's own **result cache**, which decides whether a file is re-analysed at all. The second
one is fed by the first: the files the store records for a shape are the files its readers depend on.

## The shape store

Inferred shapes persist to disk under `%tmpDir%/form-shape-cache/v<code-version>[-<catalogs>]-s<typer>/`, content-validated
rather than cleared between runs — a `.ser` entry is only ever served when every input that shaped it is unchanged.

The `v<code-version>` directory rotates (isolating entries from a prior run without deleting them) whenever any of the
following changes (`FormsCodeVersion`):

- Any `.php` file under `src/Forms/`, `src/Component/` (the whole area since the clone rule reads the attachment
  domain through `Component\Tree\ClonedChildren`), `src/NetteTracing/`, `src/Configuration/` or `src/Support/`
  (`FormsCodeVersion::SALTED_PACKAGES` — every area the Forms code can load, pinned by
  `CodeVersionSaltReachTest`; adding an area there costs one full invalidation).
- The `orisai.nette.forms.defaultContainerClass` parameter — the class a custom container/replicator falls back to when its
  concrete type can't be resolved from the call site.
- The declared `paths` (`FormsCodeVersion::pathsDigest()`: resolved, deduplicated, sorted). `AnalysedPaths::isAnalysed()`
  decides which files count as project code — `ContainerModel`'s vendor-method gates, the registrar convention check in
  `NetteEffectiveControlValueTypeResolver` branch on it — and the shapes
  derived under one answer persist under content-only keys, so a directory moving in or out of `paths` over unchanged
  files would otherwise be served stale. A respelling of the same universe keeps the store.
- The installed `phpstan/phpstan` version — its serialized `Type` layout can change across releases.

The `-<catalogs>` suffix is `CatalogIdentity`: a sha1 over the sorted `orisai.nette.forms.catalogs` class names, each
with `sha1_file()` of its declaring file. It is empty without user catalogs. It is resolved on first use, not at
container build, because the reflection provider knows analysed classes only once analysis runs. The same identity is
recorded by the catalog reader as a file every shape it fed read, so editing a catalog re-analyses the readers.

The `-s<typer>` suffix is the identity of the PHPStan scope typer the trace types values with: its code
(`ScopeValueTyper::codeVersion()`, its format and `LatteCodeVersion`) and the configuration it types under
(`PhpstanConfigSalt`). A `setRequired(<expr>)` message, a switch flag and a default value are typed by PHPStan's scope, so
an edit of the typer's code or a change of the PHPStan configuration (a parameter, an extension's file, a stub, the
installed packages) rotates the store as it invalidates the result cache. The DI configuration hands both in, as Forms
names no Latte class and the layering keeps Forms off the tracing contracts; moving the typer out of `Latte` would not
help, since its code version is the Latte tree it loads. The salt is computed on first use like the catalogs, so a run
answered from the result cache computes none.

Every process prunes directories of other versions once; the processes of one run share its directory. The main process
may never open the store in a run answered from the result cache, so pruning cannot be left to it alone.

Within a version directory, each entry additionally records every file it read while computing the shape, and is
recomputed the moment any of them changes — not just the analysed file itself. This includes:

- The analysed file's own content hash (the entry's primary key).
- A class referenced via reflection while resolving a variable's class scope-free (e.g. a factory method's declared
  return type, a typed parameter, a property type) — the referenced class's declaring file.
- A class constant read for a component name or a choice control's item keys (`SomeClass::NAME`, `SomeClass::ITEMS`)
  — the constant's declaring file, which may differ from the referencing class when inherited, and, through its
  initialiser, every file that one reads (`NAME = Other::X` brings `Other`'s file).
- Every class, constant and function named in the walked function's body and in each registration statement
  (`ExpressionDependencies`): the walk asks the scope to type a name like `Names::FIELD`, a static call's declared
  return or a flag argument (`->setNullable(Flags::NULLABLE)`), and that answer is read off declarations in their
  files — the class with its parents, interfaces and traits, constants followed through their initialisers.
- A class the computation found **missing** (a `new LateForm()` before `LateForm.php` exists, a constant's or a
  shape's class) — kept as a marker, not a file, and re-checked against the reflection provider; the entry is stale
  once the class exists.
- Every class (and its parents, interfaces, and traits) referenced by the resulting shape — its class name, mapped
  DTO type, and every slot's control/value classes.
- For a [form held in a property](#forms-held-in-a-property), the file of **every** method of the declaring class — the
  ones that build it, and every other body that could write to it — since which methods are builders, and whether any
  other body mutates the form, are themselves part of the answer. A trait-declared builder brings the trait's file, a
  visibility change on the declaration brings the declaring class's.

These are the store's records: they decide whether a *shape* is recomputed. They do not decide whether a *file* is
re-analysed — that is the result cache's job, and it tracks a different thing.

## PHPStan's result cache

PHPStan re-queues a changed file's dependents only when that file's *exported nodes* — its declarations — change.
Nearly every cross-file fact this extension derives is a method **body** fact instead: `$form->addText('id')` inside a
`createComponentX()` or a form subclass's constructor. Adding, removing or retyping a field there leaves every exported
node byte-identical, so a file elsewhere that reads the resulting shape would never be re-analysed, keep a shape whose
input is gone and swallow real errors — typically `Call to an undefined method
Nette\ComponentModel\IComponent::setRequired()` on a field that no longer exists.

Every consumer that reads a shape therefore runs inside `DependencyRecorder::track()` (through
`FormShapeCache::trackDependencies()`, `ContainerModel::trackDependencies()` or `ControlAnnotationValueTypeReader::trackDependencies()`): the type extensions, the dump/assert describers, the
mapped-type, `@form-adds` and registrar rules, and the bridge's form-macro typing. `track()` opens a recorder frame,
and every file recorded into it becomes a value dependency of the analysed file:

- a **file** the computation parsed or reflected (`RecordingParser`, `ShapeDependencyCollector`, `LiteralNameResolver`,
  `ChoiceItemKeyResolver`, the catalog reader, the class trackers) is keyed `FormsValueExtension::sourceKey()` and
  valued by a digest of its token stream with whitespace and `//`/`#`/`/* */` comments dropped and doc-comment
  whitespace collapsed (a PHP 8 attribute PHP 7.4 lexes as a `#` comment stays in), so a reformat or a comment in a
  builder re-analyses nobody but the builder;
- a **contributor fingerprint** (a handler, pass-through or external-component-mutation key the registration index
  answered) is keyed `FormsValueExtension::contributorsKey()` and valued by `RegistrationIndex::fingerprint()`, so a
  registration appearing in or leaving any file of the universe re-analyses the readers of that key.

The per-file registration facts the fold reads are content-addressed entries of the shape store
(`FileFactIndex::factsFor()`). The coordinator's Latte discovery build reads them in its pass over the first-party
files ([parses](tracing.md#parses)) through `RegistrationFactsReader` and `RegistrationIndex::prime()`, in the fold's
order, from the parse the pass holds, so a fold during the build, and a worker's, finds them instead of parsing every
file; a file the pass does not reach (a `.latte` file of the universe) is read by the fold as before. At the end of the
pass the main process builds the index (`RegistrationFactsReader::finish()`, `RegistrationIndex::prepare()`), reusing
the content hashes the priming took: a forked worker inherits the built index, a spawned one hashes the universe for the
manifest and reads the fold the main process kept under it (`registration fold` counts a fold,
`RegistrationIndexSpawnTest`).

- a **missing class** is handed to PHPStan as `trackClassDependency()`, whose value moves when the class is created.

The records are the same ones the shape store validates its entries by, so a reader depends on exactly what the store
would recompute a shape for. Two conditions keep that complete across files. First, every in-process memo serving a
shape to more than one file replays what its first computation read: the store entries always did, and the
`FormPairing` and `NetteEffectiveControlValueTypeResolver` (registrar body) memos capture their computation with
`DependencyRecorder::capture()` and replay it on every hit, and `ContainerModel` and `ComponentAccessTypeResolver`
replay the traced answer's dependencies on every hit. Memos keyed by the analysed file (`ContainerModel`'s per-file
caches) need not, since a later hit is the same file. Second, a cached class or AST lookup records its
file on every read, not only on a miss (`CalleeShapeResolver::fileClasses()`, `ContainerModel::richFileClasses()`).

A shape PHPStan itself infers outside the analysed file's walk — a private untyped property's type taken from a
constructor in another file — is declared through the scope without a node callback, which PHPStan records against the
declaring file and propagates to its dependents (`ValueDependencyCollector`'s `declarations` dependents).

**What stays cheap.** A comment, a reformat or a docblock reindent in a form-bearing file re-analyses only that file
(PHPStan's own content hash), and editing a file no shape read re-analyses only itself. The price is paid on restore:
the coordinator re-digests every recorded shape source each run (one read and one tokenisation per distinct file,
memoised by content hash within the process). The names a builder spells over-record on purpose: an edit to a class the walked
body names (beyond a comment or a reformat) re-analyses the readers of the shape although the field it supplied may not
have moved; recording them costs one node walk per computed shape.

**Known limitations.** A shape input reached neither through a recorded file nor through the registration index is
invisible — the same boundary the shape store has, since both read the same records. An expression typed through the
scope is followed by the names it spells, not by its types: a receiver typed off a property or a method's return in
another class (`$this->factory->create()->addText(...)`) depends on that declaration only through the files the walk
records for other reasons. A file whose PHP 8 attribute is a
shape input and whose analysis runs on PHP 7.4 keeps the attribute in the digest (as a comment token), but nothing in
this extension reads attributes as form facts today.

## A shape does not depend on who asks

A shape is computed once and persisted under the building function's own key (file hash plus
function-like), and served to every consumer — the builder's own file, a presenter two directories
away, a compiled template. Whoever asks first computes it, and the PHPStan scope the walk is handed is
that consumer's. So the walk may only ask that scope about expressions that mean the same in every
scope; anything else makes the shape — and every finding read off it — a function of which file
happened to be analysed first in which worker, i.e. of the file count and the parallel job split, and
of the subset a warm run re-analyses.

What the walk reads off the building code itself instead:

- **Component names.** A name written with a variable is the single literal the building function
  assigns to it (`$name = 'x';`) or nothing — never the asking scope's `$name`, which belongs to some
  other function. `self::X`, `static::X` and `parent::X` resolve against the class lexically enclosing
  the walked function, not the asking scope's class. A name with neither (a literal, `Foo::X`, a
  concatenation of those) is asked of the scope, which answers it the same everywhere.
- **A nested container's class.** `$form->addContainer('box')` takes the declared return of
  `addContainer()` on the class the walk resolved for `$form` (a fluent `static` return excluded)
  before it asks the scope, which in a consumer's file types `$form` as whatever that consumer bound
  to the same name — typically the builder's declared `Nette\Forms\Form`, whose `addContainer()`
  returns a plain `Nette\Forms\Container`.

Both were observed on a real project: a builder's `self::LOCALE_CONTAINER` container went missing when
a template asked first (the template class has no such constant), so a handler's `$form['lang']` was
`IComponent` in some job splits and a container in others; and a `foreach (… as $key => …)` container
name was an unrelated method's `'user'` instead of dynamic, closing a shape that is open.

What still reads the asking scope is listed under [Known limitations](#known-limitations).

### The asking class is a key, the asking scope is not

`$this->hook($form)` in a base-class builder means a different body for every subclass: an abstract hook has none on
the base, an overridable one is replaced by the override. The trace runs an object of the class asked about, so
`$this->m()`, `[$this, 'm']` and `static` callables dispatch on that class and reach the deepest override; an abstract
owner's answer is the join of its concrete subclasses' (`SubclassUniverse`, its fingerprint recorded), and a builder
calling an abstract method of `$this` the trace cannot enter opens every shape of the body with `UNFOLLOWED_CALL`.
The class is a property of the question, not of the consumer's variables, so shapes stay independent of which file
asks first (`HookOverrideInvalidationTest`).

# What's checked

Beyond inference, a few rules flag misuse:

- **Writing an incompatible value** — a write whose value is not in the control's accepted write type, on any of
  `setValue()`, `setDefaultValue()`, `setDefaults()`, `setValues()` (e.g. `addText` accepts `scalar|Stringable|null`, so
  `setValue([1, 2])` is reported; `setValue()` on an upload control has no effect and is reported too).
- **Reaching a component that doesn't exist** — `$form['nope']`, `$form->getComponent('nope')` or
  `$form->offsetGet('nope')` (or after a removal) when the shape proves there is no such child:
  `Form component 'nope' does not exist.` (the no-throw `getComponent('nope', false)` / `offsetExists` checks are not
  reported.) A control that contributes no *value* (`addSubmit()`, `addImageButton()`, `addImage()`,
  `addReCaptcha()` with a literal name) still counts as existing here — only a *values*-side read of it
  (`getValues()`, `$form->getValues()->save`) is reported as missing, since it is the value that is
  genuinely absent, not the component. This also covers a control added straight onto a replicator holder
  (`$form['rep']['addNode']`, see [Replicators](#replicators)), including Nette's `-`-separated path form
  (`$form['outer']['rep-addNode']`, equivalent to `$form['outer']['rep']['addNode']`) — provided the holder was
  captured to a variable when the control was added; a discarded or fluently-chained holder opens instead (see
  the known-limitations table below). A `-`-separated path is reported on whichever segment the lookup provably
  fails at, not only on the last one: `$form['nope-x']` reports `Form component 'nope-x' does not exist.`, naming
  the full path the author wrote (see [Component paths](#component-paths-a-b)).
- **Reaching a component through an invalid name** — a `-`-separated path with an empty segment (`$form['outer-']`,
  `$form['-a']`, `$form['a--b']`, `$form['-']`) is reported as `Form component path 'outer-' has an invalid segment
  ''; a component name must be a non-empty alphanumeric string.` Unlike every other rule here this one does not
  need the shape to be closed: `Container::addComponent()` applies the same `NameRegexp` that `getComponent()`
  checks, so no unenumerated build step could ever have registered such a name and the lookup throws regardless.
- **Registering a component under an invalid name** — the write-side counterpart of the previous rule.
  `Container::addComponent()` applies the same `NameRegexp` on the way in that `getComponent()` applies on the way
  out and **throws** `Nette\InvalidArgumentException` for a name that fails it, so `$form->addText('bad name')`,
  `$form->addText('first-name')` (the `-` is the path separator — legal *inside* a lookup path, never inside a
  name) and `$form->addContainer('')` are guaranteed runtime failures. Each is reported as
  `Component name 'bad name' is rejected by Nette at registration: addComponent() accepts a non-empty name of
  [a-zA-Z0-9_] only, and throws otherwise.` A call qualifies when the receiver is a `Nette\ComponentModel\Container`,
  the method is `add*` with a parameter called `$name`, and it **returns the component it registered** — which
  covers Nette's whole factory surface, `addComponent()`'s second parameter, and a project's own
  `addContainer()`/`addDynamic()` trait wrappers, while excluding `addRule()`/`addCondition()`/`addFilter()`/
  `addError()`/`addGroup($caption)` and look-alikes such as `Ublaboo\DataGrid\DataGrid::addColumnText($key, $name)`,
  whose `$name` is a human-readable column title. Only a name written as a single constant string is judged; a
  computed one is never guessed at.
- **An invalid `@form-adds` tag** — the tag declares a registration the engine then relies on, so one that cannot be
  honoured is reported instead of quietly doing nothing. Every occurrence the reader refuses produces exactly one
  error, and an occurrence that is reported is never also used:
  `orisai.nette.forms.outsideContainer` (the method is not declared on a `Nette\Forms\Container` subclass — including a tag on a
  free function, a closure or an arrow function), `orisai.nette.forms.malformed` (the tag does not parse as
  `@form-adds $parameterName [FullyQualifiedControlClass]`), `orisai.nette.forms.unknownParameter` (`$name` names no parameter of
  the method), `orisai.nette.forms.duplicateParameter` (two occurrences name the same parameter, so one of them is a copy-paste),
  `orisai.nette.forms.unknownControlClass` (the named class does not exist — most often a short name that was not written fully
  qualified), `orisai.nette.forms.invalidControlClass` (the named class is not a `Nette\ComponentModel\IComponent`, so nothing
  could register it as a child), `orisai.nette.forms.missingControlClass` (the tag names no class and the declared return type is
  `void`/`null`/a scalar/the receiver itself, leaving the tag no class at all) and `orisai.nette.forms.returnTypeContradiction`
  (the named class is not a subtype of the declared return type — narrowing a declared return is the point of the
  operand, contradicting it is a bug). Validation runs on the **declaration**, so an inherited tag is reported where it
  is written rather than again on every override, and a helper nothing calls is validated all the same.
- **A generic adder that has not declared what it adds** — `orisai.nette.forms.unannotatedRegistrar`, on a container method
  inside the analysed paths that registers exactly one component under one of its own parameters and carries no
  `@form-adds`. Nothing is wrong with the shape; the report is that the registration stops being visible the day the
  class is extracted into a package. Only annotatable methods are reported — several components, a literal name or a
  conditional registration is a build method no tag could summarise — and a trait's method is reported against the
  trait. See [Where the tag is asked for](#where-the-tag-is-asked-for-and-where-it-is-the-only-channel); switched off
  with `orisai.nette.forms.reportUnannotatedRegistrars: false`.
- **Reaching a field on an open shape** — when the shape could not be fully enumerated (an `extensionMethod()` /
  undefined-method call, a dynamic name, an unfollowed helper), a value read of an unknown name
  (`$values->nope`, `$values['nope']`, `$array['nope']`) is `Form field 'nope' may be missing from the values: …`
  (`orisai.nette.forms.possiblyMissingValue`, `FormValueReadRule`) with a **tip** naming why it opened (e.g.
  `… its shape is opened by: extension_method.`) — since the open shape itself renders as a standard unsealed
  `...<mixed>` that has no room for the reason. On a closed shape the property and `ArrayHash` reads are the certain
  `orisai.nette.forms.missingValue`; a closed array's missing key stays PHPStan's own `offsetAccess.notFound`.
- **A `createComponent*` returning a bare `Nette\Forms\Form`** instead of a `Nette\Application\UI\Form` — only `UI\Form`
  wires presenter signal handling and submission, so a bare form attached to a presenter silently loses them.
  Presenter-attached forms must extend `Nette\Application\UI\Form` (e.g. `Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm`).
- **An invalid `setMappedType` / `getValues(Dto::class)` mapping** — the DTO is not instantiable; a field has no
  matching property (written as a *dynamic property* — deprecated since PHP 8.2, a fatal error from 9.0 — unless the
  class is `#[AllowDynamicProperties]`) or no matching constructor parameter; a **required member is left unset** (a
  constructor parameter with no field, or a typed property with no default and no field — Nette leaves it uninitialized,
  so the first read throws *"must not be accessed before initialization"*); the target property is non-public/read-only;
  or a field's validated value type is not accepted by the property's native type (`mappedTypeWrite`: Nette's typed write
  throws `TypeError`). A value the native type takes but the PHPDoc type forbids — a possibly-empty `string` into a
  `non-empty-string` property — is `mappedTypePhpDocWrite`: Nette does not check it, the object holds the value. Outside a
  validated context (`getValues(Dto::class)` and `getUntrustedValues(Dto::class)` anywhere but `onSuccess` and after
  `isValid()`, and `getValues()` of a form mapped by `setMappedType()` there) the unconverted value — `'x'` or `''` for an
  `int` — is checked against the native type too (`possiblyMappedTypeWrite`, tip: take the array or `ArrayHash` values).
  A typed property without default the form has no field of is left uninitialized by every mapping
  (`mappedTypeWrite`). A field that may be missing — a disabled or omitted control, one added, disabled or omitted on
  some paths only, one out of the validation scope of a button that may have submitted the form — is judged where it
  is read (`FormValueReadRule`): `$values->x` of an `ArrayHash` (Nette warns and gives `null`), `$values['x']` of an
  array, `$dto->x` of a mapped object whose typed property without default stays uninitialized (reading throws
  `Error`), each `missingValue` when certainly missing and `possiblyMissingValue` otherwise, the tip naming the cause.
  The values are recognised by their type (`FormValuesObjectShapeType`, `FormMappedValuesType`), or as the variable
  last assigned from `getValues()` or the values parameter of an event handler in the same function; a guard is
  PHPStan's own narrowing of the read — `isset()`, `??`, `empty()`, `array_key_exists()`, `property_exists()`, a null
  check, before the read or around it, an early return or throw included — and `SubmitterContext` at the read. A guard
  of the control on the form the values come from (`ControlExistence`, ruling 2026-11-26) removes only the cause "the
  control may not exist" — added on some paths only, or a name an open shape does not know: `isset($form['x'])`, an
  `isset()` of anything nested inside it (`isset($form['x']['submit'])`), a checked `getComponent('x', false)`, an early
  return when it is missing, and a throwing read of it in a statement that certainly ran before the read (also in a
  `try` before it whose every `catch` leaves, `try { $form['x']; } catch (…) { return; }`, read through
  `ReadPoint::readBefore()`). The form is what `ValuesOrigin::formOf()` names: the receiver of the `getValues()` call,
  also through the variable last assigned from it, or a handler's first parameter where the values are a later one,
  its variable not written between the values and the read (a guard of another form proves nothing). A known control
  with no other cause is then not reported; a name an open shape does not know stays `possiblyMissingValue`, the tip
  saying the control exists but whether it is disabled, omitted or out of a validation scope is not known, and a
  control disabled or scoped out on some paths keeps those causes. A name a closed shape lacks stays certain: the guard
  is never true there (`constantExistenceCheck`). A guard in another method, or of a form in another variable than the
  values come from, is not read. A
  certainly missing array key is PHPStan's own `offsetAccess.notFound`; where the rule reports, PHPStan's
  `offsetAccess.notFound`/`property.notFound` of the same read is ignored (`FormValueReadIgnoreExtension`). A
  `setDisabled()`/`setOmitted()` is followed on a control the builder holds in a variable; on `$form['x']` or on a
  variable holding a chained modifier's result it is not. `FormValuesParityTest` pins the
  runtime on every nette/forms line. A submit button's `setValidationScope([...])` in the builder (`ValidationScopes`) records the button on every
  control outside the scope (`ComponentSlot::getScopedOutBy()`); a scope naming what the builder cannot resolve records
  it on every control. Which recorded buttons reach a values read is decided where it is read (`SubmitterContext`):
  each reaching button makes its out-of-scope controls possibly missing (absent key, absent `ArrayHash` member,
  uninitialized property), the submitting button itself (inside its own `onClick`, or proven by a condition) certainly
  missing. A click handler runs before `onSuccess` for a valid form, so a button whose click handlers end the request on
  every path (`HandlerEnds`: a throw, exit, or a call of a method returning `never` — `redirect()`, `redirectUrl()`,
  `forward()`, `sendResponse()`, `sendJson()`, `sendPayload()`, `terminate()`, `error()` — through `$this`, typed
  parameters, properties and method return types) or empties `onSuccess` (the replicator's `addCreateOnClick()` and
  `addRemoveOnClick()`, the latter also setting an empty scope) does not reach `onSuccess`; an unreadable handler may
  continue, a conditional end is "may continue". `onError` and `onSubmit` run for an invalid form, without the click
  handlers, so every scoped button reaches them. `$form['x']->isSubmittedBy()` and `$button->isSubmittedBy()` (as
  PHPStan remembers the call), `$form->isSubmitted() === $form['x']` / `!==` around or before the read (an early
  return), and `$form->isSubmitted() instanceof ...` narrow the buttons. `FormValuesParityTest` pins the order, the
  values per carrier (a scope `[]` reads no field, only the containers, empty) and the replicator buttons. A backed-enum target
  accepts a field whose every non-null value is one of its cases (nette/forms 3.2.4+ converts it; from 3.2.10 an
  int-backed case also from a numeric string); a field that may hold another value is reported, because Nette leaves
  it raw and the typed write fails. Nested containers and self-mapped replicator items recurse to any depth.

# Supported vs. not supported

What works (each shown above): adding via `add*` / offset assignment / `addComponent()` (equivalently); literal, nested
and dynamic-offset component access; `getComponent()`; `getComponents()` / `getControls()` iteration; `removeComponent`
/ `unset` removal; cross-control and cross-presenter hops; `getValues()` / `getValues(true)` / `getUntrustedValues()`
and per-field `getValue()`; both `onSuccess` callback styles with typed form and values; read and write value types for
the full control catalog; validation narrowing of required fields (via `onSuccess`, `isValid()`, `isSuccess()`);
unconditional and conditional rules and `endCondition()` — chained, as separate statements, or via a `Rules` variable;
date `setFormat`; choice `setItems` (open and closed); containers with optional fields; library-agnostic replicators;
wizards; DTO mapping; forms held in an object property (`$this->form`); generic `add*` helpers declared via
`@form-adds`; and custom controls/components via the eleven annotations.

## Known limitations

| Limitation                                                | Cause                                                                                                                                                                                                                                           | Workaround                                                                |
|-----------------------------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|---------------------------------------------------------------------------|
| Magic `add*` methods via `extensionMethod()`              | Runtime `__call` registrations aren't real methods, so PHPStan can't see them and no shape is inferred.                                                                                                                                          | [Add a real component](#magic-add-methods-are-not-supported) — offset assignment or extend + shared trait. |
| Dynamic / non-constant component names                    | `addContainer($name)` / `addComponent(new Foo(), $bar)` with a non-literal name can't be keyed; the child resolves to `unknown`. A removal by non-literal name opens the shape. A name among at most eight known ones (a ternary, a union of constant strings PHPStan types, a loop over a known array whose body may skip an item) adds each as optional; a loop over a known array whose body adds on every item adds each for certain. | Use a constant string name, or loop over an array known item by item (a literal, a class constant, a local assigned one) without leaving the body early. |
| `setMappedType()` with a non-literal or conditional class | Only a direct `setMappedType(Dto::class)` statement with a class-constant literal is captured; otherwise the container falls back to the crate/array shape.                                                                                     | Call it unconditionally with a `Dto::class` argument.                     |
| Value-side inputs still read the **asking scope**          | Names and nested container classes are scope-free (see [A shape does not depend on who asks](#a-shape-does-not-depend-on-who-asks)), but other walk inputs are still typed through the consumer's scope: a control assigned as `$form['x'] = $control` whose class the builder's own code does not name, `addComponent($control, 'x')`, modifier arguments (`setRequired($flag)`, `setItems($items)`, `setNullable($n)`), a choice control's item keys from a variable, a replicator's own class (`$rep = $form->addDynamic(…)`). Where a consumer's scope binds the same variable name these can differ by who asked first. | Pass literals to modifiers in builders read from other files. |
| `eval()` / `extract()` in a form-building method          | The body can't be analysed and the shape opens.                                                                                                                                                                                                 | Don't use them in a builder.                                              |
| Writing a **known field** of a values crate is **not type-checked** | `$values = $form->getValues(); $values->name = 'x';` is legal on the runtime crate, but the projection is a PHPStan object shape, whose properties are read-only, and the writable wrapper it would need is an `ExtendedPropertyReflection`, which PHPStan reserves (`@api-do-not-implement`). `FormValuesWriteIgnoreExtension` therefore drops `assign.propertyReadOnly` for a field the crate's shape lists — and only that — so a wrong-typed write (`$values->name = 1` on a `string` field) goes unreported and later reads keep the form's type. A field the form has not got is writable (the crate's own dynamic property) and not reported. | Copy the values into your own array or DTO when the written type matters. |
| Reading a divergent field inside a shared helper                | A helper typed `function(Form $f)` is analysed once: the shapes from its call sites are merged into their **union**, so a field present at any site counts as present. This only matters when the helper **reads** a field whose *presence* differs between sites — that read isn't flagged as possibly-absent. Passing a form/container around otherwise (logging it, adding the same container to several forms, bulk-setting inputs nullable) is unaffected, since those don't depend on a per-site-divergent field. | Split the helper along the divergence, or guard the read with `isset()`. |
| `$c['x'] ?? …` on PHPStan 2.3 types its left side as `IComponent` | PHPStan 2.3 prices the `??` from `Type::getOffsetValueType()` too, which never asks the `offsetGet()` dynamic return type extensions, and the value an assignment stores from the coalesce does not go through an expression type resolver answering the offset. `isset()` is restored (see [Existence checks](#existence-checks-whose-answer-is-already-known)); `??` is not. | Read the offset under an `isset()` guard instead of `??`. |
| Anonymous-class controls referenced from another file     | The anonymous-class reference isn't serialisable across files; the slot exists but its control class falls back to a generic ancestor.                                                                                                          | Move it to a named class.                                                 |
| A **container** pulled into a local, or a leaf handle used in an unrecognised way | `$section = $form['section'];` opens the whole form's shape: a container handle can gain fields whatever is called on it, and `getComponent()` on one registers through `createComponent()`. A LEAF handle keeps the shape closed, but only while every use of it is a re-read, an `instanceof` probe or a bare-statement non-registering call chain — a handle passed to a callee, captured in a `use ()`, called under a dynamic name, or a chain whose result is assigned (`$v = $probe->getValue();`) all still open it. | Add to the container in the builder that owns it, and keep a pulled-out control's uses to statement-level calls. |
| A **narrowing modifier** on an already-added control inside a conditional **expression** | `$c && $control->setDisabled()` / `$c ? $control->setRequired() : null` opens the field to `mixed` rather than merging the modified and unmodified branches. (A conditional *add* is handled; only a standalone modifier reached through a short-circuit/ternary loses precision.) | Apply the modifier in a statement-level `if`, where the branch join keeps the field's type. |
| A **container** `add*` in a compound-statement **header** | A container created in a header expression (`foreach ($form->addContainer('rows')->getComponents() as …)`) is registered, but the header pass doesn't resolve its class or compose its children, so it stands as a classless container whose children are **unknown** (open). It used to stand closed and empty, which claimed the container has no children at all and made any child added in that same header read as absent. | Add and populate the container in statements. |
| An **uncaptured** container, or a replicator whose item factory is not an inline closure | A container whose `add*` return is never bound to a plain local variable (chained onto — `$form->addContainer('a')->addText('z');` —, assigned to a property or array dim, or handed to a callee) is **open**: the walk cannot read what was added through the escaped reference. So is the ROW of a replicator whose factory argument is a callable array, a variable or a first-class callable rather than an inline closure. Both used to close **empty**, which claimed no children at all and made a genuinely added child read as absent. The cost of opening is that a genuinely *missing* name reached through one of them is no longer reported either. The one uncaptured form that still closes — and still reports — is the add call that IS the whole statement (`$form->addContainer('a');`), where the reference is dropped on the floor. | Bind the container to a variable and populate it in following statements; pass the item factory as an inline closure. |
| A `createComponentX` that **returns an unreadable builder chain** | `protected function createComponentGrid(): GridControl { return $this->factory->create(); }` declares the component's class but never builds it here, so when the chain's terminal cannot be followed (an interface method, a receiver typed `mixed`, a hop through a method whose body is unreadable) the shape carries the declared class and stays **open**. It used to close **empty**, which claimed the declared component has no children at all - the same false proof the property-fetch return (`return $this->prebuilt;`) has always avoided, in the same method, for the same reason. The same holds when the chain is bound to a **local** first (`$form = $this->factory->create()...; return $form;`): every resolution channel declines, the declared return class is substituted for one the walk could not name, and that substitution is the tell that the origin was never read - so a shape that recorded no child at all opens too. The typical site is a `createComponentX()` returning a control factory's product. | None needed - openness is the honest answer. Return a locally built component if you want its children resolved. |
| An `add*` helper whose **body** proves no single control class | The class of a helper that declares no return type is read off its returns (see [An `add*` helper with no declared return type](#an-add-helper-with-no-declared-return-type)). Returns that disagree, a last statement that is not a return, a return that cannot be resolved scope-free, or a body the parser stripped all leave the slot **present but opaque** — `mixed`, one `orisai.nette.forms.partiallyUnknown`. Presence is unaffected either way: it comes from the `add*` name, so a helper that registers nothing still records a slot and a helper that registers under a name the call site does not state still does not. | Declare the return type. |
| A **nested container** whose receiver form is untypeable at the `add*` site | The concrete subclass of a component is read scope-free from the `add*` method's declared return (`addContainer(): FormContainer`, `addSubmit(): CustomSendButton`, `addDynamic(): CustomRepeaterContainer`) or, for the top form, from its `new` expression. When the receiver form itself can't be typed at that call (reached only through an untyped pass-through), a nested container falls back to the configured default container class instead of the receiver's `addContainer()` return, so a receiver whose container class differs from the default is mislabelled in that one case. | Keep the form variable's type resolvable at the builder site. |
| **Component labels in a handler follow the declared class when the registered class can't be resolved uniquely** | A bare `Form`/`Container`-typed handler param is narrowed to the class every registration proves it is bound on, so the builder's `add*` returns are read on that constructed class rather than the declared one. When the handler is registered from more than one site and those sites construct **different** classes, or a contributing site's registering method/class/constructed form can't be located at all, narrowing declines and the handler keeps rendering labels off the **declared** class (base form, `Nette\Forms\Container`, `SubmitButton`, `Kdyby\Replicator\Container` for a base-typed param). Field sets and open/closed state are unaffected — the coarser labels are supertypes of the runtime classes (sound, never a false claim). | Register the handler from a single, resolvable construction site, or declare the handler param with the concrete form class directly. |
| A **nested** container variable mutated after a branch join | A container bound to a variable inside an `if`/`switch`/loop arm and referenced again after the join opens its inner shape (the later mutation isn't traced). This follows only containers added directly on the tracked form; one bound to a container nested a level deeper keeps its arm-local shape. | Build and populate a container within a single scope. |
| A **by-value captured** variable rebound by the outer function | Inside an absorbed closure body, a value modifier reading an outer variable captured by value (`use ($x)`, or an arrow function's implicit capture) is distrusted when the outer function assigns `$x` more than once, since the capture snapshot can differ from the analysed value — the field degrades (nullable widened, narrowing dropped) rather than claim the stale value. The receiver of a custom `add*` degrades the same way (unknown-typed slot). A single-assigned capture, a by-ref capture, or a parameter keeps full precision. | Capture by reference (`use (&$x)`) — a closure only, arrow functions cannot — or assign the value once. |
| A by-value capture mutated through a **separate by-ref closure** | A value variable assigned once at the outer level but rebound through another closure's `use (&$x)` is still counted single-assigned, so its capture stays trusted even though the by-ref closure may have changed it first — and the field then takes the type implied by the **pre-mutation** value, which can be a **wrong value type** (e.g. rendered `string` when the by-ref write set the flag that makes it `string\|null`). The single-assignment count doesn't see the by-ref closure's write. | Assign the value directly in the builder body. |
| A **by-ref captured container** variable rebound inside the body | A container captured by reference (`use (&$form, &$v)`) and rebound inside the absorbed body (`$v = $form->addContainer('b'); $v->addText('x')`) still attributes the post-rebind adds to the container `$v` named **before** the closure ran, not to the freshly-created one — unlike a by-value `$v` rebind, which is treated as a fresh binding (or opens the shape). | Bind the inner container to a fresh local name, or don't capture the outer container by reference. |
| A helper that **removes** a component does not close the call | What a followed callee contributes is merged in additively, so `$form->removeComponent(…)`, `unset($form['x'])` or a `@form-disabler` called on the parameter has no representation. Rather than close over a shape that would still claim the removed control, such a helper is left unfollowed and the form stays open — including when it also adds. The match is syntactic and over-eager: a same-named variable inside a nested closure counts too. | Remove the component in the builder body, where the walk models it. |
| A form-registering callable stored on an event property whose body cannot be **read** | The store opens the shape only when the callable resolves to a body seen to register a component (see [Callables stored on an event property](#callables-stored-on-an-event-property)). A string callable, one arriving as a parameter or read off a property (`$form->onSuccess[] = $this->handler;`), one produced by a call, and a method named on `parent::` all resolve to nothing, so the store is invisible and the shape stays **closed** — a control such a handler attaches is then proven absent, `*ERROR*` with one `orisai.nette.component.noSuchComponent`. Reading a body is what keeps the ordinary value-processing handler from opening every form in a project, so the two directions are the same decision. | Attach the component in the builder, or name the handler as a closure literal, a local variable holding one, or `[$this, 'method']`. |
| A closure **parameter** shadowing a bound container's variable name | Adds inside `function (FormContainer $c) { $c->addText('x'); }` are attributed to a same-named container bound outside (the Nette handler convention, where the callback receives that same object). When the closure is instead invoked with a *different* container, the attribution over-claims. | Name the parameter differently from outer container variables. |
| A **nested anonymous class** inside a scope-free walk | `$this` inside an anonymous class declared in a builder body is that class's own instance, but the scope-free walks read the body as one scope, so `$this->form->addText('x')` there is attributed to the OUTER `$this->form` — the shape claims a control that was never added to it. The property channel inherits this from the walk it shares: `returnedContainerClass` and `soleTrackedAssign` (which skip `Closure`/`ArrowFunction` bodies, not anonymous-class ones) are exposed the same way, so it is a property of the pattern rather than of this channel. | Name the class, or build the form outside the anonymous class. |
| An **integer runtime index** on a **plain container** (never resolved to `FormReplicatorType`) reports a native, vendor-level false positive | `$c[$i]` is genuinely how an index-named child is read, but a plain container's type doesn't override PHPStan's own offset-existence check, which falls back to the wrapped class's declared `ArrayAccess::offsetSet()` parameter type; that check can decide an int key "does not exist" independently of anything this extension infers. Pre-existing and unrelated to any container shape defect — reproduces on a bare, natively-typed `Nette\Forms\Container` parameter with no Forms-bridge involvement at all. `FormReplicatorType` (a genuine `addDynamic`/`addMultiplier`/tagged replicator) closed this for an **integer** offset — see `hasOffsetValueType()`, which answers `isInteger()->or(parent::hasOffsetValueType())`: Yes for an int, and for anything else exactly what the wrapped class alone would have answered (Maybe for a string matching the stub's declared key type — silent, never reported — since the core check doesn't report a Maybe on a non-array `ArrayAccess` receiver). A **string** offset on a bare replicator leaf (e.g. `$form['rep']['addNode']`, a control added straight onto the replicator holder) now resolves to that control's own type and is classified for existence the same as any other container child (see [Replicators](#replicators)) — closed by a later increment, not by this integer-offset fix. A container populated by, say, `addContainer($i)` inside a hand-written loop never becomes a `FormReplicatorType` at all (dynamic/non-literal names aren't tracked, per the row above), so it stays on the vendor-level fallback regardless of offset type. | Baseline it. Closing it for real needs recognising a manually-built, dynamically-indexed container as replicator-like, which isn't done. |
| A replicator's own child added on a **discarded or fluently-chained** `addDynamic()`/`addMultiplier()` return value | Only a directly-assigned capture of the add call (`$rep = $form->addDynamic(…)`) is tracked for further own-child additions. Chaining straight off the call (`$form->addDynamic('rep', fn)->addSubmit('addNode', …);`), or discarding the return value and reaching the holder later through an offset (`$form['rep']->addSubmit('addNode', …);`), leaves the replicator's own shape **open** rather than closed-and-empty — a closed empty shape would tell the rule a genuinely-added own child does not exist, which is exactly the false positive an earlier draft of this fix produced. Open means the rule degrades (reports nothing) for every name reached through that holder, not just the one actually added — a real typo on such a holder goes uncaught. | Capture the return value in a variable before adding to it. |
| **Offset presence is not answered on a form reached in the SAME expression** | `$this['form']['x'] ?? null` keeps a null arm even for an unconditionally added control, and `isset($this['form']['x'])` stays `bool`. The Maybe does not come from the form: it comes from `$this`'s OWN offset, a `Control`, which phpstan-nette's `Container` stub answers `Maybe` for - and PHPStan asks the outer question of the whole chain. Bind the form first and the shape answers: `$form = $this['form']; $form['x'] ?? null` is non-nullable and reports *always exists*, which is the `{var $form = $control['form']}` every template already writes. TYPE resolution is unaffected in both spellings. | Bind the form to a variable before offsetting it. |
| A value-less control accessed with `??`/`isset()` in a builder answers **Yes** only when the presence axis proves it | `componentTypes` - the sole record of a submit-like control - carries a presence axis (`FormShape::componentTypePresence()`), met by `FormShape::joinBranch()`/`merge()` exactly as the shaped channels are, and read by `ShapePath::hasDefiniteChild()` as its LAST arm so that a name a shaped channel also holds is answered by that channel instead. An unconditionally added `addSubmit('save', …)` therefore drops the null arm from `$form['save'] ?? null`; a conditionally added one (an `if`, a loop body, one arm of a `return`) keeps it. Both ends are pinned by `ComponentTypesOnlyOffset`, including the path (`$form['outer-save']`) and replicator-own-child (`$form['rows-addNode']`) spellings, and the MAYBE cases are the guard against closing this the naive way - answering off the mere EXISTENCE of a `componentTypes` entry flips the conditional cases too and misinforms core's `issetCheck()`. A key with no presence recorded reads as `MAYBE`, the opposite default from `getContainerPresence()`, because a wrong `Yes` has no `|null` redundancy behind it. `FormShapeUnknownAccessRule` deliberately still reads `componentTypes` for EXISTENCE only and ignores the axis - staying silent is the safe direction there. | None. `ConstructorFormShapeResolver` records no `componentTypes` entry for a value-less control at all, so a constructor-built form answers nothing about its submit on either axis - a separate gap, not this one. |
| A component path whose intermediate segment **exists but is not a container** | The shared walk descends containers and replicators; a segment that is a control, or a value-less component known only by class, stops it and everything past that point degrades (reports nothing, resolves to the native stub's `IComponent`). Nette throws `Component with name 'a' is not container and cannot have 'x' component` for a component that really is not a container, but the shape carries no reflection to prove a control class is not itself an `IContainer` — so the walk declines rather than condemn. (A **missing** intermediate segment, by contrast, IS reported on a closed shape, and an **invalid** one — an empty segment from a stray separator — is reported even on an open one; see [Component paths](#component-paths-a-b).) | None — a typo whose first segment happens to name a real control goes uncaught; this is the accepted false-negative direction. |
| A component path reaching **past** a replicator's own child | `$form['rep-addNode-x']` stops at `addNode` (a control, not a container) by the row above. A path whose remainder is neither a decimal row key nor a resolvable own-child path degrades. | None needed — the runtime lookup throws, but proving it needs the own child's class. |
| The **shape** still records an invalid literal name as a real child | The registration is now REPORTED (see [What's checked](#whats-checked)), but the walk itself is unchanged: `$form->addText('a-b')` is still recorded as a slot named `a-b`, a shape no form can actually have, and everything downstream (values, DTO mapping, path resolution) reasons over a field that cannot exist. Since the code also carries a `orisai.nette.forms.invalidComponentName` error at the registration line, the downstream noise is attached to an already-failing build rather than to a silently-wrong one. | Fix the name; the diagnostic points at the exact registration. |
| Only a **constant** invalid name is reported at registration | `ComponentNameRegistrationRule` judges a name the call site states as a single constant string and degrades silently on anything else, so `addText($bad)` or `addText('a-' . $i)` is never reported (nor guessed at). It also needs the `add*` method to return the component it registered, which is what keeps a look-alike such as `Ublaboo\DataGrid\DataGrid::addColumnText($key, $name)` — whose `$name` is a column title — out of the rule; the cost is that a wrapper which registers a component but returns something else (`void`, `$this` on a non-container, a builder object) is not judged either. An `extensionMethod()`-registered `add*` (Kdyby's own `addDynamic`) has no resolvable signature at all and is skipped, as is an offset assignment `$form['a-b'] = …`. On real code the rule rarely fires, so its proof is carried by fixtures. | Use a constant name; wrap registrations in a method that returns the registered component. |
| A declaration under a name the tagging pass does not mark resolves **no name** | Which nodes are component-affecting is decided by a syntactic pass (`ComponentAffectingNodeVisitor::tagsMethodName()`: `add*`, `removeComponent`, offset write/unset) that reads no types and no reflection — deliberately, because the node ids it mints are the walk's cache key and an id that moved with a type would let one consumer poison another's entry. A container method named otherwise therefore has no tagged node for its `@form-adds` to be resolved against, however valid the tag is. What the tag still does there is stop the shape CLOSING: `$form->attachThing('ghost')` opens the shape with `declared_add_unread` rather than proving `ghost` absent. | Name an annotated helper `add*`; then the name and class both resolve. |
| An **unannotated** registrar returning no component opens the whole form | Step 3 of [Whether a call registers a component at all](#whether-a-call-registers-a-component-at-all) records the component but has no value type and no control class to give it, and a field of unknown type opens the shape the same way an `add*` helper with no declared return type does. So one such call costs the whole form its absence reporting: every other `$form['typo']` degrades to *may not exist*. | Annotate it — `orisai.nette.forms.unannotatedRegistrar` already asks — or return the control. |
| A registration the body detector does not recognise, in a method returning no component, reads as **no registration** | The body is read syntactically: `$this[$name] = …`, `$this->addComponent(…, $name)` and an `add*` call on `$this`, with closure interiors excluded. A method declared `: void` that registers through a property write, a helper of its own or `setParent()` reads as registering nothing, so the shape stays **closed** and the component is proven absent — the same accepted cost the vendor-convention read carries, now reachable inside the analysed paths too. | Annotate it with `@form-adds`, which beats every body read. |
| A `getComponent()` read the state cannot prove inert **opens** the form | The descent is refused only where the vendor body's own two conditions prove nothing is attached: the child is already there, or the receiver declares no `createComponent<Ucname>` for it. A read under a name the call does not spell literally, on a class reflection cannot resolve, or of a child a factory really could create is followed instead, and `Container::getComponent()`'s body registers under a parameter name — so the shape opens and the whole form stops reporting absence. That is the honest answer for a read that may create, but it is coarse: nothing records WHICH child was created. | Read with a literal name; a name Nette can have no factory for (already capitalised) is proven inert outright. |
| A build method called on the tracked form that only **delegates** is not followed | The descent is gated on the callee's own body registering a component on `$this`, so `$form->build();` where `build()` does nothing but call `$this->fillContact()` folds in nothing and the shape stays closed — the controls the inner hop registers are reported absent. The gate is deliberately not transitive: `$this`-rooted reachability drags in vendor readers (`Container::getComponent()` registers through `createComponent()`) whose walk would open the shape at every call site. Inside a descent the same rule applies again, so only the ENTRY hop is affected. | Register in the method the caller names, or pass the form as an argument. |
| A `@form-adds` tag is **not checked against the body** | Validation judges the tag against the signature (the parameter exists, the class exists, is an `IComponent` and does not contradict the declared return) and stops there — nothing verifies that the method really registers that class, or registers anything. An annotation is taken as a declaration, exactly like a declared return type, so a tag that lies produces a confidently wrong shape rather than a diagnostic. | Keep the tag next to the registration it describes. |
| A **non-constant** name argument at an annotated call site | `$form->addThing($dynamic)` degrades the same way every other dynamic name does: the shape **opens** rather than guessing a key. The same applies when the named parameter cannot be matched to an argument at all — a call that spreads an array (`$form->addThing(...$args)`), or a position filled only because the positional arguments ran out. | Pass a constant string name. |
| An **undetected** registration in a package still closes | Outside the analysed paths the walk keeps its argument-0 naming convention unless the declaration's body **refutes** it, and the body is read syntactically: only `$this[$name] = …`, `$this->addComponent(…, $name)` and an `add*` call on `$this` count. A package that registers through a property write, a helper of its own, a `setParent()` or anything else is not detected, so the convention stands and the shape stays **closed** — the component argument 0 names is recorded and the one really registered is proven absent. The pre-gate is coarser still: a method reached through a class whose own file is inside the analysed paths is never body-read, so a **vendor trait composed into a project class** keeps the convention too. | Annotate the package method with `@form-adds` (a stub of it, if you do not own it). |
| The nag rule does not reach a **trait nobody uses**, nor a package declaration | A trait body is analysed only in the context of a class using it, so a shared registrar trait with no users is never seen. And the rule deliberately reports nothing outside the analysed paths, where a missing tag is answered by the shape opening instead. | None needed. |
| A `@form-adds` on a **trait** resolves its declared-return contract against the **using class** | Omitting the class operand makes the tag read the declared return type, and for a trait method PHPStan attributes the declaring class to whichever class uses it. A trait method declared `addContainer($name): FormContainer` therefore looks like a fluent adder returning the receiver — and so like a tag with no class at all, reported as `orisai.nette.forms.missingControlClass` — in exactly the one using class that IS `FormContainer`. | Spell the class out on a trait's tag: `@form-adds $name Acme\Form\FormContainer`. |
| A chained modifier after a **repeated** `@form-adds` call | `$form->addPair('a', 'b')->setRequired()` applies the chain to the control the call **returns**, which is at most one of the registered components, so the chain is folded into the first occurrence only and the further ones are recorded unmodified. Folding it into all of them would state a modifier that never ran. | Apply modifiers to the individual components. |
