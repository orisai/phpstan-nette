# Forms

The shape of every form — its children, their classes and values — is inferred wherever the form is reachable: the
`createComponent*()` building it, a handler, a presenter nesting it, a helper, a template. Back to the
[guide](README.md).

## What is typed

- `$form['email']`, `getComponent('email')`, paths such as `$form['address-city']` – the control's class
- `getValues()`, `$form->values`, `getUntrustedValues()`, `getValue()` – typed values; disabled and omitted controls
  and buttons are handled. A control no shape knows (a processor iterating `getControls()`) reads what its class may
  hold (`TextInput` any scalar or `Stringable`, `Checkbox` `bool`, …), without `null` and `''` under `isFilled()`
- `onSuccess` and the other callbacks – the form and `$values` parameters; in an `onClick` handler a parameter typed
  as the form and `$button->getForm()` are the form the button was added to
- validation – `setRequired()` and rules narrow values in `onSuccess` and after `isValid()`/`isSuccess()`; an
  `:integer`/`:float` rule (and `addInteger()`/`addFloat()`) converts the value only there, elsewhere it may still be
  the submitted `string`. Calling `$form->validate()` or `$form->fireEvents()` narrows nothing: check `isValid()`
- choice controls – the items narrow the value to their keys, as PHP keys an array (`'5'` is `5`); a key `''` passes
  `setRequired()` in Nette, so it stays in the type: use `setPrompt()` for "nothing chosen". `Form::Enum` (nette/forms
  3.3) narrows to the enum's backing values; date controls – `setFormat()` selects the value type
- uploads – once submitted `FileUpload` and `list<FileUpload>`; before, nette/forms 3.1 gives `null`, 3.2+ an empty
  `FileUpload` (also for a multi-upload) or `null` with `setNullable()`
- containers, replicators (kdyby/forms-replicator and its `setFactory()`), wizards; `setMappedType(Dto::class)` and
  `getValues(Dto::class)` (also `getUntrustedValues()` on 3.2+); `addProtection()` – the `_token_` control
- a local holding a container, control or replicator (`$c = $form->addContainer('a')`) is the same object as
  `$form['a']`: what is added through it, an alias or a helper it is handed is seen by every later read
- fields another class adds to a built component (`$control['form']->addText('extra')`,
  `$this['form']->addHidden('x')` in a signal) – optional keys of the values (`extra?: string`)
- a builder in a base class calling a hook on `$this` (`$this->buildFields($form)`) – each subclass sees what its own
  override adds; on the base class an abstract hook keeps the shape open
- `getRenderer()` and `$form->renderer` – the renderer `setRenderer()` set (`$form->getRenderer()->renderPair($form['x'])`
  passes), a union with `DefaultFormRenderer` where it is set on some paths only, `DefaultFormRenderer` where it is
  never set; the `FormRenderer` interface where code the analysis does not read may set it

## Closed shapes

The components the analysis sees added are all a form has, so a name it does not know is reported although Nette only
throws at runtime. A read with a computed name is not narrowed to the known children, as another package may have
added it:

```php
$form['email'];                    // TextInput
$form[$name];                      // Nette\ComponentModel\IComponent, narrow it with instanceof
$form->getComponent($name, false); // Nette\ComponentModel\IComponent|null
$values[$name];                    // mixed, also on an ArrayHash
```

- A shape the analysis cannot close (names from data, a dynamic method name) makes a literal read possibly missing;
  check it with `isset()` or `getComponent('x', false)` first.
- A `foreach` over an array literal of up to eight items whose body neither leaves the loop nor writes the loop
  variables adds each name for certain; any other loop adds its names on some paths only.
- An add that certainly ran before a read in the read's own code proves the name, on an open shape too: a statement of
  its own, every arm of an `if` with an `else`, a private or final method certainly adding the name to the container
  it is handed.
- Writing a child (`$form['phone'] = $control`) and `unset($form['x'])` are never reported.
- Reads of a form through `$this['form']`, a factory's handler or `{input x}` are judged against what may add to that
  form, as for [components](components.md#what-may-add-a-child): a name nothing may add is certain, otherwise possible
  with the adding code named in the tip; the values then may hold any further key.
- A replicator that creates a row when it is read (its class overrides `createComponent()`, as Kdyby's does) holds any
  row read by a literal name (`$form['rows'][0]`, `$form['rows-0-name']`); fields below are checked on the row.
  `isset()`, `empty()` and `??` create the row too: to know which rows exist, iterate them (`getContainers()`). On any
  other replicator such a row may not exist, for a form tag (`{input rows-0-name}`) too: check it with `isset()` or iterate
  the rows. A name the replicator does not hold is a row; rows are keyed `int|string`. A row is of the class the row factory declares for its parameter, the `callable(X)`
  type of the parameter the factory is passed to, the class written to the replicator's `$containerClass` or declared
  for it (`class-string<X>`), or its `createContainer()` declares; otherwise `Nette\Forms\Container`. A replicator
  whose row factory cannot be resolved has open rows of that class.
- A `clone` of a form is another object: names added through either do not reach the other.

## Findings

| What is reported | Identifier | Notes |
|---|---|---|
| Component that does not exist | `orisai.nette.component.noSuchComponent` | only on a fully known shape; where judged at the end of the run, the read is `IComponent` and PHPStan's error on the same line follows from this one |
| Component that may not exist: open shape, added on some paths only, or a row read by a literal name of a replicator that does not create it | `orisai.nette.component.possiblyNoSuchComponent` | the tip says why; guarded by `isset()`, a checked `getComponent('x', false)`, an early return, `??`, a `try` catching `Nette\InvalidArgumentException` or a supertype; a condition repeating the add's is no guard; a check of a container covers the children every container of the name has; only the first read on a path is reported |
| Value of an unknown type | `orisai.nette.forms.partiallyUnknown` | the tip says why |
| Path with an empty segment (`$form['a--b']`) | `orisai.nette.component.shapeInvalidComponentName` | Nette throws |
| Invalid name (`addText('first-name')`) | `orisai.nette.forms.invalidComponentName` | Nette throws |
| `isset()`, `empty()`, `offsetExists()` or `??` on a component that always or never exists | `orisai.nette.component.constantExistenceCheck` | drop the check or its dead branch; silent where the component may exist or code of the file may remove it before; a row its replicator creates when read always exists |
| Incompatible value written by `setValue()`, `setDefaults()`, `setValues()`, … | `orisai.nette.forms.writeType`, `orisai.nette.forms.possiblyWriteType` | Nette throws; also a choice key without an item, or that no key of the control's `@orisai-nette-form-choice` can be |
| Items whose keys the control's `@orisai-nette-form-choice` does not take, given to `setItems()` or the constructor | `orisai.nette.forms.choiceItemType`, `orisai.nette.forms.possiblyChoiceItemType` | change the items, or declare their keys in the tag |
| Values of unknown structure written by `setDefaults()`/`setValues()` | `orisai.nette.forms.writeUnknownValues` | the tip shows the shape |
| Written key naming no control | `orisai.nette.forms.writeUnknownKey` | Nette ignores it; fully known shapes only |
| Written value a text control or a button reads back wider than its read type | `orisai.nette.forms.writeWiderThanRead`, `orisai.nette.forms.possiblyWriteWiderThanRead` | an `int` default of `addText()`: write a string |
| `setValue()` on an upload control | `orisai.nette.forms.writeNoEffect` | |
| A clone of a form, a container or a replicator | `orisai.nette.forms.cloneNotSupported`, `orisai.nette.forms.possiblyCloneNotSupported` | nette/forms throws `NotImplementedException`; certain where a form is provably attached at the clone (also a value of a final class whose constructor attaches one, in a project a class nothing extends), possible where analysed code may remove it; not inside a `try` catching it |
| `getControlPart()`/`getLabelPart()` with a key the choice control lacks | `orisai.nette.forms.unknownChoiceItem` | nette/forms 3.3 throws |
| Values not mappable to the mapped type | `orisai.nette.forms.mappedTypeWrite` | missing property, unset required member, type mismatch |
| Mapping unconverted values outside a validated context | `orisai.nette.forms.possiblyMappedTypeWrite` | `TypeError`; take the array or `ArrayHash` values. Also rows mapped by `setMappedType()` on some paths only |
| Mapped value the PHPDoc type of the property or parameter forbids | `orisai.nette.forms.mappedTypePhpDocWrite` | Nette checks only the native type |
| A field read where it is or may be missing from the values | `orisai.nette.forms.missingValue`, `orisai.nette.forms.possiblyMissingValue` | guarded by `isset()`, `??`, `isSubmittedBy()`; a guard of the control removes only "the control may not exist" |
| `getValues()` in a rule callback | `orisai.nette.forms.getValuesDuringValidation` | throws; use `getUntrustedValues()` |
| `getValues()` in `onError`, or in a handler also registered there | `orisai.nette.forms.getValuesInvalidForm`, `orisai.nette.forms.possiblyGetValuesInvalidForm` | warns on an invalid form; `onValidate` is the possible variant |
| `createComponent*()` returning `Nette\Forms\Form` instead of a UI form | `orisai.nette.forms.createComponentNonUiForm` | signals and submission are lost |
| Generic `add*` helper without `@orisai-nette-form-adds` | `orisai.nette.forms.unannotatedRegistrar` | `forms.reportUnannotatedRegistrars` |
| `@orisai-nette-form-adds` outside a `Nette\Forms\Container` subclass or an interface | `orisai.nette.forms.outsideContainer` | |
| `@orisai-nette-form-adds` on a static method | `orisai.nette.forms.staticMethod` | |
| A tag of an override or a subclass incompatible with the tag of what it overrides or extends | `orisai.nette.forms.incompatibleTagOverride` | a caller holding the parent relies on the parent's tag |
| An override or a subclass without the tag inheriting tags that disagree | `orisai.nette.forms.conflictingInheritedTags` | declare one compatible with each |
| `@orisai-nette-form-read-type` of a choice control that differs from what its choice tags read | `orisai.nette.forms.choiceTypeContradiction` | declare the keys in `@orisai-nette-form-choice` |
| A tag that does not parse; a key of `read-by-arg` that is no string constant or stands twice; an unknown class in a type; a read, write, `choice-open` or key type, or a bound (`of`), that is missing, does not parse or names an unknown class; a type outside its bound | `orisai.nette.forms.malformed` | |
| A tag where nothing reads it: on a class that is no control or container, a trait, a property, a function, a statement; `choice-open` without a `choice`, `wizard` without a first step | `orisai.nette.forms.misplacedTag` | write it where the [table](#annotations) says |
| A tag twice in one docblock but `adds` | `orisai.nette.forms.duplicateTag` | only the first is in effect |
| A tag of an unknown name (`@orisai-nette-form-modifer`) | `orisai.nette.unknownTag` | reported in every file |
| `@orisai-nette-form-adds` naming no parameter / a parameter twice, `replicator` an argument the method lacks | `orisai.nette.forms.unknownParameter`, `orisai.nette.forms.duplicateParameter` | |
| `@orisai-nette-form-adds` class that does not exist / is no component, `replicator` class that does not / is no `Nette\Forms\Container` | `orisai.nette.forms.unknownControlClass`, `orisai.nette.forms.invalidControlClass` | write it fully qualified |
| `@orisai-nette-form-adds` or `replicator` without a class and a usable return type / `adds` contradicting it | `orisai.nette.forms.missingControlClass`, `orisai.nette.forms.returnTypeContradiction` | |
| Debugging output | `orisai.nette.forms.componentShapeDump`, `orisai.nette.forms.componentShapeAssert`, `orisai.nette.forms.formValuesDump`, `orisai.nette.forms.formValuesAssert` | [debugging](#debugging) |

## Annotations

Where code alone is not enough, add an `@orisai-nette-form-*` tag to your control, container or helper; for a class you
do not own, to a [stub](https://phpstan.org/user-guide/stub-files) of it or a [catalog](#catalogs). Class names in tags
are fully qualified (`use` statements do not apply). A tag opens a line of the docblock; within a sentence it is a
mention. Every tag is checked where it is written, in a stub file too.

| Tag | On | Means |
|---|---|---|
| `@orisai-nette-form-read-type <type> [of <bound>]`, `@orisai-nette-form-write-type <type> [of <bound>]` | control class | the value it reads, the value `setValue()` accepts; a subclass may specialise it within the bound |
| `@orisai-nette-form-modifier nullable\|required` | control method | makes the value nullable or required, like `setNullable()` |
| `@orisai-nette-form-read-by-arg <key>=<type>; *=<type>` | control method | the argument selects the read type; a key may be a class constant, `*` the fallback |
| `@orisai-nette-form-rule-cast <rule> <readType> <writeSpec>` | catalog method | the cast a validation rule applies, as `Form::Integer` makes an `int` |
| `@orisai-nette-form-choice single\|multi <keyType>`, `@orisai-nette-form-choice-open <extraType> [of <bound>]` | control class | a choice control and its keys, which are also its read type; the items given narrow them, `-open` adds a type for free input |
| `@orisai-nette-form-replicator <factoryArgument> [ContainerClass]` | container class, `add*` method | a replicator; the 0-based position of the row factory in the `add*` method; the method's body is not followed |
| `@orisai-nette-form-disabler` | container method | disables every control: they are omitted from `getValues()` |
| `@orisai-nette-form-adds $name [ControlClass]` | method of a `Nette\Forms\Container` subclass or an interface | a generic `add*` helper registering a component under the parameter; repeatable; without a class the return type |
| `@orisai-nette-form-wizard [stepPrefix]` | wizard class | `createStep1()`, … are steps; `getValues()` is keyed by step number |
| `@orisai-nette-form-write-spec <spec>` | built-in catalog | the accepted-value spec of a Nette factory method; use `@orisai-nette-form-write-type` for your own control |

```php
/** @orisai-nette-form-adds $name */
public function addPhone(string $name): TextInput
{
	return $this->addText($name)->addRule(Form::Pattern, null, '\+?[0-9 ]+');
}
```

An unannotated helper of your paths registering a component under a parameter is reported
(`orisai.nette.forms.unannotatedRegistrar`): its body stops being read once the class moves into a package. A tag is
checked against the signature, not the body, and a modifier the body calls (`setNullable()`) is not reflected.
A method tag (`adds`, `replicator`, `modifier`, `read-by-arg`, `disabler`) may stand on an interface or abstract method.
An override without the tag of its own inherits the tag of the method it overrides, its parameters matched by position;
an inherited `adds` that does not fit the override (its class against the override's return type) is reported at the
override. An override's own tag is in effect, and must keep every caller of the overridden method right
(`orisai.nette.forms.incompatibleTagOverride`):

| Tag | An override's own tag |
|---|---|
| `adds` | registers under the same parameters, each component of the class or a subclass |
| `replicator` | keeps the factory argument, registers the class or a subclass |
| `modifier` | may make `required` what the overridden method makes `nullable`, not the other way |
| `read-by-arg` | reads for every argument a type within the overridden method's, its `*` included |

An override's tag, its own or one it inherits, is also checked against an overridden method that has none: a `modifier nullable`, a
`disabler`, a `read-by-arg` type outside the control's read type or a `replicator` class outside the overridden
method's return type is reported. Declare the tag on the overridden method, upstream or in a stub file. A method the
analysis knows by its name (`setRequired()`, `setNullable()`, a catalog's methods) is not judged so.

A class tag (`read-type`, `write-type`, `choice`, `choice-open`, `replicator`, `wizard`) is inherited from the parent
class and the interfaces; a subclass's own tag is in effect and must fit the parent's:

| Tag | A subclass's own tag |
|---|---|
| `read-type` | reads a type within the parent's, or within its bound |
| `write-type` | accepts the parent's type or more, or a type within its bound, a narrower one with a `read-type` of its own |
| `choice` | keeps `single` or `multi`, takes keys within the parent's |
| `choice-open` | reads free input within the parent's type, or within its bound |
| `replicator` | keeps the factory argument, names the class or a subclass |
| `wizard` | keeps the step prefix |

A type alone is fixed for every subclass, which may only read less or accept more. `of <bound>` lets a subclass choose
another type within the bound; write `of mixed` on a control meant to hold anything. A subclass's own bound lies within
its parent's, and a class without the tag hands on its parent's type and bound.

```php
/**
 * @orisai-nette-form-read-type string of mixed
 * @orisai-nette-form-write-type string of mixed
 */
class ValueInput extends BaseControl // made to be specialised
{
}

/**
 * @orisai-nette-form-read-type int
 * @orisai-nette-form-write-type int
 */
class NumberInput extends ValueInput // right, and fixed from here on
{
}

/** @orisai-nette-form-write-type float */
final class PriceInput extends NumberInput // reported: a caller holding NumberInput writes int
{
}
```

`TextInput` reads `string of mixed` and declares no write type, so a subclass may hold any type:

```php
/** @orisai-nette-form-read-type int */
final class IntInput extends TextInput // right: TextInput reads string of mixed
{
}

/** @orisai-nette-form-read-type int */
final class IntCheckbox extends Checkbox // reported: Checkbox reads bool, without a bound
{
}
```

The keys of a choice control are declared by `choice`; a `read-type` is not needed:

```php
/** @orisai-nette-form-choice single 'cz'|'pl'|'sk' */
final class CountrySelect extends SelectBox // reads 'cz'|'pl'|'sk'|null
{
}
```

The built-in controls: `TextInput`, `TextArea` and `HiddenField` are specialisable to any type, the choice controls
(`SelectBox`, `RadioList`, `MultiSelectBox`, `CheckboxList`) to keys within `int|string`; `Checkbox`,
`UploadControl`, `Button` and `DateTimeControl` have no bound.

## Catalogs

A catalog describes third-party controls and methods by method name: an interface, never implemented, whose method
tags are read.

```neon
parameters:
	orisai:
		nette:
			forms:
				catalogs:
					- App\PHPStan\FormsCatalog
```

```php
interface FormsCatalog
{

	/** @orisai-nette-form-replicator 1 Vendor\Forms\Multiplier */
	public function addMultiplier(): void;

	/** @orisai-nette-form-read-by-arg Vendor\Forms\DateInput::FormatObject=DateTimeImmutable; *=string */
	public function setValueFormat(): void;

}
```

- The built-in catalogs of nette/forms and kdyby/forms-replicator load first; declaring a method they declare,
  extending one included, is a configuration error.
- `@orisai-nette-form-read-type` and `@orisai-nette-form-write-spec` entries apply only to methods
  `Nette\Forms\Container` declares; use catalogs for `@orisai-nette-form-rule-cast`, `@orisai-nette-form-read-by-arg`
  and `@orisai-nette-form-replicator`, and put `@orisai-nette-form-read-type` on the control class.

## Debugging

```php
use function OriPhpstan\Nette\Forms\Testing\assertFormValues;
use function OriPhpstan\Nette\Forms\Testing\dumpComponent;
use function OriPhpstan\Nette\Forms\Testing\dumpFormValues;

dumpComponent($form);   // App\Forms\SignForm{email: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>}
dumpFormValues($form);  // Nette\Utils\ArrayHash{name: string, address: Nette\Utils\ArrayHash{city: string, zip: string}}
assertFormValues($form, 'Nette\Utils\ArrayHash{name: string}');
```

- `dumpComponent($component, ?int $depth = null, bool $formValues = true)` shows each control's write and read type;
  an open shape ends with a `...` member, a spent trace budget with `...<IComponent> (the trace spent its budget)`.
- `assertComponent($component, string $expected, ?int $depth = null, bool $formValues = true)` and
  `assertFormValues($component, string $expected)` report only a mismatch: use them in tests of your controls.

## Limitations

- In a library a non-final class is read as written
  ([what a subclass elsewhere may break](internals/principles.md#where-an-open-project-is-read-as-written)).
- `add*` methods registered through `extensionMethod()` get no shape: add a real method.
- A name that is not a constant string opens the shape.
- A helper receiving the form (`$this->process($form)`) is judged only where it is handed a read of the component
  itself (`$this->process($this['form'])`); a helper typed `function (Form $form)` is analysed once for all callers.
- A form overriding `createComponent()` may create any name: a `getComponent()` read opens its shape.
- A container pulled into a variable and passed around opens the whole form's shape.
- The key type of items is trusted: with `array<string, string>` the value is `string`, though PHP turns a decimal
  string key into an `int`. Declare such items `array<int, string>` or `array<int|string, string>`.
- Items set outside the builder (`$this['form']['x']->setItems()` in an action) join the builder's; through a
  parameter, a loop over the rows of a replicator or another object they are not seen.
- A default written outside the builder (`setDefaults($row)` in an action) is checked but does not widen the read type.
- What another class does to a form of your component is not read, the component's `scope` tags [stand for
  it](components.md#what-the-analysis-assumes). Where it is read (the component is generic,
  `component.scopes.traceOutside`), a field another class adds is always optional, and through a component typed by
  its base class it is one of every subclass the component may be of; an addition through a local copy, a getter, a
  helper, a closure or an unknown receiver opens the shape.
- A hook is followed only as a method call on `$this`; `static::` and `parent::` calls open the shape.
- A form read in another file keeps the builder's names, but a modifier argument held in a variable
  (`setRequired($flag)`) is typed in the reading file's scope.
- Writing a field of typed values (`$values->name = 1`) is not checked.
- `$button->getForm()` is typed only in an `onClick` handler registered in the same method or in a `createComponent*()`
  of the same class, with the button as its first, `SubmitButton`-typed parameter.
- A handler's parameter is read as the object the handler's own class appends it to; a subclass appending the same
  method elsewhere is not read.
- One trace of a form enters at most 4,096 method and closure bodies; past that the form is open. A vendor component
  with much code behind its form (a data grid) can reach it: [model it](README.md#models-of-vendor-and-custom-code).
- A control written with more than eight different values reads back as any value it accepts.
