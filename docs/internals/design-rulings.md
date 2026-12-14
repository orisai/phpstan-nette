Maintainer documentation; the user-facing guide is ../README.md.

# Design rulings

Decisions by the library's owner that bind every area. They are requirements, not descriptions of the current code:
where the code differs, the code is wrong or the migration is not finished. Each ruling names its date so a later one
can supersede it. Read this before designing or reviewing a rule, a finding or a tracing change.

## We follow calls to prove them; open and closed projects (OWNER-CONFIRMED 2026-12-13)

The general principle, in the owner's words (2026-12-13):

> "Our general logic is that we follow calls to prove them. For closed projects even public and protected calls and
> their equivalents in Latte and spaghetti might be proved, while open projects need stricter enclosure. And we stop
> following only when we can stop at an interface - like Latte's templateType, parameters and top level varType and
> spaghetti's top level in and out parameters. Open project's components will stay partially a "maybe" until there is
> a way to describe the component structure and/or what can be added/changed/removed by a child and/or what is
> private/protected even though Nette's component model is technically completely public. The long term goal is to be
> compliant with LSP. But I'd rather document the violations in open projects rather than fix them, before we settle
> the interface question needed for LSP"

Consequences (the coordinator's reading of it, 2026-12-13):

- **(a) An open project is strict enclosure: the declaration is the contract.** A class of a library is read as what
  it and its parents declare and define. A subclass elsewhere is not known, and no scanned subclass widens what the
  parent is read as; a read stops at a declaration (a factory's return type, an abstract method, a typed template
  class) the way Latte stops at `{templateType}`, `{parameters}` and a top-level `{varType}`.
- **(b) A closed project is the scanned set: it is all there is.** Every call the project makes, public and protected
  ones included, may be followed and proved, every subclass is a scanned one, and a class nothing extends is `final`
  (the rulings of 2026-12-06/07/08 below).
- **(c) Where the open-project answer is knowingly not LSP-compliant, the violation is documented, not fixed.** An
  answer that assumes something a subclass could legally break (a helper read as written, a protected property holding
  what the class writes), or that reads a subclass's evidence for its parent, is listed in
  [lsp-violations.md](lsp-violations.md) with what is assumed, a subclass breaking it, what the user sees and the
  interface that would settle it. No new machinery is built to close such a violation until the interface question
  (how a component declares its structure, what a subclass may add, change or remove, what is private to it) is
  settled.

The rulings this principle governs, each read as an application of it: [No scanned subclass is `final`; an open
project read as written](#no-scanned-subclass-is-final-an-open-project-read-as-written-2026-12-0607), [Evidence of a
subclass counts in every project type](#evidence-of-a-subclass-counts-in-every-project-type-a-parent-reads-only-what-it-defines-2026-12-08)
(the row table), [A factory declaring classes beside its forms](#a-factory-declaring-classes-beside-its-forms-coordinators-defaults-of-2026-12-12-owner-to-confirm),
[A read on an abstract class is what its factory declares](#a-read-on-an-abstract-class-is-what-its-factory-declares-or-what-its-subclasses-give-coordinators-defaults-of-2026-12-13-owner-to-confirm),
and Latte's template types: [Template properties](#template-properties-2026-11-29), [the template class is a
contract](#owners-rulings-of-2026-11-30), [the template factory's variables of a template naming no
class](#the-template-factorys-variables-of-a-template-naming-no-class-coordinators-defaults-of-2026-12-13-owner-to-confirm).

## Soundness

- **Every pattern is analysed, used or not.** A construct being unused in an application, or forbidden by another
  rule, is never a reason to support it less. Sweep every call, flow and language construct (first-class callables,
  dynamic and nullsafe calls, multiple returns, `if`/`match`/`try`, loops, closures by value and by reference,
  references, destructuring, chained assignments, variable variables, named arguments and spread, traits,
  `parent::`, recursion). Method-access forms analyse the same as their array or operator equivalents.
- **Soundness over precision.** What cannot be followed opens or widens the result. It never crashes, is never
  attributed to something else and is never left closed, because a closed result produces a false "does not exist".
- **Invalid code must be flagged.** Fixtures include code the analysis has to report, proving a soundness fix did not
  suppress real findings.
- **Unknown is reported, not silenced** (2026-11-15). A name that may be undefined (filter, function, variable,
  macro, block, provider, …) is always reported, under a separate, weaker identifier than the certainly-undefined
  one — "like calling `$object->$variableMethod()`". An open or unknown set is not a reason to stay silent.
- **Possibly undefined components are reported** (2026-11-22). "Unknown is reported, not silenced" applies to
  component reads: a name present only on some paths, and a child set that is open, are reported under a weaker
  identifier than a name no path provides. When existence moves to the component tree, the existence identifiers
  become `orisai.nette.component.*`, with `orisai.nette.component.possiblyNoSuchComponent` for the weaker one.
- **Cross-class event handlers are maybe arms** (2026-11-22). A handler appended to another object's `on<Event>[]`
  runs as a maybe arm of the step that fires the event, shipped before a call index exists, as an over-approximation.
- **Conditional means maybe** (2026-11-15). A conditional definition counts as possibly defined, unless the
  condition is provably always true or always false. A finding is certain only when every way of reaching the code
  agrees.
- **No template-side guard replication** (2026-11-15). A guard in the template
  (`{if $presenter->getAction() === 'add'}`) does not refine definedness. The user's fix is to check the existence of
  the conditionally added variable.
- **Precise optional key over an open shape.** When the extra key of an `array{…}` shape is known, add it as an
  optional key (`b?: T`). Open the shape with `...` only when the extra keys cannot be known.

## Caching

- **Cold equals warm.** A run served from caches reports exactly what a run without them reports. CI running cold is
  no excuse: a developer's warm local run must agree. With narrowing on, this holds once the committed store is at
  its fixpoint (see [latte.md](latte.md#one-run-capture-lag-and-convergence)). How to keep it is in
  [invalidation.md](invalidation.md).
- **A configuration value in a persisted fact is part of its key.** Anything read from `orisai.nette.*` that
  influences a fact a cache keeps belongs in that cache's envelope or salt.
- **A salt covers every file the code it stands for can load.** For first-party code that is the whole directory
  tree of the class, for vendor code the package version, and the salt reaches the result cache too. A salt over the
  extension class file alone goes stale when a sibling file it loads changes, and survives deleting the result cache.

## Tracing

- **One tracing engine** (2026-11-16). All analysis across files, classes and methods runs on the shared core in
  `trace/src`. This covers components in general — the component tree, forms, containers, fields — not only Latte
  templates. A separate per-area walker is a deviation to migrate, not a design to extend. Data from the same paths
  is collected once and shared by the areas that need it; Latte consumes form shapes, so collecting them twice is
  also a performance cost.
- **The tracing core is framework-neutral** (2026-11-17). `trace/src` knows nothing of Nette, Latte, forms or
  components. It offers extension points, and framework support — the Nette lifecycle and models, Latte, forms —
  lives outside it and extends it, never the opposite way. A project can extend the tracer the same way for its own
  concepts that work across methods. Architecture tests (phpat) enforce the direction.
- **Types are traced across files by default** (2026-11-15). Template variables assigned in PHP are typed without a
  flag. Tracing stops only at a declared interface, such as a template class.
- **Nested values are traced** (2026-11-16): form containers and fields, objects assigned to template properties,
  and values passed by reference, which count as possibly changed by the callee.
- **Vendor is a stopping point that is reached often** (2026-11-15, 2026-11-16), for example forms inside data
  grids. Vendor code is followed automatically when a traced object flows into it, as an argument or as the
  receiver. Nothing inside vendor is ever reported. A body that cannot be read leaves the result open.
- **A tested model takes precedence over following** (2026-11-16). Where the library has a cheaper model of vendor
  behaviour — the presenter lifecycle — the vendor body is not entered. Such a model is backed by tests that run
  the real vendor logic, so a vendor upgrade that changes it fails a test.
- **`never` is respected, its body is still read** (2026-11-17). A method that returns `never` — a redirect, a
  send, an application's own error response — ends the path, and a path that renders nothing does not lower the
  certainty of the paths that render. The called method may still change a traced value before it ends the request,
  so its body is followed like any other. Only a modelled method known not to modify is taken as doing nothing.
- **Whether an uncalled public method counts follows Composer's package type** (2026-11-17). In a library an unused
  public method may be called by a package that depends on it and cannot be analysed, so it is a possible way to
  render, as a dead-code detector treats it. In a project nothing can depend on the code, so a public method outside
  the framework's lifecycle and conventions is a way to render only when a call to it exists in the project. A library
  is `projectType: open` and a project `closed`; Latte counts a call as dead-code-detector does
  ([an uncalled method](#an-uncalled-method-renders-only-where-a-call-may-enter-it)).
- **Code that is never called is not traced** (2026-11-18). A body no path enters — an overridden ancestor method
  that is never called, an unused static method — contributes nothing: no template file, signal wiring or template
  class is taken from it. Where the tracer knows such code is dead and a dead-code detector cannot determine it, the
  library should make that knowledge available to it.
- **`setView()` sets a view; `changeAction()` sets the action and the view** (2026-11-18, corrected 2026-11-19).
  A view written by `setView()` is no action of its own: it is reached from the path that writes it. An action
  written by `changeAction()` is the action from there on, so written before the action step it decides which
  `action<Name>()` runs. What each does in every lifecycle step is taken from the real framework, per supported
  version, not assumed.
- **A written view or action that does not exist is reported** (2026-11-19). A view exists when its template file
  exists. An action exists when it has an `action<Name>()` or a `render<Name>()` method; it needs no template, since
  it can send a response before the default template render. A literal `setView()` naming a view without a template,
  or a `changeAction()` naming an action without a method and without a template, refers to something that is not
  there. A presenter whose only named view or action is such a write is still traced through the path that writes it.
- **An action that always sends another response should not set up a template** (2026-11-19, to be added). An action
  that sends a non-template response on every path and still assigns template variables or sets a template file
  configures a template it never uses; this is worth reporting.
- **An abstract presenter is traced through its concrete subclasses, not on its own** (2026-11-19). The path for an
  action nothing names runs for concrete presenters only until candidates come from what each path sends (discovery
  stage 2), which removes the difference.
- **`setView()`/`changeAction()` in a constructor or an inject method has no effect and is reported as such**
  (2026-11-19). The request sets action and view afterwards.
- **Inject methods and inject properties are additional constructors** (2026-11-19). The library declares both to
  PHPStan, also where phpstan/phpstan-nette already declares one of them; the duplicate is kept.
- **A template set only in code that cannot be reached keeps its link, with certainty "never"** (2026-11-19). A
  `setFile()` after a redirect or a throw inside a method that runs was meant to be used; the template stays linked
  to its renderer and the finding says it is never rendered. An orphan template is one nothing ever linked. This
  differs from a body no path enters, which contributes nothing.
- **Discovery candidates are what each path sends** (2026-11-19). A file only a method no lifecycle path calls sets
  stays a view-less "maybe" candidate. A control's candidates are, per render method, the files its renders render.
  An action nothing names is covered by `viewMissing`, `actionMissing` and `templateMissing`; its path reports nothing
  of its own.
- **Every action is traced individually, also when one template file is set for all of them** (2026-11-18). A file
  set in a shared method (`startup`, `beforeRender`, and any later point — the file can still change until the
  template is really rendered, `afterRender` included) is what each action's path renders, and each path is checked
  on its own so a defect on some paths only is reported.
- **Values are typed by PHPStan's own scope** (2026-11-18, decided 2026-11-19). The tracer's own typing re-implements
  what PHPStan's scope already does and loses precision, so values assigned to templates are typed by a per-body
  PHPStan scope, also at the extra time cost. The result is cached per body, keyed on the body and the PHPStan
  configuration. Literal types are taken exactly as PHPStan gives them, not generalised. Where the scope-free typer
  was narrower (an inherited body typed for the traced subclass), the precision is given up and documented as a
  limitation unless it is simple to keep.
- **A value only ever assigned one literal keeps its literal type** (2026-11-19). A flag that every traced path sets
  to `true` is `true` in the template, not `bool`, even though a shared template then reports its checks of the flag
  as always true or always false. The accurate type is kept; a false "always" finding means a write the trace does
  not see, which is fixed in the trace.
- **PHPStan's internal APIs are acceptable where no public one exists** (2026-11-18). They rarely change and are
  rarely removed without an alternative. Each use is covered by the newest-checked-PHPStan guard, so a release that
  may have changed one fails a test until it is reviewed.
- **Presenter lifecycle.** Constructor, inject methods, `startup`, action, signals, `beforeRender`, render,
  `afterRender`. The default path is `actionA` then `renderA`; the template file existing is the only requirement.
  Rendering files, configuring template variables and adding filters, functions and macros all follow the same
  tracing and can all be possibly undefined.

## Findings

- **What the trace proves is certain** (2026-11-18). When tracing becomes able to prove a finding that was silent or
  only possible before, it is reported as certain. A finding is not weakened to "possibly" merely because it is new.
- **No line numbers in messages** (2026-11-15). A message never names a line or a `file:line` of another site; it
  refers to a class and a method. A shifted line would invalidate the baselined message. A tip may name lines
  (2026-11-23): tips are not part of the baseline.
- **The message is the claim, the tip is the explanation** (2026-11-15). Which path assigns a variable, or why
  something is only possible, goes into the rule error tip, not after a dash in the message.
- **Application decisions come through an interface the application implements** (2026-11-15). Where an
  application decides something in code — the template file of a mail manager, a locator — the library offers an
  interface, and the implementation shares the code the application really uses. Configuration values and formulas
  are brittle: an application change breaks them silently. Declarations such as `{parameters}` or `{templateType}`
  do not replace this, because the file location has to be checked too.

## Configuration

- **Nothing derivable from configuration is hardcoded.** A list duplicating the project's or the framework's
  configuration (analysed directories, scopes, class lineages) drifts silently when that configuration changes, and
  substring matching on paths false-hits (a vendor directory containing `/libs/`). Inject PHPStan's resolved parameter
  through the service config and test containment by realpath directory boundary
  (`$f === $base || str_starts_with($f, $base . DIRECTORY_SEPARATOR)`).
- **Project code is the declared `%paths%`.** "Is this project code?" reads the declared `%paths%`, never the
  CLI-narrowed `%analysedPaths%`, because a run over one file must not change what counts as project code
  (`AnalysedPaths`, salted into the shape store by `FormsCodeVersion::pathsDigest()`). `%analysedPaths%` answers only
  "what did this run see", e.g. whether the narrowing store may prune a slice without an includer record.
- **Structural reflection over configured class lists.** Where reflection can carry a decision, it does: the Latte
  bridge needs no base-control lineage option, because overridden `$template`/`createTemplate()`/`getTemplate()` types
  and the template factory default replace it. A consumer-specific value the library really cannot derive becomes an
  `orisai.nette.*` option with a generic default (`forms.defaultContainerClass`).

## Acceptance

- **Library style** (2026-05-28). A mechanism that handles an analysable pattern correctly is worth shipping even
  when it changes nothing in a consumer application today. Real findings are composed of several smaller blockers,
  and one mechanism may show no effect until a complementary one lands. Acceptance is mechanism correctness on
  fixtures, no regression, determinism (cold equals warm) and no widening to `mixed`; the effect on an application is
  information, never a gate, and never a reason to roll back. Sorting an application's findings by blocker is a
  roadmap of what to build, not a threshold for a change.
- **Every change has a fixture, documentation and its limitations.** A rule, extension or collector change comes
  with at least one fixture for the pattern it handles, user-facing documentation, and a known-limitations entry
  where the shipped state is not the ideal one. A deliberate bail-out gets a fixture pinning that it stays a bail-out.
- **Every analysed pattern has a test that runs the real framework** (2026-11-18). For each pattern the analysis
  models (lifecycle order, `setView`, `setFile`, signals, …) a test executes the real Nette code and proves the
  runtime behaves as the analysis says; a pattern without one gets one.
- **Fixtures are not the application.** A change that affects resolution is also checked on a whole real project:
  cold and warm runs agree, the warm run re-analyses nothing, and every new finding kind is reviewed for a library
  fault. Fixture suites are single-file scale and miss cross-file cache divergences.
- **Tests never use application code.** The library's tests use minimal fixture replicas. An application's own
  PHPStan tooling may use its classes directly.
- **Unit tests assert deterministic counts, never wall-clock or CPU time** (2026-11-26, owner: "Fixed times just don't
  work when running under different loads and machines"). A test pinning that work stays bounded counts what the code
  does (paths entering a body, traces, store reads); time and CPU belong in the Tally benchmarks. The one resource
  bound left, `Latte3AdapterTest::testParsesDoNotPileUpWithTheCycleCollectorDisabled()` (memory growth of 400 Latte 3
  parses with the cycle collector off under 96 MB), stays: what it pins is the adapter's own memory-triggered
  collection (`Latte3Adapter::collectParserCycles()` collects once usage grew by 64 MB), and memory does not depend on
  load or CPU speed; a count of cycles would pin something else, since each parse leaves about 1,160 collectable
  cycles by design and the bound is on the memory they hold.
- **Shape tests assert the whole shape.** A test asserting anything about a form or component shape compares the
  full rendered output (`assertComponent()`, `ShapeSnapshotAssertions`), never a few `assertContains()` or
  `assertArrayHasKey()` probes, which pass while the rest of the shape is wrong. See
  [testing.md](testing.md#shape-snapshots).
- **Generated NEON is encoded, never concatenated.** Code writing a NEON config at runtime (test harnesses, spawned
  analyses, isolated configs) builds a PHP array and passes it to `Nette\Neon\Neon::encode($value, true)`, as
  `IsolatedPhpstanConfig`, `LattePhpstanConfig` and `ScratchProject` do. Keys in concatenated NEON are invisible to a
  search: when the options moved under `orisai: nette:`, about seven such harnesses kept the old keys and surfaced
  only as container-build failures, and a differently shaped miss would have defaulted a flag silently. A
  hand-concatenated NEON block is a review finding; convert it when touching the harness.

## Code style

- **Prose docblocks in Forms** (2026-07-12). The load-bearing prose docblocks of the Forms subsystem — `src/Forms/`,
  `tests/Unit/Forms/` and the other Forms test directories — are its ratified local style: they record soundness
  constraints and mechanism invariants whose deletion would risk bugs. Do not flag or convert them. Everywhere else
  docblocks hold `@` tags only.

## Dependencies

- **Nette packages are hard requirements**, not optional or suggested. Infection is not used (it pinned php-parser 4
  on PHP 7.4). Template discovery is on by default.
- **CI and profiles** (2026-09-30). The primary `vendor/` is the newest resolvable set. Static analysis runs on the
  highest supported PHP against it, with `phpVersion` fixed to that PHP, so PHPStan sees every feature the code and
  the vendor it calls use; the PHP floor is covered by tests, not by PHPStan. CI runs the newest set on the newest
  PHPs, `--prefer-lowest` on the lowest PHP, and each older-major profile on its highest compatible PHP. Code is not
  kept parseable on a PHP its dependency excludes: Latte 3 needs PHP 8.0, so `src/Latte/Version/Latte3/` has no PHP
  7.4 rule. Analysing a project root including its vendor directory is a wrong configuration, not a case to support.
- **Supported Latte and Nette lines.** Latte 2.11, 3.0 and 3.1, with nette/application and nette/forms 3.1 to 3.3.
  An unsupported Latte is a configuration guard message, never an exception while the container is built; Latte 3.2
  and newer is excluded by a Composer conflict until its generated code is supported. The template surface a vendor
  class declares (`$template`) is a floor, DI metadata comes from the container's `$wiring` only, and an uninitialized
  `#[TemplateVariable]` property counts as present. A Latte 3 engine reader the harvest cannot find fails loudly
  rather than yielding an empty engine.

## Architecture

The directions below are requirements (2026-11-17); architecture tests (phpat) pin each one once the code follows it.

- **Tracing is the base.** See "The tracing core is framework-neutral" above.
- **Forms depend on components, never the opposite.** Forms are an extension built on top of components. What both
  need — presence certainty, component paths — belongs to components.
- **Latte and forms are independent of each other.** The bridge connecting them is referred to by neither and uses
  the extension points of both. If a simpler arrangement is needed, the bridge lives in forms.
- **The component tree model lives in the Nette tracing layer** (2026-11-22). Child classes, presence and identity
  of components come from traced paths (`NetteTracing`), not from a per-area walker; forms read the answers through
  an interface of the component area that names no tracing type.
- **Configuration has a base layer.** The base knows no area; each area — forms, Latte, the bridge — contributes its
  own configuration and checks to it.
- **The layering follows the real dependencies** (2026-11-23). In the owner's words: "The architecture rules should
  not stay in way of functionality, their purpose was to help clearly organize code and tests to match reality.
  Application depends on component model directly. Forms depend on component model directly. Application and Latte
  have a bridge. Forms and Latte have a bridge. Application and forms have a bridge. Logic of component model used in
  Latte is technically also a bridge (the runtime just does not need it because it is plain PHP). DI connects
  everything, technically it is a bridge too." A rule that blocks a feature the real dependencies allow is changed,
  not worked around: the component model reaches Latte through a component–Latte bridge.

## Version review

The owner's rulings on the findings of the version review ([supported-versions.md](supported-versions.md#findings)),
all of 2026-11-19.

- **`completeTemplate()` runs where Nette runs it.** The tracing core gets an entry point running a method with a
  parameter bound to a traced value; a first-party override of nette/application 3.3's `completeTemplate()` runs on
  every path that sends the presenter's own template, with that template bound.
- **`getComponentTree()` is not typed.** It is not a usual use case in an application, and generic tooling working
  with it does not type against specific types; its declared type stays.
- **`getComponents()` with arguments on nette/component-model 4 is reported.** It always throws there.
- **Methods throwing through an accessor are covered.** `link()`, `isLinkCurrent()`, `redirect()`, `flashMessage()`,
  `getParameterId()`, the `$presenter` property and the other public methods reaching `getPresenter()` or
  `getUniqueId()` on a detached component throw like the accessors do: a second table beside the accessors, the same
  identifier, a tip naming the accessor, behaviour-tested like the first.
- **Dynamic DI parameters are not enumerated.** The `getParameters()` shape of a container with dynamic parameters is
  open.
- **`PsrContainer::get()` is a receiver.** It resolves names and types as `getService()` and `getByType()` do.
  `getServiceDescriptors()` needs nothing.
- **The engine's content type and syntax are harvested.** `setContentType()` and `setSyntax()` of the project's engine
  are applied to the compile and salted; a template's own `{contentType}` and `{syntax}` keep winning where Latte lets
  them.
- **A request may or may not end in `canonicalize()`, `lastModified()` and `restoreRequest()`.** Both outcomes are
  paths.
- **The switch limit stays at 5, and the difference is documented.** It guards the loop of `switch()`, which
  re-dispatches the same presenter instance with its state; `forward()` creates a new presenter and is not followed.
  The documentation states plainly that the trace follows at most 5 `switch()` hops where nette/application 3.3 allows
  20 at runtime, and why.
- **The presenter events run at their points.** `onStartup`, `onRender` and `onShutdown` handlers run where `run()`
  fires them. Handlers wired in the DI container belong to a bridge between the application and the DI analysis that
  depends on both, while neither depends on the other.
- **SmartObject events are one mechanism.** A handler appended to an `on*` event of any class using `Nette\SmartObject`,
  Nette's own events and the application's alike, runs where the owning class fires the event with the fired
  arguments, when the trace sees the fire; otherwise it stays a possible later arm.
- **A cast rule casts only where the form validated.** Outside a validated context the type of an `:integer` or
  `:float` rule is widened by `string`.
- **Uploads are typed per version, the multi-upload included.** From nette/forms 3.2 an upload is `FileUpload`,
  `FileUpload|null` with `setNullable()`. A multi-upload reads what `UploadControl::getValue()` really returns there: the
  list of `FileUpload` when submitted, the single empty `FileUpload` when nothing was and it is not nullable, `null` with
  `setNullable()`; nette/forms 3.1 keeps its own behaviour. The oddity is documented as a framework difference
  (2026-11-19, superseding the same day's "documented, not modelled").
- **`Form::Enum` narrows, and an unknown choice part key is reported** (`getControlPart()`/`getLabelPart()`, nette/forms
  3.3).
- **A default reads back as written, and a replicator's last `setFactory()` is its row factory.**
- **PHPStan 2.4.0 is the floor** (owner, 2026-12-04: "feel free to raise minimal required version"; superseding the
  2.3.6 floor of 2026-11-19). Its APIs are used where they simplify, and what existed only for 2.3.x goes.
- **shipmonk/dead-code-detector 0.15 stays.** The provider is activated by including `dic-dead-code.neon`; the
  property usages of templates, events and the framework (2026-11-26) by including `dead-code.neon`.
- **Option descriptions only through a compatibility wrapper.** nette/schema 1.4's descriptions are added when it is
  installed and only if no floor rises.
- **PHP 8.5 and 8.6 are supported versions.** CI runs them, and PHP's minor versions are rows of the supported-versions
  table its guard reads.

## Form values

The owner's answers to the forms decisions of the version review round, all of 2026-11-20.

- **`addInteger()` and `addFloat()` read `int|string` and `float|string` outside a validated context**, as an
  `:integer` or `:float` rule does: the cast runs only while the form validates.
- **`getValues()` where the form is not valid is reported.** Inside an `onError` or `onValidate` handler and inside a
  rule callback, `getValues()` and `getValues(Dto::class)` warn (on an invalid form) or throw (during validation); the
  tip says to use `getUntrustedValues()`.
- **A mapping is checked against the context it runs in.** In a validated context the mapped type is compared with the
  validated type. Outside it, a mapping to a DTO whose native property types the unvalidated value does not fit is
  reported, because it throws `TypeError`, with a tip to take the array or `ArrayHash` values instead; the untrusted
  values (`getUntrustedValues(Dto::class)`) are never cast, and an empty optional value (`''`) is not an `int`.
  Outside a validated context the properties are not assumed to be set: a typed property without default a mapping
  leaves uninitialized is reported, as the runtime leaves it (pinned per nette/forms line first).
- **PHPDoc property types of a mapped type are checked under their own identifier.** Nette enforces only native types:
  a value its PHPDoc type forbids does not throw, the object just holds it, so it is a separate, weaker finding than the
  runtime failure.
- **Writes are tracked, and a write wider than the control accepts is reported.** `setDefaults()`/`setValues()` on a
  form or container the shape sees widen the unvalidated read of each control they name, as `setDefaultValue()` and
  `setValue()` do. A default or value whose type the control does not accept is reported — a write the runtime rejects
  under one identifier, a write it accepts but the read type does not allow under a weaker one, like a property default
  its PHPDoc forbids; a write on some paths only is the "possibly" variant.

The owner's answers of 2026-11-22:

- **A write that widens a read is reported where it is written**, even when harmless at the time: the inconsistency
  is a case and the finding points at what widens the type. Confirmed on an `int` written by `setDefaults()` into a text control
  (2026-11-26, owner: "It likely works, but I'd still report it because it indicates field lacks validation."). `writeWiderThanRead` stays on by default, and a value of
  unknown type a tracked `setDefaults()` writes is the possible variant.
- **`getValues()` in `onValidate` stays a possible warning** even with no rule that can fail: an early warning.
- **A handler registered for both `onSuccess` and `onError` stays "possibly"**, and the tip names where the
  `onError` registration is.
- **The validity of the form narrows the `getValues()` findings.** A branch the condition proves valid reports
  nothing, one it proves invalid is certain, anything else possible; inside a rule callback nothing helps.
- **The documented forms limitations are resolved.** A submit button's `setValidationScope()` is modelled (a join over
  buttons is "maybe"); `checkDefaultValue(false)` is read; a validator given as a callable array or a first-class
  callable is recognised; `setDefaults()`/`setValues()` with a value of non-literal type is checked by its PHPStan
  type: a shape key by key, values of unknown structure reported at the call as possibly incompatible, checked against
  every control they reach and widening every control's unvalidated read. Type set to the form that is not compatible
  with the expected one is always reported.
- **A form-side guard turns a certain uninitialized property into a possible one** (a control disabled, omitted or out
  of a validation scope on some paths only); read-site `isset()` tracking is not built.
- **`setDefaults()`/`setValues()` take a closed array shape of the form's fields, every key optional.** Each key has
  to be given explicitly: values of unknown structure are always reported (`writeUnknownValues`, certain: the
  structure is unknown, whatever the value type), as a form extended in a vendor and a project easily gains fields
  they would not fit. A key of a known shape naming no control of a closed shape is an error under its own identifier
  (`writeUnknownKey`, confirmed by the owner: a typo such as `'titel'` for a control `title` is an error); on an
  open shape it is not reported.
- **A form built from runtime data stays open and claims nothing certain about its fields.** Pinned by
  `InferenceDynamicFormSnapshotTest` (`Fixtures/DynamicForm.php`, every context and access): a
  mapped type's property the form has no field of is not reported on an open shape; a key naming no control is not
  reported on an open shape; reading a control's value (`$control->getValue()`, `getName()`, …) in an argument or an
  `echo` no longer opens the control; `$form['name']` of a name an open shape does not know is the wrapped class's
  `IComponent`, not `mixed`; an `isset($form['name'])` around or before the access guards `unknownAccess`. Findings
  that depend only on the context (a rule callback, `onError`, `onValidate`) still fire. The owner's direction for
  dynamic forms: a specific name read without an existence check is reported, its type `IComponent` until an
  `instanceof` narrows it (refined 2026-11-23, see [Component access](#component-access)), and a processor narrowing
  by control class should still know that a required `TextInput` gives a string — open in follow-ups.md.
- **A method registered as a validator keeps the certain `getValuesDuringValidation`.** No change.
- **Missing values are reported where they are read.** For an `ArrayHash` (a warning, `null`), an array (a missing
  key) and a mapped object (an uninitialized property, which throws `Error`), each pinned on forms 3.1–3.3, a read of a
  field certainly or possibly missing — omitted, disabled, added/disabled/omitted on some paths only, out of the
  validation scope of a button that may have submitted the form — is `missingValue`/`possiblyMissingValue`, the tip
  naming the cause. `isset()`, `??`, `empty()`, `array_key_exists()`, a null check and an early return or throw guard
  it (PHPStan's own narrowing), as does a condition proving which button submitted the form. The mapping site keeps
  only a typed property without default the form has no field of; an omitted, disabled or conditional field is judged
  at its reads. A certainly missing array key is left to PHPStan's own `offsetAccess.notFound`; where this rule
  reports, PHPStan's `offsetAccess.notFound`/`property.notFound` of the same read is ignored. Reads in other methods
  are a follow-up (a framework-neutral per-field presence facility in the tracing core).
- **A validation scope reaches a read only through the handlers that run after the button.** A button whose click
  handlers certainly end the request, or empty `onSuccess` (the replicator's buttons), does not make fields missing in
  `onSuccess`; an unreadable handler may continue and a conditional end is "maybe". Inside a button's own `onClick` its
  scope is exact, and `isSubmittedBy()` / `isSubmitted() === $button` / `instanceof` narrow which button submitted.
  `onError` and `onSubmit` keep every scoped button: they run for an invalid form, where the click handlers do not.
  That holds also for a button whose `onClick` redirects (confirmed 2026-11-23).
- **Magic properties read and write through their getters and setters in every trace domain**, so an overridden
  `getTemplate()` is traced; gaps in the analysis are fixed even where no current code hits them.
- **The DI bridge is generic and matches subtypes.** Handlers a compiled container appends to an event of any traced
  class — a service, a generated factory's product — run where the class fires it; a service registered under a parent
  type matches, several fitting services join as possible arms; the presenter factory's lookup is modelled, a
  replaced `IPresenterFactory` is opaque.

## Component access

The owner's answers of 2026-11-23.

- **Shapes are closed; dynamic access is not narrowed — a deliberate trade-off.** In the owner's words: "Reality is
  that components are completely dynamic. Any might be added, changed or removed at any time and we will never see in
  project analysis that form from library A was modified by library B. Changing and removing components in such a way
  almost never happens in practice and therefore it would be impractical to treat each component as 'might not exist'
  and each type as mixed. But component addition is something that does happen. Such added component is handled by
  the package that added it in forms that handle each key explicitly and it allows us to treat shapes as closed and it
  is the reason why referring to a key that we do not know is an error for static analysis, but not an error in
  runtime. For the same reason, dynamic access to components and the form values shouldn't work with a fixed,
  narrowed union of the known children, because on such case component of different type is likely to be added. I'd
  document this as a deliberate trade-off that can't be resolved with Nette's component model having concept of
  visibility scope, like friends in the C++ language. Therefore yes, `$form[$name]` access should give IComponent
  (nullable or throwing without existence check, where situation needs it)."

  So a read with a name that is not a constant — `$c[$name]`, `getComponent($name)`, `getComponent($name, false)`,
  `offsetGet($name)`, on a form, a form container or any other container, its shape closed or open — is the type the
  component model declares for that access: `IComponent` for the throwing reads, `IComponent|null` for
  `getComponent($name, false)`, never the union of the known children. A row of a replicator or a multiplier read by
  a computed index is what the container's own row factory creates, not a known child, and keeps its row type. A name
  whose type is a finite union of constant strings is a set of explicit keys: each is resolved and the answers are
  joined. A dynamic read of the values is what its carrier allows: `mixed` for an array or an `ArrayHash` offset,
  PHP's own dynamic property typing for a mapped object. `instanceof` and other type checks narrow as PHPStan does.
- **Unguarded explicit access on an open shape is possibly missing everywhere.** A literal name a closed shape lacks
  is a certain `noSuchComponent`; a literal name on a shape open because components are added dynamically — a name
  from data, a dynamic method name (`$form->{'add' . $type}($name)`), any reason that loses fields — is
  `possiblyNoSuchComponent`, in the builder, in handlers and in any other method reading the form, for
  `$form['x']`, `getComponent('x')` and `offsetGet('x')` alike. `isset()`, `getComponent('x', false) !== null`, an
  early return and `??` guard it. A literal read on a multiplier stays "possibly": "an explicit access to a
  dynamically added component … I'd keep 'possibly', with an assumption nobody really does this".
- **Values read by name are missing values, not components.** "Form value 'x' does not exist / may not exist" of a
  `$values->x` or `$values['x']` read is `orisai.nette.forms.missingValue` / `orisai.nette.forms.possiblyMissingValue`,
  one rule and one message family with the other missing-value findings, and a read is reported once. Component reads
  keep the component identifiers.
- **`unset()` of a name a container does not hold follows the runtime.** With a factory for the name, the factory
  runs and the child it creates is removed: "tested runtime behavior takes precedence".
- **The Latte trace ignores children it does not hold.** A call handed such a child does not open the template sets:
  "an unknown call is not an evidence".
- **Each `createComponent<Name>()` also runs as a signal arm in the Latte trace.** A signal to the child creates it
  before the render (confirmed).

## Outside adds

The owner's answers of 2026-11-24 on judging what first-party code may add to a component.

- **Two tiers of facts.** The syntactic index stays the fallback for the files a run did not analyse, so a run of one
  file is as certain as before; the files a run analysed are judged from facts their workers typed by PHPStan's scope.
- **Every judgement depending on the adds runs at the end of the run, one code path.** The in-analysis rules emit
  pending entries, a `CollectedDataNode` rule judges them; `ComponentAddValues` is deleted.
- **PHPStan's types are trusted for the typed facts**, `@var` and PHPDoc included, as for template values
  (2026-11-19).
- **Keep the union.** A template shared by several renderers may get a type wider than the one without the bridge
  where a renderer overrides the factory.
- **Closed shapes apply to outside adds.** In the owner's words: "Call to method 'query' on a mixed type causes method
  'query' to be used … We know that UserPresenter does not have a method called 'query' (not even a dynamic one in
  __call) and therefore we know for sure that such call is irrelevant. Also, when it is just mixed and not even an
  IComponent, it is likely safe to ignore … Mixed-resulting calls in IComponent might be important, mixed-resulting
  calls outside context of components are likely not." A site counts only where its receiver or handed value is
  positively typed as something that can be the class, or is untyped in component context; a call on an untyped
  receiver counts only where it has component context and the class has the method or `__call()` (the combination
  chosen; [component.md](component.md#untyped-values-outside-components-ruling-2026-11-24)). An add through a value the
  analysis has no reason to connect with components gets a false "does not exist", and the fix is to type the value.

## Outside adds, refined

The owner's answers of 2026-11-25 on the reasons left on a consumer application. Each is an assumption a certain
finding relies on, a deliberate trade-off.

- **A package that does not relate to the component model adds nothing.** In the owner's words: "package that does
  not depend on component-model likely won't work with components. This should be based on require, require-dev,
  conflicts, monorepo subpackages and indirect dependencies (direct dependency on nette/application is indirect
  dependency on nette/component-model)." A package relates where it, or a package that replaces or provides it,
  names `nette/component-model` in `require`, `require-dev` or `conflict`, or reaches it transitively over `require`;
  the relation is read from the analysed project's installed metadata, once per run. Code of a package that does not
  relate is no possible adder, and handing a value to it opens nothing. PHP's own code, code of no installed package
  and first-party code keep the other rules. The trade-off: a package working with components through a dependency it
  does not declare (a callback it is handed, reflection) is not seen, and its add gets a false "does not exist".
- **An untyped parameter counts where its method shows component evidence.** The owner kept the earlier change (an
  untyped parameter does not count on its own) and refined it: "perhaps untyped parameter would work, if we take into
  account other facts? Like whether any known type in the method (created class, return type of a method/function or
  their parameter) is a component". An untyped parameter is a possible container only where its method creates a
  component, calls a method or function whose declared return type is a component type (a child read included), or
  has another parameter or a return of a component type; `$this` being a component is no evidence. Both tiers apply
  it; where the syntax cannot tell, the parameter counts (a dynamic call is no such case since 2026-11-26). The trade-off: `attachTo($parent) { $parent['x'] = new
  Control(); }` counts, while a method showing no component that still receives one as an untyped parameter gets a
  false "does not exist" — type the parameter.
- **An explicit `mixed` is data; a missing type is not.** In the owner's words: "implicit mixed type is a missing type
  and it might be a component; explicit mixed refers to data and likely only works with scalar, null, recursive
  array, stdClass and does not say so, because phpstan does not support such types well enough." A value, parameter,
  return or property declared `mixed` — natively or by `@param`, `@return`, `@var` — is never a possible container,
  and a vendor parameter declared `mixed` does not take one; a value with no type at all is a missing type and follows
  the rules of component context. Both tiers read the declaration (PHPStan's `MixedType::isExplicitMixed()`, the
  syntax's native type and `@param` tags); a template type is no such declaration. The trade-off: code declaring
  `mixed` where it means "any object" gets a false "does not exist", fixed by declaring the type it takes.
- **Nette's data getters give data.** The owner agreed to model them: a small tested table of nette methods and magic
  properties that return data although they declare `mixed`, no type or `object` — a control's `getValue()` (and its
  overrides in nette/forms) and `$control->value`, `getRawValue()`, `getHttpData()`, a container's `getValues()`,
  `getUntrustedValues()` and `getUnsafeValues()`, `Html`'s `getText()`, `getHtml()`, `getAttribute()`, `getName()` and
  magic attribute getters, the `Nette\Http\IRequest` accessors, `getParameter()`/`getParameters()` of a component and
  of an application request — whose results are never a possible container, in both tiers. A first-party override of
  a listed method is judged by its own declared type. Pinned against the real framework per supported line.
- **Test code counts as configured.** In the owner's words: "This might be configurable behavior. Dead code detector
  allows tests to not be counted towards usage - useless for libraries whose APIs are simply not called by the
  library, but for projects I'd absolutely skip test probes. Questionable is distinction between test probes and tests
  modeling regular usage, which I'd document as limitation for now. Can we make default based on composer project type
  and allow to change it." `component.adds.fromTests` (`null` automatic: a project's tests do not count, a library's
  do, by `packageType`, since 2026-12-04 PHPStan's `projectType`) decides whether add and hand-over facts of test code are reasons; test code is
  `testPaths` (originally `component.adds.testPaths`, shared since 2026-11-26), by default the root package's `autoload-dev` paths. The limitation: a test modelling
  regular usage is treated like a probe.
- **A presenter is the root of the component tree.** In the owner's words: "That makes sense, just document that we
  don't support it, although it is technically possible." A value read as a child of a container — `$c['x']`,
  `getComponent()`, `offsetGet()`, a `createComponent<Name>()` result, an iteration of `getComponents()` or
  `getControls()`, a control or container of a form — is never a `Nette\Application\IPresenter`, so it is no receiver
  and no handed object for a read pending on a presenter class. Both tiers apply it to the fact's value. The
  trade-off: Nette does not forbid attaching a presenter as a child; the analysis does not support it.

## Guards and outside adds, settled

The owner's answers of 2026-11-26 on guards of component existence and form values, and on the proposals for the
reasons left on a consumer application. Each is an assumption a certain finding relies on or a trade-off.

- **A `try` catching what a missing component throws is an existence guard** (owner: "Ok"). A read of a child by a
  literal name — `$c['x']`, `getComponent('x')`, `offsetGet('x')`, on a form, a form container or any other container,
  and `{try}` in a template — inside the statements of a `try` whose `catch` catches `Nette\InvalidArgumentException`
  (what nette/component-model throws on every supported line, pinned by a runtime test) or a supertype of it is not
  `possiblyNoSuchComponent`. A certain `noSuchComponent` inside it stays: the read can never succeed, so the code after
  it in the `try` is dead, and a guard the analysis proves never true is reported as `constantExistenceCheck` too. A
  closure, an arrow function or a class declared inside the `try` runs at another time and is not covered; a read in a
  `catch` or `finally` is not either. The trade-off: a `try` meant for another failure of the same statement also
  guards the read.
- **A component guard removes only "the control may not exist" from a value read** (owner: "Value stays possibly, but
  the 'control may not exist' should go."). Where the code has established that control X of the form whose values are
  read exists — `isset($form['x'])`, a guard on anything nested inside X (`isset($form['x']['child'])`), an early
  return or throw when it is missing, a checked `getComponent('x', false)`, a throwing read of it that certainly ran
  before (the `try` of the ruling above with a catch that leaves) — a read of X's value (`$values->x`, `$values['x']`,
  a mapped property) has no "added on some paths only" or "the form may have fields the analysis does not know" among
  its causes. With no other cause it is not reported; on an open shape, whose flags the analysis does not know, it
  stays `possiblyMissingValue` and the tip names only those; disabled, omitted and validation-scope causes stay. The
  values are connected to the form by the machinery the validation scopes use (`ValuesOrigin`): the `getValues()`
  receiver and a handler's form parameter, unwritten in between. A name a closed shape lacks stays certain, since the
  guard can never hold there. The trade-off: a guard in another method, or on the form through another variable, is
  not seen and the read keeps the cause.
- **A dynamic call is no component evidence** (owner, on reading the untyped-parameter rule by its wording — a created
  class, a declared return type, a parameter type —: "Indeed"). For an untyped parameter, a call of a method, static
  method or function named by an expression, and a call of a value (a captured `use` variable, a `callable`
  parameter), shows nothing: it declares no type. What the syntax cannot read of a declared type still counts (`new` of
  a class named by an expression, a receiver the syntax lost, `object`, a closure's doc comment). Both tiers read the
  same evidence. A variable a closure captures by value is what the creating body's variable may be, so a call on it is
  typed by the declaration there instead of counting as a receiver the syntax lost. The trade-off: a method whose only sign of a component is a dynamic call returning one gets a false
  "does not exist" for an add through its untyped parameter — type the parameter.
- **A fluent call on a child keeps it a child only where the callee returns `$this`** (owner: "That's not
  necessarily truth, checking that self/static return type is actually return $this would settle it", and on the
  nullsafe form: "And the null case? $form['x']?->setOption(…)"). A call on a value marked as a child read keeps the
  mark iff the method each class of the receiver resolves to returns `$this` on every return, read from its body,
  vendor and first-party alike; an abstract or interface method, an unresolvable callee and a receiver of an unknown
  class do not qualify. A nullsafe call, and a nullable child read through `??`, keep the mark: the other outcome is
  `null`. The choice for overridable methods: the method resolved on the receiver's class decides and an override in
  a subclass is taken to return `$this` too, so `$form['x']->setOption('a', 1)` on a `TextInput` keeps the mark; the
  trade-off is that a subclass overriding a fluent method to return another object is not supported, like a presenter
  attached as a child.
- **A child of a form is a form part** (owner: "ok"). A value read as a child of a `Nette\Forms\Container` (a `Form`
  included) — by name, `getComponent()`, `getComponents()`/`getControls()` iteration, a fluent call returning `$this`
  on such a child — is a form control or a form container, never a `Nette\Application\UI\Component` that is no form
  part: it is no receiver and no handed object for a read pending on such a class (a control, a presenter); a read
  pending on a `Nette\Forms\Container` subclass is not excluded. Both tiers. The trade-off: Nette does not forbid
  adding an arbitrary `IComponent` to a form container; the analysis does not support it.
- **The parent of a form control is a form container** (owner, asked whether `$button->getParent()`, declared
  `?IContainer`, is always one: "Nette does not enforce it, but I doubt it would work outside form container in practice.
  Or that anyone has a good reason to do that. Therefore, yes."). A value obtained as the parent of a form part is a form
  part (the mark of the ruling above), never an application component or a presenter: `getParent()` (and the magic
  `->parent`) on a receiver
  typed as a form control — a `Nette\Forms\Control` that can be neither an application component nor a form container,
  so every `BaseControl` subclass —, on a child read from a form container (its parent is that container), and on a form
  container that cannot be a form (a `Nette\Forms\Container` subclass `Nette\Forms\Form` does not extend; a receiver
  typed `Nette\Forms\Container` itself may be a form). The parent of a form (`$form->getParent()`,
  `$button->getForm()->getParent()`) is an application component or a presenter and gets no mark, and so does the parent
  of a parent (`$button->getParent()->getParent()`): the first parent may be the form. `lookup(X::class)`
  gives an X (`Component::lookup()` is final), so a lookup of a form container class is a form part by its class and
  `lookup(Presenter::class)` a presenter. Both tiers, where the receiver's type is known from declarations; a receiver
  whose type the tier cannot tell gets no mark. The trade-off: a form control attached to something that is no form
  container is not supported; an add through its parent is not seen. A form container that cannot be a form is taken
  like a control (confirmed 2026-11-26, owner: "That is correct").
- **A correlated condition is no guard; guard the read with `isset()`** (owner: "PHPStan has some logic that
  determines whether repeated method calls give the same result and which calls on the same object might cause the
  call result to change. But I don't expect it to work across method calls and it will never be completely reliable.
  If it is easy (and does not cost much), we might support it. But otherwise … this should be guarded with isset.").
  The spike found it neither easy nor cheap within one body ([forms.md](forms.md#which-answer-a-read-takes)), so a field added
  under a condition and read under the same condition stays `possiblyNoSuchComponent` / `possiblyMissingValue`, and
  across methods it is not supported at all. The trade-off: such code needs an `isset()` the condition makes
  redundant at runtime.
- **A static call on a variable typed as a class runs that class's method** (owner: "ok"). `$grid::create($parent,
  …)` where `$grid` is an object or a `class-string<T>` of a known class resolves in the typed tier to that class's
  method, by the same policy as an instance call on a receiver of that type; a string of no known class, and the
  syntactic tier, keep it a call the analysis cannot resolve, so the typed facts stay a subset of the syntactic ones.
- **A value cut by the depth limit on its own cycle takes its other origins** (owner: "ok"). The condition
  implemented, for soundness: the cut is a cycle (the variable's own origins reach the variable again), at least one
  other origin is known, and the cycle passes only element reads and iterations; the value is then those reads applied
  any number of times to the other origins, typed to a fixpoint. A cycle through a call or a property, and a cut of a
  genuinely deeper chain of different expressions, stay unknown. The trade-off: none beyond the unknown kept where the
  cycle cannot be summarised.
- **A declared component return is evidence only where a return may give a component from elsewhere.** The owner
  likes "a declared return type counts as evidence unless every return in the method returns $this" and adds "other
  easy to prove returns such as scalar and null (the null return is the only one that will happen in methods that
  return components)". So a native or `@return` component type of the method holding an untyped parameter counts
  unless every `return` gives `$this`, a scalar or `null` (a bare `return;` too); a body that cannot be read keeps the
  declared type. Both tiers read the returns from the syntax. A parameter declared `mixed`, `@param mixed` included,
  is data anyway (his remark: a `setItemId` with a `@param mixed` tag is already excluded by that rule), so the rule
  matters for a parameter with no type at all. The trade-off: a fluent setter receiving a container untyped and adding
  to it gets a false "does not exist" — type the parameter.

## Outside adds, answers on the settled round

The owner's answers of 2026-11-26 on what the previous round built.

- **A known override of a fluent method is checked** (owner: "If we see the override, I'd check it, but otherwise keep
  the assumption"; it refines the fluent-call ruling above). Where the classes first-party code declares — the universe
  the subclass reasons use — hold a subclass of the receiver's class overriding the method, every such override must
  return `$this` on every return too; one that does not (`clone $this`, an abstract redeclaration) loses the mark for
  calls on the base type. An override the analysis does not know (a package's subclass) keeps the assumption. Both
  tiers. The trade-off: a vendor subclass overriding a fluent method to return another object is not supported.
- **A certain `noSuchComponent` inside a guarding `try` stays reported** (owner: "Yup"), as built.
- **A closure's by-value captured variable takes the creating body's origins** (owner: "Keep it"), as built.
- **Typing compiled-template facts that read no extracted variable waits for the call index** (owner: "As you say, with
  index").
- **A call of a typed callable hands its arguments by their own types** (owner, on the reason `$callback($replicator,
  $parent)`: "Is it not strictly typed? Aka Closure(Replicator, FormContainer). That would rule out Presenter for most
  callbacks"). What follows from the rulings is built: a call of a value hands only its arguments, and an argument
  typed as a form container, a replicator or a form control relates to no presenter or application control by its
  class, in both tiers. The callable's declared signature does not narrow what the callee takes. On the consumer
  application the signature is `callable(Kdyby\Replicator\Container, Nette\ComponentModel\IContainer): void|null`, the
  replicator is excluded by its type, and the reason left is `$parent`, the `?IContainer` `getParent()` of a
  `SubmitButton` declares, settled by the ruling that the parent of a form control is a form container
  ([above](#guards-and-outside-adds-settled)).
- **Dead-code usages of template property reads and Nette events** (owner: "Do so"). A variable a template reads is a
  read of the property of that name on every template class the template may be rendered with, an event call reads the
  event property, and the properties the framework writes (the template factory's, persistent and inject ones) are
  written, for shipmonk/dead-code-detector, through the opt-in `config/dead-code.neon`. A dynamic read
  (`get_defined_vars()`, the compiled `extract()`) reads no property, so the feature is not vacuous; a template nothing
  renders counts with its `{templateType}`, as it has its own orphan finding; where a template's class is unknown no
  read is emitted for any class.

## Outside adds by instance

The owner's answers of 2026-11-26 ("Why is it per class? I thought we are tracking specific instances through paths?
Not just forms, other components might be used at multiple places with different configurations too."), as the
coordinator's three-part rule he approved ("I agree with your decisions"). Built in `Component\Adds\Instances`
([component.md](component.md#outside-adds-by-instance)).

- **R1. An add belongs to the instance it acts on.** A read of a child of a child — `$this['grid']['x']`, a factory's
  object holding the last name — is judged by what may be added to that object after the read created it: an add or a
  hand-over through `$this['grid']` in a method of a related class, through `$this` in a method of the child's class,
  through an object the same factory creates, through what a method's calls hand it where one of them hands that
  child, and anything whose object the analysis cannot tell. An add the analysis sees made to another instance of the
  class — another presenter's factory creating its own, a helper handed another child — is no reason for it. A read on
  `$this` of a class may run on any of its instances and keeps every add.
- **R2. A method nothing calls adds nothing** ("If it can't be seen, it might be dead … we can treat it as something
  that is not called for that form"). In a project a method only a call the analysis sees can enter — not a
  constructor or magic method, not one an ancestor or interface outside first-party code declares, not one the
  framework calls by its name (action, render, signal, factory, inject), not one with an attribute, not one of test
  code — that no first-party code names (a call on any receiver, a first-class callable, a string, a property a magic
  accessor reads or writes, a call or a callable array whose method an expression names on a receiver that may be of
  its class) does not run; in a library only a private one. The assumptions: a method called only from a DI
  configuration (`setup:`, a factory `@x::make()`) or by a name built at runtime the analysis cannot see in a string or
  a marker is taken as not called.
- **R3. A hand-over the analysis cannot follow keeps only that instance open.** A child handed to code the analysis
  does not read (a callable held in a property and invoked, a callback registered on a vendor object, an interface's
  method, a cut) keeps its reads possible; another instance of the class is not affected. The trace's own openness of
  the child says so in the tip ("the container is handed to code the trace does not read").
- **Both tiers.** These decisions need the facts of every first-party file: a run that read any file from the
  syntactic index judges every fact as it did per class, so a run of some files is never more certain than a run of
  all. The facts are per-file collected data, so a call appearing in another file changes the judgement on a warm run
  as on a cold one without the reading file analysed again.

The owner's answers of 2026-11-26 on what the instance round built.

- **(a) A partial run judges nested reads per class** (accepted, "it follows the rule"): a run of some files may report
  "possibly" where a run of one file used to be certain on a nested read.
- **(b) Names built at runtime are a stated assumption** (accepted): a method named only by an expression the
  analysis sees as a two-element array literal marker (`[$o, 'handle' . $x]`) counts as named only where the marker's
  receiver may be of its class; a name assembled anywhere else is not seen, and such a method counts as not called.
- **(c) A method a DI configuration may call counts as called** (owner: "These should still be discoverable through
  DI"; refines R2). With a container loader, every method name a compiled container calls on an object it creates
  (`setup:`, a factory `@x::make()`, `ContainerUsageExtractor`) is named; without one, every identifier a `.neon` file
  under the analysed and the first-party paths spells (`Dic\Metadata\ConfiguredMethodNames`, conservative). A method
  so named runs, and its parameters may be handed any object. The assumption: a configuration outside those paths,
  and with a loader one the loader does not compile, is not read.

## Inject members, settled

The owner's answers of 2026-11-26 on the inject members following the compiled containers.

- **A presenter is judged by what the container does** (owner, on "presenters always count as injected": "No. It is a
  default that ApplicationExtension sets for presenters, but it can be overriden and also requires DI. Let's do it this
  way - they always count if user does not provide DI container for analysis. If they do, then we check whether
  injects are really called"). Without a container loader every member counts as injected, a presenter's included.
  With one, a presenter's service is judged like any other from its compiled inject setups; a presenter no container
  creates is injected by the presenter factory on nette/application 3.1 and 3.2 (`createInstance()` and
  `callInjects()`) and cannot be created on 3.3, so it is not judged on any line. The dead-code usages and the
  initialised answers follow the same answer.
- **Test code is no creation evidence in a project** (owner: "That could still lead to bugs. Tests can get services
  from DI, create via new and either assign manually or call callInjects() on DIC … If it is hard to enforce, just go
  with your src/tests distinction."). In a project a `new C()` or `createInstance(C::class)` in test code (`testPaths`,
  by default the `autoload-dev` paths) does not make `possiblyInjectNotConfigured` say that C "is created where nothing
  may inject it"; in a library it does. A `callInjects()` in test code still reaches the class in both. The limitation,
  in his words: tests creating an object and assigning its dependencies by hand, or calling `callInjects()` on it, are
  not told apart from tests that leave it uninjected.
- **A service made by another service's method is judged by its compiled setups** (owner: "I agree with your
  proposal"). For

  ```neon
  services:
  	maker: Maker
  	made:
  		factory: @maker::make()
  ```

  the compiled container holds `createServiceMade(): Made { return $this->getService('maker')->make(); }`, with
  `inject: true` `$service = $this->getService('maker')->make(); $service->injectMade(…); return $service;`. Such a
  service is no longer in doubt: the class judged is its declared type (what Nette decides injection from), a member the
  container sets there is injected and one it does not set is not, so without `inject: true` no inject member of the
  declared class is. A subclass the method returns at runtime is judged by its own creations.

## Traced shapes, coordinator's defaults of 2026-11-27 (owner to confirm)

- **A possible name beats a certain indexed absence** (coordinator's default, owner to confirm). Where the trace has
  the form and says a name may be there - an add it read on some paths, a stored callback a method of the class may
  run (`MCallbackInvocationTiming::later()`, which a public `runDeferred()` may run before a read) - and the closed
  indexed shape claims it certainly absent, the read takes the indexed shape with that name possibly there
  (`ShapePrecision::withPossiblyAdded()`): "a certain finding is never wrong" wins over keeping a certain indexed
  absence. Only that direction: the indexed shape keeps every other fact, and a name the trace says certainly there
  where the indexed shape says certainly not stays a contradiction (their join, opened). Every form read therefore asks
  the trace, closed indexed shapes included (`TracedShapeCostTest`). Moved: `MCallbackInvocationTiming:101`
  (`viaLater?: string`) and `:104` (`noSuchComponent` → `possiblyNoSuchComponent`); no safety-net fixture moved.

- **Hand-overs and offset writes of the owner's other methods are not folded yet** (coordinator's default, owner to
  confirm; the default was to fold them, keeping the outside adder's tip). Folded, `FormInstanceExistenceSpawnTest`
  moves, which the default made the acceptance criterion: the tips of a name added by `fill($this['form'])` or
  `$this['form']['written'] = …` lose the adder ("The form holds it on some paths only"), since the shape keeps no adder
  per name, and a name added only by a private method a DI `setup` calls (`unused()`) becomes certainly absent, since
  the trace sees no caller of it. The fold keeps the old engine's boundary (direct adds folded, the rest left to the
  instance judgement) until the shape carries the adder per maybe-name and the trace knows the DI-configured callers.
  Superseded on 2026-11-27 (fifth round) by the marking below: the hand-overs and element writes are folded as marked
  names, whose reads the instance judgement keeps.

- **A local's read takes the trace's form at the read** (coordinator's default, owner to confirm; 2026-11-27). The old
  engine answers a local form for the whole body; the trace answers it at the read (the join of the paths reaching the
  innermost statement or call holding it). Where the trace's form where the body returns is at least as precise as the
  old engine's body answer, equal included, the read takes the trace's form at the read, so a name the body adds later
  is not there yet (`TracedLocalFormPositions`); otherwise the old engine's answer by the rule of the other reads. A
  certain name of the old engine is given up there for that reason only: the add has not run on any path reaching
  the read.

- **A template pairs with a closed traced form alone** (coordinator's default, owner to confirm; 2026-11-27).
  `FormPairing` takes the trace's persisted answer of a component where it is closed and skips the indexed walk and the
  index's mutation question; an open or missing traced form keeps the selection's answer. It differs from the
  selection only where the old engine and the trace contradict or the old engine is more precise on a value.
  Extended to open traced forms (2026-11-27, fourth round, with the replicator row rule and B1 in): a template pairs
  with the trace's persisted answer whatever its openness; the selection's answer only where the trace has no form.
  Narrowed again the same day (the consumer regression of the fourth round: an open, empty traced form of unknown
  origin replaced the old engine's closed one, 62 false findings): an open traced form is taken only where it is at
  least as precise as the indexed one (`ShapePrecision`, equal included) or there is none; otherwise the selection's
  rule, as for the PHP reads (`ShapeSelection::paired()`). A closed traced form is still taken without the indexed walk.

- **Folding the owner's other methods' hand-overs and element writes, the marking proposal** (D1, coordinator's
  default, owner to confirm; 2026-11-27): the fold marks each name added only from outside the builder (one flag per
  slot, container and replicator entry, carried through `FormShape`'s joins, `TypeCanonicalizer` and the store format);
  `getValues()` and Latte read a marked name as possibly present; an existence read of a marked name stays pending for
  the instance judgement, so `FormInstanceExistenceSpawnTest` passes unchanged (the acceptance criterion). Not built
  in the round of 2026-11-27 (follow-ups.md, 8j D1): the default stands for the next round.

- **`$form->values` is `getValues()`** (D2, coordinator's default, owner to confirm; 2026-11-27): the trace runs
  SmartObject's `values` of a form or container as `getValues()` and its write as `setValues()`, pinned on the
  installed nette/forms by `ValuesPropertyModelTest` per supported line.

- **Kdyby's replicator code changes rows only** (D3, coordinator's default of 2026-11-27; confirmed by the owner on
  2026-11-30 for "a child that only Kdyby's own code creates under a name is a row, not an own child": "I don't see how
  it could hurt, so yes."): what
  Kdyby's own frames, and the vendor frames they call, hand to code the trace does not read opens nothing, resting on
  the claim `KdybyReplicatorModelTest` pins against the real package (v2.0 and v3.0); a first-party override of
  `attached()` keeps the opening. Kept as built.

## The profile of 2026-11-27, owner's answers

- **Optimisations approved** (owner, 2026-11-27: "I agree with your optimization recommendations"): the decorators'
  early return, persisted component-tree answers and tested models of the hot vendor bodies
  ([profile](profile-2026-11-27.md), its recommended steps 1 and 2).
- **A model replaces the trace of a body, as a public extension point** (owner, 2026-11-27: "it would make sense to
  model replicator instead of tracing it. Do we support it in a way, where a model is added and the tracing just
  stops? It would allow users to model their custom replicators, form wizards and other extensions."). When the trace
  is about to enter a method a model is registered for (matched by declaring class and method, covering subclasses
  that do not override it), the model is applied and the body is not entered. The contract is framework-neutral, in
  the tracing core, expressed against the core's values and frames, and the domains' hooks see its effects exactly as
  if the body had been traced. The built-in Kdyby and nette/forms models are its first consumers, not beside it. A
  model is trusted input: a wrong model gives wrong answers; users get the switch to trace the modelled bodies in full
  for comparing, and the installed model set salts every store. A model of a method a first-party subclass overrides
  does not apply to the override unless it says so. Supplied as a tagged service first; a model derived from the
  forms catalog's declarative tags (`@form-replicator`) is the next form.
- **The tracing core becomes a repository of its own; several domains may share one run** (owner, 2026-11-28): "When
  we are completely done with phpstan-nette and phpstan-spaghetti, it will become time to separate tracing into new
  repository phpstan-trace so both can depend on the shared core." On sharing the tracing run and not only the core:
  "currently traced features barely overlap. But I do see potential of traces in some features that we might build
  later that will overlap. Like SQL builders. Something like staabm/phpstan-dba with our tracing and cache
  invalidation mechanics … we already walk the legacy files and components that build the queries, so we might as
  well collect data for these queries at the same time". The coordinator's reading, as design constraints for
  everything built from now on:
  1. the neutral core (`trace/src/…`) stays free of Nette, forms and Latte knowledge: a new neutral contract goes
     there, domain behaviour stays in hooks;
  2. a contract added to the core does not assume one domain per walk: where a new interface or store is designed, its
     shape lets several domains' states ride one walk later (per-domain state keyed by domain, a per-domain "opaque
     here" answer), even while each domain still runs its own walk;
  3. a store of traced results below a finished answer is keyed by owner or body, never by a domain's question, so a
     later domain can read it;
  4. the merged owner walk stays the last step of the sequence ("only bring back the 5th (merged walk) as very last"),
     but it is expected, not optional.
- **For later rounds, the profile's open questions 1–4 as it recommends** (owner, 2026-11-27; no code yet): tree
  answers may be projected from the forms trace; a memo may ignore the path variables a body's hooks do not read (each
  hook declares what it reads); a memo hit is charged the vendor budget its first computation cost, so answers stay
  identical; the first step of a two-step build may compute answers nobody asks. The merged walk of one trace per
  owner (questions 5 and 6) comes back only as the very last step.

## Local reads, coordinator's defaults of 2026-11-27 (owner to confirm)

- **A read before its add that throws on every path takes the trace's answer** (B3 (i)): where the trace and the old
  engine contradict on a local form the body created and no path returns from the body (`$form = new AppForm();
  $form['late']; $form->addText('late');`), the read is the trace's: `late` does not exist, which is what PHP does
  (`ShapeSelection::atRead()`, `LocalAnswer::isThrown()`, TracedLocalFormPositions TP-01). A contradiction on a body
  that returns keeps the old engine's answer (a replaced row factory, `ReplicatorSetFactoryReplacesRowFactory`).
- **"Added earlier" means added to the same traced object** (B3 (ii)): a local assigned again holds the object the
  last assignment reaching the read gave it (`$form = new A; $form->addText('first'); $form = new A; $form['first']`:
  `first` does not exist), so the guard of `FormReadNarrowingTest` stops at an assignment of the variable, and a local
  the old engine's in-file walk does not track is the trace's however often it is assigned (TP-05).
- **A test double's `addDynamic()` override names the replicator subclass it declares** (B1): proposed default
  "allow it, a safety-net fixture may change only in the direction more precise and provably right"; not landed on
  2026-11-27, see follow-ups.md 8l: besides `MRowFactoryOwnerMethods` it adds a certain finding the safety net
  `CertainMissingComponentGuardTest` has no entry for (`ReplicatorOffsetAccess.php:34`), which waits for the owner.
  Landed with the replicator row rule below (2026-11-27): the finding it would have added is false at runtime and
  does not arise any more.

## Tags and bodies, receivers, outside names: coordinator's defaults of 2026-11-27 (owner to confirm)

- **A `@form-adds` tag names the class, the body runs** (coordinator's default, owner to confirm): a first-party method
  tagged `@form-adds` is traced through its body, one tag or several; the child the body adds under the value of a
  tagged parameter (by a factory call or an element write, in the body or a body it hands the parameter to) is of the
  tag's class where the body's class is not already the tag's or a subclass of it, and keeps the modifiers the body
  calls on it (`@form-adds $name` over `return $this->addText($name)->setNullable();` is `string|null`, as at runtime).
  Built in the trace (`FormsTraceHooks::taggedClass()`, `FieldRecord::withTaggedClass()`). Two consequences the
  default did not name, taken as what runs: what else the body adds is added too (`TracedTaggedForm::addNote()`'s
  `sneaky`), and a body adding nothing under the tagged parameter adds nothing (the tag does not invent the child). A
  vendor method's tag stays a model of the body (the catalog's factory). Until the old engine goes, a read keeps the
  old engine's closed answer where it has one (`ShapeSelection::select()`: a closed indexed shape takes only the
  trace's maybe-names), so the body's `setNullable()` reaches the types at the deletion.
- **`isset($replicator['anything'])` stays unjudged** (coordinator's default): a name a replicator's own children lack
  is a row (the owner's ruling below), so its `isset()` is neither always true nor always false.

- **A row is read by any non-constant name** (2026-11-28, applying the replicator row rule): `$replicator[$k]` and its
  `getComponent($k)` with a non-constant key PHPStan types as `int`, `string` or their union (the `int|string` key
  `getContainers()` gives) is the row shape. Rows are keyed `int|string` because Kdyby creates a row for every name its
  defaults, a read or the submitted data give. The key is not joined with the replicator's own non-row children (an
  `addSubmit('add')`), though a string could name one: a join would type every `$replicator[$id]['name']` as a button or
  a row and report the offset on the button, the regression this ruling removes; an integer offset could always name a
  numeric own child too and was always the row. A constant name keeps resolving an own child first.

- **A bare receiver is read by its class** (coordinator's default, owner to confirm): `$owner['form']` where
  `$owner` is not `$this` (a parameter, a property, a call's result) and PHPStan types it as one component-holder class
  that is no form is that class's answer for the component: an abstract class the join over its known concrete
  subclasses (open for its abstract methods), a non-final concrete class its own answer, as `$this['form']` in that
  class is (no join over subclasses a caller may hand). The class a read on `$this` never gives another object's
  component (`ComponentAccessTypeResolver`).
- **A component that is no form has its class on the trace** (coordinator's default, owner to confirm): the trace's
  answer for `$this['control']` is the class the code creating it creates (a `new`, an interface factory's declared
  `create()`, else the factory's one declared component-holder class), open for `UNFOLLOWED_CALL` (it does not
  enumerate a control's children); a read below it is the answer of that class.

- **The marking proposal of D1, as built** (coordinator's default, owner to confirm): the marked names are a set on the
  shape, not a flag per entry; a shape holding them stays open for `EXTERNAL_MUTATION_UNMODELLED` where the old fold
  opened it (so the values read every unknown key as possible, `MOutsideAddsArms` unchanged), and the values never
  list a marked name. The difference the marks make is where the old engine's closed answer is selected: the trace's
  marked maybe-names reach it, so the reads of them and of the names it lacks go to the instance judgement instead of
  "does not exist".

## Owner's rulings of 2026-11-27, fourth round

- **A name a replicator's own children lack is a row** (owner, on the false certain "does not exist" of
  `$form['rows']['addNode']` on a replicator with no own children: "Change the rule"). On a replicator (Kdyby's and
  anything modelled or tagged `@form-replicator`), a valid name the own children lack is a row: the read yields the
  row factory's shape where the own children are closed (`IComponent` where they are open: the name may be an own
  child the analysis does not know), and reports nothing, neither "does not exist" nor "may not exist", and an
  `isset()` of it is not judged constant. Pinned against kdyby/forms-replicator 2.0 and 3.0
  (`KdybyReplicatorUnknownNameTest`): `createComponent()` creates a row for every name Nette's name pattern accepts,
  attached or not, decimal or not, before or after `createDefault()` (the factory is a constructor argument, there
  is no replicator without one); a name the pattern rejects throws. `ShapePath::isRowSegment()`,
  `isCertainRowSegment()`. The pin `UnknownNameOnClosedReplicatorOwnShape` is flipped on purpose: it pinned a false
  certain finding.
- **Models are PHP code like a test stub** (owner: "it is certainly great way to do it, like a test stub. Better than
  API (and we can always add special functions that create uncertainty etc.)"). A model stands in for the body it
  replaces and carries that body's standing: a model of a first-party method is judged as first-party code, a model
  of a vendor method as vendor code; uncertainty is what the model states, through a small vocabulary of functions the
  trace recognises by name, not something attached to being a model.

## Outside adds, the call index: coordinator's defaults of 2026-11-28 (OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations")

- **A method the receiver's type does not declare runs its implementations** (coordinator's default, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"). The candidates are the subtypes of the type and the traits outside first-party code whose files declare
  the method or `__call()`, among the files the Composer autoloaders load; first-party ones are read; nette/*, the
  library and packages that do not relate add nothing; a final class has none. Assumptions: a class only a
  non-Composer autoloader or a bootstrap file loads is not enumerated; a class implementing an interface receiver that
  inherits the method from an ancestor not implementing it (`class Picker extends Vendor\Base implements IComponent`,
  `Base::setItems()`) is not seen. Counting every non-final class declaring the method or `__call()` instead keeps
  such calls reasons on a consumer application (gettext-latte's `MagicObject` and grido's `DataSources\Model` declare
  `__call()`). Both tiers: the typed receiver decides among them as for an untyped receiver
  ([component.md](component.md#outside-adds), rule 10).
- **`func_get_args()` is the parameters** (coordinator's default instead of the briefed reading of every callable
  reaching a call with unknown arguments; OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): its elements are the function-like's parameters' current
  values and the untyped values its callers pass beyond them, which count only with the body's component evidence
  (ruling 2026-11-25). Example: `function () use ($cb) { $args = func_get_args(); $cb(...$args); }` passed to a vendor
  grid's `setCondition()` gives no reason; with `$args[] = new Form()` in the body it does. A variadic or by-reference
  parameter keeps the old unknown.

## Forms precision, 2026-11-28

- **An ancestor of a held child is the container holding it.** `getParent()`, `lookup(X::class)` and the forms
  `getForm()` of an object the tree holds as a child return the container holding it (the nearest of class X), joined
  with an unknown object where the child is held on some paths only or the slot may hold another object; a `lookup()`
  the trace cannot read opens every ancestor (`ESCAPED`). Only calls in first-party code: a vendor body the trace
  follows keeps the model "changes no child" (pinned by the model parity tests). Rests on "a certain finding is never
  wrong" (an add on a value the trace types unknown was dropped, closing a shape it changed) and on the component
  tree's existing identities (`ComponentTreeState::$children` held sets).
- **A switch flag typed by PHPStan.** A switch method's argument (`setRequired`, `setNullable`, `setDisabled`,
  `setOmitted`, `checkDefaultValue`) that is no literal is read by PHPStan's type of it in first-party code
  (`ExpressionTypes`, as `setDefaultValue()` already is): constant `true`/`false` switches by it, anything else stays
  unknown. Rests on the existing ruling that a message PHPStan types a string switches `setRequired()` on.
- **A call that cannot return null.** The condition `$call !== null` of a nullsafe hop (and `=== null`) is decided
  false-null when every receiver the trace holds resolves the method to a native return type without null, or when the
  call is `getComponent($name, false)` of a literal name every receiver certainly holds. Never decided "is null": a
  replicator or a component factory creates any name on read. Rests on PHP's enforced native return types and the
  tree's presence.
- **Replicator row keys are `int|string`** (applying the replicator row rule of 2026-11-27, "any valid name creates a
  row"). "Only integer keys where every visible row creation is integer-keyed" never holds for Kdyby: `attached()`
  runs `loadHttpData()`, which creates a row for every key of the submitted data
  (`KdybyReplicatorRowKeysTest::testTheSubmittedDataNamesRows`). How a row is read by such a key: "A row is read by any
  non-constant name" above.

## Debugging dumps, 2026-11-28

- **A dump is a debugging aid**: it records on demand, stores nothing, and a file with dumps gives every other rule the
  same findings as without them (`TraceDumpNeutralityTest`); `dumpTrace()` runs nothing in any trace.
- **The trace core owns the recording; domains only label** (one line per call, from the call and the resolved method,
  never a domain's state) ([tracing.md](tracing.md#recording-a-trace)).

## The parallel build, 2026-11-28

- **Step 1 computes answers nobody asks** (applying the owner's answer of 2026-11-27 to the profile's question 5): the
  build's workers compute the facts of every render-side class and script, also those no template pairs.
- **A parallel build's stores equal the serial build's** byte for byte except the recorded value dependencies, where a
  parallel entry may record more, never fewer ([phpstan-engine.md](phpstan-engine.md#result-cache)).

## Store salts and token facts, 2026-11-28

- **Loaded PHP extensions in store salts** (owner, 2026-11-28, on reading PHPStan's internals for it: "Agreed"): an
  extension changes a stored answer only through a reflection. PHPStan reflects an internal symbol from phpstorm-stubs
  where they have it (in the version `ExtensionVersionProvider` selects) and from the running PHP otherwise. So the
  salt holds the running PHP version, the stub extension versions (`ExtensionVersionProvider::getCacheKey()`) and the
  internal symbols the running PHP defines, the stubs lack and the analysed paths' files mention (by token,
  case-insensitively, a namespaced one by its last segment; `RuntimeOnlySymbols`, the scoped `PhpStormStubsMap`);
  never the list of loaded extensions. On the maintainer's machine the stubs lack `pcntl_setns`, `Dom\DOMException`,
  four `AI_IDN*` constants and Core's `TRUE`/`FALSE`/`NULL`; with spx loaded also its three functions.
- **Vendor files are not scanned for extension-only symbols** (owner, 2026-11-28: "No, this is what Composer does and
  I'd only document as a limitation"): a vendor body naming an unstubbed extension symbol is a documented limitation
  (README, "Result cache"), not a salt input.
- **Token facts are kept per file path under the content hash they were read from**, never under (size, mtime): a
  content change keeping both is seen (`TokenFactsStoreTest::testAContentChangeKeepingSizeAndMtimeIsSeen`). One file
  per PHP version (token ids differ between versions), written atomically by any process that tokenised something,
  merged over what is on disk, without the paths that no longer exist. A lost update between two workers only costs a
  later tokenisation.

## No answer depends on which ran first, 2026-11-28

- **Order never decides an answer** (owner, 2026-11-28, on the order-dependences left after the first-run fix: "These
  all sound like race conditions, 'whichever process ran first'. Do what you need to fix."): no answer, stored entry or
  finding may depend on which process or which question ran first.
- **Questions of a cycle are unknown to each other** (coordinator's default, the owner delegated the choice; OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): two
  questions asking each other (a form whose trace reads a sibling form reading the first) are each computed with the
  other cut, whichever is asked first; what was computed before the cycle was known is provisional and asked again; no
  fixpoint. The stores share the bookkeeping (`Tracing\Support\OpenQuestions`): forms answers, local bodies,
  component-tree answers and scope passes.
- **A scope pass is valid where the questions it consulted are cut as they were** (2026-11-28): a pass that consulted
  no cut question is kept and stored with the questions it consulted, and used only where none of them is cut; one that
  consulted a cut question is kept only within one generation of the open questions, where the same ones are cut, and
  never stored.
- **The answers of a cycle are stored together** (coordinator's default of 2026-11-28, confirmed by the owner on
  2026-11-29 as built): an answer
  cut only by itself is stored as any other; the members of a cycle, each computed with the others cut, are stored
  once every member has such an answer, each entry valid while the files of every member are. A warm or cold run with
  the store kept computes none of them again.
- **A re-entry guard's cut is its own** (2026-11-29, the owner delegated: "Do what you need to fix"): a computation guarded against re-entering itself (`ContainerModel`'s event closure form and button form) is
  cut for itself only, where it re-enters with no question asked in between, and is no member of any cycle; what is
  computed above it with it cut is provisional while it is open and never stored; re-entered through a question it runs
  again, nested, so the question is answered as where it is asked first (`OpenQuestions::guard()`).
- **A value is stored unless it is provisional** (2026-11-29, against a consumer's warm run recomputing every cycle's
  readers): a value is the same for every asker in every order, and so stored, when nothing
  was cut beneath it but its own question; the cuts of a completed cycle are a property of the member answering with
  them, which answers with the dependencies of every member, so the frame asking a member is not cut by them
  (`OpenQuestions::lastStorable()`, `absorb()`). Only a value computed while a question it does not own was open, or
  inside a guard with the guard cut, is never stored. A cycle is completed where its first member is answered, the
  others computed as where they are asked first (`OpenQuestions::detached()`).
- **A cycle is completed eagerly** (owner, 2026-11-29: "yes"): when the first member of a forms cycle settles, the
  members still missing an answer are computed at once, detached from the frame that asked, as where each is asked
  first, so the cycle is stored together without waiting for a later question.
- **A value computed inside a re-entry guard with the guard cut stays unstored** (owner, 2026-11-29: "yes"): it is
  asked only while the guard is open and its value depends on that; the answer asking it is stored, and a cold run with
  the forms store gone computes it again. A store keyed by the guard's cut is not built.

## Event handlers receive their object, 2026-11-28

- **A handler receives the object it was registered on** (owner, 2026-11-28): "All the form handlers are in reality
  private (might be protected in more complex cases) and are defined public just so we don't have to wrap them in
  another anonymous function. […] handler attached to $form->onValidate[] will always receive that specific form as
  first argument (same applies to containers and their onValidate). This is common pattern in Nette's callback handler
  and while the argument says 'self', we should really treat them all as '$this'", and "Please check also other on*
  handler from Nette that we use - they are not just in forms". So a handler's parameter at a position the event
  passes its object at is that object, also in the helpers the handler hands it to, at the tier and openness of the
  handler's own reads: its public visibility is no reason to take it as called with anything else. A handler
  registered on several objects joins them; a helper also called from a path that is no handler joins that path's
  object; a parameter written before the call holds what was written. Which position an event passes its object at
  is read from the code firing it — `$this->onFoo(…)` and `Arrays::invoke($this->onFoo, …)` — and, for the events
  nette/forms dispatches by the parameter types, from a table (inventory in
  [component.md](component.md#event-senders)).

- **A builder firing an event follows the event senders** (owner, 2026-11-29, on the coordinator's recommendation): an
  event fired in the trace binds each stored handler's parameter at the position the event passes its object at, by the
  same decision the handler's own answer uses (`EventSenders::handlerPositions()`): `$this->onPick($value, $this)` binds
  the object at position 1 and leaves position 0 the passed value; an event with no agreed sender position binds nothing.
- **Public handlers of non-final classes get the sender path too** (owner, 2026-11-29): public visibility is incidental,
  so the component tree binds them as well, under the other conditions (every append in the class on one path, the
  method named nowhere else, the parameter never written). A subclass appending the same method to another object is
  not read: unsupported, documented in the user guide.

## Template properties, 2026-11-29

- **Governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13)**: a typed template class is an interface Latte stops at; what the renderer set of an
  open project leaves out is listed in [lsp-violations.md](lsp-violations.md) (Latte).
- **A template property is initialised when every render of a template object of its class assigns it** (the owner's
  "feel free to go with tracing which ones are initialized in which paths"). The renders are the render contexts of
  every renderer that may create an object of the class or a subclass (its template class at any channel, a
  template it creates at a site, the configured factory default, Nette's `<Name>Template` naming convention); the
  answer is the same for the class declaring the property, so an inherited property is judged over the renderers of
  every subclass.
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
- **A control attached in the same body before its standalone `render()` counts as attached** (coordinator's default,
  OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): `$c = new X; $presenter->addComponent($c, 'x');
  $c->render();` — an `addComponent()` of a value of the control is a creation by the receiver (a presenter or an
  attached control, as for a component factory; a receiver of unknown class is no claim), and a `render*()` of the same
  variable in the same method or function where it holds the attached object on every path is no render outside a
  presenter (`FileUses` kind `attach`, `AttachmentFlow`).
- **After a reassignment the render is the render of the newly assigned value** (OWNER-CONFIRMED 2026-12-12: "It is
  certainly not assigned", of `$control = new ArticleControl(); $this->addComponent($control, 'article'); $control =
  new ArticleControl(); $control->render();`, replacing the default of 2026-12-11 that made it a possible outside
  render): the ruling is about that render. The render of a `new` object no path attached before it (and whose class does
  not hand `$this` on) is certainly a render without `$presenter`, and is reported at the render:
  `templatePropertyUninitialized`, "Template property X::$presenter is not assigned in this render of X: the object
  rendered here is not attached to a presenter.", the site in the tip, when every render path of the control misses the
  property without the factory's `$presenter`. The object the earlier attach attached stays attached, and a presenter's
  template may render it by name with `$presenter`, so the attach still counts as an attached object of the class (fix of
  2026-12-12, replacing the literal reading that counted it for nothing). The claim for the class, "is not assigned on
  any render path of X" at the control, holds only where no object of the control is attached anywhere: every render
  outside a presenter is such a render, no first-party code attaches or hands on an object of it, and the container gives
  none (`TemplatePropertyJudge::registered()`: the compiled container's code does not name the class, as a service, a
  generated factory or an object a `setup:` creates and attaches would; no service of a subclass, a supertype or of no
  class, no service whose `create()`/`get()` returns one, as a generated factory or accessor whose setup may attach it; without
  `latte.templateFactoryContainerLoader` any may, the class-wide claim is then possible). Elsewhere the class keeps the
  possible finding at the control, naming an outside site. The rows (`TemplatePropertiesReassignmentSpawnTest`, one
  control each, a container registering the Registered, Factory and SetupAttached rows' services; before = v1.x of 2026-12-11):

  | case | before | class (at the control) | the render (at the site) |
  | --- | --- | --- | --- |
  | `$c = new X; $c->render();`, never attached | possibly | **certain** | — (the class claim) |
  | `(new X)->render();` | possibly | **certain** | — |
  | `foreach { $c = new X; $c->render(); }` | possibly | **certain** | — |
  | attach, `$c = new X;`, render (the ruling's case) | possibly | possibly | **certain** |
  | attach, `if/else` both `$c = new X;`, render | possibly | possibly | **certain** |
  | `$c = new X; $c->render(); attach;` (attached later) | possibly | possibly | **certain** |
  | `(new X)->render();`, X a registered service | possibly | possibly | **certain** |
  | `(new X)->render();`, a generated factory of X registered | possibly | possibly | **certain** |
  | `(new X)->render();`, a service's setup attaching `new X` | possibly | possibly | **certain** |
  | `$this->factory->create()->render();` (a generated factory's object) | possibly | possibly | — |
  | attach, `if` alone `$c = new X;` (some path keeps the attached object), render | possibly | possibly | — |
  | attach, `$c = $this->make();` (a call result), render | possibly | possibly | — |
  | attach, `$c = $param;` (may already be attached), render | possibly | possibly | — |
  | attach, `$c = new X;`, attach on every path (`if/else`), render | none (attached) | none (attached) | — |
  | attach, `$c = new X;`, attach on some paths only, render | none (wrong) | possibly | — |
  | `$c = new X; if (…) attach;` render | none (wrong) | possibly | — |
  | attach, `$r = &$c; $r = new X;` (a by-reference write), render | none (wrong) | possibly | — |
  | attach, `foreach { $c = new X; }` (a loop), render | possibly | possibly | — |
  | `$c = new X; $f = fn …use ($c) { $c->render(); }; attach; $f();` (closure defined before the attach) | possibly | possibly | — |
  | attach, closure defined after the attach and rendering the capture | none (attached) | none (attached) | — |
  | `new X($presenter)` whose constructor attaches `$this` | possibly | possibly (the class hands `$this` on) | — |

  The class claim needs every outside render of the control to be a fresh render (one other render, a component factory,
  any attach, the object handed to other code, `X::class`, a static call or a container that may give one keep it
  possible); the render's claim needs only the render itself to be fresh, since a `new` object in the body is never the
  container's.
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
  a construct of the user's code it could name as not analysable (see follow-ups.md, Latte). Refined on 2026-11-30: the
  constructs the judge cannot follow get a note of their own at their site (`templatePropertiesNotFollowed`, below).
- **One finding replaces PHPStan's**: a property the library reports is also initialised for PHPStan
  (`TemplatePropertiesExtension`), so the user sees the precise finding only.
- **Certain means no render path of that renderer assigns it** and no first-party file outside the render paths may write
  the property onto the template (below); otherwise possibly.
- **The answers are computed once per configuration of files**, in the discovery build from the stored render facts,
  keyed by the facts' hashes, every analysed file's token digest and the factory default and wiring; a warm or cold
  run with the store kept computes nothing (`WarmRunCostSpawnTest`, kind `template properties`).

## Owner's rulings of 2026-11-29: template rows and local shapes

- **Form macros in replicator rows and the literal parts of dynamic names are checked** (owner, 2026-11-29: "Add the
  check. We want these checks in general for errors that we can prove"). A form macro name is split on `-` as
  `getComponent()` does; literal segments are checked against the shape as before, a non-constant segment directly
  under a replicator is a row (the replicator row rule of 2026-11-27), any other non-constant segment stays
  unresolved. A segment is non-constant when the compiled template's type of its value is an int or a string with
  no constant value (`FormMacroNameCollector`), the same set `$replicator[$key]` reads a row by in PHP ("A row is
  read by any non-constant name"); an object (a component handed in), a constant string (it may name an own child)
  and a value of unknown type are not. A literal segment under a replicator names its own child first and a row
  where `ShapePath::isCertainRowSegment()` holds, as `FormReplicatorType::pathType()` reads it.
- **A row is checked for completeness like a container** (applying the ruling above). The README excluded rows
  because the bridge had no hop into them — `ResolvedForm::lookup()` answered a replicator "unresolved" ("out of
  v1"), and the typing path reaches rows through `FormReplicatorType`, which carries no bridge gate — not because a
  row is less provable than a container: Kdyby builds every row with the one row factory, a field the factory adds
  conditionally is a known (maybe) name and never absent, a name the factory cannot enumerate opens the row shape,
  and the PHP side already reports `$form['rows'][$i]['nope']` as certain. The gate is the container one: the row
  shape complete (`ResolvedForm::isComplete()`) and every hop above it complete; a row of an unresolved class is not
  followed, as `FormShapeProjector::replicatorType()` types none. Row adds from outside the factory
  (`$form['rows'][$i]->addText()`) are the dynamic-offset residual R3 every nested container already has.
- **A component handed to a form macro as a value is judged by its type** (applying the ruling above): every forms
  bridge generation takes an object as the component itself, so `{input $row}` on a row container, `{formContainer
  $row['name']}` on a text input and `{label $row['remove'] /}` on a submit button are certain runtime failures
  (`FormMacroValueRule`, the identifiers of the named macros).
- **Latte 3's `rows-$id` gets no finding of its own** (coordinator's default, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): it compiles to
  `'rows' - $id`, which PHPStan's `binaryOp.invalid` already reports on the template line (level 2 and up); a second
  finding on the same line would only add the fix. The name is no name pattern, so the row below it is not checked.
- **A row named by a typo of an own child says it is a row** (coordinator's default, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): `{input rows-addX}` next to the own child `add` is still `containerAsControl` (Kdyby
  creates the row `addX`, so the finding is true), and the message says the name is a row of the replicator and names
  the own child: `Component 'rows.addX' on form 'form' is a row of the replicator 'rows', not a control; the
  replicator's own child 'add' has a similar name (…).` Similar: a Levenshtein distance of at most 2 (case-insensitive)
  and below the own child's length, the nearest first; every linked renderer's form must name the same child, otherwise
  the plain message.
- **Local answers carry the shape** (owner, 2026-11-29: "local answers in general should carry the shape (and further
  modifications of it, for referenced objects that are mutable and not clonned)"). Implemented as: a local's answer is
  the projection of the object identities the local holds at the read (the trace's held sets), not a copy; taken only
  where every identity is rooted in a container the body created (no component of the traced object, no row of a
  replicator — a row's children are its factory's, not the body's); a clone is a new identity (the core's, since orisai/phpstan-trace 0a37355: an add through either object does not
  reach the other), which the trace does not follow.
- **Loaded extensions are no salt input of `ComponentAddIndex`** (owner, 2026-11-28: "ok"): what can change its facts
  (PHP's functions writing by reference) is covered by `PhpstanConfigSalt`'s runtime-only-symbols rule.

## Owner's rulings of 2026-11-30

- **Two shapes of one container class are distinct types** (owner, 2026-11-30: "New behavior is correct"). A
  `FormShapeType` of a class is no supertype of another shape of the same class: `isSuperTypeOf()` answers maybe, as
  for a validated form, so a union of two containers of one class keeps both shapes, a value narrowed from it by
  `instanceof Container` is the union of the containers, each with its shape, and its own `getComponents()` yields the
  children of each ([forms.md](forms.md), "The rule (2026-11-29)"). Before, the first shape absorbed the second and the
  children of one were lost.
- **A typed template class's properties are the template's variables** (owner, 2026-11-30: "Yup, do that please"). For a
  template paired with a typed template class, every declared public property of the class is a variable of the
  template with the property's type, as Latte's `{templateType}` gives it, whether or not the render path assigns it:
  whether it is assigned is the template properties' finding at the renderer, not an "undefined variable" in the
  template. A variable that is neither a property nor assigned stays undefined.
- **The template class is a contract** (governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13): an interface Latte stops at) (owner, 2026-11-30: "Class in TemplateType functions as a boundary, a contract
  that has to be fulfilled, similar to a raw file's phpdoc header or method header. Once it is there, the consumer
  (Latte template for templateType, method body for its header, ...) trusts it. It is up to caller to fulfill the
  contract. Will the calling side report that e.g. $presenter is not set? Whether the template is created through
  factory or not. I believe best place to report is at template->render() call and question is where to report it
  for presenters whose render call is internal (render method if it exists, class if it does not?)"). So:
  - the consumer: a template whose class is known (`{templateType}` or the paired typed template class) has every
    declared public property as a defined variable with its declared type, the template factory's (`$control`,
    `$presenter`, `$user`, `$flashes`, `$baseUrl`, `$basePath`) included; what the factory certainly writes keeps its
    narrower type (the renderer's class for `$control`, the wired user class). A template file without a class
    contract keeps the variable rules it had;
  - the caller: every declared property without a default is assigned before the render, by the render path or by the
    factory where it provably assigns it for that creation (the rulings of 2026-11-29 above); an unfulfilled one is
    reported where the contract is called, with the identifiers and messages as before: at the statement rendering the
    template (`->render()`, `->renderToString()`, `->renderToFile()`, in first-party code of a class), one finding per
    line, template property and kind (renderers sharing a render call, a base class's `render()`, get one finding whose
    tip names the others); for a presenter, whose template Nette sends, at the `render<View>()` method of the view the
    failing path renders, else its `action<View>()` method, else the class (a view reached only through `setView()` or
    with only `beforeRender()`/`startup()` code, the tip says no such method handles it); since 2026-11-30 a view reached
    through `setView()` falls back to the entry action's method (`actionEdit()`) before the class (coordinator's
    default, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"), the tip saying the view has no method of its own; a render in a trait, a
    vendor class or a function is reported at the renderer's class with a tip naming the site. A `$presenter` of a
    control rendered outside a presenter is reported at the control's render call, naming the outside site;
  - PHPStan's own `property.uninitialized` stays suppressed exactly where the library answers.
  The caller side for a template created at a site (built 2026-11-30, second round): one the trace sees created —
  `TemplateFactory::createTemplate($control, X::class)` with a constant class, a control's `createTemplate(X::class)`
  on itself, `new X($latte)` — is judged by what that object gets between its creation and each render of it, and an
  unfulfilled property is reported at that render call, the tip naming the creation site. The factory's variables
  count per creation: by the control the factory call passes, as for the own template for the control's
  `createTemplate()`, none for `new`.
- **A template created with `new` gets nothing from the factory** (coordinator's default, approved by the owner
  2026-11-30): its every property must be assigned by the code between `new` and the render.
- **A template handed in as a parameter is not judged** (coordinator's default, approved by the owner 2026-11-30): in
  `send(LooseTemplate $template)` the parameter type is itself a contract the callers answer for, so the class keeps
  PHPStan's `property.uninitialized`. Likewise a site whose class is no constant, or a template stored in a property or
  handed to code the trace does not read before its render, leaves its class to PHPStan; the reason cannot be attached
  to PHPStan's finding (no extension point changes another rule's error), so the cases are listed in the user guide;
  since 2026-11-30 the site gets a note of its own (`templatePropertiesNotFollowed`).
- **A template class is read through PHPStan's reflection** (owner, 2026-11-30: "Agreed", to: a template class PHP
  cannot load during analysis is read through PHPStan's reflection instead of leaving the variables open). The
  `{templateType}` class and the typed template class have the set of variables Latte's runtime gives (every public
  property: static, inherited and trait ones included, no `@property` tag) with PHPStan's (richer) types; an unknown
  class stays `orisai.nette.latte.unknownType` ([latte.md](latte.md#bootstrap-files-and-the-parse-time-templatetype-lookup)).

## Coordinator's defaults of 2026-11-30 (OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations")

- **A replicator whose row factory cannot be resolved has open rows, never missing ones** (applying the replicator row
  rule of 2026-11-27). A row factory held in a property or a parameter, a non-constant callable or a method of an
  interface leaves the rows' children unknown, not the rows: every name is a row (`$form['rows'][0]`,
  `$form['rows']['anything']`, `getContainers()`, `getComponents()`, `foreach`), typed as the open shape of the class
  the replicator's `createContainer()` declares (`FormShapeProjector::rowClassOf()`; Kdyby 2.0 and 3.0:
  `Nette\Forms\Container`, which the overridable `$containerClass`, a `class-string<Nette\Forms\Container>`, must
  extend), with the reason `unresolved_row_factory`; the replicator's own children stay exact. A name read in such a row
  is `possiblyNoSuchComponent` at most and reads as `IComponent`, as on any open shape (2026-11-23), and a method only a
  custom `$containerClass` declares needs an `instanceof`, as PHPStan's own reading of Kdyby's
  `getContainers(): array<Nette\Forms\Container>` does. Before, the replicator degraded to a plain object of its class
  and phpstan/phpstan-nette's `ArrayAccess<string, IComponent>` stub reported `$form['rows'][0]` as
  `offsetAccess.notFound`. The reason carries no site: a reason is part of the persisted shape, and a line in it would
  change the shape with every edit above it.

- **A property of a base template class is judged per concrete template class** (the owner's question of 2026-11-30,
  built as the brief asked). Each first-party template class a renderer creates is judged with the properties its
  first-party ancestors declare, by the renderers creating that class; its findings name it. PHPStan asks about the
  class declaring the property, so the library answers there only when every concrete first-party class extending it is
  answered or nothing may create it: a `UITemplate::$presenter` shared by nine controls' templates is no longer left to
  PHPStan because one control's attachment is not proven, and one template class the analysis cannot follow keeps
  PHPStan's report on the base class. A value typed as an ancestor that a file may create or hand on blocks the classes
  below it.
- **The doubled finding of a certainly missing component is explained, not removed** (coordinator's default, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"). A read
  of a child the analysis decides at the end of the run is typed `IComponent` while the workers analyse, since the
  verdict needs every file's facts; typing it by the traced shape could disagree with the verdict, and an index-time
  answer would make a warm run compute. Where such a read is certain and PHPStan reports a method `IComponent` does not
  declare, an offset or a property on it on the same line, the library's `noSuchComponent` says in its tip that
  PHPStan's error follows from it.
  A read the rule decides certain at the read is typed as PHPStan's error type instead, from the rule's own verdict
  (`FormReadJudge`, one decision for the finding and the type), so nothing is doubled there; an error type never stands
  where no certain finding does (coordinator's default of 2026-11-30, second round; OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations").
- **A read decided only at the end of the run keeps PHPStan's follow-up beside the library's finding** (owner,
  2026-12-04: agree, accepting the follow-up as is). A read pended to the end of the run (a handler's or a helper's,
  where another class adds to a component of the same name) keeps the component model's type while the workers
  analyse, so PHPStan's follow-up (`method.notFound` on `IComponent`) stands beside the certain `noSuchComponent`,
  whose tip says it follows (`WarmRunCostSpawnTest`'s `HelperFormControl`).
- **A template object the analysis cannot follow gets a note of its own at the site** (applying "silence keeps a
  visible reason"; the coordinator's default for its wording and identifier; OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"). Where a template class keeps PHPStan's
  `property.uninitialized` because of a construct of the user's code, `orisai.nette.latte.templatePropertiesNotFollowed`
  stands at that construct, once per site, ignorable like any identifier: a `createTemplate()` whose class is no
  constant, a template object stored in a property or passed to code the trace does not read (at the method doing
  it), a presenter's per-action template classes (at the class). The message says what is not checked, the tip what
  would make it followable. A template handed in as a typed parameter gets none (the parameter type is the contract),
  nor a dynamic template class (`pairingOpaque` already) or factory state.
- **A cloned form is not modelled as a copy of its children** (the owner's cloning requirement of 2026-11-30 and the
  coordinator's default "yes, model the copied children", revised on reading the vendor): `Nette\Forms\Container::__clone()`
  throws `NotImplementedException` on nette/forms 3.1, 3.2 and 3.3, so a clone of a form, a container, a replicator or
  a control holding one never yields a copy; the trace leaves the copy open and the original untouched (the core's
  clone), every answer after the clone being vacuous. A control's clone is a detached control of the same class.
  OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"; its last sentence (whether to report such a clone) is superseded on 2026-12-04 by
  [Cloning a form is reported](#cloning-a-form-is-reported-2026-12-04).
- **Selecting children by class creates no control** (coordinator's default, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): `X::class` as an argument of
  `getComponents()`, `lookup()`, `lookupPath()`, `monitor()` or `unmonitor()` is no creation of `X` in the attachment
  of a control's `$presenter` (the consumer's `getComponents(false, WidgetControl::class)` in a presenter's
  `canonicalize()`).

- **An add proves a later read only while the variable still holds the form it was made on** (coordinator's
  defaults, OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations", applying the owner-approved general-semantics design of 2026-11-30: the unsound answers are fixed in their
  own step; `ReadPoint` asks the tracing core's variable effects, variable-effects-inventory.md). Each a class of its
  own:
  - a variable bound by reference anywhere in the body (`use (&$form)`, `$alias = &$form`, `global`, `static`, a
    by-reference parameter or `foreach`) may be changed by any call: no add on it proves a later read;
  - a `foreach` key or value, a destructuring, `catch`, `++`/`--`, a reference rebinding, `include`, `eval` and
    `extract()` (every variable) between the add and the read change the variable;
  - a write in the body of a closure the read is not in changes no outer variable (captured by reference, the first
    rule applies);
  - a store into a property (`$form->action = …`) modifies the form and writes no variable: an alias of a read on it
    and the holder of a container stay valid;
  - `unset($other)` changes `$other` only; `unset()` of an offset or a property and `removeComponent()` stay removals
    of a child (domain events) that end every proof between.
  - a variable passed by reference to a call that may write it (2026-12-05, the read point's scope tier): the tracing
    core's whole-body pass of the method or function holding the read (`Effects\ScopedBodies`) resolves each call's
    parameters, so `fill($form)` taking `Form &$form` ends the proof and `keep($form)` by value or `preg_match(…,
    $matches)` do not; a trait's method (its facts join the using classes in the order they were walked), a file's top
    level and an anonymous class's method have no scope tier there and any variable argument may write.
    OWNER-CONFIRMED 2026-12-06: a by-reference parameter without `@param-out` ends the add's proof (kept sound);
    `@param-out` (the write's type) or a callee the trace follows restores what is known after it.

## Cloning a form is reported, 2026-12-04

- **A clone of a form or a container is reported** (owner, 2026-12-04: "I generally agree with everything including
  your recommendations", to the recommendation in follow-ups.md). `Nette\Forms\Container::__clone()` throws
  `Nette\NotImplementedException` on every supported line (`FormCloneVendorTest`), so `clone $form`, `clone
  $form['container']`, a clone of a Kdyby replicator and PHP 8.5's `clone($form, [...])` are
  `orisai.nette.forms.cloneNotSupported` where every class the cloned value may be resolves `__clone()` to that method
  (every first-party or vendor override on the way calls `parent::__clone()`; its body is read), and
  `orisai.nette.forms.possiblyCloneNotSupported` where only some may (a union, a component interface that may be a
  form, a body that cannot be read). A component-model container clones its attached children: a control is
  possibly reported where a `createComponent<Name>()` of its class may return a form container; certainty for a
  control needs the trace to prove a form child attached at the clone (follow-ups.md). Not reported where an override
  on the way does not call its parent's, nor inside a `try` of the same body whose `catch` takes the exception or a
  supertype (a closure created in a `try` runs later, outside it).

## Cloning, coordinator's defaults of 2026-12-04 (owner to confirm)

- **A control of a form is cloned detached and never reported.** `$c = $form['name']; clone $c;` with the control
  proven attached to a form completes on every supported line: nette/component-model's `Component::__clone()` (3.0 and
  3.2: `$this->parent = $this->parent->_isCloning()`, null outside a container's clone, then `refreshMonitors(0)`; 4.0:
  `detachMonitors(0)` and `changeParent(null)`) detaches the copy and throws nothing, the original staying attached
  (`FormCloneVendorTest::testAControlAttachedToAFormIsClonedDetached`, every control an `add…()` of nette/forms
  creates, on a form and in a container). Only what vendor code proves throws is reported: a form, a container or a
  replicator certainly, a value that may be one possibly; a forms control is neither, not even possibly
  (`InferenceFormCloneRuleTest::testAControlOfAFormIsClonedDetachedAndNotReported`; the rule did not report it before
  either). A component-model container (a `Control`) whose factories may attach a form stays possibly reported, as
  its clone clones the children attached at that moment (unchanged).
- **A clone of a property or a child ends the trace's path where the path holds the form.** `clone $this->prototype`,
  `clone $form['c']` and `clone $this->prototype['c']` end the forms trace's path as a clone of a local does, when every
  object the path holds there is a forms container the trace created whose class keeps `Container::__clone()`
  (`FormsTraceHooks::throwsAt()` reading `Values::of()`, no call evaluated again). The facts' side
  (`Assumptions::withCall()`) is not stated: the read point reads no flow it would change (follow-ups.md).
- **A catch outside a method is respected too** (applying [Cloning a form is reported](#cloning-a-form-is-reported-2026-12-04)
  to every body): a `try` whose catch takes `NotImplementedException` silences the finding in a function, a closure and
  a file's top level as in a method (it held in methods only, `FormCloneCaughtOutsideMethods`); an arrow function or a
  closure created in the `try` still runs outside it. PHPStan's own `catch.neverThrown` on such a catch stays (no
  public extension point, follow-ups.md).

## Unpacked and keyed include arguments, coordinator's defaults of 2026-12-05 (OWNER-CONFIRMED 2026-12-06)

Direction owner-approved 2026-12-05: "expand what the type proves, downgrade only what it doesn't". The three rulings
below OWNER-CONFIRMED 2026-12-06 ("ok": an open set reports "possibly", proven is certain, Latte's order decides), with
the extension that follows them.

- **An argument set the types do not prove is open, and an open set reports "possibly".** A spread or a key whose type
  proves no names leaves a declared variable no item writes `orisai.nette.latte.includePossiblyMissingVariable`, never
  silent, by "Unknown is reported, not silenced" (2026-11-15); the target's other undefined variables become
  `possiblyUndefinedVariable`, as for a renderer assigning names the trace cannot read.
- **What the type proves is certain** ("What the trace proves is certain", 2026-11-18): the keys of a sealed array
  shape, those every member of a union of shapes has, and a key whose type is one constant string are provided like
  written arguments, type-checked like them (`includeTypeMismatch`); an optional key or one only some members have is
  possibly provided.
- **Latte's order decides**: the arguments are one PHP array, so a later item overrides an earlier one; an opening item
  leaves the names before it provided with an unknown type.
- **A literal spread or a computed key is proven from its type at the include** (owner, 2026-12-06): the type is the
  includer context's of a lone variable, and of an expression reading nothing but literals and the context's variables
  the type PHP evaluates it to (an array literal with constant string keys a sealed shape, a string literal that
  string, an assignment its value, a ternary the union of its results), so `...['a' => 1]` provides `a` certainly and
  `($k = 'a') => 1` names `a`; an expression proving nothing (a call, a constant, a property) still opens the set
  ("possibly"). Pinned at runtime on Latte 2.11, 3.0 and 3.1 by `UnpackedArgumentsParityTest`.
- **Below PHP 8.1 the unpacked string keys keep counting as provided** (OWNER-CONFIRMED 2026-12-06): PHP before 8.1
  throws on unpacking an array with string keys, and PHPStan's own `arrayUnpacking.stringOffset` reports it on the
  compiled array; the include contract does not duplicate that, it takes the keys as provided on every PHP version.

## A called include argument, coordinator's defaults of 2026-12-11 (owner to confirm)

- **A method call proves what its declared return proves**, applying "A literal spread or a computed key is proven from
  its type at the include" (2026-12-06): `...$c->args()` of a variable typed as one class and `...Helpers::args()`
  provide the keys of the declared sealed shape certainly, its optional keys possibly; a general array, a return
  depending on the arguments (a template, a conditional type) or a receiver that is not one class opens the set
  ("possibly", as ruled). The call is not re-evaluated and its effects are not modelled: only the return is typed.
- **Function calls stay open** (`array_merge()` declares a general array; its precise return is PHPStan's dynamic
  extension, which needs the scope at the site). Superseded on 2026-12-11 (coordinator's default, owner to confirm):
  a PHP function call, or an array union, on literals and the context's variables is typed as PHPStan types it in a
  scope holding the context's variables, so its dynamic return type extensions answer (`array_merge($a, $b)` of two
  sealed shapes provides their keys certainly, an optional key possibly, a general array opens the set, "possibly" as
  ruled); a project function (a dependency the edge does not track) and a function reading the calling scope
  (`compact()`) stay open (project functions in spreads: OWNER-CONFIRMED 2026-12-12, "Let's keep it open").

## The block of another file, coordinator's defaults of 2026-12-11 (owner to confirm)

- **`{include block from 'file'}` is an include of the file** (applying "What the trace proves is certain" and the
  2026-12-11 rulings on templates outside the analysed paths): Latte 2.11, 3.0 and 3.1 compile it to
  `createTemplate(file, args + $this->params, "include")->renderToContentType(…, block)`, so the file is an edge with a
  file include's context (reached, analysed in it, its header read outside the paths, `unknownInclude` when absent,
  not a `.latte` file or excluded), its declarations are the edge's contract, and the block's parameters are checked
  as a local block call's (identifiers reused: the meaning matches).
- **The block is looked up in the file, certainly**: a new template of the file has its own blocks and those its
  imports and layouts give it, never the includer's, its extenders' or the analysed graph's, so a block none of them
  declares is `unknownBlock` whether the includer or the file is reached or not; only a dynamic `{import}`/`{layout}`
  in that chain makes it `possiblyUnknownBlock`. A dynamic block name or file is `dynamicInclude`.
- **The file's main body is analysed in the edge's context** (OWNER-CONFIRMED 2026-12-12: "It sounds correct"), as for
  `{import}`, though the runtime renders the block only (a model of a block-only edge would keep the main body out); an
  edge back to the includer is an include cycle.

## A clone of a control is certain where attachment is provable, 2026-12-04

- **A control's clone is possible unless the attachment of a form at the clone is provable** (owner, 2026-12-04: "Keep
  it as possible unless attachment is provable - monitor, isAttached, etc"). A component-model container's
  `__clone()` clones the children attached at that moment and nette/forms' `Container::__clone()` throws, so a control
  throws only while a forms container is attached to it (`FormCloneVendorTest::testAControlThrowsOnlyWhileAFormIsAttachedToIt`:
  completes before the factory ran and after a removal; throws after `$c['form']`, `getComponent('form')`,
  `$c['x'] = new Form`, `addComponent()`, and with the form under a child). `orisai.nette.forms.cloneNotSupported` where
  the component trace of the method proves it on every path reaching the clone: a child added, assigned or created
  through its factory before it, on the same object, every object it may be a forms container the trace created with
  nette's `__clone()`; the clone the whole expression, the assigned or the returned value of its statement; the tip
  names the attached classes ("… and Nette\Application\UI\Form is attached to it here on every path."). Everything
  else stays `possiblyCloneNotSupported`: a form attached on some paths or removed again, a parameter, inside a closure
  (a `monitor()` callback other than the 2026-12-05 proof), a guard such as `getParent() === $this` or `lookup(…, false)`, the
  life cycle (follow-ups.md).

## Clone proofs, coordinator's defaults of 2026-12-05 (owner to confirm)

- **The component trace ends the path at a proven clone of a control** (the open question of 2026-12-04, answered
  as the forms trace answers it): `AttachmentTraceHooks::throwsAt()` returns `Nette\NotImplementedException` on a path
  where the clone is proven there (every object it copies holds a forms container the trace created) and every object
  it copies is of a class keeping the component model's `Container::__clone()` itself (an override calling its
  parent's, which the rule reads and reports certainly, does not end the path). Statements after it have no traced
  attachment or existence answer, as after a clone of a form
  (`UnattachedParentAccessTracingRuleTest::testAProvenCloneOfAControlEndsThePath`: `getPresenter()` after the clone is
  not reported, on the path where the form is fetched on some paths only it is).
- **A form under children is a proof** (the owner's ruling of 2026-12-04 applied to a deeper attachment):
  `$this['grid']['form']; clone $this;` is certain where every child between holds, for certain on every path, only
  objects the trace created whose classes reach the component model's `Container::__clone()` (each override on the way
  calls its parent's; the rule reads the bodies as for the cloned class), each holding in turn a form or such a child.
  A child whose `__clone()` does not call its parent's keeps its children uncloned, the form among them
  (`FormCloneVendorTest::testAFormUnderAChildIsClonedThroughChildrenKeepingTheDeepClone`, nette/component-model 3.0,
  3.2 and 4.0), so its form proves nothing. The trace asks this of a control whose factories attach no form too, which
  the rule reported nothing for before (`FormCloneUnderChild`).
- **A guard reading the child proves through the factory; a guard on a form's parent or ancestor stays possible.**
  Nette offers no `isAttached()`; the guards are, by what each proves at a clone of `$c`
  (`FormCloneVendorTest::testWhatEachGuardProves`, nette/component-model 3.0, 3.2 and 4.0):
  - `isset($c['form'])` (`offsetExists()`) and `$c->getComponent('form', false)` run `getComponent()`, which runs the
    factory and attaches what it returns whatever the guard's outcome; a factory returning nothing makes
    `createComponent()` throw `UnexpectedValueException` from both. So the component tree's creation proves the clone
    after either, inside the guard or not (`FormCloneGuarded`, a factory that may return null): no condition is read;
  - `$form->getParent() === $c` proves `$form` a direct child of `$c`, whose clone copies it: built on the core's
    branch-outcome hook since 2026-12-11 (below, "The outcome a branch is entered on");
  - `$form->lookup(X::class, false) === $c` / `lookupPath()` prove `$c` an ancestor, whose clone reaches the form
    only through children keeping the deep clone, which nothing names: no proof;
  - `hasPresenter()`, `getPresenterIfExists() !== null`, `isAnchored()` of an application form prove it under a
    presenter, and `getComponents()`/`getComponentTree()` children of classes not named: no proof for `$c`;
  - a presence guard of a name added on some paths (`if (isset($c['added']))` after a conditional add, no factory):
    proven on a container the trace created since 2026-12-11; on `$this` it stays possible (below).
- **A constructor attaching a form proves the clone of an object the body creates.** For `$this` and a typed
  parameter or property, the owner's ruling of 2026-12-06 below (the narrow proof for a final class) replaces what
  this bullet says of them. `$c = new X(); clone $c;` where `X`'s constructor adds, assigns or fetches a form,
  and `new UiForm($this, 'name'); clone $this;` (nette/application's form attaches itself to the parent it is given on
  every line), are certain: the component trace follows the constructor of the `new` it creates
  (`FormCloneVendorTest::testAConstructorAttachingAFormProvesTheCloneOfTheObjectItCreated`, `FormCloneConstructed`;
  the rule asks the trace for a control whose factories attach no form too, so such a clone was not reported before).
  `clone $this` in a class whose constructor attaches the form, and a parameter or property typed as such a class (the
  fifth proof), are not built: the class proves the form attached at the clone only where no code running in the
  constructor before the add clones (the vendor test: that clone completes), every subclass's constructor calls its
  parent's (a class not final), and nothing removes the child later (`removeComponent()`, `unset($c['form'])`, in the
  class or in any code holding an instance) — a whole-program fact no index keeps (the add indexes record adds, not
  removals). The existence domain's constructor children (`TracedComponentChildren`, a child present after the
  constructor, `LATER` open) answer a read, where a false "present" only silences a finding; here it would make one.
- **A `monitor()` callback of a forms container proves the clone of the ancestor it receives only where that ancestor
  is the form's parent** (coordinator's ruling of 2026-12-05 replacing the default recorded first, owner to confirm: a
  certain finding is one the analysis proves, and an unknown chain of objects between the ancestor and the form is not
  the named class of a typed value). The attached handler runs with the monitoring component attached under the
  ancestor it is handed, registered before the attach (run from it) or after (run by `monitor()` at once), on
  nette/component-model 3.0, 3.2 and 4.0; a child between whose `__clone()` does not call its parent's keeps the form
  uncloned, so `Presenter -> Grid (__clone() not calling its parent's) -> Form` with `$form->monitor(Presenter::class,
  fn (Presenter $p) => clone $p)` completes
  (`FormCloneVendorTest::testAMonitorCallbackOfAFormReceivesAnAncestorItIsAttachedUnder`). Certain
  (`cloneNotSupported`, tip "… and Nette\Application\UI\Form monitoring it is attached to it when the callback
  runs.") where `monitor()` is called on a child of `$this` read by one literal name (`$this['form']`,
  `$this->getComponent('form')`) for a class `$this` is of (`self::class`, a parent class): the closest ancestor of
  that class is `$this`, the form's parent, whose clone copies the form directly. Elsewhere the same callback is
  `possiblyCloneNotSupported` with the tip "… monitoring it is attached under it when the callback runs, through
  children not known to clone theirs." (a form parameter or a captured form, a form under a child, another monitored
  class). The other conditions stay: the clone is the handler's first parameter (the arrow function's whole expression,
  or in a closure the whole operation of its statement with no write of the parameter and no call before it:
  `ControlFlow::reachingWrites()`/`ranBefore()`), the closure is the attached handler of the `monitor()` call
  (`Selection::callTaking()`), the receiver typed in the callback's scope is a forms container keeping nette/forms'
  `__clone()` (`FormCloneMonitored`). Not proven by the trace's tree between the ancestor and the form (the tree does
  not follow the callback). The deprecated `attached()` method is no proof: nette/component-model 4 declares and calls
  none, and on 3.x it is a protected method the class may call itself.
- **A clone inside another expression stays possible** (`[clone $this]`, `$this->keep(clone $this)`): the trace
  answers for the state before the statement, and the proof would need that nothing the statement evaluates before the
  clone detaches the form; the core gives no order of a statement's operations but a walk of its expression, so the
  restriction to the whole expression, an assigned value or a returned value stays.

## The clone of a value of a final class, owner's ruling of 2026-12-06: the narrow proof for now

- **A clone of a value typed as a final class whose constructor attaches a form is certain, assuming no code outside
  the class removes the form** (owner, 2026-12-06: the narrow version "for now", the full version later; it replaces
  "`$this` and a typed parameter stay possible" of the 2026-12-05 defaults). `final class Holding extends Control {
  function __construct() { $this['form'] = new Form(); } function copy() { return clone $this; } }` and `function
  f(Holding $h) { clone $h; }` (a property typed so the same) are `cloneNotSupported`, tip "… and
  Nette\Application\UI\Form is attached on every path by the constructor of the final Holding, whose own code removes
  no child; assumes no code outside the class removes it." Every class the value may be must qualify
  (`Component\Tree\ClonedChildren::formsConstructed()`):
  - **final by keyword** (an `@final` tag prevents no subclass): the constructor ran as written, no subclass
    constructor skipped it (`FormCloneVendorTest::testTheConstructorOfAFinalClassProvesTheCloneOfEveryObjectOfIt`: a
    subclass of a class that is not final skipping the parent's constructor holds no form, its clone completes);
  - **its construction attaches the form on every path**: the component trace runs `new Holding()` as a script of its
    own followed by a clone (`AttachmentTracer::construction()`), the same proof as a clone of an object a body creates
    (parent constructors on every path count as the trace decides; a constructor argument is unknown, so a form handed
    in proves nothing);
  - **the construction neither runs the clone nor lets the object escape**: a clone the construction reaches
    (`clone $this` in a method the constructor calls before the add, directly or transitively, completes — the vendor
    test) is not proven, wherever in the construction it is reached (after the add too, which is sound and simpler);
    an object handed to code the trace does not read (an interface call, an opaque call) or stored where such code may
    reach it escapes, and that code may run any clone of it, so nothing of the class is proven;
  - **no code of the class's hierarchy detaches a child or may detach one**: every method of the class, inherited or
    from a trait (property hooks: any hook keeps it possible), is read; `removeComponent()`, `offsetUnset()`,
    `setParent()` on any receiver, an `unset()` of any element (`unset($this['form'])`, a local array alike: the reader
    has no types), a call by a dynamic name, `call_user_func()`, a function called by a value, or a string naming a
    detaching method keep it possible — every removal does, of whatever name, as the construction's answer carries the
    attached classes, not their names. The component model's own methods (the removal API itself) and
    nette/application's are not read: none detaches a child unless called to (nette/component-model 3.0 to 4.0,
    nette/application 3.1 to 3.3). Replacing the form by `$this['form'] = …` needs a removal first (`addComponent()`
    throws on a taken name), so no assignment is looked for. An unreadable method keeps it possible;
  - **the children between keep the deep clone and remove nothing**: each class between the value and a form under
    children reaches the component model's `__clone()` (the rule reads the overrides, as for the trace's proofs) and its
    hierarchy is read for removals as the class's.
- **Assumed, not checked (the narrow version):** no code outside the class removes the form or a child between
  (`$h->removeComponent($h['form'])`; pinned as the accepted gap: after it the clone completes), and objects of the class
  are created by `new` (`ReflectionClass::newInstanceWithoutConstructor()` skips the constructor). The full version needs
  a project-wide index of removals by receiver type (follow-ups.md, [closed-project-audit.md](closed-project-audit.md)).
  Replaced for the analysed files by the full proof below (the removal collector, 2026-12-06).
- **The proof's facts are read again, not stored**: the construction trace is memoised per class for one analysis; the
  clone's file declares the files the construction trace read and the files of the class's hierarchy and of the
  children between as value dependencies (`ComponentTreeValueExtension`), so an edit of an ancestor adding a removal or of
  the class dropping `final` re-analyses the clone (`TypedCloneInvalidationTest`); a warm run computes nothing
  (`WarmRunCostSpawnTest`, `CloneTypedControl`).

## The full typed-clone proof: a collector of removals, 2026-12-06

Owner, 2026-12-06: "Let's prefer standard solution, collector". The narrow proof's assumption that no code outside the
final class removes the form is replaced by what PHPStan's types say about every removal in the analysed files. The
points are the coordinator's defaults of 2026-12-06 unless marked owner-confirmed.

- **The clone of a value of a final class is judged at the end of the run, in a collected-data rule.** A collector's
  data reaches only a rule on `CollectedDataNode`, and such a rule cannot withdraw another rule's error, so the per-node
  rule cannot keep reporting and be downgraded later. `FormCloneRule` therefore reports nothing for this proof: where
  its constructed answer holds (and no `try` catches the exception) it emits the clone site (`PendingTypedCloneCollector`,
  not registered, as the other pending collectors) with everything the message needs: the line, the cloned type as the
  message names it, the forms' and the cloned classes, and the classes holding the form and held on the way described
  for the judgement. `TypedCloneJudgementRule` reports it once, at the clone's file and line, with the same identifiers
  and message as before: `cloneNotSupported` where no collected removal may concern it, `possiblyCloneNotSupported`
  naming the first removal that may (`file:line`, and how many more). PHPStan applies inline `@phpstan-ignore` and the
  baseline to collected-data errors by their file and line as to any other
  (`AnalyserResultFinalizer`); the judgement reads only collected data (no reflection, no store), so PHPStan may reuse
  its errors (`featureToggles.reuseCollectedDataRuleErrors`) and needs no `RerunValueExtension`. The other clone proofs
  (the trace, `monitor()`) stay per-node findings.
- **What is collected** (`Component\Tree\ComponentRemovalCollector`, every analysed file, the classes PHPStan's types
  allow for each object, `Component\Tree\ComponentRemovals`): `removeComponent()` (receiver and removed child),
  `offsetUnset()` and `unset($x[…])` on a value that may be an object (receiver; any name), `setParent()` whose parent
  may be null (the receiver detaches itself), a static or `parent::` call of one of them (the receiver is `$this`), a
  method called by a name that is not a known constant (the receiver; any of them), an array callable `[$object, $name]`
  whose name is not known or names one of them, and a string literal naming one among the items of an array, or
  written into an element of one, with something that may be an object (that object; see the receivers below). Calls
  of callable values (`$f()`, `call_user_func($f)`) are not removals themselves:
  a callable reaching a detaching method is created as one of the collected forms (a first-class callable
  `$c->removeComponent(...)` is a method call, a closure's body is analysed where it is written). In a trait the site is
  the trait's file.
- **Which receivers count: the rulings on explicit and implicit `mixed`** (OWNER-CONFIRMED 2026-12-06: "We already
  have rulling for implicit and explicit mixed. Implicit is followed, explicit is almost certainly data and is not
  followed. If we see the call with something that is proved to be a component, it is also followed. Your middle option
  with comparing names is an assumption based on a convention that is not enforced, we won't do that."). The receiver
  of a removal, and the child `removeComponent()` removes, are judged by the rules the adds follow
  ([outside adds](#outside-adds), [refined](#outside-adds-refined), component.md "Untyped values outside components"),
  through the same code:
  - a type declared `mixed` — natively, `@param`, `@return`, `@var`, a vendor's `mixed` getter — is data
    (`ComponentAdds::isData()`): the removal is not counted, as a type that cannot be an object (an array, a scalar,
    `array|null`) is not;
  - a type allowing an object counts by its object part: `object`, `IContainer`, `ArrayAccess`, `array|IContainer`
    count where that part may be the class; an `iterable`'s object part is a `Traversable`; a template type counts as
    before;
  - an untyped value (`mixed` with no declaration) counts only in component context: an expression read from a
    component (a call, a property or an element of a receiver typed as an `IComponent`, `TypedAddSites::describe()`),
    and a variable by the origins the adds' extractor follows (`ComponentAddExtractor::receivers()`, judged by
    `ComponentAdds::untypedMayBeContainer()`, the adds' own `typeOfOne()`): an untyped parameter counts where its
    method shows component evidence, a value the syntax cannot follow where its class is a component; an untyped
    `$this->items` counts only where its writes show a component (owner's ruling of 2026-12-06,
    [below](#untyped-properties-owners-ruling-of-2026-12-06); before it, one of a control counted);
  - where nothing shows a component, an untyped parameter of a method or a function (also captured by value into a
    closure) is what the calls proved to give it a component give it ("followed"): `ComponentArgumentCollector` keeps
    every argument of an analysed call typed as an `IComponent` by the method or function the call resolves to (a
    supertype's method matches an override in the class holding the removal) and its position, and the end of the run
    makes the removal one on that component's classes, the tip naming both sites ("the code at `Helper.php:10` (an
    untyped parameter given a component at `Caller.php:12`) may remove it"). One hop only: an untyped parameter passed
    on untyped is not followed further, and a closure's own parameter (its callers are not known) is not followed;
  - the adds follow the same call sites (OWNER-CONFIRMED 2026-12-06, implemented the same day, [below](#adds-follow-call-sites-into-an-untyped-parameter-owners-ruling-of-2026-12-06)):
    "implicit is followed, explicit is almost certainly data and is not followed; a call with something proved to be a
    component is followed too". The trade-off for both: an untyped parameter fed a component through a value of no
    component type (an untyped variable, a framework callback such as `onSuccess[]`, reflection) is not seen and the
    finding may stay certain — type the parameter.
  The names a removal spells are not compared (owner, above): `unset($h['other'])` keeps a proof for `form` possible.
- **A string naming a detaching method** (coordinator's default of 2026-12-06, OWNER-CONFIRMED 2026-12-06: "That's
  correct"): a bare string has no
  receiver and calls nothing; every call it may name a method in has one and is judged there — `$x->$name()` (a
  method called by a name not known) and `[$x, $name]` (the array callable) — and a static callable string
  (`'X::removeComponent'`) cannot call these instance methods. It is counted only as an item of an array, or the value
  written into an element of one, that also holds something that may be an object (`$cb = [$h]; $cb[] =
  'removeComponent';`), on that object by the receiver rules above; a string in data, a translation, an array key, a
  return value or an argument is data.
- **What a removal concerns.** A described class is its name, its ancestors and interfaces and whether it is final or
  an interface; two classes may share an object where one extends or implements the other, or neither is final and
  one is an interface. A receiver of a class not known, `object`, an untyped value in component context or a type
  allowing an object of a class it does not name may be anything. A removal concerns the clone where its receiver may hold the form (may be the cloned
  class or a child between: `removeComponent()` of a child that may be the form or a child between, an unset or
  `offsetUnset()` of any name), may be the form or a child between (`setParent()`), or may be any of them (a name not
  known). So a receiver typed as a supertype (`Control`, `IContainer`, `ArrayAccess`, `object`) counts unless
  the removed child is provably not the form or a child between (`removeComponent($button)` of a `Button`); a
  receiver of another final class, of a class sharing no object with the cloned class (a form), an array, or a
  `setParent()` given a parent does not. Names are not compared: the construction's answer carries the attached
  classes, not their names (follow-ups.md).
- **Vendor pins** (`FormCloneVendorTest::testEveryKeptRemovalChangesTheCloneOfAFormAttachedByAConstructor`, every
  component-model line in CI): `removeComponent()`, `unset()` and `offsetUnset()` on the holder, and a removal from a
  child between or of that child, detach the form and the clone completes; `setParent(null)` on the form leaves it among
  the holder's children without a parent, after which the clone fails otherwise (an assertion or an error of the
  component model), not with `NotImplementedException`, so it is kept; `setParent()` with a parent on an attached form
  throws `InvalidStateException` and detaches nothing.
- **A project and a library alike** (OWNER-CONFIRMED 2026-12-06: "Use the collector"; the coordinator's default had
  proposed `open` → the narrow proof unchanged, decided otherwise as strictly more sound): the analysed files of a library are known too, and a removal in
  them makes the narrow version's assumption false, so both project types judge by the collector. The certain tip
  states what remains assumed: "… and no analysed code may remove it; assumes code outside the analysed files,
  reflection and eval() neither remove it nor create the object without its constructor." In a library the code outside
  the analysed files includes its users' code (the narrow ruling accepted that); in a run over some files only (paths
  on the command line), the files not given.
- **Test code** follows the adds (`component.adds.fromTests`, `orisai.nette.component.testCode`): in a project a removal
  in test code is not counted (its tests are probes, ruling of 2026-11-26), in a library it is.
- **Excluded paths are ignored as PHPStan ignores them** (OWNER-CONFIRMED 2026-12-06): the collector sees PHPStan's
  analysed files, so a removal in an excluded path is not counted, and the core's hierarchy index leaves out what
  PHPStan excludes from scanning too.
- **Assumed, stated in the tip and in the docs:** code outside the analysed files (vendor libraries detach no child of an
  object handed to them other than through the collected calls; excluded paths), reflection (`ReflectionMethod::invoke()`,
  `ReflectionProperty::setValue()` on `$components`), `Closure::bind()` into the component model's classes reaching the
  private `$components` where PHPStan types it as an array (where it types it as unknown, the unset counts), `eval()`, a
  callable array assembled element by element from a method name that is no literal, and objects created without the
  constructor (`newInstanceWithoutConstructor()`).
- **The cache**: the collector runs only on re-analysed files and PHPStan keeps its data per file in the result cache;
  the judgement runs over the cached and the fresh data on every run, so a removal added to or dropped from file B
  changes the finding in file A re-analysing only B (`TypedCloneInvalidationTest`, with and without reused
  collected-data errors); a warm run analyses nothing and computes nothing (`WarmRunCostSpawnTest`).

## The outcome a branch is entered on, coordinator's defaults of 2026-12-11 (owner to confirm)

The core's `Compose\ConditionOutcomes` hook (orisai/phpstan-trace `general-semantics.md`, "The outcome a branch is
entered on") hands a domain each condition code is entered on, after it ran, the core splitting `!`, `&&`, `||`,
`isset()` of several and comparisons with `true`/`false`, so an early return, an `assert()` and a chain need nothing of
their own. Implemented by `AttachmentTraceHooks` (the clone proofs, the reads the attachment trace observes) and
`ComponentTreeTraceHooks` (the class answers of the tree).

- **A guard on a component's parent** (`AttachmentTraceHooks::assume()`), `$form` holding objects the trace follows:
  - `$form->getParent() === $c` (either side; `!==` entered false) proves the one object `$c` is holding one of the
    objects `$form` may be as a child under a name not known (`ComponentTreeState::withGuardedChild()`, a synthetic name
    the clone proof reads as any child), so `clone $c` in that arm is `cloneNotSupported` where every object `$form` may
    be is a form the trace created (`FormCloneBranchOutcomes`). `==` entered true proves nothing (a loose comparison of
    objects compares their properties); a guard naming another object than the one cloned proves nothing for it;
  - entered false (`!==` true, `==` false, `=== null` true, `instanceof X` false, `lookup(X::class, false) === null`
    true, a falsy `getParent()`/`lookup()`), with `$form` one object: no name of the containers ruled out (`$c`, every
    container, the containers of class X, the parent being the first one `lookup()` tries) holds it; a name holding it
    for certain makes the arm unreachable (null), a name holding only it on a closed container (one the trace created)
    is absent, an open one keeps the name possible (it may hold an object the path does not know);
  - `lookup(X::class, false) === $c` entered true and `getParent() !== null`/`instanceof X` entered true prove no
    parent by name: no proof (an ancestor, or some parent).
- **A check of a child by a literal name** (`ComponentTreeModel::assumed()`, both domains): `isset($c['x'])`,
  `$c->offsetExists('x')`, `$c->getComponent('x', false)` truthy, compared with null, assigned in the condition, or
  `instanceof` true, on the one container `$c` is: entered true the name is present, held by what the adds held
  (plus an object the path does not know where the container is open), entered false it is absent; an outcome the
  tree contradicts for certain makes the arm unreachable. So on a container the trace created `if (isset($c['added']))
  { clone $c; }` after a conditional add is proven, on `$this` (open for what ran before the method) it stays
  possible; in a constructor `if (!isset($this['x'])) { $this['x'] = …; }` leaves `x` certain, and a read under
  `if (!isset($this['x']))` is the certain `does not exist` where the trace observes it: a name the path took out or a
  check found absent is absent whatever else an open container may hold (its open reasons are not joined in). The
  class answer, what the constructor leaves, does not judge an `isset($this['x'])` inside the constructor (`always
  exists` there would contradict the check that adds it).
- **The `??` fallback arm: "not set, or set but the read gave null"** (OWNER-CONFIRMED 2026-12-11: "yes"). The core
  enters the right operand of `$c['x'] ?? y` (and `??=`'s write) on `!isset($c['x']) || $c['x'] === null`, split into
  the test false and the test true with the read null. A component container's read never gives null: its class's
  `offsetGet()` declares a return that is no null (the component model's `ArrayAccess`, `: IComponent` on every
  supported line, which an override keeps by covariance), so `ComponentTreeModel::assumed()` refuses `$c['x'] === null`
  true on the one container the trace follows (any condition comparing such a read with null, not only the core's),
  and holds nothing on it false. A plain array, a foreign `ArrayAccess` and a container the trace does not follow are
  not refused. So the fallback of a child held for certain never runs (`CoalescedReadControl`: what only the fallback
  adds is the certain "does not exist").
- **What undoes what a guard taught** (the core leaves invalidation to the domain; each pinned in
  `FormCloneBranchOutcomes`): `removeComponent()` of the child or of an object not known (`ComponentTreeModel::
  removed()`), an `unset()`/`offsetUnset()` of a name that may hold it (any name whose objects are not all known and
  others), of a joined name, or of anything on a container the tree does not follow; `setParent()`, `addComponent()`
  or `removeComponent()` naming the child (`AttachmentTraceHooks::transition()`); the container or the child handed to
  code the trace does not read (an opaque call, an escape: `opened()`; a call handing either is handed over so its
  body or its opacity is seen), and every later call while either has escaped (`beforeCall()`); the container opened
  for any reason. A body the trace reads is followed (a helper removing the form undoes it, one not removing keeps it).
- **What stays with PHPStan's narrowing**: `ExistenceGuard` (the scope's own `isset()` and non-throwing read, around
  the read or before it with an early return) and `FormReadJudge::guarded()` stay: they guard reads of forms shapes,
  template reads and reads the trace does not observe, which the hook does not reach; no case moved, nothing was
  deleted. The hook adds what the scope loses (a call between the guard and the read) and the false arm.
- **An arm the trace proves unreachable** (OWNER-CONFIRMED 2026-12-11, implemented 2026-12-12): the trace stays as it
  is (no path enters, nothing flows out); a finding inside the arm that stands for what the trace would hold there is
  not reported, other rules' findings stay, the arm is never reported as dead. `AttachmentTraceHooks::assume()` counts,
  per condition and outcome of the traced body itself (not of a callee), the paths it was handed and those it refused
  (`getOutcomes()`, none once the trace spent its budget); `RefusedArms` reads a node's way from the body and proves an
  arm refused where every path entering it was: the condition split as the core splits it (`!`, `&&`, `||`, a
  comparison with `true`/`false`), each leaf refused where it was handed at least once and refused every time, for an
  if's, elseif's and else's arm, a ternary's arm, the right operand of `&&`/`||`, a match arm (`match (true)` read as
  its conditions; another subject and a strict comparison's false outcome come whole) and the rest of a statement list
  after an `assert()` or after an if each of whose arms not ending the list (`return`, `throw`, `exit`, `break`,
  `continue`) was refused. So `FormCloneRule` reports no class-level `mayHoldForm()` "possibly" for a clone of a value
  the trace holds (a local, `$this`, a property of `$this`, a child of either by literal names) no path reached in such
  an arm (`FormCloneBranchOutcomes::notUnderIt()`/`withoutParent()`, `FormCloneRefusedArms`), and the component
  existence rule no read and no `isset()`/`offsetExists()` of such a value there (`RefusedArmsControl`); a clone of a
  form-typed value, an invalid name, an arm refused on some paths only stay. Only proven unreachability counts: an arm
  the trace decided itself without `assume()` (an exact object compared with null, `AttachmentTraceHooks::condition()`),
  a body not followed, a spent budget keep today's defaults.
- **A presence check on `$this` outside the constructor** (OWNER-CONFIRMED 2026-12-11; the design below implemented
  2026-12-12, owner to confirm): inside the arm of `isset($this['form'])`, `getComponent('x', false)` truthy or
  `offsetExists('x')`, and after a read `$this['x']`, the trace holds the name present with the factory's objects and
  the child a method running before may have added (`ComponentTree::childId()`), so the clone is deferred: per path
  reaching it `AttachmentTraceHooks` records the literal names `$this` holds there for certain, each with the forms the
  trace created under it (`getDeferred()`, a path the trace proves alone being an alternative of its own);
  `ClonedChildren::deferredAt()` keeps a name only where the class answer (`TracedComponentChildren`, `ChildAnswer`,
  tracked) is open for nothing but what a later method may add, the factory or constructor creates forms only (classes
  keeping nette/forms' `Container::__clone()`), and every object of the class is of a class so judged (a final class;
  in a closed project the class with its overriding subclasses, an abstract class per concrete subclass: below, "A
  subclass override"); `FormCloneRule` pends it
  (`PendingGuardedCloneCollector`) and `GuardedClonePendingJudgement` judges it at the end of the run: certain where on
  every path some name has every add the analysed code may make under it to an object of the class
  (`ComponentAdds::allReasons()`, own methods, other files, a handing of the object and subclasses included) a literal
  add of a form created there, else the "possibly" it had. A dynamic-name add, a handing, an add of a value not created
  there, a non-form add and a reason with no add all leave it possible. Verified against nette/component-model (3.x and
  4.0): `offsetExists()` is `getComponent($name, false) !== null`, and `getComponent()` runs `createComponent()`, which
  throws `UnexpectedValueException` where the factory returns no component and none was added under the name, so a
  `?Form`, untyped or `void` factory adds no other object to the arm: the arm holds a component the factory returned
  or an earlier add. Dependencies: the class answer's files and values (`ChildAnswer::track()`), the trace's read
  files, and the end-of-run judgement's (`ComponentAdds::reflectedClass()` declaring the rerun);
  `GuardedCloneInvalidationTest` pins an edit of a trait's factory re-analysing the factory and the clone (2 files),
  an add in another file re-analysing that file alone (1 file, 0 on the rerun), with and without PHPStan reusing the
  collected-data rules' errors. Fixtures: `CheckedNames` (open project) and `ClosedCheckedNames` (closed). Not built:
  a name under a child (`$this['holding']['form']`, `FormCloneUnderChild` 14/20: an object earlier methods put under
  `holding` may hold anything under `form`).
  - **A subclass override that also returns a form is read, an abstract class judged per concrete subclass, in a closed
    project** (OWNER-CONFIRMED 2026-12-13: asked "should a subclass override that also returns a form be read, instead
    of counting as a reason for 'possibly'? Same for an abstract class judged per concrete subclass", the owner: "I'd say
    they should."). `ClonedChildren::judgedClasses()` over the core's hierarchy (`Finality::hierarchyOf()`, the class's
    hierarchy value tracked): a concrete class is judged with each concrete scanned subclass that may run another
    `createComponent<Name>()`, `createComponent()` or constructor (declared itself, through a class between, a trait's
    included, `AttachmentTracer::concreteSubclassesOf()`), an abstract class or interface by its concrete scanned
    subclasses alone, one nothing concrete extends as final (rows 1 and 5 of 2026-12-08: its own factory; an abstract
    factory names no form and stays "possibly"). Each class is read by its exact answer
    (`TracedComponentChildren::exactChildOf()`: the trace of an object of exactly the class, in which a late-bound call of
    the factory or `createComponent()` on the traced object runs the class's own, `HierarchyOverrides`' exact entry; a
    subclass overriding any other method keeps the call open as before, so a helper override stays "possibly"), and
    must give forms only, open for nothing but what a later method may add; at the end of the run the adds rule applies
    to the class and every judged class (`ComponentAdds::allReasons()` of each), the adds index's subclass reasons of the
    scanned subclasses (the factory declared) no reason, as each is judged. "Possibly" where one does not, the tip naming
    it ("the subclass X may hold a component under 'form' not known to be a form": an override returning a non-form, a
    union with one, a body the trace does not read), where an anonymous subclass overrides the factory (or, for an
    abstract class, extends it), a subclass uses a trait the index does not read, or a counted test double (generated,
    known or not) may replace the class: its stub factory's object keeps no nette/forms clone (the clone pending on a
    construction refuses the same doubles, `AttachmentTracer::constructedClasses()`); a hand-written double counted is
    one more subclass, judged; doubles not counted add " Its test doubles are not counted." where a test subclass
    overrides. The certain tip states the assumption: "Closed project: the concrete subclasses of X that may run another
    createComponentForm(), createComponent() or constructor are A, B." or, abstract, "Closed project: the concrete
    subclasses of X are A, B."; a class no subclass changes keeps the tips it had. An open project stays strict (a
    non-final class "possibly"). Fixtures `ClosedCheckedNames/ClosedOverride*` and `Rule/CheckedNames/CheckedOverride*`,
    the same classes in both project types (closed certain: the override, a chain, a trait's override, a class between,
    a subclass method adding a form, a read of the name, an abstract class with a concrete or an abstract factory, an
    interface's or a trait's requirement; closed possible: a non-form, a union, an unreadable override, a non-form add, a
    helper override, an anonymous subclass, a mixed abstract family, an abstract factory nothing implements; open: every
    one possible). Moved: `ClosedOverridden` and `ClosedAbstract` from "possibly" to certain. Invalidation
    `GuardedCloneOverrideInvalidationTest` (closed): an edit of the override to give a non-form re-analyses the clone's
    file and the override's (2 files), a new subclass file the clone's and the new one (2), its deletion the clone's (1),
    an unrelated edit that file (1), 0 on a rerun; a generated double in test code re-analyses the clone's file and the
    test's (2) where the doubles count, the test's alone (1) where they do not.
  - **The sibling places of the same question**: the read of the name on `$this` before the clone (`$this['form']`) is
    the same deferral and follows the overrides (`ClosedOverrideRead` certain). `FormCloneRule::mayHoldForm()`, the
    class-level "possibly", read the factories the class declares only; in a closed project it also reads those of the
    concrete scanned subclasses (`ClonedChildren::concreteSubclasses()`, the hierarchy tracked): a clone of a class
    whose form factory only a subclass declares is "possibly" (`ClosedOverrideSubclassOnly`), none in an open project.
  - **A presence check on another receiver stays "possibly"** (`AttachmentOrderSpawnTest`, `$peer = $this['peer'];
    if ($peer->getComponent('form', false) !== null) { clone $peer; }` on a final class whose factory returns `Form`):
    the trace holds `$peer` as two objects, the one the factory creates and the child a method running before may
    have added under `peer`. The latter is of whatever class that add gave (PHPStan types the read by the factory's
    return, but `addComponent($any, 'peer')` is allowed) and holds what any code added to it, the name under a child
    not built above; and a check proving the name on one of two objects is no fact one path state can hold. A parameter
    of a final class is no object the trace holds, so no check on it reaches the clone (a call between may remove the
    child through another reference). A local the method creates (`$peer = new Second()`) is proven as before.
- **Abstract and interface methods are followed as the join of their known implementations, in a closed project only**
  (OWNER-CONFIRMED 2026-12-12; the core's work, in progress): until it lands, such a call stays an opaque call of the
  trace (below, "Not an assumption").

## The order within a statement, per position (owner agreed 2026-12-11, implemented 2026-12-12)

The per-position interface stays one interface, `Compose\PositionEffects` (OWNER-CONFIRMED 2026-12-12: "Up to you").

The owner agreed that a domain's state follows PHP's order within a statement (the core composes clones, includes and
nested assignments as positions since orisai/phpstan-trace `general-semantics.md`, "The order of effects within a
statement"). The core's optional `Compose\PositionEffects` lets a domain take a split statement's effects where they
run: `assigned()` at each `Ir\Assignment`, `called()` at each call written in a split statement, and `splitLeaf()`
instead of `leaf()` at the split statement's end, which is left exactly `Leaf::getCompleted()` (the statement's root
assignment); a statement the core does not split still goes to `leaf()` whole. Pinned: `StatementOrderAttachment` in
the attachment soundness test, `StatementOrderControl` in the Latte bridge's (probed and not kept: reads of a child
added, removed or tested earlier in the statement, and a form's values read after an add, a reassignment or an offset
write earlier in the statement).

- **Attachment** implements it: an attachment by `$c['x'] = $component` and a local's exact object are taken in
  `assigned()`, so a `getForm()` later in the same statement answers as the separate statements (three "possibly" rows
  gone, one moved to the certain finding); `called()` does nothing; `splitLeaf()` is `leaf()` over the completed
  assignments only, an element store an `assigned()` already took is not attached again.
- **Latte** implements it: a nested assignment's effect (a template variable, a local's template) is read in
  `assigned()`, a render or a `setFile()` call in `called()`, and the split statement's end reads neither again. A
  statement the core does not split (no assignment, so no position between its calls) is read in the order PHP
  evaluates it (`TemplateEffects::nested()`): a `setFile()` nested before a render in the same statement gives the
  render its file, one after it does not, one in a part that may not run (a later operand of `&&`, `??`, a ternary's
  or match's arm, after a nullsafe) sets a file no path knows.
- **Component tree** and **forms shapes** stay on `leaf()`: their effects are calls the core already orders
  (`offsetSet()`, `addComponent()`, `removeComponent()`, `offsetExists()`), and their `leaf()` work (a container
  escaping into an array or a property) answered the same as the separate statements in every probe.

## The closed project's tips reach the clone and the tree's findings, coordinator's defaults of 2026-12-11 (owner to confirm)

- **The typed clone states the assumption it rests on** (N1): a clone of a value of a class the closed project reads as
  constructed as written ends its tip with the core's `FinalityAnswer` tip ("Closed project: no class extends X."), or,
  for an extended class whose concrete subclasses all run its constructor, "Closed project: every subclass of X runs its
  constructor." (`AttachmentTracer::constructionTip()`, carried in `PendingTypedCloneCollector`'s data to
  `TypedCloneJudgementRule`, certain and possible alike); a final class states none.
- **The tree's answers carry the tips of the traces behind them**: `ChildAnswer` keeps the tips of the closed project's
  answers its traces rested on (`HierarchyOverrides::getTips()`, a helper followed as final by N11, joined over the
  inner answers and the subclasses' answers), stored with it (`ChildAnswerStore` format 4: an answer stored without
  them is not read). The tips are no part of the answer's identity: the store's key and its validation are unchanged,
  and the tips rest on the class hierarchy values the answer already records. `ChildExistence::partial()` joins them
  into the closed tip a finding prints, so a class-level read (PHP or template, decided at once or at the end of the
  run) states them; a read the attachment trace observes states the trace's own tips (`AttachmentTrace::
  getClosedTips()`). The forms shapes and the Latte render facts carry none yet (follow-ups.md, design written).
- **A tip names only a helper of the analysed code** (OWNER-CONFIRMED 2026-12-11: "Limit them"): an answer about a
  method declared in vendor code (nette's `addComponent()`, `offsetSet()`) is ruled the same, its dependency recorded
  the same, and adds no tip; one about a first-party method does ("Closed project: no subclass of X overrides
  build()."). The rule is in `HierarchyOverrides::closed()`: `mayOverride()` states the tip where the target method's
  file is first-party, `lateStatic()` where the class is, `mayOverridePackage()` (nette/forms' self-called methods)
  never. A finding resting only on framework methods keeps what it printed before the tips channel (b49047a6,
  74b34eb3): the component reads their generic closed-project tip (`ChildExistence::openness()`, "no subclass of X
  declares createComponentX()" or "no class extends X"), the attachment trace's findings none. The stored tree answers
  carry the tips, so `ChildAnswerStore` format 5. Moved: `SubclassRowsClosedExistenceTest` (" Closed project: no
  subclass of X overrides addComponent()." gone from every row); pinned both ways by `ClosedProjectExistenceTest::
  testTheTipsOfTheTracesBehindTheTreesAnswerAreStated` (`HelperControl`: its `build()` named, `offsetSet()` not).
- **The forms and Latte tip channel waits** (OWNER-CONFIRMED 2026-12-11, deferred by the owner): the forms shapes and
  the Latte render facts carry no tips; the design stays in follow-ups.md.

## Collections of components, coordinator's defaults of 2026-12-06 (owner to confirm)

- **A collection is no component, an element of one is judged by its type.** For the removals and the adds alike: an
  array (`array<IComponent>`, `list<Control>`, `array{form: Form}`, nested arrays, an alias, a recursive type) is no
  receiver, so `unset($components[0])` detaches nothing and `$components['x'] = $c` adds nothing; an object that is
  `ArrayAccess` (`ArrayIterator<int, IComponent>`, a collection class) is judged by its object part, as any receiver,
  so it counts only where that object may be the class. An element is what PHPStan types it: `$c[0]->setParent(null)`,
  a foreach, a callback of `array_map()`/`array_walk()` (PHPStan types the closure's parameter), a destructuring,
  `current()`/`reset()`/`array_pop()`, a value a generator yields — each counts where its type may be the class, as
  any receiver. `mixed` stays data, `array<IComponent>` is not.
- **The adds' syntax reads an array parameter's PHPDoc** (`ComponentAddExtractor`, origin `declared`): before, a native
  `array` parameter was data for the syntax, so an add through `foreach ($containers as $c) $c['x'] = …` of an
  `array<IContainer>` parameter was missed (a false "does not exist"). A parameter whose PHPDoc names a type no
  scalar list knows (a class, an alias, a shape key's type) is typed by reflection at the judgement; a PHPDoc of
  scalars and arrays of them keeps it data.
- **An untyped parameter given a collection** (second order, the certain side made sound, one hop):
  `ComponentArgumentCollector` also keeps an argument whose value type, one level deep, may be a component
  (`array<IComponent>`, `iterable<Control>`; not `array<mixed>`, not deeper levels), marked as elements, with the
  classes of that component part; a removal through an element of an untyped parameter — a variable a foreach over the
  parameter gives, an element of it read into a variable, `$holders[0]` itself — waits for such a call, tip "(an
  untyped parameter given a collection of components at …)". A component given to such a parameter gives it its
  children as elements, of any class (a child between may be one), tip "(an untyped parameter given a component at
  …)"; a collection given is no component, so a removal on the parameter itself does not wait for it. What was not
  followed here counts conservatively now (coordinator's default of 2026-12-06, OWNER-CONFIRMED 2026-12-07, below).
- **Recursive types end** (PHPStan 2.4 `RecursiveType`, `__recursive<…>`/`__recursion<N>`, and a recursive alias): the
  code walking what an iterable may hold (`ComponentTypes::mayContainComponent()`) keeps the types it has seen, by
  their cache description, and stops at 16 levels of different types (answering "may", the sound side); the other
  walks of types are listed with their verdicts in phpstan-engine.md ("Type traversals and recursive types").
- Pinned by `InferenceFormCloneRuleTest::testCollectionsOfComponentsAndTheirElements`,
  `ComponentTypesTest`, and `ComponentAddsUntypedSpawnTest::testAnElementOfACollectionOfComponentsIsAComponent` (both
  tiers).

## Untyped properties, owner's ruling of 2026-12-06

- **An untyped property is data unless proven a component** (owner, on `unset($this->items['k'])` in a control whose
  `$items` has no type: "That should be data, unless proven component"). It replaces "a property … of a receiver typed
  as an `IComponent`" in the component context of the untyped-values ruling (component.md, 2026-11-24) for a declared
  property: the owner's words there were about calls ("Mixed-resulting calls in IComponent might be important"), which
  keep their component context. One judgement for the adds and the removals (`ComponentAdds::propertyMayHold()`, read
  by `componentContext()` for the syntax's `property`/`prop` origins and by `TypedAddSites::describe()` for a typed
  `$x->items`, `$x->items[…]`). A property it judges: declared on every class the receiver may be, no native type, no
  PHPDoc type (a `@var mixed` is data anyway), not static, not of a trait or an anonymous class; anything else (a
  dynamic or magic property, a property of a trait's `$this`) keeps the earlier rules.
  - **Proven** by a write of the code allowed to write it: the declaring class, the traits it uses and, for a protected
    property, its first-party ancestors, on any object (`$this->items`, `$other->items`, a closure in them), each
    write's value judged by the origins the adds follow for variables (`ComponentAddExtractor::propertyWrites()`):
    a `new` of a component class, a value whose object part is a component class, a class not known or `object`, an
    untyped value in component context (an untyped parameter with component evidence, a call of a component declaring
    no return type) — so an `object`, `stdClass` or a service class is no proof, a `Control` is. A write into an
    element (`$this->items[] = $c`, `array_push()`) proves the elements only: `$this->items[0]`, an iteration of it, a
    variable read from it count, `$this->items` itself does not (an array of components is no container). A promoted
    constructor parameter is a write of its value. PHPStan's own type of the property, where it infers one (a private
    property written in the constructor), is a type and decides as any type.
  - **Counts as possibly a component** (sound for the certain side, as the write cannot be judged or seen): a public
    property (code outside the class may write it), a protected property of a class that is not final by keyword (a
    subclass may write it), a file of the code that cannot be read, a reference (`=&`, `foreach (… as &$v)`, `[&$x->items]`),
    a destructuring or foreach target, a property named by an expression (`$this->$name = …`) in that code, and the
    property handed to a call that may take it by reference (a parameter so declared, a callee the reflection does not
    resolve); the functions that only reorder or remove (`sort()` and the like, `array_pop()`, `array_shift()`,
    `array_splice()` without a replacement, the pointer functions) are no write. A default value is a constant
    expression, never an object.
  - **An untyped parameter written to the property** (`setHolder($holder) { $this->holder = $holder; }`, no component
    evidence in the method) is followed for the removals as the removals follow an untyped parameter
    (`ComponentArgumentCollector`, one hop): the removal through the property waits for a call giving the parameter a
    component, tip "(an untyped parameter given a component at …)". The adds follow it alike (below): an add through
    such a property waits for a call giving the setter's parameter a component.
  - **The facts are read again, not stored**: the files read are value dependencies of the analysed file
    (`ComponentTreeValueExtension`, through `bodiesRead()`), so a write added in the class's file re-analyses the
    reader (`ComponentAddsUntypedSpawnTest::testAnUntypedPropertyIsDataUnlessItsWritesShowAComponent`, both tiers);
    a property whose writes read one another is judged to a fixpoint.
  - Pinned by `InferenceFormCloneRuleTest::testAnUntypedPropertyIsDataUnlessItsWritesShowAComponent` (the removals:
    `UntypedDataProperties` certain, `UntypedComponentProperties` eight removals counted and the whole-array unset not,
    `UntypedPropertySetter` certain alone and possible with `GivesPropertyComponent`) and
    `testAnUntypedPromotedPropertyOfAComponentCounts`.

## Adds follow call sites into an untyped parameter, owner's ruling of 2026-12-06

- **The ruling** (owner, 2026-12-06): "Implicit is followed, explicit is almost certainly data and is not followed. If
  we see the call with something that is proved to be a component, it is also followed." An add through an untyped
  parameter of a method or a function whose body shows no component evidence (`attach($parent) { $parent['x'] =
  $this->child; }`, `function fill($form) { $form->addText('x'); }`) is no longer dropped: it waits for a call proved to
  give the parameter a component, exactly as the removals do (above), with the same data
  (`ComponentArgumentCollector`, now registered with the component tree for the adds and the forms for the clone) and
  the same matching: the method the call resolves to, its position, an override or an interface's implementation in
  the class holding the add through the declaring class's ancestors, a static method, a function; a setter's untyped
  parameter written to an untyped property; an element of the parameter (a foreach, `$p[0]`) given a collection of
  components or a component. The reason names both sites: "`Helper::attach()` adds it (an untyped parameter given a
  component in `src/Caller.php`)". A parameter declared `mixed`, by `@param mixed` included, stays data (explicit); a
  parameter no analysed call gives a component adds nothing; one hop only.
- **The fact and the judgement.** The untyped origin carries the method and the position (`['untyped', E, method,
  position]`, `ComponentAddIndex::FORMAT_VERSION` 19, `TypedAddsCollector::FORMAT_VERSION` 14); the worker marks such an
  add "fed" (index 15 of the Resolved tuple: method, position, the declaring class's ancestors, element, deep) instead
  of dropping it, and the end of the run matches it against the collected arguments (`AddFacts::arguments()`,
  `ComponentAdds::resolvedFedGiven()`), so the judgement stays free of reflection and a warm run computes nothing. The
  reflection fallback (`fedGiven()`) reads the same arguments and, for files no worker analysed, the hand-over facts of
  the index (a call whose argument types reach the parameter, an array literal's items as elements, origin `arr`), so
  the syntactic tier keeps parity with the typed one. `Instances` keeps the untyped origin's token unknown (the add may
  act on any instance), the conservative side.
- **Every consumer of the adds is judged at the end of the run** (component existence, `{control}`, the Latte forms,
  the forms instance reads), so a fed add reaches each of them; the form shapes open on the hand-over site as before.
  The clone proof reads the removals, not the adds.
- Pinned by `ComponentAddsUntypedSpawnTest::testAnUntypedParameterIsWhatTheCallsGiveIt` (both tiers),
  `ComponentAddsCallSiteInvalidationTest` (a call added in another file re-analyses only that file, with and without
  reused collected-data errors), `FormInstanceExistenceSpawnTest::testAFormFilledThroughAnUntypedParameterOfAnotherClass`
  and `WarmRunCostSpawnTest` (a fed add, still no warm computation). Differential:
  [adds-call-sites-differential.md](adds-call-sites-differential.md).

## What a removal or an add reads of an untyped parameter, coordinator's default of 2026-12-06 (OWNER-CONFIRMED 2026-12-07: "Confirmed")

- Where a call gives an untyped parameter a component or a collection of them, what the code reads of the parameter
  beyond its exact value or its elements counts conservatively ("possibly", the tip naming both sites) instead of being
  assumed:
  - **a deeper level** (`foreach ($groups as $group) foreach ($group as $h) unset($h['form'])`): the collector also
    keeps an argument that may contain a component deeper than one level, and a removal or an add two or more levels
    below the parameter waits for any such call, on any class;
  - **a variable copied from the parameter** (`$copy = $holder; unset($copy['form'])`): the extractor's origins follow
    the assignment, so the copy is the parameter;
  - **a callback of an array function over the parameter** (`array_map(fn ($h) => …, $holders)`, `array_filter()`,
    `array_walk()`, `array_walk_recursive()`, `array_reduce()`, `usort()`, `uasort()`): the callback's parameter is an
    element of the array the call gives it.
- **Two hops are not followed** (an untyped parameter passed on to another untyped parameter; OWNER-CONFIRMED
  2026-12-07: left until a real project shows the need, the finding stays certain). Also not followed: an array of
  components built in a variable before the call, for the syntactic tier only (the typed tier sees its type).
- Pinned by `InferenceFormCloneRuleTest::testWhatARemovalReadsOfAnUntypedParameterCounts`.

## A project or a library is PHPStan's `projectType`, 2026-12-04

- **`orisai.trace.packageType` and the root `composer.json` `type` are replaced by PHPStan's `projectType`** (owner,
  2026-12-04: "Use phpstan's seting"): `closed` is a project, `open` (PHPStan's default) a library; the core's
  `Tracing\Support\PackageType` is built from `%projectType%` and the option is removed without an alias (the core
  rejects it naming `projectType`). The accepted consequence (the owner chose it knowing): an application keeping the
  default `open` is a library, so its test code counts as usage — `new Probed()` in a test makes `Probed`'s inject
  members `possiblyInjectNotConfigured`, and an add in a test is a reason a child may exist; the README tells an
  application to set `projectType: closed` once, for PHPStan and for this extension. The value is a PHPStan parameter,
  so it is part of PHPStan's result-cache key and every store's salt, and of the `PhpFactsCache` envelope as before.

## No scanned subclass is `final`; an open project read as written, 2026-12-06/07

- **Governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13)**: the closed half is consequence (b); the practical assumption of the open half is not
  LSP-compliant and its sites are listed in [lsp-violations.md](lsp-violations.md) (consequence (c)).
- **In a `closed` project a class no scanned subclass extends (a method no scanned subclass overrides) is `final`**
  (owner, 2026-12-06), test doubles counted by default (`orisai.trace.countTestDoubles`, hand-written and generated);
  the core's `Hierarchy\Finality` answers it, and every answer resting on it records the class's hierarchy value
  (`Finality::dependency()`) on the reading file's scope or in the envelope of the store keeping it. A scanned subclass
  overriding the method (redeclaring the constant, extending the class) or a counted test double keeps the answer
  possible (`HierarchyOverrides::subclassed()`).
- **An open project's code is read as written: a practical assumption** (SUPERSEDED 2026-12-08 where the scanned code
  holds evidence of a subclass, and for a read of a name only a subclass defines: see the next section; the absence of
  evidence is still read as written) (owner, 2026-12-07: "The conservative approach
  might be way too annoying. Removals almost never happen. And generally, code should work with specific named
  components only when the package itself defines the component or its dependency does it. I'd revert to the
  optimistic approach and document it as a practical assumption."; it replaces the ruling of 2026-12-06 "the
  optimistic sites become conservative for an open project and for an extended class"). Where nothing is known of the
  subclasses — an open project, and in a closed one a class the index did not scan (until 2026-12-11 also an incomplete index; `Finality`
  answers open without a subclass; an abstract class is answered from its subclasses since 2026-12-07) — a subclass in someone else's code overriding a helper,
  redeclaring a constant or a package method, or declaring a component factory is assumed not to change which named
  components exist: the attachment trace (N2), the forms, tree and Latte traces (N11) follow a first-party helper of a
  non-final class as written, `static::CONST`/`static::class` name the class (N12), a nette/forms model stays claimed
  (N15), `$this->m($form)` counts as a certain add (N3), and a child read of a class that holds no such child lacks
  the reason "a subclass may declare its factory" (N4). A finding resting on it carries no tip (only the closed
  project's answers do). Not an assumption: an abstract method (or an interface's) has no body to read, so its call
  stays an opaque call of the trace. Kept as before, by their own rulings: the typed-clone proof (N1) needs a class
  whose constructor ran as written (`final`, or nothing extends it in a closed project, or each concrete scanned
  subclass runs its constructor and is proven itself, 2026-12-07; the narrow proof of 2026-12-06), and a protected handler or property of a non-final class counts as written by other code (N10, the
  rulings on untyped properties).
- **Public properties, and protected ones of a non-final class, count as possibly components** (owner, 2026-12-06);
  the hierarchy refines the protected ones of a class nothing extends (the forms trace's handlers and properties, N10).
- Status per site: [closed-project-audit.md](closed-project-audit.md) ("Status").

## Evidence of a subclass counts in every project type; a parent reads only what it defines, 2026-12-08

- **Governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13)**: R4's strict open half is consequence (a); where a scanned subclass's evidence still
  reaches its parent in an open project (row 2: a subclass may take a name away), or a parent is read as written
  (rows 1 and 4 of a non-final class), the answer is listed in [lsp-violations.md](lsp-violations.md).
- **R1: the class hierarchy index is built in every project type** (owner, 2026-12-08: "Build the index in every
  project type, so evidence found in the project always counts, and only the absence of evidence differs."). Evidence
  is a scanned subclass declaring the member, extending the class, or a counted test double (`Finality` reasons
  `EXTENDED`, `DOUBLED`, `UNKNOWN_DOUBLES`; `HierarchyOverrides::subclassed()`): it answers the same in both types.
  Its absence: a closed project reads the class as `final`, an open one as written (`Finality` answers `OPEN` /
  `LIBRARY`). A counted double is evidence in an open project too (coordinator's reading, accepted). The core's
  `ScopeFeed::boundByCall` (T1) stays keyword-only in an open project, where no evidence proves an override absent.
- **R2: a certain "does not exist" stays for a concrete class in an open project; an abstract class or an interface
  gives "may not exist"** (owner: "If there is an abstract method createComponentMenu in the BasePresenter, then
  existence is certain. What is uncertain is existence of subcomponents of the menu component…"). An abstract class
  stays "may not exist" in an open project even where a scanned subclass declares the factory (coordinator's reading,
  accepted).
- **R3: in a closed project a scanned subclass keeps a read of name X possible only where it declares
  `createComponent<X>()`** (or overrides `createComponent()`, or uses a trait the index does not read, which counts the
  same; a generated double does not).
- **R4: the factory/helper join is lax in a closed project, strict in an open one** (owner: "For closed projects, lax
  approach to LSP is likely the best. For open projects, strict is safer but it has to read in parent class only what
  the class itself or its parents define, never what child defines (because no interface or phpdoc can describe the
  dynamic shape, without createComponent() methods)."; on removals across packages: "package A should provide a method
  to remove its component; direct calls to methods for removing components is possible only in scope of a package
  (practically a Friend concept, considering everything inside a package a Friend)."). A removal by code the analysis
  does not read is ignored; one a scanned subclass provably makes counts in both types.
- **A read in class C of name X** (the coordinator's table; the same for components and forms):

  | Row | Situation | Closed (lax) | Open (strict) |
  |---|---|---|---|
  | 1 | C or its parents define X, no scanned subclass changes it | exists (certain) | exists (certain) |
  | 2 | C/parents define X, a scanned subclass provably does not add it (overrides the factory or helper without the parent's add, a constructor not running the parent's) or removes it | possibly missing | possibly missing |
  | 3 | only a scanned subclass defines X (its own `createComponentX()`, or an override adding it) | "may not exist", naming the subclass | "does not exist" (certain) |
  | 4 | nobody scanned defines X, C concrete | does not exist (certain) | does not exist (certain) |
  | 5 | nobody scanned defines X, C abstract or an interface | does not exist (certain, as `final`) | "may not exist" (R2) |
  | 6 | C declares an abstract `createComponentX()` | X exists (certain); its children: certain what every concrete scanned subclass adds, possibly what some add | X exists (certain); its children: only what the declared return type's class defines, the rest possibly |

  Row 3 in an open project also covers an add in a subclass's own body (`$this->addComponent()` in the subclass): not
  a reason for a read in a concrete parent (coordinator's reading of the strict ruling, OWNER-CONFIRMED 2026-12-11: see
  the next section). Row 6's open
  half holds where the return type's class defines nothing (the forms case: a `Form` defines no field) or what its own
  constructor adds; reading what the return type's own class defines through a deeper factory chain is stopped
  ([follow-ups.md](follow-ups.md)).
- **Implementation.** `TracedComponentChildren` and `TracedFormShapes` join a class's answer with those of its concrete
  scanned subclasses declaring the path's factory, `createComponent()` or a constructor (themselves or through a class
  between, `SubclassUniverse` over the core's `HierarchyAnswer::getConcreteSubclasses()`): lax in a closed project, in an
  open one each subclass may only take a name away (`FormShape::restrictedTo()`; a tree presence `HAPPENS` becomes
  `MAYBE`, never the reverse). A closed abstract class answers the join of its concrete subclasses alone; an open one its
  own answer, open for a subclass elsewhere (`UnknownReason::SUBCLASS`). An override proven by a scanned subclass is
  read strictly in an open project: the tree trace does not open the values handed to it
  (`HierarchyOverrides::strict()`). The adds index skips, in an open project, the subclass reasons and the `$this` adds
  of a subclass's own body for a read in a concrete class (`ComponentAdds::strict()`). Every such answer records the
  class's hierarchy value, so a subclass appearing, leaving or changing re-analyses the readers alone.
- Fixtures per row in both project types: `tests/Unit/Component/SubclassRows{Open,Closed}ExistenceTest.php`,
  `tests/Unit/Forms/Component/ComponentSubclass{Open,Closed}DumpTypeTest.php`; invalidation:
  `tests/Integration/Component/Invalidation/SubclassExistenceInvalidationTest.php`.

## An eval and an unreadable class_alias() are not read; a subclass's own add is its factory, 2026-12-11

- **The class hierarchy index reads neither an `eval` nor a `class_alias()` whose arguments it cannot read** (owner,
  2026-12-11: "I'd just ignore eval because it is almost never used and frowned upon and I doubt it would be used for
  components. Unreadable class_alias can be ignored as well."), in every project type: a class declared through either
  is not in the index, every other class keeps its answer. Until then either made the index incomplete for every class
  (the core's `Finality` reason `INCOMPLETE`, `hierarchyOf()` null), so one `eval` in the scanned code (a test's too)
  turned the subclass evidence off everywhere: no join of the subclasses for the forms and the tree, no "as final" in a
  closed project. A readable `class_alias('A', 'B')` keeps its meaning: `B` names `A`, a class extending `B` is a
  subclass of `A`. Nothing makes the index incomplete for every class any more; what stays unknown is per class (a
  class not declared once in the scanned set, a trait the index does not know, an unknown test double): the core's
  `docs/internals/class-hierarchy.md` "What the index does not read". Fixtures: an `eval` declaring a subclass in the
  scanned code of `tests/Unit/Component/SubclassRows/RowsEval.php` (tree, both project types) and
  `tests/Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MSubclassRows.php` (forms); the rows answer as without
  it, the subclasses joined, the abstract class's missing name certain with the closed project's tip.
  Suites whose scanned set holds the library's own tests (an `eval` among them) now read the subclass evidence too:
  an open project's handler of an abstract owner was the lax join of its concrete subclasses' handlers, hidden until
  then by the incomplete index; it now gives no answer there, the owner reading only what it adds itself (R4,
  `TracedFormShapes::abstractHandler()`, `MAbstractOwnerHandlerParam`). Moved expectations, each the rows of 2026-12-08
  applied: a subclass's override leaving a field out makes it optional (`MAbstractHookOverrideFollowed`, row 2), the
  closed project's tip on a class nothing extends (`ComponentAddsWorkerResolvedTest`), a read narrowed by the class's
  own factory (`ComponentReadNarrowingTest`, `TreeOwner.php:59`), and a template read the analysis without the bridge
  now types as the bridge does (`TemplateReadNarrowingSpawnTest`, `shared.latte:2`).
- **The abstract-class rule holds for a vendor abstract class too** (OWNER-CONFIRMED 2026-12-11): in an open project
  `$presenter['crumbs']` on `Nette\Application\UI\Presenter` may not exist (owner: "because it exists on a subclass.
  True fix would be in the code, to type presenter only as the subclass that has it."). The tip of a read whose reasons
  include "a subclass may declare its factory" ends "Check isset($container['crumbs']) before reading it, or type the
  value as the subclass declaring it." (`ExistenceVerdict`, `TemplateExistenceVerdict` with `{ifset ...}`); the user
  documentation says the same. In a closed project the same read is "may not exist" naming each scanned subclass
  declaring the factory (the adds index's subclass reasons), "does not exist" where none does.
- **An add in a subclass's own body is the subclass's factory** (owner: "It looks to me like a createComponent*, it
  just has more conditions under which it is 'maybe', even under the child context"; confirms the coordinator's reading
  of row 3): `$this->addComponent(new Summary(), 'summary')` in a subclass's constructor or method, for a read in its
  concrete parent, answers as a `createComponentSummary()` the subclass declared: a closed project "may not exist",
  naming the subclass ("the subclass X may hold it"), an open project "does not exist" (a parent reads only what it or
  its parents define). Within the subclass's own context the add is judged by its own conditions, as any add (a
  constructor's add: certain). Verified as built, no change: `tests/Unit/Component/SubclassRows{Closed,Open}ExistenceTest`
  rows 19 (the factory, `RowsExtendedOrderControl::createComponentEmail()`) and 21 (the own-body add,
  `RowsSummaryOrderControl`'s constructor), the subclass's own read (`RowsSummaryOrderControl::renderSummary()`) not
  reported.

## A declaration that never runs beside a class_alias() is the alias's original, 2026-12-11

- **The pattern** of nette's compatibility files and of any library renaming a class:
  `class_alias(NewName::class, OldName::class); if (false) { /** @deprecated */ class OldName extends NewName {} }`.
  The owner (2026-12-11): "the if(false) with class alias and dead class definition. phpstan races in that case but for
  our analysis it might create a lot of random positive reports so we might need our own wrapper for that. Nette
  packages use it." and "Technically alias is not extends and it might lead to different results but if it is the
  only option, then ok."
- **The core reads no code that cannot run and resolves aliases** (its `docs/internals/class-hierarchy.md`
  "Declarations that never run, and aliases"): `Finality::canonicalName()` / `canonicalClass()`. Before, the dead
  declaration was a subclass of `NewName` (extended, its body's factories and overrides counted), and `OldName`
  answered as another class.
- **What differed here before** (`tests/Unit/Component/SubclassRows/RowsRenamed*`, a first-party compat file whose
  dead declaration declares `createComponentGhost()`, a real subclass of the old name declaring
  `createComponentExtra()`, reads through both names): a read of `ghost` on `NewName` was "may not exist" in a closed
  project, naming the dead declaration (and the real subclass, through it) as declaring the factory; on `OldName` it was
  no finding at all, in both project types (the trace read the dead declaration's factory as `OldName`'s); `nope` on
  `OldName` lacked the closed project's tip. Which declaration PHPStan reflects for `OldName` (the dead one, or the
  original when the file ran) decided the answers.
- **Now both names answer alike, whichever declaration is reflected**: the class-keyed lookups take the name through
  the core's resolver: `TracedComponentChildren::childOf()`, `TracedFormShapes` (`shapeOf()`, `handlerParam()`,
  `property()`, `factoryMethod()`, `buttonForm()`), `ChildExistence` (`openness()`, `partial()`), `ComponentAdds`
  (`reasons()`, `allReasons()`, `pendingProfile()`, `subclassProfile()`, `methodEntries()`, `fluentOverridesOf()`),
  `DeclaredHierarchy` (a declaration of an alias's name is dropped, names and ancestors resolved),
  `SubclassUniverse::changes()` (a parent named by an alias), `FormFactories::overridesPackage()` (its callers pass the
  original's reflection, `HierarchyOverrides::canonical()`). A finding names the class as the code types it.
- **Vendor**: the index does not scan vendor, so a vendor alias resolves to itself. nette's own compatibility
  declarations are empty interfaces extending the original (`ITemplate extends Template`, `IControl extends Control`):
  whichever is reflected, the members and the ancestry are the original's, so nothing needs the resolver there; a
  vendor dead declaration with a body of its own would still be read as written.
- **The caveat (an alias is not `extends`)**: at runtime `OldName::class` is the string `'OldName'`, while
  `get_class()`, `static::class` and `$object::class` give `NewName`. Where we read names as strings it can matter: a
  component named by `OldName::class` is another name than one added under `get_class($x)`; a comparison
  `get_class($x) === OldName::class` is never true; a class-string keyed map (DI metadata by type, a Latte template
  class) holds the original's name. None of these is resolved: they are strings, read as written.
- **A dead declaration without an alias** is no class for the index (it never exists at runtime); PHPStan may still
  reflect it. Since later the same day the adds index agrees (OWNER-CONFIRMED 2026-12-11: "Drop is fine"): the
  declarations it reads from the syntax tree keep only those the core's index reads as code that may run
  (`Finality::declaredIn()`, `ComponentAdds::running()`, in the adds facts of the file and in `DeclaredHierarchy`), and
  a name only such declarations declare is no subclass candidate, so PHPStan's reflection of it gives no reason either
  (`tests/Unit/Component/SubclassRows/RowsDeadOrderControl.php`: its `createComponentNope()` made RowsOrderControl's
  `nope` "may not exist" in a closed project, now certain as in an open one). A file the index did not read keeps its
  declarations as written.
- **A guard in another file never makes a declaration dead** (the owner's question of 2026-12-11: "what if it is dead
  due to a guard in another file, when the guard changes — does the declaration go back?"). Verified in the core's
  `DeclarationScanner` (`deadBlockEnd()`, the top-level stop) and its `class-hierarchy.md`: a declaration is dead only
  by the literal syntax of its own file, the block of `if (false)` / `if (0)` (`FALSE`, `\false`; the braced form,
  the literal alone between the parentheses; its `elseif`/`else` is read) and what follows a `return`, `exit` or `die`
  starting a statement at the top level of the file. Any other condition is read as code that may run: a constant or
  a function defined elsewhere (`if (SOME_CONST)`, `if (!class_exists(X::class))`, `if (PHP_VERSION_ID > 0)`),
  `if (!true)`, `if (false && $x)`, a conditional `return`. So no other file can make a declaration dead or bring it
  back; editing the declaring file re-reads its own facts and moves the class hierarchy digests of what it declares.
  Pinned: `tests/Unit/Component/SubclassRows/RowsGuardedChild.php` (`if (!class_exists(…))`) and
  `RowsConstantGuardedChild.php` (`if (PHP_VERSION_ID > 0)`) are subclasses of `RowsGuardedControl` declaring
  factories: its reads of them "may not exist" in a closed project naming them, "does not exist" in an open one (row
  3), as for any live subclass; `RowsDeadOrderControl` stays the dead contrast.
- **Dependencies** (later the same day): every routed lookup records the resolution of the name it was asked (the
  core's `Finality::aliasDependency()`, its digest moving when an alias for or of the name appears or goes): the tree's
  `TracedComponentChildren::childOf()` on its answer, `TracedFormShapes`' entry points in the shape store's recorder
  (outside the answer's memo, so every reader replays it), `ChildExistence` (`openness()`, `partial()`, `profile()`)
  on the scope, `HierarchyOverrides::canonical()` with the trace's hierarchy values, and the adds facts
  (`TypedAddsCollector`) for each class a file declares; `ComponentAdds`' end-of-run answers are recomputed on every
  run. Until then an alias appearing in another file re-analysed the reader only through the class's own hierarchy
  value, and its removal not at all (`AliasResolutionInvalidationTest`: adding the alias file re-analysed the reader and
  the alias file alone and settled on a stale "may not exist" from the dead declaration's adds facts). The digest
  moving for the aliases of a name too (the coordinator's design) re-analyses the file declaring the original along
  with the reader (its adds facts resolve the name it declares; the dead declaration declares none).
- **The rules' own class-name entry points need no resolver** (later the same day; the ~76 `getObjectClassNames()`
  sites): a name taken from a type either feeds a routed lookup (the existence, tree, form-shape and override
  answers resolve and record it) or asks PHPStan's reflection, which reads an alias's members and ancestry as the
  original's and a dead declaration as written, as above. No choke point narrower than the routed lookups exists:
  wrapping the names at each site would duplicate what the lookups do. Pinned by `AliasResolutionInvalidationTest`,
  whose reader reaches the lookups through an array access and through `getComponent()`, on the control and on its
  form.

## Test doubles on the pending existence path, coordinator's defaults of 2026-12-11 (owner to confirm)

- **A counted hand-written double declaring `createComponent<X>()` is a reason a read of X may not exist** in a closed
  project, an uncounted one is not, and neither is a generated double (it replaces methods, it declares no factory of
  its own; R3 of 2026-12-08). Built so since 2026-12-08 through `ChildExistence::openness()` (the core's counted
  subclasses, test-declared ones included when the doubles count); the follow-up "N4 and test doubles" described the
  older code. One gap was left: test code inside the analysed `paths` reached the adds index's subclass candidates and
  `DeclaredHierarchy` whatever `countTestDoubles` said, so with the doubles uncounted a hand-written double still made
  the read "may not exist". The adds index now counts a test file's declarations only where the class hierarchy counts
  the doubles (`ComponentAdds::runningDeclarations()`). An open project reads a concrete class strictly, doubles or not
  (R4).
- **A generated double keeps what the trace makes of it** (owner, 2026-12-06: "counted never contradicts any object at
  runtime, and any class with a mock or a fake falls back to may"): it may replace every non-final method the trace of
  the class calls, so a counted `createMock()` of a class whose constructor calls an overridable method opens its map
  ("handed to code the trace does not read"), as `ClosedProjectStoresInvalidationTest` (`tree double`) pins. It never
  names a component.
- **Not counted** (OWNER-CONFIRMED 2026-12-11: "Keep it"): a counted generated double replacing the class's own
  `createComponent<X>()` (its stub returns null, so X does not exist on a partial mock keeping the reading method) does
  not make a read of X possible: the tree reads the factory as declared. Counting it would make every factory read of a
  mocked control possible.
- Fixtures, generated and hand-written doubles, counted and uncounted, both project types:
  `tests/Unit/Component/DoubleExistence{Closed,Open}{Counted,Uncounted}Test.php` (`FakedControl` doubled by
  `FakeFakedControl`, `MockedControl` by `createMock()`; the test code inside the analysed paths).

## A protected property holding a form, coordinator's defaults of 2026-12-11 (owner to confirm)

- **Closed project: closed where no counted subclass accesses the property.** A subclass may change what the property
  holds without writing it (`$this->form->addText('x')` reads `form`), so counting the writers
  (`Finality::writersOf()`) is not enough: `TracedFormShapes::subclassMayAccess()` asks `Finality::accessorsOf()`, the
  counted subclasses whose code names the property at all (`->p`, `?->p`, `::$p` that is no method call; a dynamic
  name and a trait the index does not know count for every property; a generated double has no code of the project
  and accesses nothing). The dependency is the writes key (`dependency($class, $file, true)`): an edit of a subclass
  body starting or stopping to access the property re-analyses the reader
  (`PropertyAccessInvalidationTest`). Where the index does not answer, the property stays open.
- **Open project: the strict reading** (R4, 2026-12-08; OWNER-CONFIRMED 2026-12-11: "Ok. But still cover protected
  property defined in a child and read by a parent", below): a protected property of a concrete class holds what the class
  and its parents write, subclasses known or not; one of an abstract class stays open (its objects are subclasses the
  project may not see, R2). Moved: `PropertyFormVisibilityOpens.php` (the protected form of a concrete class is no
  longer open in the default open project).
- **Public properties stay as ruled**: open, code outside the class may write them.
- Fixtures: `DumpTypeSubclass{Closed,Open}/MSubclassRows.php` (`MSubclassRowsHolderControl`: `$held` no subclass
  accesses, `$touched` one adds to; `MSubclassRowsAbstractHolderControl`).
- **A property declared in a subclass and read by its parent** (the owner's coverage request, 2026-12-11). PHP lets the
  parent read a protected property a subclass declares; PHPStan types the read only through a `@property` tag of the
  parent, otherwise it reports `Access to an undefined property` and the value is no form, so nothing of the form is
  answered (unchanged, `MChildPropertyUndeclaredParent`; OWNER-CONFIRMED 2026-12-11 for both project types:
  "Acceptable"). Where the tag types it, the read was
  unanswered before (no finding, values `array<string, mixed>`); now `TracedFormShapes::subclassProperty()`
  (`computeProperty()` for a class not declaring the property) applies the table of 2026-12-08:
  - closed project, lax: the join of the concrete scanned subclasses (`SubclassUniverse`), each declaring the property
    accessibly (itself, a class between, a trait) giving its own answer (`computeProperty()`, whose
    `subclassMayAccess()`/`Finality::accessorsOf()` judge that subclass's own subclasses; the parent's methods are among
    its methods, so what they add counts), one not declaring it (or declaring it private) and the class's own objects
    of a concrete class giving no form (the read fails there), an anonymous subclass or one without an answer an open
    branch. One subclass: its fields certain, others "does not exist"; two: the common fields certain, the others "may
    not exist"; a sibling without it: every field "may not exist". The forms findings name no subclass (the shapes
    carry no reasons naming one, as for the component rows of forms). The answer records the class's hierarchy value and
    reads every subclass's files;
  - open project, strict (the components' rows mirrored exactly: R2 and row 5 for an abstract class, rows 3 and 4 for a
    concrete one; OWNER-CONFIRMED 2026-12-11, the concrete parent's fields certain "does not exist" as the component
    rows are): an abstract class's property may hold anything a subclass elsewhere puts there (open, `SUBCLASS`:
    every field "may not exist"); a concrete class's holds nothing it does not define, every field "does not exist" as
    a component only a subclass adds does, opened (`PROPERTY_WRITE_UNMODELLED`) where the class's own code may change
    the form (`PropertyFormAccess::onlyReadsProperty()`: anything but a read by name, `->values` or a reading method);
  - no answer where `__get()` may answer the read: a `__get()` other than SmartObject's, or SmartObject's reaching a
    getter (`get<Name>()`/`is<Name>()`, `MagicProperties::getter()`), in the class or, closed, in a subclass not
    declaring the property (an open branch then); nor for a final or a vendor class. An abstract getter
    (`abstract public function getForm(): Form`, the contrast) stays unanswered in both project types: the read of
    `$this->form` through it and `$this->getForm()['x']` report nothing.
  `TracedFormShapes` format 35. Fixtures `DumpTypeSubclass{Closed,Open}/MChildProperty.php` (one subclass, two
  assigning different forms, a subclass and a sibling without it, a trait, a concrete parent, a concrete parent adding
  a field itself, the getter); invalidation `ChildPropertyInvalidationTest` (closed: an edit of the subclass adding the
  field re-analyses the parent and the subclass, a sibling appearing the parent and the sibling; open: the edited file
  alone).

## Templates outside the analysed paths, 2026-12-11

The owner's principle: "check the header of files outside analysed paths"; on exclusion: "phpstan completely ignores
excluded paths, we should do so too". The rest are coordinator's defaults (owner to confirm).

- **A reachable template outside `paths` is read for its header**, never analysed: its declarations, blocks and their
  parameters, and its `{import}`/`{layout}` chain make the include contract as for an analysed target; nothing inside
  it is reported. Vendor templates the same, read-only (no store is written for them).
- **An excluded template is not read**: PHPStan's scan excluder decides (`excludePaths.analyseAndScan` and the plain
  list); the include is `orisai.nette.latte.unknownInclude`, "is excluded from the analysis", as a class in such a path
  is unknown to PHPStan (OWNER-CONFIRMED 2026-12-11, the finding kept: "I'd rather still warn about the blind spot (you
  would get a report of usage of an unknown class from excluded file as well)"). A template excluded from analysing
  only (`excludePaths.analyse`) is scanned by PHPStan, so it stays an include target whose header is read
  (OWNER-CONFIRMED 2026-12-11: "Agreed").
- **Unknown stays unknown**: a target that does not exist, is not a `.latte` file, or lies above the project root is
  not guessed.
- **Invalidation by content** (OWNER-CONFIRMED 2026-12-11: "Keep the hash"): the readers track the outside file's
  content hash, so a body-only edit re-analyses them too; a header digest would parse the file on every warm run.

## The renderer's template property is the Latte domain's, coordinator's defaults of 2026-12-12 (owner to confirm)

The tracing core keeps `$this`'s fields since its step 8 (orisai/phpstan-trace 91b2f1d). The Latte domain names what
two kinds of property of the renderer hold itself: its own template (`$this->template`, `TemplateTraceState::OWN`)
and an engine property (`engine:property:<name>`), each one object in every method of the class, so what one way in
registers on it the others see (`withExternal()`, the class-wide registrations). With both answers kept, a read of
the property answered the domain's name and the object the core saw stored, which the domain takes for either of two
template objects: a constructor creating the template with `TemplateFactory::createTemplate()`, storing it into the
property and assigning every variable made each of them possibly undefined at the render ("assigns it only
conditionally in …::prepareTemplate()"), and an engine created in the constructor lost its filters and the variables
of its renders (certain findings, false).

- **A field the domain names is the domain's** (the core's rule, orisai/phpstan-trace `Values::isNamed()`): the core
  keeps nothing stored into a field of `$this` whose read the domain answers, and the read answers the domain alone,
  as before step 8. Every other field of the renderer is the core's: a template stored into one is open from the
  store on (`CallableFact::OPEN_STORED`), as before.
- **A template stored into the renderer's template property is adopted**: what the path registered on it before the
  store is registered on the renderer's own template too (`TemplateRegistry::orWith()`, certain where either has it
  certainly), so `$t = $factory->createTemplate(); $t->a = …; $this->template = $t;` defines `$a` at the render
  (before, it was certainly undefined). What was registered on the replaced template stays, as the property's reads
  always answered the one own template.
- **The adopted object brings its file, 2026-12-13 (coordinator's default, owner to confirm; supersedes "its file is
  not adopted" above).** The own template's file was still the one the path had set on it, the convention one where
  none, so `$t->setFile(__DIR__ . '/x.latte'); $this->template = $t; $this->template->render();` rendered no known
  file and `x.latte` was tied to the renderer only as a candidate. Now the store makes the stored object's file the own
  template's (`LatteTraceHooks::adopted()`, `TemplateRegistry::withObjectOf()`), with the setFile() site that set it,
  and where it was created (its class and the control it was created for, `getCreations()`); a stored object with no
  file leaves the own template with none (the convention one). The certainty rules are the variables': a later
  `setFile()` on the own template replaces the file; a store on some paths only brings the file on those paths, the
  others keep theirs (the file is a path variable, so the paths stay apart); a store of an object the trace does not
  follow keeps the file and opens the variables as before (`OPEN_REPLACED`). A local holding the one stored object
  holds the own template from there on (`$this->template = $t; $t->a = 1;` defines `$a`, before certainly undefined),
  and a local holding the replaced template no longer does; the stored object's own openings as a stored value
  (`OPEN_STORED`) are dropped, as it is the own template now. Not done: a local of a calling body holding the stored
  object (only the storing body's locals are rebound), a store of one of several objects (`$this->template = $c ? $t :
  $u`) rebinds no local. Pinned by `RendererTemplatePropertySpawnTest::testAnAdoptedTemplateBringsItsFile`.
- **Constructor-written state at a render** is the lifecycle's: every way into a renderer runs its constructor first
  (`Lifecycle::constructed()`), so what it registers on the own template is defined where it does so on every path
  reaching the render (a path leaving it by a throw reaches no render), possibly where only some do; a method no
  lifecycle path calls registers possibly (`Prepared` in `RendererTemplatePropertySpawnTest`).

## A factory declaring classes beside its forms, coordinator's defaults of 2026-12-12 (owner to confirm)

- **Governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13)**: the body narrowing of a non-final class's factory in an open project is a listed
  violation ([lsp-violations.md](lsp-violations.md), "A factory of a non-final class is typed by its body").
- **A read of a component is every class the factory's body or declaration gives it.** The forms trace answers the
  forms a `createComponent<Name>()` body returns and drops what else it returns, so `$this['form']` of a factory
  declared `@return UiForm|TextInput` (PHPDoc alone, a wider native type or none) returning `new TextInput()` on some
  paths was `UiForm{}` alone, while the component tree, reading the same body, answers both classes; a native union
  `UiForm|TextInput`, `@return static|UiForm` and `self|UiForm` were narrowed the same way. A class the factory's
  return type (as PHPStan resolves it, the PHPDoc where valid) names beside the forms, related to none of them, is now
  a component the read may give (`ComponentModelAccessDynamicReturnTypeExtension::withDeclaredOthers()`), the forms
  keeping their shapes; a supertype (`IComponent`, `Control`) or a subclass of the form adds nothing. Only the
  factory of the name counts, not a container's generic `createComponent()` (a Kdyby replicator's row class is no
  other class of an own child).
- **The body decides where it returns fewer classes than it declares** (the ruling "A component that is no form has
  its class on the trace" applied): a factory declared `@return UiForm|TextInput` returning only `new UiForm()` is read
  as `UiForm{}`, the component tree narrowing the declared union to the class the body creates, as PHPStan itself
  reports the declared `TextInput` as never returned. In an open project a class that is not final is read as written
  (R1 of 2026-12-08): a subclass the analysis does not scan may override the factory within its declared type, and
  that is the open-project trade-off of the shapes, not a proof. No certain finding rests on the narrowing alone: the
  certain clone of `$this` inside a presence check needs a final class or a closed project with no scanned subclass
  declaring the factory (`ClonedChildren::deferredAt()`), and `CheckedUnion` stays possible.
- Fixtures: `tests/Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php` (PHPDoc union, wider and
  narrower native type, invalid narrower native type, body returning one member in a final and an open class, a
  generic class, a template, `static`, `self`), `DumpTypePhp84/FactoryDeclaredNativeUnion.php`; the parity exception
  of `CheckedUnion.php:16` is gone (`ComponentTreeParityTest`).

## A read on an abstract class is what its factory declares, or what its subclasses give, coordinator's defaults of 2026-12-13 (owner to confirm)

- **Governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13)**: the open half is consequence (a), the declaration as the contract, and LSP-compliant;
  the closed half is consequence (b).
- **The narrow answer came from the forms trace's abstract join** (`TracedFormShapes::computeAbstract()`): an abstract
  class whose `createComponent<Name>()` is abstract (declared, required by an interface or a trait) has no answer of
  its own, so its answer was its concrete scanned subclasses' forms joined — in an open project too, starting from a
  classless open shape — and a subclass giving no form (`new TextInput()`) dropped out of the join. `$this['form']` of a
  factory declared `IComponent` read as `Form` where the component tree answers `IComponent` (open) or
  `Form|TextInput` (closed); a factory declared `Form` read as the one subclass's own form class (`MyForm`), and a name
  only a subclass declares as that subclass's component (row 3/5 of 2026-12-08 in an open project).
- **Open project: what the declaration says** (R4, a parent reads only what it or its parents define). An abstract
  factory, or a name the class does not declare, is answered by the factory's declared return type alone: a forms
  container class is an empty shape of that class, open for a subclass (`declaredForm()`), anything else is no forms
  answer, so the read is the declared type (`IComponent`, `mixed` for an undeclared name). The scanned subclasses add
  nothing, so neither their forms nor their classes narrow the read.
- **Closed project: the union of what the concrete subclasses' factories give, the forms keeping their shapes.** The
  forms join stays (a subclass giving no form is an open branch of it); the read is that join with every class the
  component tree proves beside it, related to none of its classes (`ReadNarrowing::widened()`, the general form of
  `withDeclaredOthers()`): `Form{}|TextInput`. A read whose Forms answer is narrower than the tree's classes is widened
  to them wherever the tree knows its classes, in a template too (`RendererReadTypeResolver`); a class the Forms
  answer names that the tree does not (a `@form-adds` tag's class) is kept as before.
- **What was certain on it** stays provable: in an open project no finding on such a read was certain before (the
  shape was open for a subclass), now the read is the declared type (PHPStan's own `offsetAccess.nonOffsetAccessible`
  on `IComponent`); in a closed project a missing field is certain only where every concrete subclass gives a form
  lacking it (all-forms family, a sole subclass through an interface or a trait), a mixed family's field read is
  PHPStan's error on `Form|TextInput`; the clone inside a presence check is judged by the tree as before
  (`ClosedOverride*`/`CheckedOverride*` unchanged).
- **The template reads as the PHP does** (owner, 2026-12-13: "Yes, same logic"). Until then the template of such a
  control was read per concrete scanned renderer in an open project too, so `$control['form']` gave
  `AppForm|TextInput` from the subclasses while `$this['form']` in the control was `IComponent`. Now, in an open
  project, a renderer of a template whose class extends another renderer of the same template is no renderer of its
  own: the parent, abstract or not, stands for it, and the template's reads and their existence are the parent's read
  (`TemplateRenderers::classesOf()`, used by `RendererReadTypeResolver` and `TemplateComponentExistenceRule`). Kept:
  renderers not related by inheritance are joined as before (no subclass evidence), and a final class rendering a
  template through an inherited `render()` that only it reaches (the file named by its own method) is the renderer,
  with its precise read. A closed project is unchanged, the join of the concrete renderers. Silenced in an open project,
  listed in [lsp-violations.md](lsp-violations.md) (L4): the template checks that rested on the subclasses' types (a
  form's fields, methods of the subclasses' component classes); a name every scanned subclass declares is
  `possiblyNoSuchComponent` on the base (R2); a name nothing declares on an abstract base is possibly missing instead
  of certain; the tips name the class's reasons instead of the renderers. The Latte–Forms bridge's `FormPairing`
  reads the discovery records itself and is not changed. Fixtures: `AbstractRendererReadSpawnTest` (abstract with an
  abstract factory, a non-final class whose concrete factory a subclass overrides, a name only the subclasses declare,
  a final class naming the file through an inherited `render()`, unrelated renderers sharing a template, both project
  types), `TemplateComponentReadsTest` and `TemplateComponentTipsSpawnTest` (both project types; the tips test with
  unrelated renderers too), `TemplateReadNarrowingSpawnTest` (the open differences of `shared.latte` gone, an unrelated
  pair added).
- Fixtures: `tests/Unit/Forms/Component/Fixtures/DumpTypeSubclass{Open,Closed}/MAbstractFactoryRead.php` (all-forms,
  mixed, interface, trait, no concrete subclass, declared form with a subclass's own form class, a name only a subclass
  declares), `MAbstractFactoryFields.php` (the field findings), `tests/Integration/LatteComponent/
  AbstractRendererReadSpawnTest.php` (the template of such a control); the six parity exceptions are gone and
  `ComponentTreeParityTest` runs in both project types.

## A class without a lifecycle, coordinator's defaults of 2026-12-12 (owner to confirm)

A class rendering a template that is neither a control nor a presenter has no lifecycle: an outside caller may run
any of its public methods after the constructor, in any order and any number of times. Each public method was a way
in of its own, so a render did not see what another method registered on the own template, and a variable only
that method assigned was certainly undefined (false).

- **What any public method registers is possible at every render** (`RenderContextTracer::contextsFor()`, joined as
  `withExternal()` joins a control's methods no lifecycle path calls): the rendering method's own registrations too,
  as it may run again; what the constructor registers on every path stays defined, what nothing registers undefined.
  A private or protected method counts through the public methods calling it. The cost stays one join per path
  returning from a way in.
- **A public static method creating an object of the class is a way in** (`new self`, `new static`, the class's name),
  and the template of that object is the renderer's own there (no other renderer object exists in a static method),
  so a static factory's `$created->template->x = …` is possible at a render; in a control or a presenter such a
  method is one no lifecycle path calls.
- **A store into the own template property in a method run from outside replaces the template before any render may
  come** (`LatteTraceHooks::getReplacements()`): nothing registered is certain at a render of the class. An object
  the trace does not follow stored into the property (a setter's parameter) opens the template from the store on
  (`CallableFact::OPEN_REPLACED`) and leaves what was registered before possible only; a template the trace follows
  is adopted as the ruling above says. The replacing method's own render after the store is lowered too (sound, not
  precise).

## A template the trace cannot see created, coordinator's defaults of 2026-12-12 (owner to confirm)

A template created by a template factory the constructor was handed as a parameter
(`__construct(TemplateFactory $f) { $t = $f->createTemplate(); … }`) was no template the trace followed: the
recognizer types a receiver from the AST and reflection alone, which reach a property, `$this` and a call's declared
return but no parameter or local, so the template only it rendered was an orphan with every variable certainly
undefined (false).

- **A factory the frame types creates as one a property holds**: a `createTemplate()` the recognizer does not trust is
  asked again with the receiver typed in the frame (`AssignedValueTyper`, parameters, locals, array items, nullsafe and
  static calls); its template is followed exactly, a variable nobody assigns certainly undefined.
- **A creation the trace cannot attribute is open, never an orphan**: a `createTemplate()` on a receiver nothing types,
  or on an interface whose method declares no template, and a local typed as a template the trace holds no object in
  (a parameter, an unread call's result) are template objects whose variables, filters, functions and tags are open
  (`CallableFact::OPEN_UNATTRIBUTED`). A receiver typed as a class whose `createTemplate()` has a body is left to the
  core, which follows the body; one declaring a return type that is no template creates no template.
- Not checked: the template class argument of such a creation (`$f->createTemplate(null, MyTemplate::class)`) reaches
  the render context's creation, but `TemplateClassCandidates` reads the AST only and does not see it.

## The template factory's variables of a template naming no class, coordinator's defaults of 2026-12-13 (owner to confirm)

Governed by [the general principle of 2026-12-13](#we-follow-calls-to-prove-them-open-and-closed-projects-owner-confirmed-2026-12-13): the `<Name>Template` contract is read for the scanned renderer's own name, which a subclass
elsewhere does not share ([lsp-violations.md](lsp-violations.md), Latte).

`Control::createTemplate()` hands the factory the control (`$this`), and the factory writes `$control`, `$presenter`
(when attached), `$user`, `$baseUrl`, `$basePath`, `$flashes` to the properties the class it creates declares
(`$value !== null && property_exists()`, 3.1's `createTemplate()`, 3.2/3.3's `injectDefaultVariables()`). A control
or presenter naming no template class (`$this->template->setFile()`, `getTemplate()`, a local, `render($file)`) got
none of them without `latte.templateFactoryContainerLoader`: the ladder's `Template` floor declares nothing, so PHPStan
reported every one `Undefined variable` (certain, false for `$control` and `$flashes` on every line, for a presenter's
`$presenter` too), and so did a control's `$presenter` on 3.1, where the untyped property always exists.

- **A fallback rung is the class Nette creates** (`FactoryProvidedVars::createdClassOf()`): Nette's
  `formatTemplateClass()` `<Name>Template` where that template class exists, else the factory's class, `DefaultTemplate`
  where no factory is read (its default on every supported line; a `latte: templateClass:` the analysis does not read
  is the limitation the user guide already names). The `<Name>Template` is a typed template class, so it is the
  contract (ruling of 2026-11-30). A presenter's `<Name><Action>Template` and a hook a class outside the project
  overrides: the factory's class.
- **A key the factory is not known to write is never certainly undefined**: an untyped property (3.1) is nullable, a
  typed one without a default (3.2+) possibly undefined with the reason and typed as declared (never null where
  defined: PHPStan then reports `=== null` always false, the variable's defined branch): a plain control's
  `$presenter` (`the template factory sets it only while X is attached to a presenter`), both control-axis keys of an
  `other`/absent `createTemplate()` shape, and `$user`, `$baseUrl`, `$basePath` without a container read. Certainly
  undefined stays where it is proved: no control passed (3.2+), a container wiring no such dependency (3.2+), a template
  class not declaring the property. This replaces the "nothing claimed" of the control axis, whose stated reason (a
  nullability error instead of `variable.undefined`) assumed no finding.
- Not done: a control's `$presenter` where the template properties prove attachment (`TemplatePropertyJudge::
  attachment()`): it is possibly undefined there too ([follow-ups](follow-ups.md#latte)).

| variable | control (any shape) 3.1 / 3.2+ | presenter 3.1 / 3.2+ | before, every line |
| --- | --- | --- | --- |
| `$control` | defined / defined | defined / defined | certain undefined |
| `$presenter` | null / possibly | defined / defined | certain undefined |
| `$user`, `$baseUrl`, `$basePath`, no container | null / possibly | null / possibly | certain undefined |
| the same, a container wiring none | null / certain | null / certain | certain undefined |
| `$flashes` | defined / defined | defined / defined | certain undefined |

`FactoryVariablesRendererShapeSpawnTest` pins it per shape, project type and container.

## Form macros in templates, owner's rulings of 2026-12-13

- **An empty form is a proven shape** (OWNER-CONFIRMED 2026-12-13: "The case itself might be rare, but reporting on an
  empty form might show that analysis failed and thinks that shape is empty while it is not. Build it."). The
  Latte+Forms bridge closed no shape holding nothing (the "nothing modelled" half of its certainty gate); a shape with
  no unknown reason is now closed whatever it holds, as the Forms extension's own reads already treat it
  ([forms.md](forms.md#a-closed-empty-shape-is-a-defect-until-proven)). Proven empty: every statement creating the form
  read, its constructor included, no add, no unread call receiving it before the render (`return new AppForm();`, a
  constructor only configuring the form, a helper adding nothing, a generated factory's `create()`). Not proven, and
  open with its reason: a container an unread factory creates (`unresolved_origin`), a form handed to an unread call or
  built by a constructor calling what the trace does not read (`unfollowed_call`), a bail-out (`trace_budget`).
  Fixtures `FormMacroEmptyFormSpawnTest` (both ways) and the matrix rows `Empty` (every name now `unknownControl`) and
  `AbstractEmpty` (closed project: the missing names certain, the subclass proven empty no longer opening the join).
- **No silent rows: a possibly level** (OWNER-CONFIRMED 2026-12-13). Where the pairing resolved a form, or a set of
  forms, the name is among the fields none of them is known to hold, and a shape is open, the bridge reports
  `orisai.nette.latteForms.possiblyUnknownControl`, the tip naming why with the reason codes the forms findings print
  (`subclass` only in an open project). The type rules follow (`possiblyContainerAsControl`,
  `possiblyControlAsContainer`, `possiblyLabellessControl`), on real contradicting evidence only: a form on which the
  name IS of the other kind. A family case (known on some forms, missing on others) is possibly, the tip naming the
  forms lacking it. Nothing resolved stays silent; no certain finding is downgraded. Before: the bridge built no type
  of its own, it read the Forms extension's traced shapes (`FormShapes::shapeOf()` per linked renderer) and dropped
  every open one — `ResolvedForm::lookup()` answered UNRESOLVED for a shape with any unknown reason and `AbsenceJoin`
  went silent on UNRESOLVED or on a form holding the name, `LatteFormsRule` skipped a site with an unresolved
  renderer, and the certainty gate closed no empty shape. Defaults of the implementation, owner to confirm:
  - a linked renderer resolving no form beside resolved ones makes the finding possibly (`The form of X is not
    resolved.`), not silent;
  - one finding per reference: where some form contradicts the macro the type finding is reported, its tip also
    naming the forms lacking the name, and the absence one is not; a name of a different wrong kind on each of two
    forms is one finding per kind, the other form named as `It does not fit the macro on … either.`;
  - a name a pending absence judgement (first-party adds outside the builder) may not clear is possibly, the tip
    naming the adds (`Code outside the method building the form may add it: …`);
  - the message wording (`may not exist`, `may be a container`) and the tip sentences, listing at most three forms
    per sentence.
- **Nested names follow PHPStan's nested offset on an array shape** (OWNER-CONFIRMED 2026-12-13). Probed on PHPStan
  2.4.0: a missing outer key of a sealed shape is one `offsetAccess.notFound`, the nested access reports nothing (the
  value is an error type; level 9 adds only `nonOffsetAccessible` on mixed); `$a['known']['missing']` on `array{known?:
  array{name: string}}` reports "might not exist" for `known` and a certain "does not exist" for `missing`;
  `$a['missing']['name']` on it reports the outer offset alone; an unsealed outer reports an unknown key as "might not
  exist" and nothing nested, a known key's missing inner key certainly; an unsealed inner reports "might not exist"
  for the inner key and nothing deeper. The bridge gives the same number and level: a name below a `{formContainer}`
  a form provably lacks is not judged on that form (`{formContainer missing}{input name}` used to report both
  `missing` and `missing.name`), a container a form possibly lacks (open) makes the finding below possible with its
  reasons, no form left to judge is silent, and a hop through a container or replicator only some paths attach is
  followed for the verdicts (the typing keeps the bare container there). Default, owner to confirm: the possible
  absence of the conditionally attached container itself (PHPStan's "might not exist" for `known`) is not reported,
  as a conditionally added field never was.

## Names a loop or a choice gives

Seen on a consumer application right after the Latte-forms bridge gained its possibly level: a form adding buttons in
`foreach ($presets as $presetName => [$caption, $presetKey])` over a local array literal was opened by `dynamic_name`,
so every `{input presetAll}` of its template was `possiblyUnknownControl`. The rulings it rests on: "Soundness over
precision", "Precise optional key over an open shape" and "Conditional means maybe" (Soundness).

- **A name among a few known ones is an optional key, the form stays closed.** An add whose name is provably one of at
  most eight names adds each as `name?` and opens nothing; more names open the container for `DYNAMIC_NAME` as before.
  Provably one of: the key or the value (destructured too, by the literal keys leading to the variable) of a foreach
  over an array known item by item (an array literal, a class constant, a local or bound parameter every write of which
  is one and whose items nothing writes or may take by reference), either arm of a ternary, and in first-party code
  PHPStan's union of constant strings for the argument where no local it reads is written in a way PHPStan types
  imprecisely (forms.md, "Names PHPStan types"). The same add call gives every name the same control class; what a
  destructuring feeds the label does not matter. Consumers: `{input presetAll}` is silent (a conditionally added field
  never was a finding) and `{input nope}` on the now closed form is a certain `unknownControl`; a handler's
  `$values->street` reads a nullable value, as for any optional field, and a plain one where the loop is unrolled
  (below). Pinned by `MatrixAssert/LoopNames` and
  `FormMacroLoopNamesSpawnTest`.
- **Certain presence where the core unrolls the loop.** Every key is provably added exactly once only when the loop
  variable is bound item by item, which the core does for a foreach whose body leaves early nowhere and writes no loop
  variable (`TraceHooks::iteratedItems()`, `ComponentTreeModel::iteratedItems()`). The items are known scope-free for an
  array literal, a class constant, a parameter bound to a known array and a local assigned one once before the loop.
  Else, in first-party code, each constant array PHPStan types the expression as is one variant (`typedItems()`), so a
  conditionally appended, written or unset array is known too. PHPStan's type is taken only where no element is taken
  by reference, iterated by reference, destructured into or handed to a call (`referencesItems()`), because PHPStan
  types those imprecisely. PHPStan's constant types are trusted, PHPDoc included. An item in every variant is certain,
  one in some is optional. Each name the body adds is then certain; a catch around the loop sees each name optional.
  Pinned by `MatrixAssert/LoopNames`, `MatrixAssert/LoopNamesCertain`, `MatrixAssert/LoopNamesTyped`,
  `KnownLoopAddsSpawnTest`.
- **An enum's cases are known item by item** (`EnumCases`): `cases()` lists each case in order, more than eight leave
  the names dynamic. A name read off a case is its `->name`, its `->value`, or what a method of no parameters returns
  for it. The method's body is read when it is one `return match ($this)`, one `switch ($this)` of returns or one
  constant array indexed by `$this->value` or `$this->name`; else PHPStan's single constant return type is taken.
  An int-backed `->value` is an integer, a name only where code makes a string of it: `(string)`, `strval()`, a
  concatenation, an interpolated string, or a `sprintf()` PHPStan folds to constant strings (first-party code). A bare
  int argument is no name: Nette's `$name` is a string, so it is a `TypeError` under strict types (PHPStan reports
  `argument.type`); the coercion of a file without strict types is not modelled, the name stays dynamic.
  Pinned by `MatrixAssertPhp81/EnumNames` and `ComponentNamesRuntimeParityTest`.
- **A body that may skip or stop an iteration** (`continue`, `break`, `return`, `throw`) adds each name optional, the
  same as a loop the core cannot unroll: nothing else is added, so the form stays closed. Above the core's bound
  (eight items) the names are dynamic as before.
- **An array that may change is not known scope-free.** An element written, appended or unset leaves the names to
  PHPStan's type. A by-reference foreach over it or the array handed to a method, a static call or a `new` leave its
  names dynamic, because PHPStan keeps `array{'a', 'b'}` after `foreach ($names as &$one) { $one .= '_x'; }`.
- **An empty known array adds nothing** and opens nothing.
- **A name PHPStan types as constant strings outside a loop** (`'preset' . ucfirst($key)`, `array_keys(self::X)`, a
  method declaring `@return array{a: string, b: string}`) is read like a local with several literal writes: each
  optional. A method returning a literal but declaring only `array` stays dynamic (PHPStan does not infer it, and the
  name reading reads no other body).

## A numeric name

Nette's name rule (`^[a-zA-Z0-9_]+$`) admits a name of digits, `'1'`, `'01'`, `'1e3'`; `'1.5'`, `'-1'` and `' 1'`
throw at registration. PHP keys an array by the integer of a canonical decimal string, so the container's components,
the values and every map of names keyed by them carry `1` for `'1'` and keep `'01'` a string.

- **A name is a string everywhere it is read.** A map keyed by names is typed `array<int|string, …>` and its key
  cast back at the read (`(string) $key`, `array_map('strval', array_keys(…))`); names sort as strings
  (`SORT_STRING`), so the order does not depend on which keys PHP made integers.
- **An int offset is the name of its decimal string.** Nette's `ArrayAccess` casts it (`$form[1]`, `$form[1] = …`,
  `isset($form[1])`, `unset($form[1])`); `ComponentPath::offsetNames()` and `offsetName()` read an offset so. A call
  taking the name (`getComponent()`, `addComponent()`, an add method) is typed `string`: an int there is a `TypeError`
  under strict types. phpstan-nette's stub declares the container `ArrayAccess<string, …>`, so the form's type takes
  an int offset as the string before PHPStan's own offset checks see it.
- **No factory answers a numeric name**: Nette calls `createComponent<Name>()` only for a name `ucfirst()` changes.
- The values carry the integer key as PHP does: `$values->{'1'}`, `$values['1']` and `$values[1]` read the same field,
  `getValues('array')` is `array{1: …, '01': …}`.
- Pinned by `MatrixAssert/NumericNames`, `DumpType/NumericNamesResolve`, `ComponentExistenceRuleTest`
  (`NumericNamesControl`), `FormMacroNumericNamesSpawnTest` and `ComponentNamesRuntimeParityTest` (Nette's behaviour
  on the installed line).

## A template parameter is what its callers pass, coordinator's defaults of 2026-12-13 (owner to confirm)

A method taking the template in a parameter was an entry whose template the trace held nothing of: in an open project
a variable only the callers assigned was certainly undefined where the class qualified, and a class whose file creates
no template and no engine was not walked at all, so its template was joined over the traced callers only — its answer
depended on file layout (false in both directions).

- **A class with a first-party method taking a template parameter qualifies**; a static such method is an entry too;
  the parameter of an entry is a held template, open (`OPEN_UNATTRIBUTED`).
- **In a closed project, and for a private method in an open one, the method's template is the join over its call
  sites**: every caller assigns → defined, some → possibly undefined with a tip naming a caller that does not, none →
  undefined ([latte.md](latte.md#a-template-parameter)).
- **Any call site the analysis cannot attribute keeps the method open**: a string or first-class callable naming it, a
  DI configuration calling it, a call outside a named method, a caller passing a template it does not follow, a magic,
  attributed, lifecycle or vendor-declared method name, a body writing the parameter.
- **A call on a receiver proven to be of an unrelated class, or in a body no way in reaches, is no call site**
  ([an uncalled method](#an-uncalled-method-renders-only-where-a-call-may-enter-it)).
- **No call site**: in a closed project the method renders nothing ([an uncalled method](#an-uncalled-method-renders-only-where-a-call-may-enter-it)).
- **One hop, or any number of generic ones**: a call site counts only as the outermost entry of a chain; two methods
  passing the template keep it open, unless the relay's `@orisai-latte-generic-render` says it passes on what its
  callers pass — then its call sites stand for the site inside it, recursively; an untagged hop is a boundary
  ([latte.md](latte.md#generic-renders)).
- **A generic render in an open project is checked at each visible caller**: the template keeps its findings, as
  outside callers are unseen, and each call passing a followed template reports at the call what the template reads that
  the call does not assign; nothing only callers assign becomes certain in the template. A tag naming no template
  parameter the method renders or passes on is a finding, not ignored.
- **A non-private method in an open project stays open**: the compliant stopping point
  ([lsp-violations.md](lsp-violations.md#l8-a-template-parameter-of-a-non-private-method-is-open-compliant)).
- **A constructor storing its template parameter into the template property** (promoted too) replaces the template.

## An uncalled method renders only where a call may enter it

Outside code may call a public or protected method of an open project, but nothing outside calls a closed project's
code, so there an uncalled method is no way to render. Calls are counted as shipmonk/dead-code-detector counts them,
so a method is thrown away only where the absence of a call is provable. The component and forms domains apply the same
rule ([outside adds by instance](#outside-adds-by-instance)); Latte's details are in
[latte.md](latte.md#a-method-no-call-reaches).

- **Entries**: a public method of a renderer that is neither a presenter nor a control, and a method of a presenter or a
  control no lifecycle path enters.
- **`@api` is a way in**: a method `@api` marks — on itself, on its class, or on an ancestor or interface declaring the
  method itself, inside the analysed paths — may be called from outside in a closed project too, as
  dead-code-detector reads `@api`: it stays an entry, and a template parameter of it stays open.
- **Not entries, the framework calls them**: magic methods, lifecycle and factory names, methods with an attribute,
  methods a vendor ancestor or interface declares, test code, magic accessors of a class with `__get()`/`__set()`, and
  methods a DI configuration names.
- **An open project**: a public or protected entry is a way in of its own.
- **A closed project, and a private entry in any**: an entry renders only where a call may enter it.
- **A possible call**: a receiver of no known class (`mixed`, `object`, no type), the class, a subclass inheriting the
  method, an ancestor or interface of the class, or an interface a subclass may implement.
- **Also possible calls**: a name an expression builds, a string or first-class callable naming the method, a call in a
  template, and `ReflectionClass::getMethods()`.
- **No call**: a receiver proven to be an unrelated class or no object.
- **A call counts where its body may run**: a method only dead methods call is dead too, as is a cycle nothing else
  calls.
- **A method no call may enter contributes nothing**, so a template only it renders is an orphan.
- **An orphan reports only what holds however it is rendered**: the orphan finding, naming the uncalled methods
  rendering it, and what its own source or declarations decide (syntax, unknown tags, includes and classes, the types
  of a `{templateType}` or `{parameters}`). What a renderer decides (its variables, filters, functions, providers and
  blocks), and what its includers pass it, is not reported: the template has no renderer, so one finding says so
  instead of one per variable. Suppressing needs proof, so only a template the per-file verdict proves orphan is
  quiet; a template of a directory holding a convention candidate keeps its findings.
- **The method itself is not reported**: dead code is dead-code-detector's.
- **A receiver is typed as PHPStan types it, PHPDoc included**: an object of an unrelated class is no call, of the class,
  an ancestor or an interface one; a type an object of no known class may be (`mixed`, `object`, an unbound template
  type, a union holding one) is any object, which only keeps more methods alive. A template type counts as its bound,
  as every object it stands for is of it.

## The tracing core's public API, 2026-11-29

- **The domains use only the core's public API** (applying "The tracing core is framework-neutral" to the extraction
  of the core, [trace-extraction.md](trace-extraction.md)): no class outside `Tracing` depends on a core class
  `tests/Architecture/TracingApiTest.php` does not list; the listed classes are those without `@internal`, so a new
  core class is internal until it is added there and a widening is always a deliberate edit of that file. The core's
  neutral support lives in `Tracing\Support`, which the core rule covers (`Composer\InstalledVersions` allowed; since
  2026-11-29 it lives in `trace/` as `OriPhpstan\Trace` and depends on no Nette package).
- **Tests of a dependent reading the core's internals use an ignore, not a public test seam** (coordinator's default,
  2026-11-29; OWNER-CONFIRMED 2026-12-04: "I generally agree with everything including your recommendations"): a pin over `SummaryBuilder` or `Ir\Node` in phpstan-spaghetti is a test of internals, not API; its
  PHPStan configuration ignores the internal-class use for that test only.

## The tracing core's names and options, 2026-11-29

- **The core's keys are `orisai.trace.*`** (owner, 2026-11-29: "rename the tracing keys in config to orisai.trace.* as
  proposed. phpstan-spaghetti should have its own keys under orisai.spaghetti"): services, tags, options, result-cache
  meta keys, the `traceDump` rule identifier and the store directories (`%tmpDir%/orisai-trace/…`) of the core are
  named `orisai.trace.*`; the model words and `dumpTrace()` live in `OriPhpstan\Trace\Model` and
  `OriPhpstan\Trace\Testing`. The core validates its own options (`Tracing\TraceConfiguration`), never through
  Nette's `Configuration`. The table of every renamed name is in [trace-extraction.md](trace-extraction.md#step-1-every-name-that-changes).
- **`latte.firstPartyPaths` is removed, the first-party code is the configured `paths`** (owner, 2026-11-29: "replace
  and remove the latte.firstPartyPaths option. Before release, we don't really want compatibility for library users.
  Btw, do we still need this option or is it the same as analysed paths?"). Answered: its default was `%paths%`, which
  every domain's universe already reads (`RegistrationIndex`, `ComponentAddIndex`, `CallInjectsIndex`,
  `EventAppendIndex`, the discovery build); no user configuration set it, only tests (whose analysed files are not
  their first-party code) and this library's own analysis (paths on the command line). It is not PHPStan's analysed
  set: paths given on the command line do not narrow it (a run over a few files must draw the line where a
  whole-project run does, and the stores key on it), and `excludePaths` stay inside it (a vendored library excluded
  from the analysis was first-party before and stays so; subtracting them would change answers). So no option: one
  core service, `orisai.trace.projectPaths` (`Tracing\ProjectPaths`, `%paths%`), gives every domain the set; a test
  overrides the service's argument.

## Compatibility

- **No backward compatibility before the first release** (2026-11-17). Until a release is published, an option,
  class or behaviour is removed or renamed outright: no deprecated alias, no option kept without effect.

## Changelog

- **Internal changes have their own section** (2026-11-16). A change that does not affect the library's user goes
  under `### Internal`, at the same level as Added, Changed and Removed.
- **Unreleased changes are merged, not stacked** (2026-11-16). A change built on top of an unreleased change (no tag
  yet) is merged into the original record instead of written separately: the reader cares only about what changed
  between releases.
- **Before the first release** (2026-11-16) the changelog is a short list of the added features.
