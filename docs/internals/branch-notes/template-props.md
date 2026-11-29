Branch notes of `wip/template-props` for the coordinator: the text to integrate into the shared documents at merge time.

# CHANGELOG

Under the Latte feature list (before the first release the changelog is a short list of added features):

- Typed template class properties are judged by the render paths of their renderers (with
  `checkUninitializedProperties: true`): a property every render assigns is initialised for PHPStan, and one a render
  of its renderer does not assign is reported at the presenter or control as
  `orisai.nette.latte.templatePropertyUninitialized` / `orisai.nette.latte.templatePropertyPossiblyUninitialized`
  instead of PHPStan's `property.uninitialized`.

`### Internal`:

- Render contexts record whether they render the renderer's own template (`RenderContextFact::isOwn()`); the render
  facts format version is 70.

# User guide

New section in the Latte part of `docs/README.md`, after "Template variables assigned in PHP":

## Typed template properties

With `checkUninitializedProperties: true`, PHPStan reports every property of a typed template class without a default
(`class ArticleTemplate extends Nette\Bridges\ApplicationLatte\Template { public Article $article; }`) as
`property.uninitialized`, because it is assigned from outside, in the presenter or control. The library answers that
from the render paths it traces (needs `orisai.nette.latte.enabled` and template discovery, on by default):

- A property every render of the template assigns before the render is initialised, and PHPStan does not report it.
  A render path of a presenter is its lifecycle for one action (`startup()`, `action<Name>()`, signals,
  `beforeRender()`, `render<Name>()`), of a control each `render<Name>()`; what counts as an assignment is what the
  template variables are read from: `$this->template->x = …`, the same object through a local or a helper method,
  `render($file, ['x' => …])`, a first-party `createTemplate()` override, and what the template factory writes
  (`$control` and, for a presenter, `$presenter` when the renderer creates the template for itself, `$flashes`, and
  with `orisai.nette.latte.templateFactoryContainerLoader` set `$user`, `$baseUrl`, `$basePath` when the container
  wires them), each only where the property's native type accepts the value.
- A property a render of its renderer does not assign is reported there, once per template property and renderer:

  ```
  Template property ArticleTemplate::$article is not assigned on any render path of ArticlePresenter.
  (orisai.nette.latte.templatePropertyUninitialized)

  Template property ArticleTemplate::$article might not be assigned: render path action 'edit' of
  ArticlePresenter does not always assign it.
  (orisai.nette.latte.templatePropertyPossiblyUninitialized)
  ```

  The first when no render path of the renderer assigns it, the second when some do (or one assigns it only
  conditionally, or through a name the trace cannot read). The tip says why, and how many other render paths lack it.
  A certain finding becomes possible when a file outside the render paths names the property and a template
  (`$control->getTemplate()->article = …`, an `onCreate` handler).
- Everything the analysis cannot follow keeps PHPStan's own `property.uninitialized`: a template class another
  first-party file names (`new ArticleTemplate(…)`, a parameter typed with it in a mail service), a renderer whose
  template class is dynamic, whose templates are handed to code the trace does not read, a presenter with a
  per-action template class (`ArticleEditTemplate`) or whose lifecycle has no traced path, a property only a render of
  another template object of the renderer may not assign, and `$presenter` of a control's template, `$user`,
  `$baseUrl`, `$basePath` without the container loader.

A property with a default, a static, promoted or readonly one, and one the template class's own constructor writes is
never judged.

**Dropping a blanket ignore.** Applications typically ignore `property.uninitialized` for every template class:

```neon
parameters:
	ignoreErrors:
		-
			identifier: property.uninitialized
			path: app/*Template.php
```

Remove the entry and run the analysis once: what is left as `property.uninitialized` in a template class file is
what the library cannot prove (often the `$presenter`/`$user`/`$baseUrl`/`$basePath` of a shared base template class,
which `orisai.nette.latte.templateFactoryContainerLoader` settles for the factory's dependencies); ignore those by
their file. The new `templatePropertyUninitialized`/`templatePropertyPossiblyUninitialized` findings name the render
path to fix (assign the property, give it a default, or make it nullable with a default).

Known limitations (README "Known limitations", Latte):

- Without `templateFactoryContainerLoader`, a template class configured as the template factory's `templateClass`
  (`latte: templateClass:`) is not known: a renderer pairing to nothing is taken to create Nette's default template.
- A control's template rendered by code outside the control (`$control->getTemplate()->render()`) is not a render
  path; such a render is assumed not to exist.
- A presenter's per-action template classes are not resolved; such presenters leave their template classes to PHPStan.

# Rulings to record

For `docs/internals/design-rulings.md`, a new section "Template properties, 2026-11-29 (coordinator's defaults, owner
to confirm)":

- **A template property is initialised when every render of a template object of its class assigns it** (the owner's
  "feel free to go with tracing which ones are initialized in which paths"). The renders are the render contexts of
  every renderer that may create an object of the class or a subclass (its template class at any channel, a
  template it creates at a site, the configured factory default, Nette's `<Name>Template` naming convention); the
  answer is the same for the class declaring the property, so an inherited property is judged over the renderers of
  every subclass.
- **What cannot be followed stays PHPStan's** (decided on "a certain finding is never wrong"): a template class with a
  renderer the trace cannot follow, or named by another first-party file, gets no answer at all, neither initialised
  nor reported; a property whose failing render is not one of the renderer's own template, or depends on runtime
  state (`$presenter` of a control, the factory's dependencies without the container) is left to PHPStan too. The
  library never claims initialised without proof and reports only where it can name the render path.
- **One finding replaces PHPStan's**: a property the library reports is also initialised for PHPStan
  (`TemplatePropertiesExtension`), so the user sees the precise finding only.
- **Certain means no render path of that renderer assigns it** and no first-party file outside the render paths names
  the property together with a template; otherwise possibly.
- **The answers are computed once per configuration of files**, in the discovery build from the stored render facts,
  keyed by the facts' hashes, every analysed file's token digest and the factory default and wiring; a warm or cold
  run with the store kept computes nothing (`WarmRunCostSpawnTest`, kind `template properties`).

# Internals docs

For `docs/internals/latte.md`, a new section "## Template properties" after "Template variables assigned in PHP":

`Bridge\TemplateProperties\TemplatePropertyJudge` runs at the end of the discovery build
(`PreAnalysisIndexBuilder::build()`, coordinator-side), over the facts of every render-side class the build read. It
stores its answers beside the discovery store (`TemplatePropertyStore`, `template-properties.ser`) under a key of the
facts' canonical hashes, the token digests of the universe's PHP files, `LatteCodeVersion` and the factory default and
wiring; when the key is unchanged nothing is computed (`OpenQuestions::computing('template properties')` counts a
computation).

- Renderers: non-abstract classes; per renderer the classes it may create its own template of (class-level channels,
  the factory default when none names one, Nette's `<Name>Template` convention for a control and `<Base>Template` for a
  presenter) and those it creates at a site (`createTemplate`, `factoryStatic`). Its own render contexts
  (`RenderContextFact::isOwn()`, the `own` identity of the trace) count for the first, every other non-engine context
  for both. A renderer is not followed when its class is dynamic, it hands templates on (end contexts), it renders no
  template, a presenter has a per-action template class or no traced lifecycle; a template class with such a renderer
  gets no answer.
- A template class named by a first-party file that is neither its subclass's nor in a renderer's read set
  (`TokenFactsStore::mentions()` on the short name) gets no answer.
- Per property: assigned (`always` in the context's variables, or written by the factory per
  `factoryAssigns()`), maybe (assigned on some ways, or a variable opening), missing, unknown (factory state the
  analysis cannot see). Unknown, or a failing non-own context, leaves the property to PHPStan; all assigned is
  `initialised`; otherwise `reported` with one finding per failing renderer.
- `TemplatePropertyRule` (InClassNode) reports the findings at the renderer and tracks
  `TemplatePropertiesValueExtension` (keyed by the class) on every template class, control, presenter and renderer
  with findings, so an answer changing in another file re-analyses the template class (PHPStan's own
  `property.uninitialized` there) and the renderer. `TemplatePropertiesExtension::isInitialized()` answers PHPStan.
- Gated on `orisai.nette.latte.enabled`, `orisai.nette.latte.discovery.enabled` and `checkUninitializedProperties`.

# Follow-ups

- Per-action presenter template classes (`formatTemplateClass()` with the action): judge each action's contexts
  against its own class instead of leaving the presenter's template classes to PHPStan.
- `$presenter` on a control's template: a control rendered through `{control}` is attached; decide whether a render
  path of a control may count as attached (owner question).
- A template class configured as the factory's `templateClass` without a container loader (scan of `.neon` files).
- Map a non-own render context to the class it renders (the trace knows the creation site), so a renderer rendering
  templates of several classes does not leave them all to PHPStan when one fails.
