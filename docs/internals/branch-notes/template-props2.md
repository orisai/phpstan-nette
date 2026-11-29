# Branch notes: template-props2 (owner's answers on template properties, 2026-11-29)

## CHANGELOG

Merge into the unreleased "typed template properties" entry (no separate record):

- Typed template properties: test code (unless `component.adds.fromTests` counts it) and files only reading a template's
  properties no longer leave a template class to PHPStan; a control's `$presenter` is initialised where every creation of
  the control is a component factory of a presenter or an attached control, and possibly uninitialised where first-party
  code renders the control outside one; a value the template factory assigns that the property's type rejects is
  reported as `orisai.nette.latte.templatePropertyFactoryTypeError` on nette/application before 3.2.7 (it throws a
  `TypeError`) and is skipped since (the property must then be assigned like any other).

## rulings to record

Replace the section "Template properties, 2026-11-29 (coordinator's defaults, owner to confirm)" heading with
"Template properties, 2026-11-29" and these bullets (keep the first, fourth and fifth bullets of the old section; the
second bullet is replaced by the ones below):

- **A control's `$presenter` is assigned only where attachment is proved** (owner, 2026-11-29: "If it is proved, then
  yes. We have some controls that render through templateFactory dependency directly in content/ and are not attached
  to presenter"). `TemplateFactory` assigns `$presenter` only when `$control->getPresenterIfExists()` /
  `getPresenter(throw: false)` is non-null (every supported line skips null), so: every first-party creation of the
  control is a `createComponent<Name>()` of a presenter or of a control proven attached itself (directly, through a
  factory method declaring the control as its return type, or through a generated factory interface) and no first-party
  file renders or hands on an object of it otherwise → assigned with that presenter (when the property's type accepts
  every such presenter); a first-party file calling `render*()` on an object of it → possibly uninitialised, naming that
  site; anything else (no component factory, the object handed to other code, `X::class`, a static call) → no claim.
  Test code counts only with `component.adds.fromTests` (the existing test-code convention).
- **The factory's variables follow the installed nette/application line** (owner, 2026-11-29: "take into account these
  variables might be assigned manually and newer TemplateFactory versions skip them (via try + TypeError catch) when type
  in Template class does not match, therefore e.g. $user can be an entity instead of nette/security's User class").
  Since 3.2.7 (nette/application edf6c279) a value the property's native type rejects is skipped: the property is
  assigned only by the render paths (`public UserEntity $user;` assigned in `beforeRender()` is initialised). Before 3.2.7
  (3.1.x, 3.2.0–3.2.6) the factory assigns every non-null value of a declared property under strict types, so a
  rejecting type is a certain runtime error: `orisai.nette.latte.templatePropertyFactoryTypeError` at the renderer.
- **A write outside the render paths makes a finding possible only where it may write onto the template** (owner's
  request to narrow the downgrade): a first-party, non-test file outside the render paths assigning `->property` on a
  value declared (native type or PHPDoc) as the template class or a supertype, on a template the trace knows the call of
  (`->template`, `getTemplate()`, `createTemplate()`, or a variable assigned from one), or on a value of unknown class in a
  file naming such a type or `onCreate`. A read, or the name in a comment or another object's property, is no reason.
- **What another file does to a template class blocks the answer only when it may create, render or hand it on**: `new`,
  `::class`, a static call, a method call or a pass to a call on a value of the class, a non-private method returning
  it, or a mention the scan cannot place. Reading its properties (a test asserting `$template->title` after `render()`)
  does not.
- **Silence keeps a visible reason**: what the judge cannot follow keeps PHPStan's `property.uninitialized`; a template
  class chosen dynamically is already `orisai.nette.latte.pairingOpaque` at the class; nothing else the judge declines is
  a construct of the user's code it could name as not analysable (see "follow-ups").

## user guide

In "Latte typed template properties":

- Replace "and `$presenter` of a control's template" in the list of what keeps PHPStan's report with: "and `$presenter`
  of a control's template unless every creation of the control is a `createComponent<Name>()` of a presenter or of an
  attached control". Add after the findings: "A control rendered by first-party code outside a presenter
  (`(new FooControl)->render()` in a script) has no `$presenter`; its template's `$presenter` is reported as possibly
  uninitialised, naming that call. Test code counts with `component.adds.fromTests`."
- Replace "A certain finding becomes possible when a file outside the render paths names the property and a template"
  with: "A certain finding becomes possible when a file outside the render paths may write the property onto the
  template (`$control->getTemplate()->article = …`, a value typed as the template class or a supertype, an `onCreate`
  handler)."
- Add: "Before nette/application 3.2.7 the template factory assigns `$user`, `$baseUrl`, `$basePath`, `$flashes`,
  `$control` and `$presenter` whatever the property's type, so a type that does not accept the value throws a
  `TypeError` when the template is created: `orisai.nette.latte.templatePropertyFactoryTypeError`. Since 3.2.7 such a
  value is skipped, and the property counts as initialised only where the render paths assign it (`public UserEntity
  $user;` assigned in `beforeRender()`)."
- Identifier table: `| Typed template property rejecting what the template factory assigns, before nette/application
  3.2.7 (PHP side) | orisai.nette.latte.templatePropertyFactoryTypeError | at the renderer; needs discovery and
  checkUninitializedProperties |`

## internals docs (latte.md, "## Template properties")

- Replace "A template class named by a first-party file that is neither its subclass's nor in a renderer's read set
  (`TokenFactsStore::mentions()` on the short name) gets no answer." with: "A first-party file outside the render paths
  mentioning the template class's short name is scanned (`FileUses`: the classes it creates and exposes, each use of a
  value with its declared classes, a method result as `class::method` resolved by reflection); it blocks the class when
  it may create it (`new`, `::class`, static call), expose it (non-private return type), call a method on or hand on a
  value of it, or names it where the scan cannot place it. Test code is skipped unless `component.adds.fromTests` counts
  it (`orisai.nette.component.testCode`)."
- Per property, add: "the factory's value is checked against the property's native type (`fits()`): accepted is
  assigned, rejected is a mismatch (before nette/application 3.2.7 a `typeError` finding, since then nothing assigned),
  maybe is unknown. `$presenter` of a control: `attachment()` — every use of the control (and of the classes whose
  non-component-factory methods return it, one hop per factory) in first-party non-test files: `render*()` called on it
  is `outside` (the site), a return in `createComponent*()` names a creator, a pass to a call, a return elsewhere, `::class`
  or a static call is unknown; creators must be presenters or attached controls (recursive, a cycle is unknown)."
- The parse of outside files happens only when the store key changes (`build()`), through the shared rich parser; the
  key also holds each file's test-code exclusion and the installed nette/application version. `TemplatePropertyJudge::
  FORMAT_VERSION` 2 (finding `kind`).

## follow-ups

The cases in which the judge gives no answer (PHPStan's `property.uninitialized` stays), with the decision on the
owner's principle ("report what is not analysable at its site; check the header of files outside analysed paths"):

1. Dynamic template class (`return $this->classes[$x];` in `formatTemplateClass()`) — nameable at the site, already
   `orisai.nette.latte.pairingOpaque`; nothing to add.
2. End contexts (the renderer hands its template to code the trace does not read, `$this->vendorHelper->fill($this->template)`)
   — legitimate code, not a construct "not analysable" in the user's sense; listed, no finding.
3. Presenter with a per-action template class (`ArticlePresenter` + `ArticleEditTemplate`) — a modelling gap of the judge
   (it could judge each per-action class over that action's paths); listed as a follow-up.
4. Presenter whose lifecycle has no traced path (a `run()` override) — library limit; listed.
5. A renderer rendering no template of its own, or without discovery facts — nothing to answer from; listed.
6. A template class another first-party file creates, renders or hands on (`Mailer::send(LooseTemplate $t)` rendering
   it) — narrowed on this branch; the rest is a legitimate render the trace does not follow; listed (a later step could
   trace such a file as a renderer of its own).
7. A failing render that is not the renderer's own template (a template it creates at a site and does not fill) —
   listed.
8. Factory state the analysis cannot see: `$user`/`$baseUrl`/`$basePath` without `templateFactoryContainerLoader`, a
   control's `$presenter` not proven attached, a declared type that only maybe accepts the value (`ArticlePresenter
   $presenter` while the creator is a base presenter) — configuration or proof; listed.
9. `setFile($var)` and `{include $var}` do not stop the judge (it does not depend on the file); they are already
   `fileDiscoveryOpaque` / `dynamicInclude`.
10. A template FILE outside the analysed paths: today an include of it is `orisai.nette.latte.unknownInclude` ("exists but
    is outside the analysed paths") and its header (`{templateType}`, `{varType}`, `{parameters}`) is not read — the edge
    index holds analysed files only. Reading the header of such a target for the include contract needs a compile of the
    file outside the universe: not small, follow-up.
