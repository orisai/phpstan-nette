# Closed project: what `final` decides today, and what a closed project could prove (audit, 2026-12-06)

Owner, 2026-12-06: "Not just final proves the constructor being certain, but also project type being closed and the
class not being extended inside of analysed paths. And we might have other 'possibly' that might be resolved by closed
project (I'd check all our final checks)." This document lists every site of orisai/phpstan-nette, orisai/phpstan-trace
and orisai/phpstan-spaghetti that decides by "no subclass can override, skip or extend this", and designs the two
project-wide facts that would widen them. Nothing here changes behaviour; the TODOs are in
[follow-ups.md](follow-ups.md#closed-project).

Paths: nette = `src/` of this repository, trace = orisai/phpstan-trace, spaghetti = orisai/phpstan-spaghetti. Lines
as of nette `wip/clone-typed` (86617c91), trace d2ddf57, spaghetti d6eb02f.

## The candidate equivalence

"`final`" ⇔ "`projectType: closed` and no class of the closed project extends it". Which set of files must be scanned
for "no class extends it":

- **Not PHPStan's analysed set.** Paths on the command line narrow it, and `excludePaths` (`analyse` and
  `analyseAndScan`) take project directories out of it; a subclass in an excluded directory still runs.
- **The configured `paths` including the excluded ones** (`orisai.trace.projectPaths`, `Trace\ProjectPaths`, the
  first-party line of every store, design-rulings.md 2026-11-29) are the closed project's code by the owner's ruling
  of 2026-12-04 (`closed` = a project: only its own code calls or extends it). That is the set to scan, always whole,
  whatever the command line analyses.
- **Not vendor.** A vendor class never extends a project class it cannot know (a vendor plugin that extends a
  project class through configuration is a project file anyway, or generated code — see the traps). A vendor class
  itself is never "closed": the equivalence only applies to classes declared in the project paths.
- **`scanFiles`/`scanDirectories` outside `paths`**: code PHPStan knows but does not analyse. If they hold project
  code (a legacy directory, generated proxies), a subclass there is real. Sound choice: scan them too (they are
  part of what the user told PHPStan exists), or refuse the equivalence for a class any of them may extend (they are
  not tokenised by the core today). Recommended: include them in the scan.
- **Tests.** A closed project's tests are project code: a test double declared in a file (`class FakeX extends X`)
  extends `X` and must count, even when the tests directory is excluded from analysis — another reason to scan the
  configured paths, not the analysed set. Tests outside the configured paths (a `tests/` not listed in `paths`) are
  invisible: the equivalence then assumes no test subclasses (to be stated, or the README to tell a closed project
  to list its tests). Runtime doubles (PHPUnit `createMock()`, Mockery, Prophecy) extend any non-final class without
  a declaration: they skip the constructor and stub every method, so for constructor proofs (the typed clone) they
  break the equivalence outright; owner to decide whether mock objects count as "the project" (they never reach
  production code paths, but a test exercising a clone of a mock would contradict a certain finding).

## The sites

Answer today for a non-final class / overridable method; "closed" = the answer under the equivalence; value: how
often the widened answer would fire in an application (H/M/L).

### phpstan-nette

| # | Site | Decides | Today (non-final) | Closed + not extended | Example | Value |
|---|---|---|---|---|---|---|
| N1 | `Component/Tree/ClonedChildren.php:95` (`formsConstructed()`, rule `Forms/Rule/FormCloneRule.php` `constructedForms()`) | the typed-clone proof: the constructor ran as written | possible | certain (and runtime doubles excluded, see Tests) | `class Holding extends Control` (not final) with a constructor adding the form, `clone $h` | M (application controls are rarely final) |
| N2 | `Component/Tracing/AttachmentTraceHooks.php:1438-1449` (`mayOverride()`) | a call to a first-party non-private, non-final method on a non-final receiver may run an override: followed and also opaque (`OpaqueCall::OVERRIDABLE`) | opaque arm: the receiver escapes, attachment/existence answers weakened | followed only, when no subclass overrides the method (needs the methods each subclass declares, not only "not extended") | a control's constructor calling `$this->build()` (protected) before an add; `getPresenter()` after `$this->attachTo()` | H (every `$this->helper()` in a non-final control) |
| N3 | `Forms/Rule/ReadPoint.php:190-197` (`certainAdds()`) | `$this->m($r)` counts as a certain add only when `m` cannot be overridden (private, final method, final class) | not a certain add | certain add when no subclass overrides `m` | `$this->addFields($form)` in a non-final form factory | M |
| N4 | `Component/Tree/ChildExistence.php:72-77` (`isOpen()`), `:160-176` (`resolved()`); callers `Component/ComponentExistenceRule.php:394,397`, `LatteComponent/TemplateComponentExistenceRule.php:176` | reason `SUBCLASS` ("a subclass may declare its factory") for a child read on a non-final class | open (`SUBCLASS`); in a closed project dropped only where the pending answer has no add reasons | **already uses `PackageType`** (line 167): in a project the open flag goes when the add index found no reason; with "not extended" the remaining case (an answer with add reasons) would lose `SUBCLASS` too | `$this['grid']` read in a non-final control that no class extends | M |
| N5 | `Component/Adds/ComponentAdds.php:2951-2965` (`implementationsOf()`) | a method the receiver type lacks may exist on a subtype or a trait user; a final class has none | subtypes enumerated (first-party and autoloaded declarers) | none, when nothing extends the receiver (already a closed-world enumeration of first-party declarers; vendor declarers stay) | `$control->addFoo()` declared only on a subclass | L |
| N6 | `Component/Adds/ComponentAdds.php:2178-2223` (`subclassReasons()`), `:3252-3256,3318-3400` (`returnsThis()`, `fluentOverridesOf()`) | reasons from KNOWN first-party subclasses (`DeclaredHierarchy`); a fluent chain is broken only by a known override | unknown subclasses: `SUBCLASS` reason (N4) / assumed to return `$this` (optimistic) | unchanged for the known ones; the optimistic fluent assumption becomes sound in a closed project | `->setA()->setB()` on a non-final class | L (soundness of an existing assumption) |
| N7 | `Component/Adds/ComponentAdds.php:348,420,471,634,923,3668,3803` (constructor reasons, `$traited`, `passesOf()`, `traitResolutions()`, `methodEntries()`, `passedTo()`, `traitUsers()`) | closed-world facts: what first-party calls pass, which trait users exist, which methods only visible calls enter | library: open / mixed | **already use `PackageType`** (project only). `passedTo()` (`new static`, `parent::__construct()`) is sound in a project only if every subclass's construction is first-party — true by the same scan | — | already built |
| N8 | `Component/Adds/ClassProfiles.php:65,71-80` (`noContainer()`) | no object of the class can be a component container: a trait, or a final non-container class | maybe a container (a subclass could be) | no container when nothing extends it | a value typed as a plain non-final service class read as a component | L |
| N9 | `Forms/Tracing/TracedFormShapes.php:519-523,534-555` (`callsAbstract()`), `:2259-2266,2669-2715` (`computeAbstract()`), `:2538` (`computeFactoryMethod()`) | abstract class = own trace joined with its known concrete first-party subclasses (`Forms/Index/SubclassUniverse`); a non-abstract non-final class is traced as exact | non-abstract: exact (optimistic, a subclass override is ignored) | sound as is in a closed project not extending it; a library or an extended class should join its subclasses as the abstract case does | a non-final form factory a subclass overrides | M (soundness) |
| N10 | `Forms/Tracing/TracedFormShapes.php:1640-1700,1806-1816` (`handedByCall()`), `:2550-2575` (`computeProperty()`) | a non-private handler method may be called by other classes; a non-private property may be written outside | open | outside callers/writers are project code: a call index (not the hierarchy index) would close them; "not extended" alone closes the protected case only | `protected function onSuccess(Form $form)` | M (needs a call index) |
| N11 | `Forms/Tracing/FormsTraceHooks.php:1033-1036`, `NetteTracing/ComponentTree/ComponentTreeTraceHooks.php:713-716`, `Latte/Bridge/Tracing/LatteTraceHooks.php:1052-1055` (`mayOverride()` = false) | the forms, tree and Latte traces follow the lexical body as if final | optimistic: an override is never considered | sound in a closed project when no subclass overrides; in a library or an extended class these are the unsound side (N2 is the sound one) | `$this->createTemplate()` overridden in a subclass | M (soundness) |
| N12 | `NetteTracing/ComponentTree/ComponentTreeModel.php:430,1114,1131`; `Forms/Tracing/LiteralTypes.php:149`; `Forms/Catalog/ChoiceItemKeyResolver.php:172`; `Forms/Analyzer/LocalVariableClassTracker.php:202` | `static::` resolved to the lexical class (late static binding ignored) | optimistic | sound when nothing extends the class | `static::NAME` constant | L |
| N13 | `Latte/Bridge/Tracing/TemplatePathResolver.php:294-316`, `Latte/Bridge/Tracing/AssignedValueTyper.php:1236-1238`, `Latte/Bridge/Discovery/DiscoveryResolver.php:798-799`, `Forms/Tracing/LiteralTypes.php:171` | `static`, `static::class`, `$this::class` resolved to the entry (traced) class | exact per entry class, every concrete renderer traced | unchanged (already per concrete class) | — | — |
| N14 | `Latte/DeadCode/TemplateUsageProvider.php:266`, `DeadCode/FrameworkUsageProvider.php:91` | dead-code usage: `possibleDescendant = !isFinalByKeyword()` | usage counts for descendants | `false` when nothing extends it (a more precise dead-code report) | a template property written in a non-final control | L |
| N15 | `Component/Tracing/AttachmentTraceHooks.php:978-984`, `NetteTracing/ComponentTree/ComponentTreeTraceHooks.php:254-260` (`FormFactories::overridesPackage()`, `Component/Model/FormFactories.php:142-155,286-300`) | a nette/forms model replaces a body unless the receiver class overrides a package method | only the known receiver checked | sound when nothing extends it | a form subclass overriding `addText()` | L (soundness) |
| N16 | `LatteForms/MacroSuitability.php:32-35,77-90` | a definite "not a container" only; a class that could be subclassed into one stays silent | silent | report when nothing extends it | `{formContainer}` on a non-final non-container | L |
| N17 | `Component/Tree/HandlerSenders.php:49-54` | a subclass's registrations are deliberately not read (owner, 2026-11-28/29) | subclasses ignored | sound when nothing extends it | — | L (soundness) |

### Status (2026-12-08)

The class hierarchy index is built in every project type (design-rulings.md "Evidence of a subclass counts in every
project type; a parent reads only what it defines"): evidence of a subclass (a scanned subclass declaring the member or
extending the class, a counted test double) answers the same in an open project as in a closed one; only its absence
differs (closed: `final` with a tip; open: as written, no tip). The "Open project now" column below is superseded:

| Site | Open project (2026-12-08) |
|---|---|
| N1, `AttachmentTracer::constructedClasses()` | unchanged: possible unless `final` by keyword (`isClosedProject()` guards the proof of an extended class) |
| N2, N11, `HierarchyOverrides::mayOverride()` | a helper a scanned subclass overrides (a counted double replaces) may be overridden, as in a closed project; the tree trace reads such an override strictly (`strict()`: the values handed to it stay as the class's own code leaves them) |
| N3, `ReadPoint::finality()` | as in a closed project (it read evidence only) |
| N4, `ChildExistence::openness()` | a concrete class: no reason (a parent reads only what it defines, row 3); an abstract class or an interface: "a subclass may declare its factory" (R2); the adds index skips the subclass reasons and a subclass's own `$this` adds for a concrete class (`ComponentAdds::strict()`) |
| N10, `TracedFormShapes::notExtended()` | unchanged: protected members of a non-final class open (`isClosedProject()` guard) |
| N12, `HierarchyOverrides::lateStatic()` | `static::CONST` possible where a scanned subclass redeclares the constant, as in a closed project |
| N15, `HierarchyOverrides::mayOverridePackage()` | a model stays claimed unless a scanned subclass overrides one of the package's self-called methods (`subclassed()`) |
| factory join (new) | `TracedComponentChildren` and `TracedFormShapes` join a class's answer with its concrete scanned subclasses changing the path's factory: lax in a closed project, strict in an open one (the table of the ruling) |

### Status (2026-12-07)

The rulings of the owner ([closed-project-combinations.md](closed-project-combinations.md); design-rulings.md "No
scanned subclass is `final`; an open project read as written") applied; the remaining TODOs are in
[follow-ups.md](follow-ups.md#closed-project). In a closed project the class hierarchy index decides from evidence: a
scanned subclass overriding the method (redeclaring the constant, extending the class) or a counted test double keeps
the answer possible, nothing extending it makes it final with a tip; an abstract class is answered from its subclasses
as any class (2026-12-07). Where nothing is known of the subclasses (an open project; a class not scanned in a closed
one; until 2026-12-11 also an index an `eval` or an unreadable `class_alias()` made incomplete) the code is read as
written
(the owner's practical assumption of 2026-12-07; `HierarchyOverrides::subclassed()` tells the two apart).

| Site | Open project before (7e35b039..985550e4) | Open project now | Closed project |
|---|---|---|---|
| N1, `AttachmentTracer::constructedClasses()` | possible (not final) | unchanged: possible (own ruling, the narrow typed-clone proof) | an extended class certain where every concrete scanned subclass runs its constructor and is proven itself (2026-12-07; was possible) |
| N2, `HierarchyOverrides::mayOverride()` for the attachment trace | first-party helper may be overridden (since the trace's start, 2026-11-18) | followed as written | unchanged; an incomplete index as written (was: may be overridden; no index is incomplete since 2026-12-11); an abstract class by its subclasses (2026-12-07) |
| N3, `ReadPoint::finality()` | a helper counts as a certain add only private/final | counts unless a scanned subclass overrides it | unchanged |
| N4, `ChildExistence::openness()` | reason "a subclass may declare its factory" for every non-final class | only for a class a scanned subclass extends or a counted double replaces | unchanged for a scanned class, an abstract one too (2026-12-07); an unscanned class now without the reason (the adds index's known subclasses stay reasons) |
| N10, `TracedFormShapes::notExtended()` | protected members open | unchanged (rulings on what writes a property) | unchanged |
| N11, forms / tree / Latte `mayOverride()` | first-party helper may be overridden | followed as written (as before 7e35b039) | unchanged; incomplete index and abstract class as for N2 |
| N12, `HierarchyOverrides::lateStatic()` | `static::` may name a subclass | the class (as before a8f7a6e0) | `static::CONST` possible only where a scanned subclass redeclares the constant (`Finality::ofConstant()`, 2026-12-07; was: any subclass); incomplete index and abstract class as for N2 |
| N15, `HierarchyOverrides::mayOverridePackage()` | model claimed | unchanged | unchanged |

An abstract method (or an interface's) called late-bound stays an opaque call in every trace and project: it has no
body to read (`HierarchyOverrides::mayOverride()`), as the attachment trace answered from its start.

- **N1** built for a class nothing extends: `AttachmentTracer::constructedAsWritten()` (final by keyword, or `Finality`
  final; a counted double keeps it open), the construction traced with the scope. For an extended class (2026-12-07):
  `AttachmentTracer::constructedClasses()` takes the class (unless abstract) and its concrete scanned subclasses
  (`Finality::hierarchyOf()`, the dependency on the scope) where constructing each runs the class's constructor (the
  core's `runsConstructor`: every constructor between calls `parent::__construct()`, an inherited one counts), no
  counted generated double may skip it and no subclass is anonymous; each class is then proven as a final one is (its
  construction traced, no escape, no detaching code in its hierarchy, `ClonedChildren::formsConstructed()`). Pinned by
  the stores' `clone` (a subclass whose constructor skips the parent's: possible) and `clone kept` (a subclass calling
  it: certain) in `ClosedProjectStoresInvalidationTest`.
- **Abstract classes** (2026-12-07): the core's `Finality` answers an abstract class from its subclasses (it answered
  "not a class" before, which read an abstract control's helpers, `static::` constants and child reads as written in a
  closed project too, a certain finding where a scanned subclass overrides the helper). Pinned: the attachment rule's
  combination project (`tests/Unit/ClosedProject`, `HelperBaseControl` certain with the tip,
  `OverriddenBaseControl` possible in a closed project, both certain in an open one), `ClosedProjectExistenceTest`
  (`LoneBaseControl`), the stores' `forms abstract` and `tree abstract` (`ClosedProjectStoresInvalidationTest`).
  The same test pins a counted generated double for the forms, tree and Latte traces (`forms double`, `tree double`,
  `latte double`: a `createMock()` in a new test file turns the certain finding possible) and a subclass not
  redeclaring the constant keeping `static::NAME` certain (`forms static kept`).
- **N2, N11** built: every trace asks `HierarchyOverrides::mayOverride()`. Their stores carry the hierarchy values:
  `FormShapeCache` frames (`DependencyRecorder::recordValue()`), `ChildAnswerStore` (format 2, values checked on load,
  `ChildAnswer::track()`), the Latte facts (`ValueDependencyLog::recordCurrent()`).
- **N3** built: `ReadPoint::addedBefore()` takes a `$final` callback (`ReadPoint::finality()`, `Finality::ofMethod()`
  on the scope's class, dependency on the scope) from `VisibleAdds` and `FormReadJudge`.
- **N4** built: `ChildExistence::openness()` asks `Finality::ofClass()` (dependency on the scope); a closed answer
  drops `SUBCLASS` and its tip ends the certain finding (`ExistenceVerdict`, `TemplateExistenceVerdict`).
- **N10** built for protected members of a class nothing extends (`TracedFormShapes::notExtended()`), and for a
  protected property of an extended class no counted subclass accesses (`TracedFormShapes::subclassMayAccess()`,
  `Finality::accessorsOf()`, 2026-12-11); public members and the protected handlers of an extended class stay open.
- **N12** built: `static::CONST` and `static::class` read through `HierarchyOverrides::lateStatic()` (the trace's
  entry class where it is the lexical one's subclass; a private or final constant is exact; a constant no scanned
  subclass redeclares is the class's, `Finality::ofConstant()`) in `ComponentTreeModel`,
  `LiteralTypes` and `setItems()` (`ChoiceItemKeyResolver`); `static::m()`'s single constant return was already sound
  (an override's return is covariant), and `LocalVariableClassTracker`'s declared return class is an upper bound.
- **N15** built: `HierarchyOverrides::mayOverridePackage()` — in a closed project a model is not claimed for a receiver
  a scanned subclass extends overriding a method the package's bodies call on their object.
- **T1** (the core, `ScopeFeed::boundByCall()`): a non-final method of a non-final class is bound only by a closed
  `Finality` answer; in an open project PHPStan's side effects of such a call stay unused (conservative). It decides
  call effects, not which components exist, so the practical assumption does not reach it; unchanged.
- N5, N6, N8, N9, N14, N16, N17: not started (follow-ups).

`PackageType` in nette today: `ComponentAdds` (N7) and `ChildExistence` (N4) branch on it; `Latte/Bridge/PhpFactsCache.php`
keys its envelope on it (no branch); `Trace\Support\TestCode` excludes test code in a project for
`ComponentAdds`, `TypedAddsCollector`, `ComponentAddsValueExtension`, `TemplatePropertyJudge` and
`InjectInstantiationCollector`. No finality site asks it.

### phpstan-trace

| # | Site | Decides | Today | Closed + not extended | Value |
|---|---|---|---|---|---|
| T1 | `src/Facts/ScopeFeed.php:498-529` (`boundByCall()`) | PHPStan's `getSideEffects()` may refine a call only when nothing can replace the callee: a function, `new` of a name (not `static`), a static call on a name (not `static`), a private or final method, a receiver whose every class is final, an enum or anonymous | unbound: the effect stays unknown | bound when no project class extends any receiver class (or overrides the method) — the 2026-12-05 "overridable methods in a closed project" item, general-semantics.md:1468-1491 | H (every call on a non-final project service) |
| T2 | `src/Compose/Composer.php:716-718,753-800,856-859`, `src/Compose/CallableComposition.php:975-978` (`isLateBound()`, `overridden()`) | a late-bound `$this->m()`/`static::m()` is followed and, when the domain's `mayOverride()` says so, also an `OVERRIDABLE` opaque call | per domain (N2, N11) | the domain answers false when no subclass overrides `m` | H via N2 |
| T3 | `src/Dispatch/CallResolver.php:44-67`, `src/Dispatch/DeclaredClasses.php:338-350`, `src/Compose/Composer.php:1904-1909`, `src/Compose/CallableComposition.php:378-389,822-840` | `$this->`, `static::`, `new static` resolve on the entry class | entry class's own override only | unchanged (sound per entry class) | — |
| T4 | `src/Dispatch/DeclaredClasses.php:297-311` (`ownPrivate()`) | `$this->x` is the lexical class's private property whatever subclass runs | non-private: not pinned | a protected/public property pinned when no subclass redeclares it | L |
| T5 | `src/Compose/Composer.php:1228-1243` (`dispatch()`: abstract target on the abstract entry class runs nothing; `models()`, `replaces()`) | an abstract method on the trace's own abstract entry class is a no-op | no-op (optimistic) | with the index: the join of the known implementations | L |

`PackageType` in the core: `src/Support/PackageType.php` (`closed` → `PROJECT`), service `orisai.trace.packageType`
(extension.neon:157-161), `src/Support/TestCode.php:38,43` (the only consumer), `src/TraceConfiguration.php:44-46`
(rejects the removed option). No finality site asks it; general-semantics.md:1447-1451 states that `projectType` does
not widen `boundByCall()` ("a hierarchy check is a possible follow-up").

### phpstan-spaghetti

No finality check, no `PackageType`. It reads the core's `ScopeFeed` (`src/Seam/Effects/FileFlow.php:104`), so T1
governs its call effects; `src/Includes/SourceFacts.php:502-530` (`reachesThis()`) counts a top-level
`self::`/`static::`/`parent::` call as possibly reaching `$this` without asking finality (conservative; unchanged).

### Most valuable

T1 (side effects of calls on non-final project services, every domain and spaghetti), N2 (the attachment trace's
overridable arm on `$this->helper()` in non-final controls), N1 (the typed-clone proof for non-final controls),
N3/N4 (certain adds and the `SUBCLASS` reason). N2, N3 and T1 need more than "not extended": "no subclass overrides
method `m`", i.e. the index must record the methods each class declares. N9, N11, N12, N15, N17 are optimistic today
for a library or an extended class; the index would make them sound in a closed project and show where a library is
unsound.

## Fact 1: the class hierarchy index ("direct subclasses of X")

**Owner:** the tracing core (orisai/phpstan-trace), next to `Support\TokenFactsStore`: it was wanted there for T1
(general-semantics.md:1468-1491) and every domain's site above asks the same question. phpstan-nette already holds two
partial versions to fold in: `Component/Adds/DeclaredHierarchy` (first-party declarations: extends, implements, uses,
methods, a name declared twice counted per declaration) and `Forms/Index/SubclassUniverse` (concrete first-party
subclasses, with a `fingerprint()` a joined answer depends on); the Latte discovery universe
(`Latte/Bridge/Discovery/PreAnalysisIndexBuilder`, built in a `ResultCacheMetaExtension` before the first parse,
`Latte/Cache/LatteResultCacheMeta`) is the model for a pre-analysis build.

**Content:** per class-like of the scanned set (the configured paths without the files PHPStan excludes from scanning, plus `scanFiles`/
`scanDirectories`): kind, name, parent, interfaces, used traits (with aliases), declared methods with visibility and
`final`, whether the declaration is conditional (inside a function, an `if`, a `class_exists()` guard) and the file.
Derived: direct subclasses by parent and implementers by interface, and for a class X "no subclass anywhere" or "no
subclass overrides m".

**Build:** token-based from the files the core already hashes and tokenises (`FileHashes`, `TokenFactsStore` keyed by
content hash; extend `ClassLikeDeclarations` with `extends`/`implements`/`use` and method names), per file, cached
across runs by content hash; the index is the union, assembled before analysis in a result-cache meta extension (the
only pre-analysis seam of PHPStan 2.3), so every worker reads the same snapshot.

**Invalidation:** a file's entry changes only when the file gains or loses a class-like declaration or changes an
`extends`/`implements`/`use` or a method's declaration (signature line: name, visibility, `final`, `abstract`); a
body edit changes nothing (the token digest separates them, as `ComponentTreeValueExtension` does). The index's digest
(over every entry) is the dependency of every widened answer:
- "no subclass of X" depends on every file of the project (a new subclass anywhere moves it), which PHPStan's per-file
  dependencies cannot express. Two options: (a) the digest in the result-cache meta: any hierarchy change anywhere
  re-analyses everything (simple, coarse: adding a class re-runs the whole project); (b) per-answer value dependencies
  keyed by class (`ResultCacheValueExtension::getValue("subclasses of X")` = the digest of X's subclass set and their
  method declarations), so only the files whose answer used X are re-analysed when X's set changes — the precise
  option, and the one keeping a warm run at zero computation: the value extension reads the already-built index (no
  computation), equal values restore the cached results.
- The core's stores answering with the index (scope tier, T1) need the per-class digest in their keys, not a global
  salt, for the same reason.

**Traps:**
- *Anonymous classes* (`new class extends X`): no name, but they extend X: the scan must record them as "an anonymous
  subclass of X exists" (`ClassLikeDeclarations` skips them today).
- *`class_alias()`*: an alias is another name for the same class, harmless for "extends" — but `class_alias()` of a
  generated or conditional class makes the target unknown: a file calling `class_alias()` with a non-literal argument
  makes the index incomplete (refuse the equivalence for the aliased base, or for everything if unknown). SUPERSEDED
  2026-12-11: not read (design-rulings.md "An eval and an unreadable class_alias() are not read").
- *`eval()`, generated classes* (Nette DI's generated container and factories, Doctrine/ORM proxies, Latte's compiled
  templates extending `Latte\Runtime\Template`, Nette's generated accessors): code that does not exist as a file in the
  scanned set extends project classes (ORM proxies extend entities, generated factories implement interfaces). Rule:
  any `eval` in project code, and known generators (configurable list of base classes generated code extends), keep
  the equivalence off for the classes they may extend; the DI container extends `Nette\DI\Container`, a vendor class,
  harmless. SUPERSEDED 2026-12-11 for `eval`: not read (design-rulings.md, as above).
- *Enums* are final; *traits* are not classes (a trait "extended" means used: a trait's methods run in every user,
  which the index lists); *interfaces* have implementers, not subclasses (an interface-typed value is never closed by
  this index unless all implementers are listed and each qualifies).
- *Conditional declarations* (`if (PHP_VERSION_ID …) { class X extends A {} }`, polyfills): recorded as "may extend"
  (count them), never as "does not".
- *Test doubles*: see the Tests paragraph above; runtime mocks are not declarations, so "not extended" is false for a
  mocked class in tests. Proposal: mocks do not count (they never run production paths), stated as an assumption of
  the widened answers; owner to decide (open question 1).
- *Vendor*: a vendor class is never closed; a vendor class extending a project class (a plugin) is impossible without
  the project naming it, and a project class extending a vendor class says nothing about the vendor class.
- *Files outside `paths` but inside the project* (a `bin/` script, `config/*.php`, a legacy directory not configured):
  invisible; the closed-project contract must say "every PHP file of the project is in `paths` or `scanDirectories`".

**Zero warm computation:** the index is built from per-file entries cached by content hash; a warm run hashes the
files (already done by the core) and reads every entry from the store (no tokenising); the union and the per-class
digests are cheap aggregation, not a counted computation. The value extension of a widened answer only reads the
digest. A cold run builds entries once per file.

## Fact 2: the index of component removals (for the full typed-clone proof)

**Content:** every removal site in the scanned set: `removeComponent($c)` (receiver expression, argument),
`offsetUnset()`/`unset($x[…])` (receiver, name if literal), `setParent(null|…)` on a component, `$container->…` by a
dynamic method name or through `call_user_func()`/a callable string naming one of them — each with the receiver's
declared type where it is syntactically decidable (`$this` → the enclosing class and its subclasses; a typed parameter
or property → its type), otherwise "unknown receiver".

**Question asked:** "may any removal's receiver be an object of class X (or a child between) and the name be one the
construction attached?" Unknown receivers and dynamic names answer yes. Types need PHPStan's scope, which a
pre-analysis token scan does not have: either (a) a collector (`PHPStan\Collectors\Collector`) records removals with
the receiver's type during analysis and the rule reads the collected data in a `CollectedDataNode` rule — the clone
finding then becomes a collected-data finding (one run, no pre-analysis, PHPStan invalidates collected data per file;
the rule re-runs on every analysis but costs one lookup), or (b) a pre-analysis syntactic index with declared types
only (parameters, properties, `$this`), unknown otherwise — cheaper, coarser.

**Owner:** phpstan-nette (component model knowledge), on the core's per-file store machinery.

**Invalidation:** per file, by content (any removal added anywhere can move the answer): with (a), PHPStan re-collects
the edited file and re-runs the collected-data rule; with (b), the same per-class value dependency as Fact 1 (key
"removals that may hit X").

**Traps:** removals through a method of another class handed the object (`Helper::detach($h)`: the removal's receiver
is a parameter typed `Control` — a supertype of X, so it answers yes unless the type excludes X); generic helpers
typed `IContainer`/`Control` make every removal "may hit X" — in practice a project with one generic `detach(IContainer
$c)` helper loses the proof everywhere; `Closure::bind()` into `Nette\ComponentModel\Container` reaching the private
`$components`; reflection (`ReflectionProperty::setValue()` on `components`); `__unset()`; test code (same question as
Fact 1); `unset()` of an element of a local holding a container (needs types).

### Fact 2 built: the removal collector (2026-12-06)

Built as option (a), the owner's choice of 2026-12-06 ("Let's prefer standard solution, collector"); the rulings are in
[design-rulings.md](design-rulings.md#the-full-typed-clone-proof-a-collector-of-removals-2026-12-06).

- **Reported where:** the typed clone moved into a collected-data rule (`Forms/Rule/TypedCloneJudgementRule.php`):
  `FormCloneRule` emits the clone site (`PendingTypedCloneCollector`) instead of an error, the rule reports it once at the
  clone's file and line with the identifiers unchanged, ignorable inline and baseline-compatible. Downgrading a per-node
  finding later is impossible (a collected-data rule cannot withdraw another rule's error).
- **Collected** (`Component/Tree/ComponentRemovalCollector.php`, `ComponentRemovals.php`): removals keyed by the classes
  PHPStan's types allow for the receiver and, for `removeComponent()`, the removed child; the classes described by
  their ancestors so the end of the run decides without reflection. The traps of the list above: a generic helper typed
  `IContainer`/`Control` counts (it may receive the class); `unset()` of an element of a value PHPStan types as an object
  counts; a receiver typed `mixed` follows the rulings on explicit and implicit `mixed` (owner-confirmed 2026-12-06):
  declared `mixed` is data, an untyped one counts in component context, and an untyped parameter with no component
  evidence counts where an analysed call gives it a component (`ComponentArgumentCollector`, the helper trap above);
  names are not compared; `Closure::bind()`, reflection and `eval()` are assumptions; `__unset()` is no removal of a child.
- **Scanned set:** PHPStan's analysed files, not the configured paths with the excluded ones the hierarchy index of Fact
  1 wants: a collector sees only what is analysed. Code outside them is an assumption stated in the tip; a run over some
  files only judges by those files.
- **Project type:** both (owner-confirmed 2026-12-06: "Use the collector"). A library's own removals are known and make
  its clones possible; its users' code stays assumed (as in the narrow version).
- **Test code:** as the adds (`component.adds.fromTests`): not counted in a project, counted in a library.
- **Others that could use it** (not done, nothing else asks the collector today): the construction children of the
  existence domain (`TracedComponentChildren`, a child present after the constructor, `LATER` open) could answer
  "present" for a final class no analysed code removes from, silencing reads now reported possible; the trace's proofs
  of a property of `$this` holding a form (`clone $this->prototype`) could extend to a property typed as a final class;
  `ClonedChildren::formsConstructed()`'s own-hierarchy check could let a removal of another, literal name keep the proof
  once the construction answers names; `monitor()` callbacks proving an ancestor through children could ask whether
  anything detaches the children between.

## The owner's questions, answered

1. Do runtime test doubles (mocks) count as subclasses of the closed project? They skip constructors (N1) and replace
   methods (N2, T1). Proposal: no, stated as an assumption in each widened tip. Answered 2026-12-06: counted by default, one
   switch for generated and hand-written doubles (`orisai.trace.countTestDoubles`, owner: "Agreed" to
   closed-project-combinations.md's recommendation).
2. Which scanned set: configured `paths` (with excluded paths) only, or also `scanFiles`/`scanDirectories`?
   Proposal: both. Answered 2026-12-06: the analysed paths without the excluded ones, as PHPStan ignores them; a file listed by
   name (a `paths` file entry, `scanFiles`) stays in the hierarchy index even when excluded, mirroring PHPStan (owner:
   "Keep it").
3. Invalidation granularity: whole-cache drop on any hierarchy change (simple) or per-class value dependencies
   (precise, needed for zero warm computation on a project adding classes often)? Proposal: per class. Built per class
   (orisai/phpstan-trace `docs/internals/class-hierarchy.md`, "Invalidation").
4. For Fact 2: a collected-data rule (types, one run) or a syntactic pre-analysis index (no types)? Proposal: the
   collector, as removals are rare and their receivers' types matter. Answered 2026-12-06: the collector (built, above).
5. Should the optimistic sites (N9, N11, N12, N15, N17) become conservative in a library or for an extended class once
   the index exists? The owner's ruling of 2026-12-06 (conservative for an open project and for an extended class) was
   replaced on 2026-12-07: "The conservative approach might be way too annoying. Removals almost never happen. And
   generally, code should work with specific named components only when the package itself defines the component or
   its dependency does it. I'd revert to the optimistic approach and document it as a practical assumption." An open
   project is read as written; in a closed project a scanned subclass or a counted test double keeps an answer
   possible (Status above).
