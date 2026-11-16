# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [Unreleased](https://github.com/orisai/phpstan-nette/compare/...v1.x)

### Added

- Latte 3.0 and 3.1 support next to Latte 2.11; the installed Latte line and nette/forms bridge are detected, with
  nothing to configure (`latte/latte >=3.2` conflicts until its shapes are supported)
- nette/application and nette/forms 3.2 and 3.3, nette/di and nette/component-model 3.2, kdyby/forms-replicator 3
  support
- Latte 3: extensions are read from the harvested engine — tags (with the `n:` attributes Latte derives from them),
  filters, functions, providers and feature flags — and templates compile with them; strict types and strict parsing
  follow the engine, off without one
- Latte: filter loaders (`addFilterLoader()`) are asked for the filter names templates use, on every Latte line
- Latte: a presenter's `#[TemplateVariable]` properties are template variables (nette/application 3.2)
- Latte: `{templateType}` filters and functions follow the installed line — Latte 3.1 reads the attributes only
- Latte 3: `{linkBase}`, `{templatePrint}`, the 3.1 attribute formatters and `Feature::ScopedLoopVariables` loops are
  analysed
- Latte: a harvested Latte 3 extension is identified by its package version or by every PHP file under its directory;
  an unreadable directory there is reported as `orisai.nette.latte.customsHarvest`
- Validation: `orisai.nette.latte.enabled` rejects an unsupported `latte/latte` line and nette/forms or
  nette/application releases without the Latte 3 or 3.1 bridges
- phpstan-nette patch verified against phpstan/phpstan-nette 2.0.8–2.0.15
- nette/component-model 4 support next to 3; with 4 `getComponents()` types as an array of the children, as it is
  declared there
- shipmonk/dead-code-detector 1.x support for the DI container usage provider (`config/dic-dead-code.neon`), next
  to 0.15; the user guide documents what the provider marks as used and what it does not
- Latte discovery follows `Presenter::switch()` (nette/application 3.2) as a view mutation
- Latte: an ordinary run creates an absent narrowing store directory and removes the store files of deleted templates,
  also when it analyses only part of the paths; each store file records its including template
- Forms: a base-class builder's `$this->hook($form)` (abstract or overridable) resolves to the asking subclass's
  override, so a subclass, its templates and its callbacks see the fields the override adds instead of an open shape
- Latte: a first-party function a renderer calls is traced with its arguments bound, so template variables it assigns
  on a template passed to it count for the caller; a PHP file declaring no class (a procedural script, a file of
  functions) that renders through a template locator, an engine or a created template is a renderer of its own, its
  top-level statements named by the file and its uncalled functions by their names; an include there leaves the
  includer's template objects open (`includes a file the trace does not follow`), an array handed to a by-reference
  parameter opens the render's variables, an inline `@var` types a local, and `echo $latte->renderToString(…)` is a
  render
- Latte: a template variable assigned from a local a closure captures by value (`use ($x)`) or an arrow function
  reads is typed by what the enclosing body assigns to it instead of `mixed`
- Forms: fields another class adds to a built component (`$control['form']->addText('extra')`) are part of the form's
  shape as optional fields, in `onSuccess` handlers, `$this['form']` reads and templates; an addition that cannot be
  read precisely opens the shape (`external_mutation_unmodelled`) instead of leaving it closed without the field
- Forms: `$button->getForm()` in an `onClick` handler (a closure or a `[$this, 'method']` registered on a button of a
  built form) is the form the button belongs to, with its typed values and components
- Forms: writing a field of typed form values (`$values->name = 'x'`) no longer reports `assign.propertyReadOnly`; the
  written type is not checked
- Latte: filters and functions a presenter or control registers before rendering (`$template->addFilter()`,
  `$template->addFunction()`, the same on `$template->getLatte()`, in lifecycle methods, `createTemplate()` overrides,
  base classes, helpers and traits) are known in the templates it renders and in their includes and layouts, checked
  against the registered callable — closures and private methods by their native signature (needs
  `orisai.nette.latte.discovery.enabled`)
- Latte: a name something may define but nothing provably does is reported with an identifier of its own:
  `orisai.nette.latte.possiblyUnknownFilter` and `orisai.nette.latte.possiblyUnknownFunction` where a renderer registers
  filters or functions with a dynamic name or adds a filter loader, `orisai.nette.latte.possiblyUnknownBlock` in an
  unreached template or an `@` layout, `orisai.nette.latte.includePossiblyMissingVariable` where only some contexts of
  the includer pass a variable the target needs, `orisai.nette.latte.providerPossiblyUnavailable` where one renderer of
  the template creates it without a control or no renderer of it is known (unreached, or none of its renderers could
  be analysed), and `orisai.nette.latte.possiblyUnknownFilter` instead of `orisai.nette.latte.unknownFilter` where the
  engine's filter loaders are not asked because the templates could not be scanned for filter names
- Latte: an engine filter or function, or a loader answer, whose callable has no declaration to reference is known and
  untyped instead of reported as unknown
- Latte: a template passed to `$template->render($file)` or `$template->renderToString($file)` is linked to its
  renderer like one passed to `setFile()`; the literal keys of the params array are its template variables
- Latte: methods a presenter or control gets from its first-party traits are read for template variables, template
  files, filters and functions like its own
- Latte: template variables, files, filters and functions a presenter or control sets inside a `try`, `catch` or
  `finally` block are read (in a `catch`, as conditional)
- Latte: a render-time filter or function counts on the paths that register it before the template renders — a
  presenter's action renders its view's template (another one only through `setView()`, `changeAction()`,
  `switch()` or an explicit render), a control renders at its `render()` calls; registered on some paths reaching a
  template only (conditionally, in a signal handler, in another action, by another renderer of a shared template) it
  is reported as `orisai.nette.latte.possiblyUnknownFilter` / `possiblyUnknownFunction` naming a path lacking it,
  registered only after the render as `orisai.nette.latte.unknownFilter`; a condition on the presenter's own action
  or view is decided per path, and a redirect, forward, `error()`, `terminate()` or `throw` ends a path
- Latte: `setFile()`, `render($file)` and `renderToString($file)` follow the same paths — a file set conditionally is
  rendered with what the paths setting it registered and linked to its renderer, a file set after a redirect or a
  `throw` is not rendered; a template that exists by convention but that no path of its renderer renders (an action
  changing the view, a file set only after a terminator) stays linked, its record certainty is `never`, and what the
  renderer registers anywhere might exist there (`possiblyUnknownFilter` / `possiblyUnknownFunction` saying no path
  renders it) instead of every path's registrations being compared
- Latte: a first-party method listed in PHPStan's `earlyTerminatingMethodCalls` ends a path like a redirect; a
  control's `inject*()` methods may or may not run before its render (the container calls them only for a service
  with inject enabled), so what they register might exist; `dumpLatteRenderFacts()` lists the renders of each path
- Latte: template variables a presenter or control assigns before rendering (`$template->x = …`, `setParameters()`,
  `add()`, `render($file, [...])` parameters) are the template's variables, typed by the assigned values read without a
  scope, on by default with discovery: assigned on every path rendering the template they are defined, on some paths
  only they are reported as `orisai.nette.latte.possiblyUndefinedVariable` naming a path lacking them (an `isset()`,
  `??` or `{ifset}` check silences it), assigned only after the render they are undefined with the render named, and a
  dynamic name or an unreadable parameters array makes the template's other variables possibly undefined; a template
  declaring `{templateType}` or `{parameters}`, and a renderer whose template class is not Nette's `DefaultTemplate`,
  keep their declared variables only; an include target variable the includer has only possibly is
  `orisai.nette.latte.includePossiblyMissingVariable`; a layout or an included template has such a variable defined
  only when every renderer reaching it, directly or through the templates extending or including it, assigns it
- Latte: a finding on a `{default}` or a typed `{var}` the analysis rewrites is reported on its own line instead of
  line -1
- Latte: `orisai.nette.latte.followVendor` lists vendor methods (`'Ublaboo\DataGrid\DataGrid::render'`) whose
  bodies are read for your subclasses — the template file, the variables and filters — calls inside them resolving
  on the subclass; nothing inside vendor is reported
- Latte: a local built by element writes (`$rows[] = new Row()`), destructured from an array, or assigned an array
  literal types the template variables it is assigned to
- Latte: a template locator's source and its declared inputs no longer leak into the analysed template classes as
  class references
- Latte: a template only renders naming it by a pattern reach has its other renderers unknown, so a variable none of
  them assigns is possibly undefined
- Latte: a template factory variable that some renderers of a template provide and others lack is possibly undefined
  instead of undefined, and a static `create()` of a class that is not a template no longer pairs a template class
- Latte: `OriPhpstan\Nette\Latte\Locator\TemplateLocator` services (tag `orisai.nette.latte.templateLocator`) tell the
  tracer which templates a library call renders by name, with the application's own code; a located file that does
  not exist is `orisai.nette.latte.templateMissing` at the call
- Latte: tags registered at render time — Latte 2 `onCompile[]` handlers installing macro sets or adding macros,
  `addMacro()`, Latte 3 `addExtension(new X)` with its tags, filters, functions and providers — follow the render paths
  like filters; a tag only some paths register is `orisai.nette.latte.possiblyUnknownMacro`
- Latte: a way rendering through a `Latte\Engine` of its own has only the tags, filters, functions and providers it
  registers; the configured engine's ones are possibly unknown or unknown there
- Latte: a template rendered through a `Latte\Engine` of its own gets none of the template factory's variables on
  that way; a factory variable is certain only when every way provides it, and joins the types the engine ways pass
- Latte: render parameters a method receives are read from what each first-party call passes for them; every call
  site is a way of its own, and a method entered from outside keeps them open
- Latte: an `{include #name}` inside `{ifset #name}`, `n:ifset="#name"` or `{if hasBlock(name)}` is not reported as
  an unknown block
- Latte: a class rendering through a Latte engine of its own (a mailer, a PDF builder) is traced like a renderer:
  `render()`/`renderToString()` parameters (an array, one the method builds, an object's public properties) type the
  template and the engine's filters and functions count; a file named by a partly literal path or by a method's
  return value links every existing template it may name, a pattern up to 64 files
- Latte: the assigned values are typed from every value a local holds in the method, loop values, array elements,
  arithmetic, class constants and static properties, a parent's private properties and methods, and Nette's bridge
  `Template` class is traced like `DefaultTemplate`

### Changed

- Messages state the claim only, the explanation moved into the tip (baseline-breaking for these messages):
  `orisai.nette.dic.dynamicServiceName`, `orisai.nette.dic.dynamicTag`, `orisai.nette.dic.dynamicType` (`Provide a
  literal …` is the tip), `orisai.nette.forms.createComponentNonUiForm` (`Presenter-attached forms must extend …`),
  `orisai.nette.forms.mappedTypeWrite` for an uninitialized property (`The property is left uninitialized.`) and
  `orisai.nette.forms.missingControlClass` (`The tag has no class to register.`); a library test keeps every message
  free of dash clauses, `because`/`so …` consequences, second sentences and line numbers
- **Breaking for baselines:** findings carry only the claim in the message and the explanation in the tip — e.g.
  `Variable $x might not be defined.` (was `… - it is assigned when …`), `Latte filter 'foo' might not exist.`,
  `Unknown Latte filter 'late'.`, `Block 'x' might not exist.`, `… needs the uiControl provider, which might be
  undefined here.`, `Template file discovery is opaque.`, `getForm() always throws Nette\InvalidStateException here.`,
  `Form values cannot be mapped to X.`, `Form value 'x' may not exist.`; regenerate baselines once
- Result cache: no change discards PHPStan's whole result cache any more. Each analysed file declares what it read
  through PHPStan 2.3's dependency tracking, so only the files depending on a change are analysed again: DI files by
  the answers they got from the compiled containers (a rebuild answering alike, nette/di 3.2's random class suffix
  included, re-analyses nothing), Forms files by the files their form shapes were read from (comments and formatting
  ignored) and by the registration sets they depend on, templates by their include component, discovery records,
  harvest and template factory wiring, render-side classes by their render facts
- Latte: `bootstrapFiles` run before the template factory, the presenter mapping and the engine are read from the
  loaders, so a service needing a class only a bootstrap autoloader loads is read alike in PHPStan's main process and
  in its workers: a warm run no longer re-analyses every template and renderer when workers are spawned, and a run
  whose workers are forked no longer loses the template factory's default class and wiring
- Latte: the discovery build before each run tells classes from interfaces and traits by their declarations instead of
  reflecting every analysed class in the main process
- DI and Forms: `bootstrapFiles` also run before the DI container loader is read and before configured
  `orisai.nette.forms.catalogs` are checked, so a container or catalog class only a bootstrap autoloader loads no
  longer makes every warm run re-analyse the files asking the container, nor fails a run with spawned workers
- Latte: the discovery store no longer has to sit inside `paths` for record changes to stay granular, and narrowing
  slices outside `paths` are tracked too; `orisai.nette.latte.discovery.coarseInvalidationAccepted` has no effect
- With PHPStan's `reuseCollectedDataRuleErrors` toggle, the whole-project Latte and bridge rules and the narrowing
  store writer always run

- Latte: a run which rewrites the narrowing store reports the non-ignorable `orisai.nette.latte.narrowingStoreChanged`,
  which asks to run PHPStan again and commit the regenerated store files, so CI fails on an outdated store without
  comparing the git state; with `reuseCollectedDataRuleErrors` a run which rewrote the store is never reused
- Parameters are nested under `orisai: nette:` instead of `orisaiNette:`, and the services are named `orisai.nette.*`
- Error identifiers start with `orisai.nette.` instead of `orisaiNette.`
- `orisai.nette` is validated by the extension (nette/schema is required) rather than by PHPStan, so other orisai
  extensions can keep their options under `orisai` too; a key directly under `orisai` which no installed extension owns
  is not reported
- `symfony/polyfill-php80` is required: the extension calls `str_starts_with()` and names `Stringable` on PHP 7.4
- Development: the primary dependency set (`composer update`) is the newest one — Latte 3.1 with nette/application and
  nette/forms 3.3 — and PHPStan analyses it for PHP 8.4; the former default set is the `latte2` profile, the `latte31`
  profile is gone and a `lowest` profile installs the lowest dependencies on PHP 7.4
- `src/Latte/Version/Latte3/` no longer has to parse on PHP 7.4: it is loaded only with Latte 3, which requires PHP 8
- Minimum versions raised to the lowest set the test suite passes on: PHPStan ^2.3.5,
  latte/latte 2.11.7, nette/forms 3.1.15 and nette/component-model 3.0.3 (the extension reads
  `IComponent::NameSeparator`)
- Latte 3: tags Latte 3 dropped (`{includeblock}`, `{status}`, `{use}`, and `{ifCurrent}` with nette/application 3.3)
  are reported as `orisai.nette.latte.parseError`, never passed through as unknown macros
- Latte 2: a repeated unpaired unknown tag with no closing tag compiles and reports `orisai.nette.latte.unknownMacro`
  instead of "Missing {/foo}"
- Latte 2: `{name` inside `<script>`/`<style>` is `orisai.nette.latte.parseError` with Latte's "(in JavaScript or CSS
  …)" message instead of an unknown-macro passthrough
- Latte: generated PHP which does not parse is `orisai.nette.latte.parseError` "Error in template: …" on the template
  line, instead of a `phpstan.parse` error which hid every other finding of the run
- Latte: a throwable raised by Latte or a Latte extension while compiling (e.g. `{block html|noescape}` on Latte 2) is
  `orisai.nette.latte.parseError` "Thrown exception '…'" instead of an internal error
- Latte 2: block, define and snippet method findings are reported on the `{block}` tag line (or the body's first line)
  instead of the last line of the template body
- Latte: paired `{label}` and attributed `{input}`/`{label /}` are typed through an `Html` stand-in on every forms
  bridge
- Latte: `bootstrapFiles` run as soon as the first `.latte` file is parsed in the main process (a warm run with a
  changed template, or any pre-fork `LatteTpl_*` reflection), so resources they open are inherited by PHPStan's forked
  workers again — the behaviour PHPStan 2.2's deferred bootstrap removed
- DI: service types are read from the container's `$wiring` (nette/di 3.2 removed `$types`); on nette/di 3.1 an
  imported service whose type is not exported is known by name only
- Latte 3: a filter or function spelled in another case than registered is `orisai.nette.latte.filterCaseMismatch` or
  `orisai.nette.latte.functionCaseMismatch` naming the registered spelling, as Latte 3 resolves names case-sensitively,
  instead of being typed as the registered one
- Latte: a filter or function registered as an anonymous closure is known but untyped instead of
  `orisai.nette.latte.unknownFilter`
- Development: the timed performance budget tests, including the Forms inference on/off ratio, are replaced by phpbench
  benchmarks (`make bench`), run by hand
- The analysis parser hands PHP files to PHPStan's `pathRoutingParser` as PHPStan 2.3.5 wires it, without the extra
  content-keyed `CachedParser` an older PHPStan had in front of it

### Fixed

- Latte: creating or renaming a template re-analyses the renderers whose facts change, the new template and the
  templates whose renderers change, no longer every template and discovery store file: the generated template, store
  and narrowing-slice classes are `@api` for shipmonk/dead-code-detector (each narrowing store file is rewritten once),
  and a template's dependency on its renderers leaves out their discovery candidates
- PHPDoc cache: a PHP file's name scopes cached while it was only read (outside the analysed paths) are no longer
  served once it is analysed, and the other way around, also with Latte off; a run of only some paths used to hide the
  PHPDoc of anonymous classes in function bodies from the next full run
- Latte: a fix aimed at a template from elsewhere – an error a `CollectedDataNode` rule reports in a `.latte` file, or
  a fixed node naming one – is dropped like the fixes of a rule analysing the template; it used to render compiled
  PHP against the template's text, warn, and let `--fix` overwrite the template with garbage
- Latte 3.1.7 and nette/forms 3.3.1 generated code is reduced like the earlier releases': a filtered `{capture}`'s
  `Html` re-wrap ternary, `{formContainer}`'s `bindsForm: false` and `{/form}`'s `$form = forms->end() ?? $form`, which
  now types `$form` after a nested `{/form}` as the enclosing form of the same template method
- Result cache: warm runs no longer keep results a cold run would not report
  - Forms: a shape reading a component name, a flag or a control class the scope types (`Names::FIELD`,
    `Names::name()`, `->setNullable(Flags::NULLABLE)`) depends on the files declaring them, constant initialisers
    followed through every file they read; a class a shape found missing is re-checked, so creating it re-analyses
    the readers and invalidates the stored shape
  - Forms: a file reusing a registrar body another file already read still depends on it, and a builder chain is
    always resolved by its reader rather than from whichever factory-method shape another file stored first
  - Latte: an include argument reaches templates any number of includes below its includer, and an including
    template's own narrowing captures re-analyse it
  - Latte: the render facts of a class are recomputed when a class they found missing, e.g. a paired template class,
    appears
  - Latte: `orisai.nette.latte.customsHarvest` moves to the next template when the one reporting it is deleted
- Forms: an offset write of a value no `Container::offsetSet()` accepts (`$renderer->wrappers['form']['container'] =
  null`) is no longer a mutation of a component of that name, which made every `form` component of a project
  "mutated externally" and its templates' `$form['x']` an `IComponent`
- Forms: a component shape no longer depends on which file first asked for it: names written with a variable, `self::`,
  `static::` or `parent::` are read off the building function's own code instead of the asking scope, and a nested
  container's class off the builder's own receiver; a different file count or parallel job split no longer changes
  findings
- Forms: a followed helper's early `return;` makes what it adds afterwards maybe-present instead of present
- Forms: a helper the form is handed to inside an `if`/`switch`/`try`/loop arm adds maybe-present fields; it used to be
  followed a second time for the whole statement, which made them present and `isset()` on them "always exists"
- Forms: a control passed as the target of `addConditionOn()` keeps its value type, and a helper that only reads a
  child off the form (`$c = $form[$name]; assert(…); return $c;`) no longer opens the shape when its result is used only
  as such a target
- Forms: a container written into an offset (`$form['phone'] = $this->phoneFactory->create()`) keeps its class and its
  constructor's fields instead of standing closed and empty, and an offset-written value of unknown type names
  `unresolved_origin` instead of an empty reason list
- Forms: an offset keyed by one of several literal names (`foreach (['a', 'b'] as $n) $form[$n]`) resolves to those
  children only, instead of to every child of the form
- Latte: `{input x:$key}` and `{label x:$key /}` on a control the analysis cannot resolve no longer report
  `BaseControl::getControlPart()`/`getLabelPart()` invoked with 1 parameter
- Latte: at level max, generated code no longer reports `mixed` the template's author did not write
  - Latte 2: `prepare()`'s `UIRuntime::initialize()` is dropped, so every template stops reporting its `$blocks`
    argument and `$parentName` write as `mixed`
  - Latte 2: a dynamic `{input $x}`, `{label $x}`, `n:name="$x"` or `{formContainer $x}` reads the field through
    `Helpers::formField($x)` like Latte 3, instead of an `is_object() ? : end(formsStack)[…]` ternary reporting
    `mixed` (or `is_object()` always true at level 4) on every use; an object argument keeps its class, a label or
    attributed input binds the `Html` stand-in, and only a `mixed` `$x` itself is reported
  - `<select n:name>`/`<textarea n:name>` print `Helpers::formInput()->getHtml()` instead of calling `getHtml()` on
    `Html|string`
  - a `{foreach}` reading `$iterator` no longer analyses its loop expression a second time as `CachingIterator`'s
    argument (which reported each finding in it twice), and the hoisted iterator and an `n:class` call report on
    their template line instead of line -1
- Latte: a `{templateType}` property typed with a class template parameter (`@template C of Control`,
  `/** @var C */`) takes what the template class's `@extends` chain binds it to, or its bound, instead of `mixed`
- Latte: a block reached with several contexts that disagree on a variable's type declares their union instead of
  `mixed`
- Forms: `$form->values` is typed like `$form->getValues()` wherever the call is, including a handler's form parameter;
  a write to a values crate's property the form has not got is no longer reported as
  `orisai.nette.forms.noSuchComponent`

- Latte: the variables Latte binds by itself (`$iterator`, Latte 2's `$iterations`, `$form`, `$formContainer`,
  `$ʟ_*` temporaries) are left out of the analysed code where nothing reads them, so PHPStan 2.3's unused-variable
  rules (bleedingEdge) no longer report them; a `{foreach}` expression is analysed once instead of twice
- Forms: `isset($container['x'])` no longer narrows the component to `IComponent` on PHPStan 2.3, which skips the
  `offsetGet()` dynamic return type there
- Forms: a narrowed `getControls()` (nette/forms 3.3) and `getComponents()` (nette/component-model 3.2) type as the
  `iterable` the methods declare instead of `Iterator`, so `->current()` on them is reported
- PHP 7.4: no crash "Class 'ReflectionAttribute' not found" with PHPStan 2.2.10+, which runs result-cache meta
  extensions before the `bootstrapFiles` loading its PHP < 8 runtime polyfills; the Latte discovery index reflects
  methods there, and an attributed one needs the polyfills
- Latte: a warm run no longer reports `orisai.nette.latte.unknownType` for a `{templateType}` class loadable only through
  a `bootstrapFiles` autoloader (PHPStan 2.2 parses changed files before running them)
- Latte: `LatteDiscovery_*`/`LatteSlice_*` store classes written after the first reflection lookup are located, so
  forked workers no longer report them as not found
- Latte 2: `{php $x = 1}` and `{do}` assignments written with spaces are declarations, and `{block foo|upper}` is
  named `foo`
- Latte 2: the unknown-tag retry compiles the original tokens (`<textarea n:foo />` no longer fails with "Unexpected
  end")
- Latte: a file include inside a block is anchored at its own statement, and a block include only where every context
  agrees on the block's types
- Latte: vendor template-surface types (e.g. nette/application's `Template`) are a floor for template-class pairing,
  not a binding
- Latte: factory-provided variables follow the installed nette/application's template class and factory
- Forms: replicator rows follow the installed kdyby/forms-replicator (`getContainers()` is an `array` on 3.x)
- Forms: the stub restates the choice controls' `$disabled` property, and the vendor freshness gate ignores Nette's
  `@property-deprecated`
- Latte 3: the template compile cache follows the installed nette/caching version, so an upgrade no longer serves
  `{cache}` code printed by the previous bridge
- Latte 3: a `{cache}` tag whose bridge print carries no quoted key keeps the bridge's own print instead of failing the
  analysis with an internal error
- Latte: a template surface of a path-repository package linked into the vendor directory stays a binding when it lies
  inside `firstPartyPaths` (a monorepo), instead of being treated as a vendor floor
- Latte 3: a discovery or narrowing store kept inside a first-party extension's directory no longer changes the
  extension's harvest salt on every run
