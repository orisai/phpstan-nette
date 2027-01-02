Maintainer documentation; the user-facing guide is ../README.md.

# Tracing in this library

The tracing core is the package orisai/phpstan-trace (`OriPhpstan\Trace`): method summaries, the shared rich parse,
calls and callable values, object identity, scope access, includes, opaque calls, vendor bodies and their budget, body
models, composing paths and recording a trace are described in its
[tracing.md](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/tracing.md), its public API in
[public-api.md](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/public-api.md) and the variable writes,
reads and aliases it defines in
[semantics.md](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/semantics.md#variable-effects). This
file describes what this library builds on it: the Nette model and lifecycle (`src/NetteTracing/`), the domains (Latte
render contexts in `src/Latte/Bridge/Tracing/`, component attachment in `src/Component/Tracing/`, the component tree in
`src/NetteTracing/ComponentTree/`, forms in `src/Forms/Tracing/`, [forms.md](forms.md)) and the event handler sources.
Following calls, stopping at interfaces and the open and closed project are principles:
[principles.md](principles.md#follow-calls-to-prove-them), [principles.md](principles.md#stop-at-an-interface),
[principles.md](principles.md#closed-and-open-projects).

## The boundary with the core

- **One tracing engine.** All analysis across files, classes and methods runs on the core: the component tree, forms,
  containers, fields and Latte templates. A separate per-area walker is a deviation to migrate, not a design to extend.
  Data of the same paths is collected once and shared by the areas that need it (Latte consumes form shapes).
- **The core is framework-neutral.** Nothing in `OriPhpstan\Trace` names Nette, Latte, forms or components; a framework
  concept is a hook implementation here, never a special case there. A neutral contract a domain needs is added to the
  core first, then used here.
- **The domains use only the core's public API.** `tests/Architecture/TracingApiTest.php`
  (`testTheAreasUseOnlyTheTracingCoresPublicApi`) lists the core classes an area of `src/` may depend on: those without
  `@internal`. A new core class is internal until it is listed there, so a widening is a deliberate edit of that file.
  What an area needs of an internal class the core offers through a public one (`Summary\ScopeReach`,
  `Summary\KeptItems`). Tests may read the core's internals (`tests/Unit/Tracing/*` is ignored for
  `*.internalClass`); a dependent's test reading them uses an ignore of its own, not a public test seam.
- **Names.** The core's services, tags, options, result-cache meta keys, the `traceDump` rule identifier and its store
  directories (`%tmpDir%/orisai-trace/…`) are `orisai.trace.*`; it validates its options itself
  (`TraceConfiguration`), never through this library's `Configuration`. The tags this library defines for its own
  extension points stay `orisai.nette.*`: `orisai.nette.tracing.eventHandlerSource` (read by
  `NetteTracing\EventHandlerValues`) and `orisai.nette.firstPartyFileReader` (read by the discovery build).
- **First-party code is the paths given to PHPStan**, in the configuration or on the command line. One core service,
  `orisai.trace.projectPaths` (`ProjectPaths`), gives every domain the set; no option narrows it, nor do paths on the
  command line naming a part of the configured ones (a run over a few files must draw the line where a whole-project run
  does, and the stores key on it), and `excludePaths` stay inside it (a vendored library excluded from the analysis is first-party). A test whose
  analysed files are not its first-party code overrides the service (`Tests\…\Toolkit\FirstPartyPaths`).
  Whether a file is inside is `VendorBoundary`'s answer in every area, no area compares paths itself
  (`FirstPartyDefinitionTest`); a store keys on the paths by `Support\PathsIdentity`.
- **Who includes the core's configuration.** PHPStan rejects a configuration file included twice
  (`DuplicateIncludedFilesException`), so no dependent includes the core's `extension.neon`: phpstan/extension-installer
  includes it (it is a `phpstan-extension`), an application without the installer adds it. This package's own installs
  ignore it in the installer (`composer.json`) and include it through `tests/extension.neon`. The core names its tagged
  services, so a double include through other means merges instead of registering them twice.
- **Several domains on one walk.** Each domain runs its own walk, but a later domain (a query builder's SQL) may collect
  its data on the same run. So a new core interface or store does not assume one domain per walk: per-domain state keyed
  by domain and a per-domain "opaque here" answer; a store of traced results below a finished answer is keyed by the owning class
  or body, never by a domain's question. The component tree is the one shared sub-state: `FormsTraceState` holds a
  `ComponentTreeState`, `TemplateTraceState` and `AttachmentTraceState` implement `ComponentTreeHolder`; the hooks compose
  by delegation (`FormsTraceHooks` forwards to `ComponentTreeTraceHooks`) or through the helper `ComponentTreeModel`.
  The core's own shape for merged walks is in its follow-ups.

### Moving code between the packages

- PHPStan's phar loads the autoloader by its real path: a vendor directory shared by symlink loads the wrong project,
  and every profile's vendor directory needs `composer dump-autoload` after an autoload change.
- `SourceTreeDigest::of()` throws on a missing root, and `CodeVersionSaltReachTest` scans only `src/`: a reach into
  moved code is silently not checked. A salt covers every file the code it stands for can load; for the core under
  `vendor/` that is its package version.
- phpat rules that build a namespace from a constant (`self::ROOT . '\Tracing'`) are missed by a textual rename of the
  namespace; they then select nothing and stay green. Prove that each rule still bites after a move.
- An `excludePaths` entry without `(?)` aborts the analysis when its path is gone.
- Code comparing a literal prefix by its length (`TraceRecording::isDebugFunction()`) keeps a stale length after a
  textual rename unless it computes the length from the constant.
- Unnamed tagged services register twice when two configuration files including the same file are loaded; named
  services merge.
- A change in the core a dependent needs is pushed to the core first; the dependent's CI then resolves the new
  reference of `1.x-dev`.

## How this library extends the core

A tracer extension is code driving the core's `Composer` over a class with the `TraceHooks` it needs, composed in code
by the area that needs it (there is no registry of extensions through DI):

- `NetteTracing\Lifecycle` drives the composer through `invoke()`/`invokeNamed()` ([The Nette lifecycle](#the-nette-lifecycle)).
- `NetteTracing\NetteModel` answers `models()`, `boundaryCall()`, `callsBack()`, `terminates()` and `condition()`
  for the hooks built over it.
- `NetteTracing\SmartObjectEvents` answers `eventHandlers()` (pinned by `SmartObjectEventsParityTest` against the real
  `SmartObject::__call()`), with the `NetteTracing\EventHandlerSource`s ([Event handlers](#event-handlers)).
- The domains: `Latte\Bridge\Tracing\LatteTraceHooks` over the Nette model, `Component\Tracing\AttachmentTraceHooks`,
  `NetteTracing\ComponentTree\ComponentTreeTraceHooks` and `Forms\Tracing\FormsTraceHooks` over the tree's hooks.
- `BodyCollector`s, run once per body whichever trace asks: `NetteTracing\SignalWiring`,
  `Latte\Bridge\Tracing\TemplateClassSites`.
- `Latte\Bridge\Tracing\ScopeValueTyper` is the core's `ExpressionTypes` for every trace ([Typing values](#typing-values)).
- `Support\MagicProperties` answers `TraceHooks::magicAccessor()` for nette/utils' SmartObject properties. A magic
  property is read and written through its getter and setter in every domain (forms, the component tree, attachment,
  Latte), so an overridden `getTemplate()` is traced where `$this->template` is read. A domain lacking it is a gap that
  is closed even where no current code hits it.
- An extension names its own objects by any string without the core's `@` prefix: the tree `cmp:<parent>/<name>`,
  Latte `own`, `created`. The domains rely on the core's representations as they are (the ids, the heap, path variables
  as strings).

## Parses

Every consumer reading bodies parses through the core's `orisai.trace.sharedRichParser`: the method summaries and Forms
(`formShapeRecordingRichParser`, through which `CalleeShapeResolver`, `FileFactIndex` and `ContainerModel` parse).
Forms' `RecordingParser` sits above it and records every read file, a parse served from memory included, so what a
shape depends on is recorded. A file it cannot read gives no statements: an unresolved callee or method for Forms, an
opaque call for tracing (`ForeignParserTest`), never a body that adds nothing.

- **Nothing mutates a shared node.** The rich visitors set their attributes while parsing; Forms clones a method before
  it rewrites one (`PropertyFormAccess`); the Latte postprocessors change only the compiled template's own AST, which
  `currentPhpVersionSimpleDirectParser` parses apart.
- **A declaration's name is read through `Support\DeclaredNames` only** (`null` for an anonymous class). PHPStan's
  `AnonymousClassVisitor` replaces the named `Class_` by an `AnonymousClassNode` whose typed `namespacedName` stays
  uninitialized until PHPStan reflects that class in the same process; a process reading a file it did not analyse (the
  discovery build, the template-property judge reading test code) throws on a direct read. `DeclaredNamesTest` fails on
  a direct read of `namespacedName` elsewhere in `src/`; `TemplatePropertiesAnonymousClassSpawnTest` pins the case in
  `projectType: open`.
- **Outside the first-party paths the core and Forms parse differently**: the core with `php8Parser` (PHP 8 grammar, no
  rich visitors), Forms with the shared rich parse (the configured grammar). Such a file is parsed once per parser. One
  rich PHP 8 parse for both would change what Forms reads on a project analysed below PHP 8.
- **The discovery build releases what it parsed.** `PreAnalysisIndexBuilder::build()` releases the summaries and parses
  once it is over (its facts are in the Latte analysis cache, the workers walk on their own) and between two classes once
  the walks read more files since the last release than PHPStan's AST cache keeps (`cache.nodesByStringCountMax`). A
  release forgets the memos keyed by node identity outside the summaries with them (`AssignedValueTyper`'s locals and
  declarations, `SmartObjectEvents`' handlers: `RenderContextTracer::release()`), as a freed node's id can be taken by a
  new node ([object-identity.md](object-identity.md)).
- **Read-ahead.** Before its walks the build reads every first-party file once, in path order
  (`PreAnalysisIndexBuilder::readAhead()`): each `FirstPartyFileReader` tagged `orisai.nette.firstPartyFileReader`
  (`RegistrationFactsReader`, `EventAppendsReader`, `MethodCallsReader`) gets the file while its parse is the recent one
  and is told when every file was read (`finish()`); the non-rendering classes and scripts get their facts there
  (`DiscoveryRecordSource::nonRenderingFactsFor()`; a computation returning null keeps nothing,
  `PhpFactsCache::rememberUnlessDeferred()`). Forms reads its registration facts in that pass
  (`RegistrationIndex::prime()`, the files of its universe in the order of the fold, so the first of two files of one
  source records the shared entry's dependencies as the fold does) and writes its per-file entries also when nothing
  folds. Each reader keeps what it takes under its own keys and salts; a `StoringFileReader`'s work on a file the
  forked build's workers do ahead and store ([performance.md](performance.md#parallel-pre-analysis-build)). A file no renderer reads is parsed once, and
  nothing is parsed twice while the kept files hold the project (`DiscoveryBuildParseCountTest`).
- `OneParsePerFileTest` asserts that a corpus Forms and the Latte tracing both read is parsed at most once per parser,
  PHPStan's analysis included; `SharedParseParityTest` pins that the wired summaries compute the same render facts as
  summaries over their own parses (`App`, `Fleet`).

Measured on `tests/Unit` as one project, cold, interleaved three times:

| Change | Setup | Without | With |
| --- | --- | --- | --- |
| release after and within the build | 1718 files | main process kept 403 MB, build peak 400 MB, `--debug` peak 818 MB | 267 MB, 292 MB, 635 MB; as fast, 2 of 1451 files parsed once more |
| read-ahead | 1760 files, folding through `Fixtures/ReadAhead`, load 4 → 2 | 21.6–21.9 s, peak 303 MB, held 275 MB, 1268 files parsed twice | 18.7–18.9 s, 261 MB, 222 MB, 674 |
| read-ahead | 1746 files, no fold, load 1–1.4 | 15.8–16.4 s, peak 295 MB | 19.5–19.7 s, 262 MB (the price: every file's registration facts, 670 walked files parsed twice); a `--debug` run 93.4 s and 93.1 s |

Findings and persisted caches are identical in every row.

## What the domains do with what the core hands them

### Domain objects and identity

- The Latte domain names the renderer's own template (`own`), the one an override of `createTemplate()` builds
  (`created`), a template `createTemplate()` returns elsewhere (by the local it is assigned to, or by the call), and the
  engines of templates. The component tree names a component by its parent and name (`cmp:<parent>/<name>`,
  `cmp:<parent>/*` for a name that is no literal), an object whose fields `holdsFields()` keeps like an allocation's.
- An object the core has no identity for (`ValueId::UNKNOWN`) keeps a join with a known one open: the tree holds it as
  the child of an unknown object, a call on it besides a known receiver changes the known one only maybe (an add is
  `maybe`, a removal is not exact), a factory returning only it creates the open container of the declared class, a form
  that may be it has every field possibly present (`UNRESOLVED_ORIGIN`).
- A domain naming an object positioned at a call (the tree's container a call creates, a control nette/forms' factory
  adds) passes the frame, so its objects are told apart per call chain as the core's allocations are.
- `TraceHooks::iterated()`: the children of a `getComponents()` for the component domains.

### Scope access and includes

A statement reaching the locals by other means than their names (`Summary\ScopeReach`) or an include is handed to
`exposed()`: the Latte domain opens what it reaches (by `include` for an included file or evaluated code, as stored
otherwise), the attachment domain takes it as escaped and every local the include's answer names as possibly replaced
(poisoned). The core leaves a local holding an object of unknown origin besides its own where the statement may write
it: an include whose answer names no files or whose files may write it, `eval()`, `extract()`, `parse_str()`, a variable
variable. The include contract (`IncludeResolver`, tag `orisai.trace.includeResolver`) is the core's; every domain
follows its exposure: the forms trace (a local form, a `createComponent<Name>()` form), the component tree (`$this`
exposed in a constructor opens the tree), the Latte domain (`$this` reaches the renderer's own template), the attachment
domain. Pinned by `IncludeResolverSpawnTest` (a fixture resolver naming targets by a comment on the include's line, one
fixture per domain) and `IncludeAnswerInvalidationSpawnTest` (an edit of a target changing the answer reaches the warm
run as the cold one, for a target PHPStan analyses and one it does not). Forms salts its store with the registry's
digest (`FormShapeCache`'s code version, `config/forms.neon`).

### Opaque calls and stores in the Latte domain

The Latte domain opens every template object an opaque call is handed: the template or its engine, the renderer holding
its own template (`$service->setUp($this)`), one nested in an array, captured by reference (`use (&$template)`), or
reached through an object holding it — each opens its variables, filters, functions and tags
(`CallableFact::OPEN_UNREAD_CALL`). A template object assigned anywhere but to a local or a field of an object the trace
keeps (a property of the renderer, a static property, an array element) opens the same way (`CallableFact::OPEN_STORED`),
and so does one a stored closure captures by value (`$this->onChange[] = function () use ($template) {…}`): the closure
may run at any time. A stored closure capturing only the renderer is read where it runs (a signal, an event).
`[$this, 'method']` runs as an arm where it is handed over, so it hands nothing. A template method the domain reads by
its effect (`TemplateApi::METHODS`: `render()`, `addFilter()`, `setParameters()`, …) is never opaque, whatever class the
receiver is typed with. Consumers then report `possibly…`, with the tip `hands the template to code the trace does not
read` or `stores the template where the trace does not follow it`, and `hands itself …`/`stores itself …`
(`CallableFact::OPEN_RENDERER_*`) for the renderer. A receiver typed nullable resolves on its class, and a value that is
the traced renderer (`$this`, a parameter bound to it through `checkAll($this)`) dispatches on the renderer's class.

### Typing values

`ScopeValueTyper` types an expression with PHPStan's scope at it, from one core scope walk of the PHP body holding it
(`ScopeWalks::ofBody()` through `ScopePass::stage()`, `ScopeWalks::ofFile()` for a script), entered for the declaring
class (a trait method per using class, under its alias); the closures a body declares are walked with it. It types
Latte's template values, the forms trace's receivers and constant strings; compiled templates are never typed here
(PHPStan analyses them). The body holding an expression and the store key's rest of the file (`locate()`, `context()`)
and the kept expressions (`wanted()`: assigned values, array item values, arguments, a method's receiver) are its own
selections. The walk returns the files the types depend on (sorted, the body's own file left out; the typer adds its
own and hashes each) and the classes extension values depend on (`NodeScopeWalk::dependedOnClasses()`). A pass cut by
an open question is computed under `OpenQuestions` (`computing('scope pass')`, a frame per memo key); what the walk fed
is kept (`ScopeStage::keep()`) only when the pass is storable, so a provisional walk feeds no body's scope tier.
`WarmRunCostSpawnTest` pins that a warm run computes no pass.

`AssignedValueTyper` types without a scope what the trace needs to dispatch (which class a call goes to, whether a value
is a Latte engine, the constant names of located templates): a typed property, a local, a parameter, a `new`; its inline
`@var` applies to the whole body. A template value is typed by a scope entered for the class declaring the body (a
limitation, [below](#known-limitations)).

## Vendor bodies

Nothing inside a body outside the first-party paths is reported. A vendor body is followed when the traced object runs
it or a traced value is handed to it, unless a tested model answers for it. A tested model takes precedence over
following: it is backed by tests that run the real vendor logic, so a vendor upgrade that changes it fails a test.

- `skipsCall()`: what the Latte domain accounts for apart (the resolved `createTemplate()` override).
- `NetteModel::models()` claims every method declared by `NetteModel::MODELLED_CLASSES` (nette/component-model's
  `IComponent`, `IContainer`, `Component`, `Container`, nette/application's `Component`, `Control`, `Presenter`, their
  `SignalReceiver`, `StatePersistent`, `Renderable` interfaces, the template factories, whose template is a fresh one
  `FactoryProvidedVars` models, and the value objects that keep a component only to read it: `Link`, `LinkGenerator`,
  `ComponentReflection`, `MethodReflection`). Responses (`TextResponse` renders the template it keeps),
  `Nette\Utils\Callback` (it can invoke what it is given) and forms are not modelled by it. A method PHPStan's
  `earlyTerminatingMethodCalls` names outside those classes is followed and then ends the path.
- The Latte domain claims the template and engine methods it reads by their effects (`TemplateApi`); every other
  template method (`setTranslator()`) is followed. The component tree claims nette/forms
  ([The component tree](#the-component-tree)).
- A followed body's calls are late-bound, so a `$this->getTemplateFile()` in a vendor body resolves on the first-party
  subclass, and the file a vendor fallback computes (`$this->templateFile ?? $this->getOriginalTemplateFile()`) is read
  as its alternatives — the override's literal and an unknown file (`TemplatePathResolver`).
- The template class is read off the same bodies: a `createTemplate()` inherited from outside the first-party paths that
  the Nette model does not claim runs as the class's own and is read for the class it creates
  (`parent::createTemplate(LibTemplate::class)`, `return new LibTemplate(…)`), its file in the read set. A template
  surface only nette/application's classes declare is the floor; one any other class declares (a library's base
  control) is a binding.
- A followed vendor file is an input of the facts (`getReadFiles()`, so a vendor update recomputes them) but never a
  class a generated template references: the discovery references name first-party read-set files only
  (`VendorFollowingWarmRunTest` runs a consumer-like project cold and warm).
- **No class of the analysed project is loaded.** PHP would run its file, and one PHP cannot compile ends the process
  with every other finding. Ask PHPStan's reflection: `ReflectedClasses` for a class named by a string,
  `PropertyDefaults` for a default and `ConstantValues` for a constant, as PHPStan's reflection loads the enum of a case
  it evaluates (`getDefaultValue()`, `getConstant()`). `ClassLoadingRule` reports what may load a class; each exception
  is listed with its reason in `tools/phpstan.common.neon`: the container and the engine the configured loaders return,
  with the classes they create, are objects the analysis runs. `LoadedClassesSpawnTest` proves it on a project whose
  files record being run.

Pins against the installed vendor: `ModelledNetteMethodsParityTest` runs a real presenter (the methods the model takes as
changing no template — `link()`, `getParameter()`, `redrawControl()`, `getComponent()`, … — leave the sent template's
parameters and filters as they are; `redirectUrl()`, `sendJson()`, `sendPayload()`, `sendResponse()`, `terminate()`,
`detectedCsrf()` render nothing; `error()` throws; `sendTemplate()` sends the template it is given), with the lifecycle
parity tests (`ViewMutationParityTest`, `SetFileParityTest`, `LifecycleStepsParityTest`, `LifecycleOrderParityTest`,
`RequiresParityTest`, `CompleteTemplateParityTest`). `NetteModelFreshnessTest` reads the installed sources of the
modelled classes: a method reaching a template or running code it is handed (a dynamic call, `Arrays::invoke()`) must
be one the model is reviewed against. `TemplateApiParityTest` runs the claimed template methods.
`OpaqueCallTracingTest` pins every pattern on replicas outside the first-party paths (`Fixtures/Outside`), `PrecisionTest`
the never-returning calls, the terminating arms and trait aliases through the Latte domain.

### The budget

The core caps vendor depth (`Composer::MAX_VENDOR_DEPTH`, 8), vendor entries (`MAX_VENDOR_ENTRIES`, 512) and bodies
entered per trace (`MAX_BODY_ENTRIES`, 4,096). A domain answers a spent trace open, never certain: the forms projection
opens every container for `ComponentTreeState::BUDGET` (`UnknownReason::TRACE_BUDGET`, which `dumpComponent()` names),
`TracedComponentChildren` opens every container of the tree, the attachment and template domains keep the opaque calls'
answers. `TraceBoundsTest` pins a fixture entering more than the budget (`TracedFormShapes::spentTraces()` counts the
spent traces) and stays as it is. The cap is a guard, not a tuning knob: the largest legitimate traces enter 1,371
bodies (the Forms inference fixtures) and 151 (a generated application with a vendor data grid per two grid controls).
The vendor budget is per trace, so which call spends it depends on the order the lifecycle reaches the calls in, which
is deterministic; a budget per call would not bound the trace. The tested models (`NetteModel`, `FormFactories`)
keep the common vendor bodies out of it.

## Body models

The core's contract is `BodyModels` (tag `orisai.trace.bodyModels`), a public, framework-neutral extension point. A
model is PHP code, written like a test stub, and is preferred over a hook API for describing a body: it stands in for
the body it replaces and carries that body's standing (a model of a first-party method is judged as first-party code,
one of a vendor method as vendor code). What it leaves uncertain it states itself, through a small vocabulary of
functions the trace recognises by name (`maybe()`, `anyName()`, `unread()`). It is matched by declaring class and
method and covers subclasses that do not override the method, and those that do when the model's method has
`@orisai-trace-model-overrides`. A model is trusted input: it salts every store whose answers it can change. This library's uses:

- `NetteTracing\Model\NetteBodyModels`, files under `models/`: Kdyby's replicator (`createOne()`, `createDefault()`,
  `getContainers()`, `attached()`, `loadHttpData()`: the next free index `anyName()`, the forced rows of a submitted form
  a `while (maybe())` loop, the rows by the package's own filter, the attach guard of an application form with
  `getForm()` for the SmartObject `$this->form`, the rows the submitted data names a `while (maybe())` loop of
  `anyName()` rows), pinned on Kdyby 2.0 and 3.0 by `KdybyReplicatorBodyModelTest`; the constructor of nette/forms
  controls (caption, rules, value and the monitor loading the submitted value, without the `Html` elements), pinned per
  nette/forms line by `NetteFormsBodyModelTest`. `SubmitButton::setValidationScope()` is not modelled: the scope it keeps
  is what the validated values of a handler read, and nette/forms 3.1 throws on a name where 3.2 reads it, so one model
  fits no line. `Nette\Application\UI\Multiplier`'s constructor and `createComponent()` run the factory kept as given,
  so its callable is entered like any other (`NetteApplicationBodyModelTest`); `ComponentTreeModel::withArrowResult()`
  gives the call of an arrow function its expression as the result.
- `TraceHooks::replaces()`: the forms domain answers a first-party add method with one `@orisai-nette-form-adds` or a
  `@orisai-nette-form-replicator` (on the method, or on the replicator class it declares it returns:
  `ControlAnnotationValueTypeReader::replicatorMetaForMethod()`) for which the catalog's container factory exists
  (`CatalogContainerFactories`), so the call creates the declared class under the name argument and, for a replicator,
  keeps the row factory of the tag's argument (`FormsTraceHooks::keepRowFactory()`). Pinned by
  `TracedFormShapesTest::testATaggedAddMethodIsItsTag()` (a body adding another child is not read).
- The add index reads models the same way (`Component\Adds\ReplacedBodies`, implemented by
  `Component\Tracing\ModelledMembers` over `BodyModelRegistry`): the bodies a model replaces are not read, and the model
  file of a first-party class is read as that class's code, its class named as the modelled one spelled as the model's
  source spells it (a lower-cased name is located only once the class was loaded under its own, so a lookup by it would
  answer by what the process reflected first).
- `ModelVocabularyTest` pins `maybe()`, `anyName()` and `unread()` on a first-party model; `BodyModelSpawnTest` that a
  changed, added or removed model re-analyses the project. `orisai.trace.traceModelledBodies` off is the differential
  check: the fixture suites pin what the full trace gives and must stay green with the models on.

## Recording a trace

A dump is a debugging aid: it records on demand, changes no answer and stores nothing. The core owns the recording
(orisai/phpstan-trace `docs/internals/tracing.md`, "Recording a trace"); `dumpTrace()` (`orisai.trace.traceDump`) reads
a domain's own trace where a `TraceDomain` runs one, else a neutral trace of its own. This library contributes:

- **The forms trace** (`Forms\Tracing\FormsTraceDomain`, tag `orisai.trace.traceDomain`) for a value of a forms
  container or control class: `TracedFormShapes::traceForDump()` runs the body holding the call as `local()`,
  `script()` and `functionLocal()` do (the same hooks, the same entry state), with the dump attached and counted toward
  no statistic. The open reasons a dump names are the component tree's of each container and, for a field, a written
  value or items the trace lost (`FormsTraceDomain::openReasons()`).
- **The component tree's trace** (`Component\Tracing\ComponentTreeTraceDomain`) for a value of any other component
  class: `TracedComponentChildren::traceForDump()` runs the body holding the call with the tree trace's hooks and entry
  state, its overrides not held to one class, with the dump attached and counted toward no statistic. The open reasons
  are those of each container (`ComponentTreeTraceDomain::openReasons()`).
- **The Latte trace** (`Latte\Bridge\Tracing\LatteTraceDomain`) for a template object or a Latte engine:
  `RenderContextTracer::traceForDump()` runs the body holding the call with `LatteTraceHooks` and the entry state of
  `contextsFor()` (the template `createTemplate()` builds) or of `contextsForScript()`, without the lifecycle, with the
  dump attached and recording nothing of the tracer's own. The domain knows template objects by role, not by
  allocation, so the dump follows its ids of its own. The open reasons are the openings of each template object's
  registry and those of each container (`LatteTraceDomain::openReasons()`).
- **Labels** through `TraceLabeller` services (tag `orisai.trace.traceLabeller`): `Forms\Tracing\FormsTraceLabeller`,
  `NetteTracing\ComponentTree\ComponentTreeTraceLabeller` and `Latte\Bridge\Tracing\LatteTraceLabeller`, which see only the call and the method the trace
  resolved it to, never a domain's state.

The domains' traces run nothing for a dump call (the core's analysis-only functions), so a file with dumps gives every
other rule the same findings (`TraceDumpNeutralityTest`).

## Branch outcomes and statement order

The core hands a domain each condition code is entered on, after it ran (`Compose\ConditionOutcomes`, splitting `!`,
`&&`, `||`, `isset()` of several and comparisons with `true`/`false`), and the effects of a split statement where they
run (`Compose\PositionEffects`).

### Conditions

Implemented by `AttachmentTraceHooks::assume()` (the clone proofs, the reads the attachment trace observes) and
`ComponentTreeModel::assumed()` (both domains, the class answers of the tree):

- **A guard on a component's parent**, `$form` holding objects the trace follows: `$form->getParent() === $c` (either
  side; `!==` entered false) proves the one object `$c` holds one of the objects `$form` may be as a child under a name
  not known (`ComponentTreeState::withGuardedChild()`). `==` proves nothing (a loose comparison of objects compares their
  properties); a guard naming another object proves nothing for it. Entered false (`!==` true, `==` false, `=== null`
  true, `instanceof X` false, `lookup(X::class, false) === null` true, a falsy `getParent()`/`lookup()`), with `$form` one
  object: no name of the containers ruled out holds it; a name holding it for certain makes the arm unreachable, a name
  holding only it on a closed container is absent, an open one keeps the name possible. `lookup(X::class, false) === $c`
  true and `getParent() !== null`/`instanceof X` true prove no parent by name.
- **A check of a child by a literal name** (`isset($c['x'])`, `$c->offsetExists('x')`, `$c->getComponent('x', false)`
  truthy, compared with null, assigned in the condition, or `instanceof` true) on the one container `$c` is: entered true
  the name is present, held by what the adds held (plus an object the path does not know where the container is open),
  entered false it is absent; an outcome the tree contradicts for certain makes the arm unreachable. A name the path took
  out or a check found absent is absent whatever else an open container may hold. The class answer (what the constructor
  leaves) does not judge an `isset($this['x'])` inside the constructor.
- **The `??` fallback arm is "not set, or set but the read gave null".** A component container's read never gives null:
  `offsetGet()` of the component model's `ArrayAccess` declares `: IComponent` on every supported line, which an
  override keeps by covariance. So `assumed()` refuses `$c['x'] === null` true on the one container the trace follows
  and holds nothing on it false; a plain array, a foreign `ArrayAccess` and a container the trace does not follow are
  not refused (`CoalescedReadControl`).
- **What undoes a guard** (the core leaves invalidation to the domain; each pinned in `FormCloneBranchOutcomes`):
  `removeComponent()` of the child or of an object not known (`ComponentTreeModel::removed()`); an `unset()` or
  `offsetUnset()` of a name that may hold it, of a joined name, or of anything on a container the tree does not follow;
  `setParent()`, `addComponent()` or `removeComponent()` naming the child (`AttachmentTraceHooks::transition()`); the
  container or the child handed to code the trace does not read (`opened()`), and every later call while either has
  escaped (`beforeCall()`); the container opened for any reason. A body the trace reads is followed.
- **PHPStan's narrowing stays**: `ExistenceGuard` and `FormReadJudge::guarded()` guard reads of forms shapes, template
  reads and reads the trace does not observe; the hook adds what the scope loses (a call between the guard and the read)
  and the false arm.
- **An arm the trace proves unreachable**: no path enters it, nothing flows out; a finding inside it that stands for what
  the trace would hold there is not reported, other rules' findings stay, the arm is never reported as dead.
  `AttachmentTraceHooks::getOutcomes()` counts, per condition and outcome of the traced body itself, the paths handed and
  refused (none once the budget is spent); `RefusedArms` proves an arm refused where every path entering it was, the
  condition split as the core splits it, for if/elseif/else arms, a ternary's arm, the right operand of `&&`/`||`, a
  match arm (`match (true)` read as its conditions) and the rest of a statement list after an `assert()` or an `if`
  whose arms not ending the list were refused. Used by `FormCloneRule` and the component existence rule
  (`RefusedArmsControl`, `FormCloneRefusedArms`). Only proven unreachability counts: an arm settled by
  `AttachmentTraceHooks::condition()`, a body not followed or a spent budget keep the defaults.

The deferral of a clone under a presence check on `$this` built on these outcomes is in [forms.md](forms.md).

### The order within a statement

A domain's state follows PHP's order within a statement. A domain implementing `PositionEffects` gets `assigned()` at
each `Ir\Assignment`, `called()` at each call written in a split statement and `splitLeaf()` instead of `leaf()` at its
end, which is left exactly `Leaf::getCompleted()` (the root assignment); a statement the core does not split goes to
`leaf()` whole.

- **Attachment**: an attachment by `$c['x'] = $component` and a local's exact object are taken in `assigned()`, so a
  `getForm()` later in the same statement answers as separate statements; `called()` does nothing; `splitLeaf()` reads
  the completed assignments only, and an element store `assigned()` took is not attached again.
- **Latte**: a nested assignment's effect (a template variable, a local's template) is read in `assigned()`, a render or
  a `setFile()` in `called()`, and the end reads neither again. A statement the core does not split is read in PHP's
  evaluation order (`TemplateEffects::nested()`): a `setFile()` nested before a render gives the render its file, one
  after it does not, one in a part that may not run (a later operand of `&&`, `??`, a ternary's or match's arm, after a
  nullsafe) sets a file no path knows.
- **Component tree and forms shapes** stay on `leaf()`: their effects are calls the core already orders, and their
  `leaf()` work (a container escaping into an array or a property) answers as the separate statements.
- Pinned by `StatementOrderAttachment` in the attachment soundness test and `StatementOrderControl` in the Latte
  bridge's.

An answer kept for one call (an accessor's attachment verdict, a call's traced result) is keyed by the call's end
offset: the calls of a chain (`$a->b()->c()`) all start where it starts, no two end at one offset
(`ChainedAccessorAttachment`, `ChainedCallResults`).

## No answer depends on which ran first

No answer, stored entry or finding depends on which process or which question ran first. The stores share the core's
bookkeeping `OpenQuestions` (forms answers, local bodies, component-tree answers, scope passes):

- **Questions of a cycle are unknown to each other.** Two questions asking each other are each computed with the other
  cut, whichever is asked first; what was computed before the cycle was known is provisional and asked again; no
  fixpoint.
- **A scope pass is valid where the questions it consulted are cut as they were** and the same ones of the expressions it
  asked type extensions for are being resolved around it: one that consulted no cut question, with none of them
  resolved around it, is stored with the questions it consulted and used only where none of those is cut; any other is
  kept in the process for where what decided its cuts is the same (`OpenQuestions::holds()`) and never stored
  ([forms.md](forms.md#no-answer-depends-on-which-ran-first)).
- **The answers of a cycle are stored together**: an answer cut only by itself is stored as any other; the members of a
  cycle are stored once every member has an answer computed with the others cut, each entry valid while the files of
  every member are. A warm or cold run with the store kept computes none of them again.
- **A cycle is completed eagerly**: where its first member settles, the members still missing an answer are computed at
  once, detached from the asking frame, as where each is asked first (`OpenQuestions::detached()`).
- **A value is stored unless it is provisional**: a value nothing but its own question was cut beneath is the same for
  every asker in every order; the cuts of a completed cycle belong to the member answering with them, so the frame asking
  a member is not cut by them (`lastStorable()`, `absorb()`). Only a value computed while a question it does not own was
  open, or inside a guard with the guard cut, is never stored.
- **A re-entry guard's cut is its own** (`OpenQuestions::guard()`, used by `ContainerModel`'s event closure form and
  button form): cut for itself only, where it re-enters with no question asked in between, never a member of a cycle;
  what is computed above it with it cut is provisional and never stored (a store keyed by the guard's cut is not built);
  re-entered through a question it runs again, nested, so the question is answered as where it is asked first.

## The Nette lifecycle

`NetteModel` (verified against nette/application 3.1, 3.2 and 3.3 — `Presenter::run()`, `Component`, `Presenter`)
models the vendor calls a body does not enter: `setView()` and `changeAction()` set the view (and the action) of the
path, a dynamic argument an unknown one; `switch()` (3.2+) aborts to a re-dispatch; `sendTemplate()` aborts with the
template sent; `redirect()`, `redirectPermanent()`, `redirectUrl()`, `forward()`, `sendResponse()`, `sendJson()`,
`sendPayload()`, `terminate()` and `detectedCsrf()` (a `redirect('this')`, or `error()` without a link) abort with a
response that renders nothing; `error()` and a vendor method in PHPStan's `earlyTerminatingMethodCalls` throw. It decides
a condition on the presenter's own action or view (`$this->action`, `$this->view`, `getAction()` without the
fully-qualified flag, `getView()`, compared by `===`, `==`, `!==`, `!=` with a literal, `in_array()` with a literal
list, `!`, `&&`, `||`) and `true`/`false`; every other condition is unknown. Its request effects apply to a call on
the traced object only: in a foreign body they run on. `canonicalize()`, `lastModified()` and `restoreRequest()` may
respond or run on, and both are paths (`NetteModel::MAY_RESPOND`).

What ends a path, and only the arm making it: `throw`, `exit`/`die`, a call of a method returning `never` (native or
`@return never`), a method `earlyTerminatingMethodCalls` names for the receiver's class or an ancestor (an override such
as `sendResponse()` too), each after its body ran when it is read, as it may change a traced value before it ends the
request (`PrecisionTest::testNeverReturningMethodsRunBeforeTheyEndThePath`), and the modelled calls above. A path that
renders nothing does not lower the certainty of the paths that render. A conditional call, or one in a `catch`, leaves
the other paths running (`PrecisionTest::testTerminatingCallsEndOnlyTheArmsMakingThem`).

`Lifecycle::presenter()` runs one path per action — every method-derived view and every view a template file gives (an
action needs no method), each traced on its own so a defect on some paths only is reported. A view `setView()` writes is
no action of its own: it is reached from the path writing it. An action `changeAction()` or `switch()` writes is the
path's action from there on, so written before the action step it decides which `action<Name>()` runs. What each does
in every step is taken from the real framework per supported version (`LifecycleStepsParityTest`). A presenter none
names an action of, abstract or not, runs one path for an action nothing names (`Lifecycle::UNKNOWN_ACTION`, whose
convention template is no template the analysis knows and which no condition on the action decides). An abstract
presenter's templates are judged through its concrete subclasses. The steps:

1. the constructor, the public `inject*()` methods (name order; inject methods and properties are additional
   constructors); after them the action and view are set again, as `Presenter::run()` sets them only then, so a view
   written in the constructor or an inject method has no effect;
2. `checkRequirements()`, `startup()`, `action<Action>()` of the path's action (a `switch()` re-dispatches, up to five
   times, `Lifecycle::MAX_SWITCHES`; one anywhere but in an action or a render method fails the request, 3.2+);
3. the signal: none, or one of the public `handle<Signal>()` methods and the callbacks the class wires to a form or
   button event or to an `on<Event>` list of another object (`$grid->onReload[] = …` in a component factory), each an arm
   whose registrations are maybe `in the signal handler …, which not every request runs` (`SignalWiring`: a pass over
   each body of the class — its own and inherited first-party methods, the private ones of its ancestors, the
   overridden ones a `parent::` call reaches —, no body no path runs);
4. `beforeRender()`, `render<View>()` of the path's view, `afterRender()`;
5. `shutdown()` on every sent or responded path; the sent template is rendered after it, as `TextResponse::send()` does
   after `run()` returns.

Each action, render and signal method runs as `Component::tryCall()` runs it — public, not static, not abstract, after
`checkRequirements()` is given its reflection (`Lifecycle::tryCall()`); on 3.2+ `#[Requires(actions: …)]` of the class
(checked before `checkRequirements()`) or of the method fails a path whose action it does not list, as `AccessPolicy`
does with `error()` (`RequiresParityTest`; the other arguments leave the path running). A path aborted with a template,
or running to the end, is sent with its view (on 3.3 after a first-party `completeTemplate()` override ran with the
template bound to its parameter, `Composer::invokeWith()`, `CompleteTemplateParityTest`). A path that redirects renders
nothing and takes no part in the class-wide join of what the paths register (`RenderContextTracer::rendering()`), unless
no path sends a template; a response the trace cannot tell from a template render (`sendResponse()`) takes part.

Each path carries its step (`NetteModel::VAR_PHASE`, `Lifecycle::PHASE_*`, and external for a method called from
outside), set before each step; a path ending with a response keeps how (`VAR_RESPONDED`: a response or a redirect), in
which step (`VAR_RESPONDED_IN`) and at which call (`VAR_RESPONDED_AT`), so paths ending differently stay apart where they
meet in `shutdown()`.

`Lifecycle::control()` runs one path per public `render<Part>()`: the constructor, the public `inject*()` methods as one
arm that may or may not run (the container calls them only for a control created as a service with inject enabled, which
is container state the trace does not read), the signal, the method; the template renders at its explicit render calls.
`Lifecycle::external()` runs a method after the constructor only: every public method of a class that is neither, and
every first-party method no path entered (called from outside at a time nothing proves); a presenter's own lifecycle hook
no path entered runs in its own step (`Lifecycle::presenterPhaseOf()`). In a closed project, and for a private method,
a method no path entered runs only where the call index finds a call of it (`RenderContextTracer::mayRun()`,
`Latte\Bridge\Callers\MethodCallIndex`, `PossibleCallers::isCalledOnlyAsWritten()`,
[principles.md](principles.md#uncalled-methods)). Code no path enters contributes nothing (no template file, signal
wiring or template class).

## The Latte domain

`RenderContextTracer` composes the lifecycles for the render contexts, the class-wide registrations (template
variables, filters, functions, the sites opening those sets, the render sites) and the lifecycle sites.
`RenderFactsAssembler` ([latte.md](latte.md)) assembles the render facts from what the trace observes and follows no call
of its own; `TemplateRecognizer` (template receivers, callables, `setFile()` arguments) reads the statements for the
hooks.

- **Lazy reads.** A read of a child the path does not hold (`$this['grid']`, `getComponent('grid')`,
  `isset($this['grid'])`) runs its `createComponent<Name>()` there, entered for `$this`, so what the factory sets on the
  own template is set on the paths reading the child before the render, `maybe` where the read is conditional; a later
  read runs nothing. A held child is the object its factory returned; a child the path does not hold names no object.
  Every factory also runs as a signal arm (`in a signal of the component <name> of Class, which not every request runs`),
  so a factory no lifecycle path reads reaches the render as `maybe` (`LazyReadFactoryTest`); a form's `onSuccess`
  closure a factory appends runs in that arm, so a `setView()` in it is effective.
- **Template class.** `LatteTraceHooks::getBodies()` keeps the methods a path ran; `TemplateClassCandidates` reads the
  template class and the control `createTemplate()` is given off them (a per-body `TemplateClassSites`), first-party ones
  and the resolved `createTemplate()`, in the order of the class chain, the files and the lines. A body no path runs
  names nothing (`TemplateClassParityTest`).
- **Lifecycle sites.** `LatteTraceHooks` records each `setView()`, `changeAction()`, `switch()` the presenter runs on
  itself (`boundaryCall()`), each `setFile()` and each render with a file argument (`leaf()`) as a site (`getSites()`:
  kind, file, line, the literal view or the classified file argument), marked run on the path in its step
  (`TemplateTraceState::withSite()`; a join keeps a site certain only where both paths ran it). A site reached in the
  constructor, an inject method or `shutdown()` through a public method an outside caller may call is also run from
  outside. `getLifecycleStates()` hands back where every path ended (the way into the class, the view sent, how it
  responded, whether it failed, the sites it ran); the `createTemplate()` override's own paths are a step of their own.
  `LifecycleSiteFacts` reads the view, mutation and `setFile()` facts off them ([latte.md](latte.md)).
- **Effects.** `TemplateEffects` reads a statement's effects on template objects by origin: `own` (`$this->template`,
  `$this->getTemplate()` and locals from them), `created` (inside a `createTemplate()` body), a local assigned from
  `createTemplate()` elsewhere (starting with what the override registers, or empty from a `TemplateFactory`), a template
  created in place; an engine (`getLatte()`) is its template's. Effects: a filter or function registration, an opening
  (dynamic name, filter loader), `setFile()`, a render, a local's creation. `TemplateTraceState` holds a
  `TemplateRegistry` per object and the `TemplateObservation`s so far; a registration on an object marks every earlier
  observation of it, which tells a registration after the render apart.
- **The `createTemplate()` override** is composed first: what it registers on the paths returning from it (a throw
  creates no template) starts the own template and every created local; a call to it elsewhere is not entered again. A
  body named `createTemplate` is the template's creation whatever name it is called by (a trait alias,
  `parent::createTemplate()`).
- **Renders.** `sendTemplate($template)` and `sendResponse(new TextResponse($template))` render that template where the
  call is made (the response's constructor not followed), and so does a render in the arguments of a terminating modelled
  call (`sendJson(['html' => (string) $template])`). A template converted to a string renders where the expression stands
  — `(string) $template`, `"{$template}"`, `'' . $template`, `__toString()`, `renderToString()`, `echo` — in any
  assignment, array, argument, `return` or condition, never inside a closure, which runs where it is called. A presenter
  path renders its own template at the end with the view it was sent with and the file `setFile()` gave, or the view's
  convention template; a control renders at its explicit calls.
- **Files.** The own template's file is a path variable (`LatteTraceHooks::VAR_FILE`), so a conditional `setFile()` forks
  the path; a non-literal argument is the opaque file. Another template object keeps its file in the domain's partition
  (`TemplateTraceState` is a `PartitionedState`): paths setting different files stay apart; past the core's bound they
  join with the file unknown. The paths returning from the override join as the alternatives of their files.
- **End contexts.** A template object other than the own one that a path hands on is kept as it is where the path ends
  (`getEndContexts()`): one per way into the class and file, joined over the paths holding it, never over a path ending
  by a throw or an exit. A path that never created the object takes nothing from it in a join
  (`TemplateTraceState::joinedWith()`): only the own template, the one `createTemplate()` builds and the `anywhere`
  registry exist on every path. A presenter with lifecycle paths is `isLifecycleTraced()`: a template no render or end
  reaches is rendered elsewhere if at all, and one no path sends renders no view and no layout
  (`RenderContextSelection::rendersNoView()`). Paths joining where no construct decides between them (entering
  `shutdown()`) give the reason `conditionally`: a reason is never empty.
- **Methods no path entered.** One setting the view or the own file is a render-target opener ([latte.md](latte.md));
  what one registers on the own template is added as maybe (`in Class::method(), which no lifecycle path of Class
  calls`) to every render of the own template lacking it.
- **Parameters.** A parameter holds the template object the call passes (`fill($this->template)` writes on the caller's
  own template). A value that may be one of several template objects takes an assignment as conditional, a registration
  as opening, `setFile()` as an unknown file, on each. A local array handed to a by-reference parameter of a resolvable
  callee may have changed: a render passing it opens its variables.
- **Scripts.** A script (`ScriptUnit`, named by its project-relative path) is traced by
  `RenderContextTracer::contextsForScript()`: its top level as one path, then every function it declares the top level
  did not enter, from outside. An `include`/`require` or `eval()` opens every template object a local holds, and the own
  template in a method (`CallableFact::OPEN_INCLUDE`).
- **Anywhere.** Every effect on a template object of the renderer other than an own engine is also applied to the path's
  `anywhere` registry (`TemplateTraceState::ANYWHERE`, seeded with the override's registrations). Joined per way into
  the class over the paths returning from it (a lifecycle path ending by a throw or an exit excluded), then across the
  ways (`happens` where one way always registers), it is the class-wide registration set a consumer falls back to where
  no render reaches a template ([latte.md](latte.md)).
- **Variables.** An assignment (`$template->x = …`, `setParameters()`, `add()`, a render's parameters) sets the variable
  with the type PHPStan's scope gives the expression ([Typing values](#typing-values)), exactly as PHPStan gives it (a
  value only ever assigned one literal keeps it). Joins keep `always` where every path assigns it and union the types,
  an assignment after a render is late, a dynamic name or an unreadable array opens the set.
- The hooks hold their effects' back reference weakly (`TemplateEffects::attach()`): a reference cycle per traced class
  would stay in memory under PHPStan, which disables the collector (250 MB instead of 90 MB over the measured passes).

## The component attachment domain

`src/Component/Tracing/` traces one body at a time for the parent accessor calls in it ([component.md](component.md)):
`AttachmentTracer` drives a `Composer` over the method, function or closure from a state in which nothing is known of
its parameters, `AttachmentTraceHooks` over the Nette model. Its state is a `ConvergingState` (it gets every way into a
block); the Latte domain's is not (its observations are created per run, a re-run would duplicate them).

- `allocation()` creates every component a `new` makes detached (and follows objects without a constructor, so a
  component stored into one stays in sight); `boundaryCall()` applies the component model's transitions
  (`AttachmentTransitions`), `leaf()` the model's `offsetSet()`. A strong update needs the one object an expression is on
  every path (`exactOf()`: a must-alias map of locals and call results in `AttachmentTraceState`, each entry checked
  against the core's locals); otherwise each object it may be gets the attachment added.
- `leaf()` reads where a statement lets objects out of sight (`StatementMentions`: a store the core does not keep, a
  reference, a conversion, an internal function keeping its argument); `opaqueCall()` and `escaped()` what unread calls
  are handed; such an object may be attached by any later call (`beforeCall()`).
- A lazy read on a container the tree follows (`$this`, a container the body created) runs its factory
  (`ComponentTreeModel`): entered for `$this`, followed for an allocation; what it returns is attached to the container,
  and a later read returns it again. A read on a container the tree does not follow weakens the receiver, as its factory
  might attach it (`AttachmentTransitions::CREATES_CHILD`).
- `beforeCall()` records, for each accessor call of the traced body itself, what its receiver may be
  (`AttachmentVerdict`); `condition()` decides `$x !== null` for an object the trace knows, so the nullsafe
  `$parent?->addComponent($this)` in a constructor runs for a parent the caller passes.
- `mayOverride()` (`HierarchyOverrides`, shared by every trace) is true for an abstract first-party method, and for a
  method a scanned subclass of a closed project overrides or a counted test double replaces; an open project is read as
  written ([principles.md](principles.md#closed-and-open-projects)).
- `models()` claims the component model's operations (`ComponentTree::operation()`), also on a first-party class using
  the `ArrayAccess` trait; `boundaryCall()` records for each read of a named child in the traced body whether the
  receiver holds it once the read has run (`ComponentTreeModel::readPresence()`), which the existence rule reads.

## The component tree

`src/NetteTracing/ComponentTree/` is the component model on the core. `ComponentTree` names the operations of
nette/component-model (`getComponent()`, `addComponent()`, `removeComponent()` of `Container`, and
`offsetGet()`/`offsetExists()`/`offsetSet()`/`offsetUnset()` of its `ArrayAccess` trait, modelled in every class using
it, nette/forms' containers included) and the lazy read (`Component\Model\ContainerLazyRead`); `ComponentTreeState` is
what a path knows of the children of each container it follows: per name a presence (`Certainty`) and the objects the
child may be, and the reasons the container may hold a child the path does not name. Present on one path only is
`maybe`, objects and reasons are unions; removing the one child of the one container a call is on makes it `never`,
anything less precise `maybe`. Children nest up to `ComponentTree::MAX_DEPTH` levels. A name is a literal, a class
constant, or a parameter handed one unchanged through the bodies entered (`addText($name)` to `$this[$name] = …` to
`addComponent()`); anything else opens the container (`DYNAMIC_NAME`).

`ComponentTreeTraceHooks`, run by `Component\Tracing\TracedComponentChildren` ([component.md](component.md)):

- a `new` of a container starts it closed and empty before its constructor; the traced object starts so before its
  constructor and is opened after it (`LATER`); a container handed to unread code is opened (`ESCAPED`), one stored in an
  array or a property the trace does not keep is let out of sight;
- a lazy read runs, per path, nothing for a held child, the factory named for the child (entered for `$this`, followed
  for an allocation; its result becomes the child), the overriding `createComponent()` as any body (a body returning
  nothing known opens the container, `OVERRIDE`), or, with no factory, throws where the child is not held (null with
  `$throw = false`). A read no path holds certainly throws, yet the path goes on past it with an unknown value: the read
  is reported where it stands and the code after it is analysed as if it succeeded (`HandlerHelperVariations`).
  `offsetUnset()` reads lazily, then removes. The per-class answer reads with `$throw = false`, so a name held on some
  paths only is `maybe`;
- a `foreach` over `getComponents()` (no arguments, or `false`) of a followed container yields each child it may hold,
  and a child of an unknown name where it is open (`ComponentTreeModel::iteratedChildren()`); a deep or filtered
  iteration yields nothing known. A factory reading another child runs that one's factory inside its own; a cycle stops
  where a body already on the stack is not entered again;
- receivers are typed without a scope through the core's `DeclaredClasses` (`$this`, a `new`, a parameter by its
  declaration, a local assigned once, a property, a call by its declared result); in the forms domain a local of a
  script or function in first-party code is the class PHPStan's scope gives it at the read (`ExpressionTypes`), so
  `$f = $container->getByType(F::class); $f->create()->createForm()` is followed. A call that may return a container is
  followed on the class its receiver declares; not entered, its result is a container of that class, an allocation
  positioned at the method name, open (`UNREAD_CREATOR`);
- a generated factory (an interface declaring only `create()` returning a class) is a body-less method offered to
  `models()`, whose construction `callsBack()` names as a `new`; a parameter's null check is settled where its binding is
  a literal (`new Form()`);
- an area adds factories through `ContainerFactories` (the Forms catalog's, used by the forms domain only); a method the
  receiver's class does not declare reaches them through `TraceHooks::undeclaredCall()`. The forms domain runs over these
  hooks ([forms.md](forms.md)).

`ComponentTreeModel` holds the operations any domain whose state carries the tree (`ComponentTreeHolder`) runs: the tree
domain, and the Latte and attachment domains, which embed a `ComponentTreeState` joined with their state. A held child
stays held through a join where both paths hold it and is `maybe` (its factory runs again where read) where one does not.
`TracedComponentChildren` keeps the declared receivers for all its answers in a process (the core's `DeclarationMemo`,
each with the files it read). `TracedFormShapes` keeps one for its traces too, holding only what a method's own
declarations say: a class PHPStan's scope gives in a script or function, and whether a call makes a container (which
asks the overrides), record the questions and values they rest on, so every trace asks for them itself
(`ComponentTreeTraceHooks`, `$declaredInMethods`).

**nette/forms is a tested model of the tree** (`Component\Model\FormFactories`), not followed: a factory of `Container`
(`addText()` … `addContainer()`, each with its class) adds a new control under the name given and returns it, an
allocation positioned at the method name (a container closed and empty); `Form::addProtection()` adds under `_token_`;
`Container::addComponent()` adds the component and returns the container; every other method changes no child and
returns its receiver where it declares `static`, `self` or `$this` (natively or in PHPDoc; the condition branches of
`Rules` return another object). Not claimed, so followed: a constructor, a magic or abstract method, the methods that
run code they are handed, read a child lazily or remove one (`FOLLOWED`: validation, handlers, rendering, `getValues()`
mapping into an object), and every method on an object of a class overriding, outside the package, a method its bodies
call on themselves (`SELF_CALLED`; nette/application's form is reviewed). A first-party or vendor override of a factory
is entered or followed. Pinned by `FormFactoriesFreshnessTest` (the installed sources: every method changing a tree or
running handed code is modelled or followed; every `add*()` of a container is a factory; `SELF_CALLED` and the returns
of the receiver) and `FormFactoriesParityTest` (the real forms: each factory's class and name, also on a subclass; every
claimed public method leaves the tree as it was and returns its receiver exactly where the model says).

The add index (`ComponentAddExtractor::computeVariableOrigins()`) reads variable origins flow-insensitively over all
writes: `=`/`??=` the right side's origin; `=&`, `static`, `global`, destructuring, `use (&$x)` unknown; `foreach`
`iter(expr)`; `catch` its type; `use ($x)` the outer origins; `clone` the original; `.=`, `++`, a foreach key and
`unset` ignored; `extract()`, `$$`, include, `eval` and by-reference arguments "elsewhere" (unknown). The core's
flow-sensitive treatment differs (a `catch` variable keeps the ids from before the `try`, a field store unions, an
array element store is dropped except kept arrays, `extract()`/`$$`/include open but do not rebind); both are sound for
their questions.

## Event handlers

- **A handler receives the object it was registered on.** A handler's parameter at the position the event passes its
  object at is that object, also in the helpers the handler hands it to, at the tier and openness of the handler's own
  reads; public visibility is incidental (handlers are public only to avoid wrapping them). A handler registered on
  several objects joins them; a helper also called from a path that is no handler joins that path's object; a parameter
  written before the call holds what was written. The position is read from the code firing the event
  (`$this->onFoo(…)`, `Arrays::invoke($this->onFoo, …)`) and, for the events nette/forms dispatches by parameter types,
  from a table ([component.md](component.md)).
- **A trace firing an event follows the event senders**: it binds each stored handler's parameter at the position the
  event passes its object at (`EventSenders::handlerPositions()`): `$this->onPick($value, $this)` binds the object at
  position 1 and leaves position 0 the passed value; an event with no agreed sender position binds nothing.
- **Public handlers of non-final classes get the sender path too**: the component tree binds them under the other
  conditions (every append in the class on one path, the method named nowhere else, the parameter never written). A
  subclass appending the same method to another object is not read (documented in the user guide).
- A SmartObject event (`$this->onChange($x)`) runs the handlers its class appends and those code the trace reads appends
  to the firing object (`$widget->onChange[] = …`, held in the object's field: only an object of a first-party class
  declaring an event is followed for this), each an arm the path may skip, bound to the fired arguments. Handlers
  appended by code the trace does not read are handed the arguments only, so an event called without a traced argument
  opens nothing; they reach the firing class through an `EventHandlerSource`: the DI bridge and
  [Handlers other classes append](#handlers-other-classes-append). A recursive call stays silent.
- `onStartup`, `onRender` and `onShutdown` run where `Presenter::run()` fires them (`Composer::fireEvent()`,
  `LifecycleOrderParityTest`).
- **The DI bridge** (`DicTracing\ContainerEventHandlers`, tag `orisai.nette.tracing.eventHandlerSource`) is generic and
  a source for every SmartObject event of any traced class: it reads what the factories of the compiled containers append to an event of the object they
  create — a service's factory method, a generated factory's `create()`, a service of the traced class or a subclass
  (each a possible arm) — such as a setup `- '$onStartup[]' = [@handler, started]` (compiled
  `[$this->getService('handler'), 'started']`): a service, a type (`getByType()`), a class or an object created there
  runs as a method of an object of that class, a static method as itself, each an arm the event may skip; the compiled
  container joins the read set. A handler the compiled code does not name so (a closure, an expression, a dynamically
  built setup) is not run, and no opaque arm stands for it. nette/application's `PresenterFactoryCallback` creates a
  presenter from the one service `findByType()` names (the one of the exact class when several fit; up to 3.2 a presenter
  of no service by `createInstance()`, without setup), which the match by created class covers; a replaced
  `IPresenterFactory` is not read.

## Handlers other classes append

`Component\Tracing\Events\CrossClassEventHandlers` is the second `NetteTracing\EventHandlerSource`: a handler
first-party code of any class appends to an event of an object other than `$this` runs where a traced class fires the
event, at every fire, as an arm the event may skip, a method no path calls included — an over-approximation: it does
not ask the call index whether the appending method may run.

- **The index.** `EventAppendIndex` keeps, per project file, plain facts of every `$x->on<Event>[] = <callable>`,
  `$x->on<Event> = [<callable>, …]` and `array_push($x->on<Event>, …)` in a method body (not in a closure of it): the
  class, method and line, the event, the handler's position, the variable holding `$x`, and where `$x` may come from — a
  `new`, a child of `$this` (`$this['grid']`, `getComponent('grid')`), a property of `$this`, a parameter's declared type,
  a call's declared result (`$this->gridFactory->create()`, a static call), and in a `createComponent<Name>()` returning
  the variable the child `<name>`. The read-ahead pass hands it every first-party file (`EventAppendsReader`); the facts
  are kept in PHPStan's cache directory under the file's content hash (salted by `EventAppendIndex::FORMAT_VERSION` and
  the PHP version), so a worker and a warm run parse nothing; a file without `->on` is not parsed.
- **The match.** At a fire of event E on class C every append of E whose object may be of C (one of its classes is C, an
  ancestor or a subclass) is answered: the classes come from reflection (declared types, PHPDoc included), for a child
  from `Component\Tree\ComponentChildren::childOf()` on the appending class.
- **The run.** The handler node is found again in the method's summary and runs as any callable, in a foreign frame of
  the appending method: the variable holding the object appended to holds the firing object (`ValueId::ENTRY`), `$this`
  of the appending class holds nothing the trace follows (calls on it run only when handed a traced value; its template
  is not the firing class's), `[$this, 'm']` and a first-class callable run the method on that object, a static method
  (`[self::class, 'm']`) as itself; the fired arguments bind the handler's parameters. A handler the trace saw appended in
  a frame it follows keeps that frame's captures (`Composer::appendedHandlers()` does not let a source's handler shadow
  it). The appending file and the files the classes were read from join the facts' read set. A handler not found again
  (`AppendedHandlers::isComplete()` false) makes the fire no event: the call is unread and opens what it may do.
- **The value.** The facts of a class firing an event also depend on the whole set of appends that may reach it: every
  `EventHandlerSource` answers `handlersValue()` by class name (the facts are validated in the main process before
  anything reflects the class) — here a digest of every append of the event whose object may be of the class (file,
  class, method, line, handler, variable), the DI bridge the same over the compiled containers (profile, file, created
  class, each append and the method it resolves to) — and `NetteTracing\EventHandlerValues` (a
  `ResultCacheValueExtension` keyed by class and event, `extension.neon`) combines them. The Latte hooks record it into
  the envelope being computed (`ValueDependencyLog`), which re-asks it on validation, and so does PHPStan's result cache
  through the facts' hash (`LatteRenderFactsValueExtension`): an append added in a file the facts did not read, a removed
  one, a factory's declared return type reaching the class, or a container setup added to a service of the class
  re-traces the class on a warm run as on a cold one (`CrossClassEventHandlersInvalidationTest`,
  `ContainerEventHandlersInvalidationTest`). A value is computed once per class and event in a process; it reads no body.
- **The resolved store.** What an append's object may be is kept across runs (`ResolvedAppendStore`, one entry per
  appending class and origins): the classes, the tree answer's read files, and per class its name with its parents and
  interfaces in lower case; the firing class's supertypes the same way. An entry records the content hash of every file
  it was resolved from (the tree answer's read files, the files declaring each class it reflected with their ancestors,
  traits and the classes they import PHPDoc types from) and the symbols that
  did not exist: the classes it looked up and what those files name; it is valid while each file has its hash and each
  such symbol is absent. Its key's variable part is `ResolvedAppendStore::FORMAT_VERSION`, the
  code version of the areas the resolution can load (`ComponentTracingCodeVersion`) and the core's PHPStan configuration
  salt (`PhpstanConfigSalt`, installed packages included). A validation of unchanged facts hashes files once per run
  (`FileHashes`) and reflects and traces nothing; a changed file resolves again only the appends that read it
  (`ResolvedAppendStoreTest`, `CrossClassEventHandlersTest`, `CrossClassEventHandlersInvalidationTest`).

## Known limitations

- `$this` of the appending class is never the traced object, also when the appender is the firing object's parent
  (`$this['grid']->onReload[] = function () { $this['grid']->… }`): the core has no identity for the parent of the
  traced object.
- At most five `switch()` hops of one request are traced (`Lifecycle::MAX_SWITCHES`), where nette/application 3.3
  allows twenty (`Presenter::MaxSwitches`; 3.2 has no limit): `switch()` re-dispatches the same instance with its state,
  so the bound is the loop guard; a state left after the last hop is not traced further. `forward()` creates a new
  presenter and is not followed.
- An AJAX request rendering snippets sends its response inside `run()`, before `onShutdown` and `shutdown()`; the trace
  renders every path after `shutdown()`, so what `shutdown()` sets reaches the snippets too.
- The trace does not decide by the request whether `canonicalize()`, `lastModified()` or `restoreRequest()` respond.
- A response a path sends before or instead of rendering joins the paths sending another response at the same call and
  step: the trace does not tell a response rendering a template from one that does not, so a `setFile()` the other path
  runs is only possibly what the action renders.
- A template value is typed by a scope entered for the class declaring the body: an inherited body traced for a
  subclass types `static::m()` and `$this->m()` as the declaring class's methods, not the subclass's overrides.
- A presenter nothing names an action of runs the path of an action nothing names, which is not taken as saying what
  the class renders (`isLifecycleTraced()`).
- A `setFile()` in a presenter's constructor fails at runtime (the template factory is injected later); the trace takes
  it as setting the file every path renders.
- A value a call whose body is not entered returns is not the object it may be: `$this->getPresenter()` in a control is
  not the traced renderer's presenter.
- The traced object's own fields are not kept: a column stored in the grid's property (`$this->columns[] = new
  Column($this)`) and called later through it opens the grid's template, as a method an outside caller runs starts from
  no path's state. Objects created without a traced value handed to their constructor and arrays are not followed: a
  template in one opens.
- A handler a `createComponent<Name>()` factory appends to the child it creates runs in the signal step from its own
  frame (`SignalWiring`), not with what the factory's run captured: the child's event fires in the child's trace. One a
  class appends to an `on<Event>` list of another object runs in the signal step, wherever it is appended; in the
  appending class's own trace it stays that callback arm.
- A callable handed to unread code runs there once, as an arm the path may skip: an effect it makes after a later
  statement of the caller is seen before that statement.
- A template object passed as a `string` parameter is not taken as converted to a string there.
- A response is run only through `sendResponse()`; one handed to the application another way, or whose `send()` is not
  read, opens the template it keeps.
- The Latte domain's tree of `$this` is open from the start (`ComponentTreeState::LATER`): a read of a name with no
  factory may throw, never certainly does, and a child the path does not hold is no object the domain follows.
- A signal of a nested component (`grid-filter-submit`) runs the factory of the first level only.
- The core's own limitations (references, destructors, allocations per call chain, a `throw` nested in an expression,
  fibers, `goto`, generators iterated later) are in its tracing.md.

## Cost

The share of each trace in a whole analysis of an application (first, cold and warm run) is in
[performance.md](performance.md). Measurements of single steps, each interleaved A/B, PHP 8.4, no Xdebug, the garbage
collector off as PHPStan runs:

- **Render facts** over the fixture corpus (`tests/Unit/Latte/Bridge/Fixtures/App`, 159 classes, and `Fleet`, 70): a
  fresh `RenderFactsAssembler` computing every class's facts, 10 passes, median per pass. Parsing is the largest share
  (about half of the walk); `StressPresenter` alone (forty paths through twenty-four branches) adds about 80 ms per pass.
  Facts are persisted per class (`PhpFactsCache`), so a warm run pays nothing for an unchanged class.

  | Step | `App` | `Fleet` |
  | --- | --- | --- |
  | render contexts | 112 → 146 ms | 45 → 53 ms |
  | own file as a path variable, template variables | 146 → 149 ms | 52 → 52 ms |
  | opaque calls, foreign bodies, closure arms, vendor following (with `StressPresenter`) | 207–220 → 230–248 ms (+14 %: vendor replicas, typed receivers) | 69–80 → 70–78 ms |
  | object identity (without `StressPresenter`; it alone 130 → 141 ms) | 297 → 304 ms | 60 → 61 ms |

- **The component tree** on the Forms `DumpType` fixtures (cold `--debug` analyses, load below 3): the declaration memo
  brings an answer to 3.07–3.11 ms (3.36–3.45 without it; 460 answers, 12,129 bodies entered, of them 9,304 vendor); on
  a generated application of 150 presenters (1,653 answers) 0.97–0.98 ms (1.07–1.11 without), its whole analysis with 16
  workers 15.71–15.76 s of CPU. `FormFactories` as a model instead of following nette/forms: 37,093 → 13,233 vendor
  bodies entered, the budget spent 52 times → never, 10.4–10.9 → 4.9–5.1 ms per answer (469 answers), the analysis
  10.1–10.6 → 7.6–7.7 s of CPU. Allocations told apart per call site and objects the trace does not know: 3.02–3.13 →
  3.25–3.29 ms per answer, 12,129 → 12,133 bodies; without leaving out the variables a loop assigns when comparing what a
  run leaves for the next, a foreach value holding the unknown object reruns every such loop (13,733 bodies).
- **Handlers other classes append** on a generated application of 150 presenters appending to their forms' `onSuccess`
  and grids' `onReload` (warm library caches, result cache deleted, 16 workers): with `ResolvedAppendStore` the
  main process's validation of the values takes 15 ms and 2 MB (314–328 ms and 55 MB without), its memory at the fork
  49.7 MB (94.5), the run 4.86–4.98 s (4.99–5.07); with every cache warm 1.62–1.67 s (1.72–1.73). On `tests/Unit` as
  one project (1,596 files): 132 files hold `->on`, 157 appends of 11 events, 67.6 KB of facts; a cold index 379 ms,
  warm 6.8 ms.
- **Reuse of traces within a process**, counted on the profiling application (`tools/profiling/generate.php … 30 50 15
  30 300`, first run, one process, every body entry instrumented with its hooks, entry class, body, depth and state
  digest): of 34,088 body entries and 3,650 root entries, a root entered again with the same hooks, body, entry class and
  exact state accounts for 7,105 entries (21 %; 17 % counting the path variables). Sources: tree answers computed again
  with an identical result (provisional answers of a cycle dropped at the end of their generation, 10 % of the tree), the
  same constructor prefix per path (746 tree and forms root traces with 169 distinct post-constructor states, about
  1,080 entries saved by reusing the prefix per class), and vendor and helper bodies at depth (Kdyby's replicator,
  `Form::__construct`, a data grid's `addColumn`). Saving it is worth 1.3–1.8 s of a ≈70 s first run (2–2.5 %) and needs
  core changes in `Composer` (a root-body memo replaying everything a body records, or a composer forked after the
  constructor); a cold run traces nothing. The designs are in the core's follow-ups.
