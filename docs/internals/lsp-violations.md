Maintainer documentation; the user-facing guide is ../README.md.

# Open-project LSP violations

The owner's principle of 2026-12-13 ([design-rulings.md](design-rulings.md#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13)):
the long-term goal is to be compliant with the Liskov substitution principle, but until the interface question is
settled (how a component declares its structure, what a subclass may add, change or remove, what is private to it,
though Nette's component model is technically public), an open project's answer that is not compliant is documented
here rather than fixed.

An open project is PHPStan's default `projectType: open` (a library, or an application that did not set `closed`). An
entry is a place where the open-project answer for a class either

- **assumes** something a subclass in someone else's code could legally break (marked *assumes*): the answer is more
  precise than the declarations prove, so a finding or a type may be wrong for an object of such a subclass;
- **reads a subclass's evidence for the parent** (marked *evidence*): a scanned subclass changes what the parent is read
  as, so the answer depends on which subclasses the library happens to contain;
- or is **strict where a subclass may legally make the code work** (marked *strict*): the parent is read as what it
  declares and a finding names what only a subclass could provide. These follow the owner's R4 of 2026-12-08 ("a parent
  reads only what it defines") and are listed because the user sees a finding a substitution would not trigger.

A closed project has none of these: the scanned set is all there is (consequence (b)). Each entry gives what is
assumed, a legal subclass breaking it (5 lines), what the user sees, and the interface or annotation that would let
the analysis do it properly. "Sites" name the code and the fixtures pinning the behaviour.

## Component tree

### C1. A first-party helper of a non-final class is followed as written (*assumes*)

- **Assumed**: a subclass does not override a helper the class's own code calls (N2, N11 of
  [closed-project-audit.md](closed-project-audit.md); the practical assumption of 2026-12-07).
- **Breaking subclass**:
  ```php
  class Grid extends Control {
      public function __construct() { $this->build(); }
      protected function build(): void { $this->addComponent(new Paginator(), 'paginator'); }
  }
  class OrderGrid extends Grid { protected function build(): void {} }
  ```
- **User sees**: `$this['paginator']` in `Grid` (and `{control paginator}` in its template) is certain to exist, no
  finding; on an `OrderGrid` it throws. An existence check `isset($this['paginator'])` is reported always true.
- **Needed**: a declaration of the component structure the subclass contract keeps (a class-level
  `@phpstan-nette-component paginator: Paginator`, or `final`/`private` on the helper, which the analysis already
  reads as not overridable).
- Sites: `HierarchyOverrides::mayOverride()` (open answer without a scanned override), the forms, tree and Latte traces'
  `mayOverride()`; `tests/Unit/Component/SubclassRows/` (row 1).

### C2. The lazy read on `$this` runs the class's own factory (*assumes*)

- **Assumed**: `$this['x']` creates what the class's `createComponentX()` returns; a subclass does not override the
  factory with another class or shape (the trace follows the lexical factory, N11).
- **Breaking subclass**:
  ```php
  class Shop extends Control {
      protected function createComponentCart(): Control { return new Cart(); }
      public function handleAdd(): void { $this['cart']->addItem(); }   // Cart::addItem()
  }
  class KioskShop extends Shop { protected function createComponentCart(): Control { return new MiniCart(); } }
  ```
- **User sees**: `$this['cart']` is `Cart` (the body's class, narrower than the declared `Control`), so
  `->addItem()` passes; `KioskShop`'s `MiniCart` may lack it. The same holds for every child read below `cart`.
- **Needed**: the factory's declared return type as the contract (it is, where the class is abstract or the factory
  abstract, C6); for a concrete factory, a way to mark it overridable or not (`final` already works).
- Sites: `TracedComponentChildren`, `ComponentReadTypeResolver`; the forms side is F2.

### C3. `static::CONST` and `static::class` name the class itself (*assumes*)

- **Assumed**: late static binding resolves to the class whose code is read (N12), unless a scanned subclass
  redeclares the constant.
- **Breaking subclass**:
  ```php
  class Panel extends Control {
      public const SLOT = 'body';
      public function __construct() { $this->addComponent(new Box(), static::SLOT); }
  }
  class SidePanel extends Panel { public const SLOT = 'side'; }
  ```
- **User sees**: `$this['body']` in `Panel` exists certainly; on a `SidePanel` the child is `side`.
- **Needed**: `final` constants (PHP 8.1) are already exact; for others, the same structure declaration as C1.
- Sites: `HierarchyOverrides::lateStatic()`.

### C4. `$this->m($form)` counts as a certain add (*assumes*)

- **Assumed**: a helper the read point sees adding to the argument is not overridden (N3).
- **Breaking subclass**:
  ```php
  class PersonaControl extends Control {
      protected function createComponentForm(): Form { $f = new Form(); $this->addFields($f); $f['email']; return $f; }
      protected function addFields(Form $f): void { $f->addText('email'); }
  }
  class AnonPersonaControl extends PersonaControl { protected function addFields(Form $f): void {} }
  ```
- **User sees**: the read of `email` after the call is certain, no finding.
- **Needed**: as C1.
- Sites: `ReadPoint::finality()`.

### C5. A removal by code the analysis does not read is ignored (*assumes*)

- **Assumed**: no subclass elsewhere removes a component the class defines (R4 of 2026-12-08: "package A should provide
  a method to remove its component").
- **Breaking subclass**:
  ```php
  class Layout extends Control {
      public function __construct() { $this->addComponent(new Menu(), 'menu'); }
      public function render(): void { $this['menu']->render(); }
  }
  class BareLayout extends Layout { public function __construct() { parent::__construct(); $this->removeComponent($this['menu']); } }
  ```
- **User sees**: `$this['menu']` in `Layout::render()` exists certainly, no finding; on a `BareLayout` it throws. A
  scanned `BareLayout` would make it possibly missing (row 2, C7); one elsewhere does not.
- **Needed**: a declaration of what a subclass may remove (the owner's "Friend" concept: removals only through the
  package's own method).
- Sites: `HierarchyOverrides::strict()`, `tests/Unit/Component/SubclassRows{Open,Closed}ExistenceTest.php` (row 2 only
  for a scanned subclass).

### C6. A read of a concrete class certainly misses a name only a subclass could define (*strict*)

- **Assumed**: nothing; the read is strict (rows 3 and 4 of 2026-12-08, R2: certain for a concrete class).
- **Subclass making it work**:
  ```php
  class Page extends Control {
      public function render(): void { $this['sidebar']->render(); }      // template method pattern
  }
  class BlogPage extends Page {
      protected function createComponentSidebar(): Sidebar { return new Sidebar(); }
  }
  ```
- **User sees**: `orisai.nette.component.noSuchComponent` "Component 'sidebar' does not exist on Page.", also where
  `BlogPage` is scanned (an add in a subclass's own body likewise). On a `BlogPage` the read works.
- **Needed**: an abstract factory (`abstract protected function createComponentSidebar(): Sidebar;`, already read as
  existing, row 6) or a structure declaration; the finding's tip already suggests typing the value as the subclass.
- Sites: `ChildExistence::openness()`, `ComponentAdds::strict()`; rows 3 and 4 of `SubclassRowsOpenExistenceTest`.

### C7. A scanned subclass may take a name away from its parent (*evidence*)

- **Assumed**: the scanned subclasses are evidence of what the parent's objects may be (R1 of 2026-12-08); row 2 reads
  a name the parent defines as possibly missing where a scanned subclass overrides the factory or helper without it.
- **Example**:
  ```php
  class Wizard extends Control {
      public function __construct() { $this->addComponent(new Step(), 'intro'); }
  }
  class QuickWizard extends Wizard { public function __construct() {} }  // scanned in the same library
  // in Wizard: $this['intro'] is "may not exist", naming QuickWizard
  ```
- **User sees**: the parent's read weakened by a subclass the parent's author may not consider part of its contract;
  removing `QuickWizard` from the library turns the read certain again. The evidence only weakens an answer (sound),
  never narrows it.
- **Needed**: the same structure declaration as C1: what the parent declares a subclass keeps.
- Sites: `TracedComponentChildren` (`strictlyJoined()`, a presence `HAPPENS` becomes `MAYBE`), `FormShape::restrictedTo()`.

### C8. A child read of an abstract class or an interface may not exist (*strict*, compliant)

Listed for contrast: R2's answer ("may not exist" on an abstract class even where a scanned subclass declares the
factory, `possiblyNoSuchComponent` with "type the value as the subclass declaring it") is what the declaration proves.
The open-project tip names the scanned subclasses declaring the factory (evidence in the tip only, not in the answer).

## Forms

### F1. A form hook of a non-final class is followed as written (*assumes*)

- **Assumed**: as C1, for the forms trace (N9, N11): a non-final, non-abstract class's builder and the helpers it calls
  are traced exactly.
- **Breaking subclass**:
  ```php
  class SignUpControl extends Control {
      protected function createComponentForm(): Form { $f = new Form(); $this->addTerms($f); return $f; }
      protected function addTerms(Form $f): void { $f->addCheckbox('terms')->setRequired(); }
  }
  class InviteSignUpControl extends SignUpControl { protected function addTerms(Form $f): void {} }
  ```
- **User sees**: `$form['terms']` and `$values->terms` certain in the handler and in `{input terms}`; on the invite
  control the field is missing (an exception, an undefined values key).
- **Needed**: as C1; a `@form-adds`-style tag on the hook saying what every override must add would make it a contract.
- Sites: `TracedFormShapes::compute()`/`computeFactoryMethod()` (strict join of scanned subclasses only),
  `MAbstractHookOverrideFollowed`.

### F2. A factory of a non-final class is typed by its body (*assumes*)

- **Assumed**: the body's returned classes narrow the declared return type (design-rulings.md "A factory declaring
  classes beside its forms": "In an open project a class that is not final is read as written (R1)").
- **Breaking subclass**:
  ```php
  class SearchControl extends Control {
      /** @return UiForm|TextInput */
      protected function createComponentQuery(): IComponent { return new UiForm(); }
  }
  class InlineSearchControl extends SearchControl { protected function createComponentQuery(): IComponent { return new TextInput(); } }
  ```
- **User sees**: `$this['query']` is `UiForm{}`: form-only calls pass and PHPStan reports the declared `TextInput` as
  never returned; on the inline control the read is a `TextInput`. No certain finding rests on the narrowing alone (the
  clone proof and `CheckedUnion` stay possible).
- **Needed**: the declared return type as the contract for a factory a subclass may override, or the factory marked
  `final`.
- Sites: `ComponentModelAccessDynamicReturnTypeExtension::withDeclaredOthers()`, `ReadNarrowing`;
  `tests/Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php` (the open class).

### F3. A protected property of a concrete class holds what the class writes (*assumes*)

- **Assumed**: a subclass does not write or mutate the protected property holding a form (design-rulings.md "A
  protected property holding a form", open project, the strict reading).
- **Breaking subclass**:
  ```php
  class ContactControl extends Control {
      protected Form $form;
      public function __construct() { $this->form = new Form(); $this->form->addText('email'); }
      public function process(): void { $this->form['email']->getValue(); }
  }
  class PhoneContactControl extends ContactControl { public function __construct() { $this->form = new Form(); } }
  ```
- **User sees**: `$this->form['email']` certain in `ContactControl`; on the subclass it throws. A field only a subclass
  adds is certainly missing in the parent (the strict half, C6 for forms).
- **Needed**: `private` (already read exactly) or `readonly` with the constructor `final`; a declaration of what the
  property holds (`@var Form{email: TextInput}` as a contract).
- Sites: `TracedFormShapes::subclassMayAccess()` (closed only), `PropertyFormVisibilityOpens.php`,
  `DumpTypeSubclassOpen/MChildProperty.php`.

### F4. A nette/forms model stays claimed for a class no scanned subclass changes (*assumes*)

- **Assumed**: a form class's `add*()` and the package's self-called methods are nette/forms' own unless a scanned
  subclass overrides one (N15).
- **Breaking subclass**:
  ```php
  class AppForm extends Nette\Application\UI\Form {}
  final class LegacyForm extends AppForm {
      public function addText(string $name, $label = null, ?int $cols = null, ?int $maxLength = null): TextInput
      { return parent::addText($name . '_x', $label); }
  }
  // a helper typed (AppForm $form) given a LegacyForm by a consumer
  ```
- **User sees**: the helper's `$form['name']` after `addText('name')` is certain; a consumer's `LegacyForm` names it
  `name_x`.
- **Needed**: a declaration that the form class's adds are not overridden (`final` methods), or a parameter typed by a
  final class.
- Sites: `HierarchyOverrides::mayOverridePackage()`, `FormFactories::overridesPackage()`.

### F5. An abstract owner's handler reads only what the owner adds (*strict*)

- **Assumed**: nothing; in an open project the handler of an abstract owner gets no answer of the subclasses' forms
  (`TracedFormShapes::abstractHandler()`, `MAbstractOwnerHandlerParam`): the values are what PHPStan declares.
- **User sees**: no field finding in such a handler, whatever the concrete subclasses build.
- **Needed**: the abstract factory's declared form shape as a contract (row 6's open half, "what the declared return
  type's class defines", stopped: follow-ups.md "Row 6, open half").

## Latte

### L1. A non-final renderer's render facts are traced as written (*assumes*)

- **Assumed**: as C1, for the Latte trace (N11): the variables, filters, functions and tags a renderer registers on its
  template come from its own methods; an override of a helper (`prepare()`, `createTemplate()`) is not considered.
- **Breaking subclass**:
  ```php
  class ArticleControl extends Control {
      public function render(): void { $this->prepare(); $this->template->render(__DIR__ . '/article.latte'); }
      protected function prepare(): void { $this->template->title = 'News'; }
  }
  class PlainArticleControl extends ArticleControl { protected function prepare(): void {} }
  ```
- **User sees**: `{$title}` in `article.latte` is defined, no finding; rendered by `PlainArticleControl` it is an
  undefined variable.
- **Needed**: a typed template class (`ArticleTemplate` with `public string $title;`) is already the interface Latte
  stops at; the renderer's side is then checked against it at the render (the template properties), so the subclass's
  own project reports it.
- Sites: `LatteTraceHooks::mayOverride()`.

### L2. The template of a non-final renderer reads a component as the renderer's own read (*assumes*)

- **Assumed**: the template's `$control['x']`, `{control x}` and `{form x}`'s component read are what the renderer
  class's own read gives (C2, F2 through the template). Since 2026-12-13 a renderer extending another renderer of the
  same template is read as that renderer (the template's own L3).
- **Breaking subclass**: C2's `KioskShop` rendering `Shop`'s template: `{$control['cart']->getTotal()}` passes as
  `Cart`, a `MiniCart` may lack `getTotal()`.
- **User sees**: as C2, in the template.
- **Needed**: as C2; `{templateType}` declaring `$control` as an interface the components satisfy, or the factory's
  declared type as the contract.
- Sites: `TemplateRenderers::classesOf()`, `RendererReadTypeResolver`.

### L3. Typed by the renderers that render it, not by its subclasses (compliant since 2026-12-13)

Listed for contrast. Until 2026-12-13 the template of an abstract (or non-final) renderer was typed and judged per
concrete scanned subclass rendering it, so a subclass's factory or override reached the parent's template in an open
project too (*evidence*). Now a renderer of the template whose class extends another renderer of the same template is
left out in an open project and the parent's read stands for it (`AbstractRendererReadSpawnTest`,
`TemplateComponentReadsTest`, `TemplateComponentTipsSpawnTest`). What this silences is listed as L4.

### L4. What the template of an abstract or non-final renderer no longer checks (*strict*)

- **Assumed**: nothing; the template reads what the renderer class declares (consequence (a)).
- **Subclass making it work**:
  ```php
  abstract class BaseWidget extends Control {
      abstract protected function createComponentForm(): IComponent;
      public function render(): void { $this->template->render(__DIR__ . '/widget.latte'); }
  }
  final class SignInWidget extends BaseWidget { protected function createComponentForm(): IComponent { return new SignInForm(); } }
  // widget.latte: {$control['form']['email']->getValue()}
  ```
- **User sees**, in an open project:
  - `$control['form']` is the declared `IComponent` (was `SignInForm{email: …}` from the subclass): PHPStan's
    `offsetAccess.nonOffsetAccessible` on `IComponent`, and no field finding on the form (the shape is not read);
  - a name only subclasses declare (`{control extra}` where every scanned subclass declares `createComponentExtra()`)
    is `possiblyNoSuchComponent` on the base class (R2), where it was no finding;
  - a name nothing declares is `possiblyNoSuchComponent` on an abstract base (was certain `noSuchComponent` naming the
    renderers), so `{try}{control nope}{/try}` is guarded and silent;
  - the per-renderer tip ("1 of the 2 renderers of the template holds it") becomes the class's tip ("a subclass may
    declare its factory", naming the scanned subclasses declaring it);
  - a concrete non-final base overriding nothing: the subclasses' overrides do not widen the read (C2).
  - not changed: the Latte–Forms bridge (`{form x}`, `{input x}`), whose `FormPairing` reads every discovery record
    itself, the base's and the subclasses', and keeps the wide type or stays silent where the base does not resolve
    to one form.
- **Needed**: `{templateType}` (or the abstract factory's declared type) naming the classes the components really are;
  `{if $control instanceof SignInWidget}` narrows as PHP does. A closed project keeps the join of the concrete renderers.
- Sites: `TemplateRenderers::classesOf()`; `AbstractRendererReadSpawnTest`, `TemplateReadNarrowingSpawnTest`.

### L5. Nette's `<Name>Template` is read for the scanned renderer's own name (*assumes*)

- **Assumed**: the template class a renderer creates is its `formatTemplateClass()` answer for its own class name
  (`<Name>Template` where it exists, else the factory's class; `FactoryProvidedVars::createdClassOf()`, the ruling of
  2026-12-13), and the variables and `{templateType}`-like contract follow from it.
- **Breaking subclass**:
  ```php
  class GridControl extends Control { public function render(): void { $this->template->render(__DIR__ . '/grid.latte'); } }
  class GridTemplate extends Template { public Paginator $paginator; }      // GridControl's <Name>Template
  class OrderGridControl extends GridControl {}                            // Nette looks for OrderGridTemplate
  // grid.latte: {$paginator->page}
  ```
- **User sees**: `$paginator` typed `Paginator` and defined in `grid.latte`; an `OrderGridControl` gets Nette's
  `DefaultTemplate` (`formatTemplateClass()` formats `static::class`), without the property, so the variable is unset
  unless assigned.
- **Needed**: `formatTemplateClass()` overridden to return the class (or `{templateType GridTemplate}` in the
  template): a declaration rather than a naming convention a subclass changes.
- Sites: `FactoryProvidedVars::createdClassOf()`, `TemplateClassCandidates`; `FactoryVariablesRendererShapeSpawnTest`.

### L6. A presenter's per-action template classes are judged per entry action (*assumes*)

- **Assumed**: the action in effect when a presenter's template is created is its entry action and its
  `<Name><Action>Template` is the class (follow-ups.md "Template properties"), unless the presenter calls
  `changeAction()`/`switch()` or overrides `formatTemplateClass()` in the scanned code.
- **Breaking subclass**:
  ```php
  class ArticlePresenter extends Presenter { public function renderEdit(): void { $this->template->article = $this->load(); } }
  class ArticleEditTemplate extends Template { public Article $article; }
  class DraftArticlePresenter extends ArticlePresenter {
      public function actionEdit(): void { $this->changeAction('preview'); }
  }
  ```
- **User sees**: `edit.latte` reads `$article` as `Article` and the property as assigned; a `DraftArticlePresenter`
  creates the preview action's class (or `DefaultTemplate`), the `{templateType}`-like trust no longer holds. The same
  follows from the `<Name>` part of the class name (L5).
- **Needed**: as L5, a declared template class per view.
- Sites: `TemplatePropertyJudge` (`actionClasses()`), `FactoryProvidedVars`.

### L7. A template property is initialised by the scanned renderers' renders (*evidence*, *assumes*)

- **Assumed**: the renders of a template class are those of the scanned renderers that may create it or a subclass
  (design-rulings.md "Template properties"); an inherited property is judged over the renderers of every subclass.
- **Example**:
  ```php
  class BaseTemplate extends Template { public string $title; }
  class PageControl extends Control {
      public function formatTemplateClass(): string { return BaseTemplate::class; }
      public function render(): void { $this->template->title = 'x'; $this->template->render(__DIR__ . '/p.latte'); }
  }
  class QuietPageControl extends PageControl { public function render(): void { $this->template->render(__DIR__ . '/p.latte'); } }
  ```
- **User sees**: in the library, `BaseTemplate::$title` is reported per scanned renderer; a subclass elsewhere
  rendering without assigning is its own project's finding (the contract is checked at its render). A scanned
  subclass's render decides the answer for the class declaring the property (*evidence*).
- **Needed**: nothing for the contract (the template class is the interface); the evidence part would need the
  property's answer per renderer class only.
- Sites: `TemplatePropertyJudge`.

### L8. A template parameter of a non-private method is open (compliant)

Listed for contrast. In an open project a method outside code may call (public or protected) may be handed any
template, so what its template parameter holds is open, whatever the scanned callers assign; only a private method,
and every method in a closed project, is the join over its call sites ([latte.md](latte.md#a-template-parameter)). This
is the compliant stopping point: nothing is assumed of callers the analysis does not see.

### L9. An uncalled method is a way in of its own (compliant)

Listed for contrast. In an open project a public or protected method of a renderer the framework does not call is a
way in of its own whether or not the scanned code calls it, since outside code may ([latte.md](latte.md#a-method-no-call-reaches),
ruling of 2026-12-14); only a private one, and every one in a closed project, renders only where a call may enter it.
This is the compliant stopping point. What the private method's answer assumes (in every project type): no call from
outside the analysed paths, no vendor code calling it by a name it builds, no PHPDoc type lying where the index reads
none (it reads native types only), and a call by a name assembled at runtime only through a concatenation or an
interpolation in a callable array.

## DI

### D1. The containers the loader builds are all the configuration there is (*assumes*)

- **Assumed**: an inject member is set where the analysed containers set it (`ContainerInjections::answerFor()`), and
  the answer for a class joins the creations of the class and its subclasses in those containers.
- **Breaking subclass**:
  ```php
  class Mailer { /** @inject */ public Logger $logger; }
  // the library's test container registers Mailer without inject: true
  class AuditMailer extends Mailer {}
  // a consumer registers AuditMailer with inject: true, or Mailer through its decorator section
  ```
- **User sees**: `orisai.nette.dic.injectNotConfigured` on `Mailer::$logger` in the library; a consumer's container
  sets it. A scanned subclass's service decides the parent's answer (*evidence*).
- **Needed**: the library's own contract for its services (a neon section the library ships and declares as the one
  consumers use), or the finding limited to a closed project.
- Sites: `Inject\ContainerInjections`, `InjectNotConfiguredRule`; dic.md "Inject members the container does not set".

### D2. Test code counts as usage in an open project (*evidence*)

- **Assumed**: an open project is a library, so a `new Probed()` in its tests is a creation where nothing may inject
  (the ruling of 2026-12-04, accepted by the owner).
- **User sees**: `possiblyInjectNotConfigured` for a class only the tests create; a test double extending a class is a
  counted subclass in both project types (R1).
- **Needed**: nothing (the owner accepted it); `projectType: closed` for an application.

## Where else this is referenced

- [design-rulings.md](design-rulings.md#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13),
  the principle and the sections it governs;
- [follow-ups.md](follow-ups.md#closed-project), work deferred until the interface question is settled;
- the user guide's limitations ([../README.md](../README.md#forms-limitations) and the Latte, Bridges and DI ones).
