Maintainer documentation; the user-facing guide is ../README.md.

# Principles

The rules that bind every area of the library, each with its reason: where the code differs, the code is wrong.
Each topical doc applies these rules and links here instead of restating them.

## Follow calls to prove them

- **The analysis follows calls to prove what they do.** A finding about a name, a type or an attachment rests on the
  calls the code really makes, traced through helpers, closures, traits, `parent::` and recursion, in PHP and in
  templates alike.
- **Types and nested values are traced across files by default**: template variables assigned in PHP are typed without
  a flag; form containers and fields, objects assigned to template properties and values passed by reference (possibly
  changed by the callee) are traced too.
- **How far a call may be followed depends on the project type** ([closed and open
  projects](#closed-and-open-projects)): in a closed project public and protected calls and their equivalents in Latte
  and in phpstan-spaghetti may be proved, because no outside code calls or extends the project; an open project needs a
  stricter enclosure, because code the analysis does not see may call and extend it.
- **The long-term goal is compliance with the Liskov substitution principle.** Until the interface question is settled
  (how a component declares its structure, what a subclass may add, change or remove, what is private to it, though
  Nette's component model is technically public), an open-project answer that is not compliant is documented in [Where
  an open project is read as written](#where-an-open-project-is-read-as-written), not fixed. No new machinery is built to
  close such a violation before that question is settled; a new open-project trade-off is added to that list.

## Stop at an interface

- **Following stops only at an interface**: Latte's `{templateType}`, `{parameters}` and a top-level `{varType}`,
  phpstan-spaghetti's top-level in and out parameters, and in PHP a declaration: a factory's return type, an abstract
  method, a typed template class.
- **What lies past an interface is the interface's declaration.** A read does not reach behind it into a subclass or a
  caller, so the answer is the same whichever implementation runs.
- **An abstract method (or an interface's) has no body to read**: a late-bound call of one is an opaque call of every
  trace in every project type.
- **An open project's components stay partly "maybe"** until a component can declare its structure: Nette's component
  model is public, so nothing but a declaration bounds what a subclass elsewhere adds or removes.

## A certain finding must be provable

- **Certain only when every way of reaching the code agrees.** A conditional definition counts as possibly defined
  unless the condition is provably always true or always false.
- **Certain under stated assumptions.** Where a certain finding rests on an assumption of the project type (a class
  nothing extends is `final`, test doubles not counted), its tip states the assumption ([tips of the closed
  project](#tips-of-the-closed-project)).
- **What the trace proves is certain.** A finding the trace becomes able to prove is reported as certain; it is not
  weakened to "possibly" because it is new.
- **A test double is code that runs**: by default it counts as a subclass, so a certain finding never contradicts an
  object that reaches the code ([test doubles](#test-doubles)).

## Closed and open projects

### The project type

- **PHPStan's `projectType` decides it**: `closed` is a project (an application), `open` (PHPStan's default) a library.
  The core's `Tracing\Support\PackageType` is built from `%projectType%`; the core rejects the removed
  `orisai.trace.packageType` option, naming `projectType`.
- **An application keeping the default `open` is read as a library**: its test code counts as usage (a `new Probed()` in
  a test makes `Probed`'s inject members `possiblyInjectNotConfigured`, an add in a test is a reason a child may exist).
  The user guide tells an application to set `projectType: closed`, which serves PHPStan and this extension alike.
- **The value is a PHPStan parameter**, so it is part of PHPStan's result-cache key, of every store's salt and of the
  `PhpFactsCache` envelope.
- `Trace\Support\TestCode` (the `orisai.trace.testPaths`, by default the `autoload-dev` paths, and
  `additionalTestPaths`) excludes test code in a project for `ComponentAdds`, `TypedAddsCollector`,
  `ComponentAddsValueExtension`, `TemplatePropertyJudge` and `InjectInstantiationCollector`.

### A closed project is the scanned set

- **The scanned set is all there is.** Every call the project makes may be followed and proved, public and protected
  ones included, and every subclass is a scanned one.
- **A class no scanned subclass extends, and a method no scanned subclass overrides, is `final`** (test doubles counted
  by default). The core's `Hierarchy\Finality` answers it; every answer resting on it records the class's hierarchy
  value (`Finality::dependency()`) on the reading file's scope or in the envelope of the store keeping it, so a subclass
  appearing, leaving or changing re-analyses the readers alone.
- **The scanned set is the core's** (`Hierarchy\ScannedFiles`, orisai/phpstan-trace
  `docs/internals/class-hierarchy.md`): the configured `paths`, the scan paths and the test paths, without the files
  PHPStan excludes from scanning; a file listed by name stays. It is not PHPStan's analysed set: paths on the command
  line narrow that, and a subclass in a directory left out of one run still runs.
- **Code outside the scanned set is invisible**: vendor, an excluded file, tests outside the test paths, generated code
  that is no file of the set (ORM proxies, generated factories), a script outside `paths`. A closed project's contract
  is that every PHP file of the project is in the scanned set.
- **Vendor is never closed**: a vendor class never extends a project class it cannot know, and a project class
  extending a vendor class says nothing about the vendor class.
- **The removal collector of the typed-clone proof sees PHPStan's analysed files only** (a collector sees only what is
  analysed), not the scanned set; code outside them is an assumption its tip states, and a run over some files judges
  by those files. It runs in both project types; test code counts as for the adds (not in a project, in a library).

### An open project is strict enclosure

- **The declaration is the contract.** A class of a library is read as what it and its parents declare and define; a
  subclass elsewhere is not known.
- **The absence of evidence is read as written**: where nothing is known of the subclasses, a subclass in someone
  else's code overriding a helper, redeclaring a constant or a package method, or declaring a component factory is
  assumed not to change which named components exist. Reason: the conservative reading reports nearly every helper of a
  non-final class, removals almost never happen, and code should work with named components only where its own package
  or a dependency defines them. Each such site is listed in [Where an open project is read as
  written](#where-an-open-project-is-read-as-written).
- **A finding resting on the absence of evidence carries no tip**; only a closed project's answers do.
- **Kept conservative by their own rules**: the typed-clone proof needs a class whose constructor ran as written, and a
  protected handler or property of a non-final class counts as written by other code.
- **Public properties, and protected ones of a non-final class, count as possibly components**; the hierarchy refines
  the protected ones of a class nothing extends in a closed project (`TracedFormShapes::notExtended()`).

### Evidence of a subclass

- **The class hierarchy index is built in every project type**, so evidence found in the project always counts and
  only its absence differs. Evidence is a scanned subclass declaring the member or extending the class, or a counted
  test double (`Finality` reasons `EXTENDED`, `DOUBLED`, `UNKNOWN_DOUBLES`; `HierarchyOverrides::subclassed()`). Its
  absence: a closed project reads the class as `final`, an open one as written (`OPEN`, `LIBRARY`).
- **The core's `ScopeFeed::boundByCall()` stays keyword-only in an open project**: it decides call effects, not which
  components exist, and no evidence proves an override absent there.
- **A concrete class in an open project keeps a certain "does not exist"; an abstract class or an interface gives "may
  not exist"**, also where a scanned subclass declares the factory, and also for a vendor abstract class
  (`$presenter['crumbs']` on `Nette\Application\UI\Presenter`). Reason: an abstract `createComponentMenu()` proves the
  child exists; what is uncertain on an abstract type is what its subclasses declare, and the fix belongs in the code
  (type the value as the subclass). The tip of a read whose reasons include "a subclass may declare its factory" ends
  "Check isset($container['crumbs']) before reading it, or type the value as the subclass declaring it."
  (`ExistenceVerdict`, `TemplateExistenceVerdict` with `{ifset ...}`).
- **In a closed project a scanned subclass keeps a read of name X possible only where it declares
  `createComponent<X>()`**, overrides `createComponent()`, `getComponent()` or `offsetGet()`, or uses a trait the index
  does not read; a generated double does not.
- **The factory/helper join is lax in a closed project, strict in an open one**: an open project reads in a parent only
  what the class or its parents define, never what a child defines, because no declaration can describe the dynamic
  shape a child adds.
- **A removal belongs to the package defining the component**: a package removing its own component offers a method
  for it, and direct removal calls are made only inside the package (every class of a package is a friend of the
  others). A removal by code the analysis does not read is ignored; one a scanned subclass provably makes counts in both
  project types.
- **An add in a subclass's own body is the subclass's factory**: `$this->addComponent(new Summary(), 'summary')` in a
  subclass's constructor or method answers a read in its concrete parent as a `createComponentSummary()` of the
  subclass would; within the subclass's own context the add is judged by its own conditions, as any add.

A read in class C of name X (components and forms alike):

| Row | Situation | Closed (lax) | Open (strict) |
|---|---|---|---|
| 1 | C or its parents define X, no scanned subclass changes it | exists (certain) | exists (certain) |
| 2 | C/parents define X, a scanned subclass provably does not add it (overrides the factory or helper without the parent's add, a constructor not running the parent's) or removes it | possibly missing | possibly missing |
| 3 | only a scanned subclass defines X (its own `createComponentX()`, an override adding it, an add in its own body) | "may not exist", naming the subclass | "does not exist" (certain) |
| 4 | nobody scanned defines X, C concrete | does not exist (certain) | does not exist (certain) |
| 5 | nobody scanned defines X, C abstract or an interface | does not exist (certain, as `final`) | "may not exist" |
| 6 | C declares an abstract `createComponentX()` | X exists (certain); its children: certain what every concrete scanned subclass adds, possibly what some add | X exists (certain); its children: only what the declared return type's class defines, the rest possibly |

- Row 6's open half holds where the return type's class defines nothing (a `Form` defines no field) or what its own
  constructor adds; reading through a deeper factory chain of the return type's class is not built.
- **Implementation.** `TracedComponentChildren` and `TracedFormShapes` join a class's answer with those of its concrete
  scanned subclasses declaring the path's factory, `createComponent()`, a constructor or a method those bodies call on
  `$this` (`$this->m()`, `static::m()`, `[$this, 'm']`, transitively, private and final ones excepted), themselves or
  through a class between (`SubclassUniverse` over the core's `HierarchyAnswer::getConcreteSubclasses()`; a body not
  read or a walk past 64 methods joins every concrete subclass). In an open project each
  subclass may only take a name away (`FormShape::restrictedTo()`; a tree presence `HAPPENS` becomes `MAYBE`, never the
  reverse). A closed abstract class answers the join of its concrete subclasses alone; an open one its own answer, open
  for a subclass elsewhere (`UnknownReason::SUBCLASS`). An override a scanned subclass proves is read strictly in an
  open project: the tree trace does not open the values handed to it (`HierarchyOverrides::strict()`). In an open
  project the adds index skips the subclass reasons and a subclass's own `$this` adds for a read in a concrete class
  (`ComponentAdds::strict()`). An abstract owner's handler of an open project reads only what the owner adds
  (`TracedFormShapes::abstractHandler()`).
- Pinned per row in both project types by `tests/Unit/Component/SubclassRows{Open,Closed}ExistenceTest.php` (rows 19
  and 21: `RowsExtendedOrderControl::createComponentEmail()` and `RowsSummaryOrderControl`'s constructor add) and
  `tests/Unit/Forms/Component/ComponentSubclass{Open,Closed}DumpTypeTest.php`; invalidation by
  `tests/Integration/Component/Invalidation/SubclassExistenceInvalidationTest.php`.

### Test doubles

- **Test doubles count by default** (`orisai.trace.countTestDoubles: true`), one switch for generated and hand-written
  doubles. Reason: a certain finding must be provable under stated assumptions, and test code is code that runs; both
  kinds are the same runtime fact (an object of a subclass production code never creates), and splitting them would let
  a fake contradict a finding a mock would not. `false` gives production code its certainty, at the price of a certain
  finding a test double can contradict, which the tip states ("Its test doubles are not counted.").
- **A hand-written double declares which methods it overrides; a generated one may replace every non-final method the
  trace of the class calls.** A counted `createMock()` of a class whose constructor calls an overridable method opens
  its map ("handed to code the trace does not read"; `ClosedProjectStoresInvalidationTest`, `tree double`).
- **A generated double never names a component.** A counted generated double replacing the class's own
  `createComponent<X>()` does not make a read of X possible: the tree reads the factory as declared, as counting it
  would make every factory read of a mocked control possible.
- **A counted hand-written double declaring `createComponent<X>()` is a reason a read of X may not exist** in a closed
  project; an uncounted one is not. The adds index counts a test file's declarations only where the class hierarchy
  counts the doubles (`ComponentAdds::runningDeclarations()`). An open project reads a concrete class strictly, doubles
  or not.
- **The analysis of test code always counts its own doubles**, so a test file is never told "always" about a class its
  doubles extend. Tests outside the scanned set never count.
- Pinned by `tests/Unit/Component/DoubleExistence{Closed,Open}{Counted,Uncounted}Test.php` (`FakedControl` doubled by
  `FakeFakedControl`, `MockedControl` by `createMock()`, the test code inside the analysed paths) and [the fixture
  project](#the-fixture-project).

### Code that never runs, and aliases

- **The index reads neither an `eval` nor a `class_alias()` whose arguments it cannot read**, in every project type: a
  class declared through either is not in the index, every other class keeps its answer. Reason: `eval` almost never
  declares components, and counting it would make one `eval` anywhere (a test's too) turn the subclass evidence off for
  every class. What stays unknown is per class (orisai/phpstan-trace `docs/internals/class-hierarchy.md`, "What the
  index does not read"). Fixtures: `tests/Unit/Component/SubclassRows/RowsEval.php`,
  `tests/Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MSubclassRows.php`.
- **A readable `class_alias('A', 'B')` names `A`**: a class extending `B` is a subclass of `A`.
- **A declaration that never runs beside a `class_alias()` is the alias's original**: the pattern
  `class_alias(NewName::class, OldName::class); if (false) { class OldName extends NewName {} }` of nette's
  compatibility files. The core resolves names (`Finality::canonicalName()`, `canonicalClass()`), so both names answer
  alike whichever declaration PHPStan reflects; without it the dead declaration counts as a subclass and PHPStan's
  choice of declaration decides the answers. The class-keyed lookups take the name through the resolver:
  `TracedComponentChildren::childOf()`, `TracedFormShapes` (`shapeOf()`, `handlerParam()`, `property()`,
  `factoryMethod()`, `buttonForm()`), `ChildExistence` (`openness()`, `partial()`), `ComponentAdds` (`reasons()`,
  `allReasons()`, `pendingProfile()`, `subclassProfile()`, `methodEntries()`, `fluentOverridesOf()`),
  `DeclaredHierarchy`, `SubclassUniverse::changes()` and `FormFactories::overridesPackage()` (via
  `HierarchyOverrides::canonical()`). A finding names the class as the code types it. Fixtures:
  `tests/Unit/Component/SubclassRows/RowsRenamed*`.
- **The rules' own class-name entry points need no resolver**: a name taken from a type either feeds a routed lookup
  or asks PHPStan's reflection, which reads an alias's members and ancestry as the original's. Wrapping each site
  would duplicate the lookups.
- **Every routed lookup records the resolution of the name it is asked** (`Finality::aliasDependency()`, a digest
  moving when an alias for or of the name appears or goes): on the tree's answer, in the shape store's recorder outside
  the answer's memo (so every reader replays it), on the scope for `ChildExistence`, with the trace's hierarchy values
  for `HierarchyOverrides::canonical()`, and in the adds facts (`TypedAddsCollector`) for each class a file declares.
  The digest moving for the aliases of a name re-analyses the file declaring the original along with the reader.
  Pinned by `AliasResolutionInvalidationTest` (reads through an array access and `getComponent()`, on the control and
  its form).
- **Vendor aliases resolve to themselves**: the index does not scan vendor. nette's compatibility declarations are
  empty interfaces extending the original (`ITemplate extends Template`), so members and ancestry are the original's
  either way; a vendor dead declaration with a body of its own is read as written.
- **An alias is not `extends`**: at runtime `OldName::class` is the string `'OldName'`, while `get_class()`,
  `static::class` and `$object::class` give `NewName`. Names read as strings are not resolved: a component named by
  `OldName::class`, a comparison `get_class($x) === OldName::class`, a class-string keyed map (DI metadata, a Latte
  template class) are read as written.
- **A dead declaration without an alias is no class**: the adds index keeps only the declarations the core reads as
  code that may run (`Finality::declaredIn()`, `ComponentAdds::running()`, also in `DeclaredHierarchy`), so a name only
  such declarations declare gives no reason (`RowsDeadOrderControl`). A file the index did not read keeps its
  declarations as written.
- **A declaration is dead only by the literal syntax of its own file** (the core's `DeclarationScanner`): the block of
  `if (false)` / `if (0)` and what follows a top-level `return`, `exit` or `die`. Any other condition (a constant, a
  `class_exists()` guard, `PHP_VERSION_ID`, `if (!true)`) may run, so no other file can make a declaration dead or bring
  it back. Pinned: `RowsGuardedChild` and `RowsConstantGuardedChild` are live subclasses of `RowsGuardedControl`.

### Tips of the closed project

- **A tip names only a helper of the analysed code.** An answer about a method declared in vendor code (nette's
  `addComponent()`, `offsetSet()`) is answered and recorded the same and adds no tip; one about a first-party method
  does ("Closed project: no subclass of X overrides build()."). `HierarchyOverrides::closed()`: `mayOverride()` states
  the tip where the target method's file is first-party, `lateStatic()` where the class is, `mayOverridePackage()`
  never. A finding resting only on framework methods prints the generic tip (`ChildExistence::openness()`: "no subclass
  of X declares createComponentX()" or "no class extends X"). Pinned by
  `ClosedProjectExistenceTest::testTheTipsOfTheTracesBehindTheTreesAnswerAreStated` and `SubclassRowsClosedExistenceTest`.
- **The typed clone states the assumption it rests on**: the core's `FinalityAnswer` tip ("Closed project: no class
  extends X."), or for an extended class whose concrete subclasses all run its constructor "Closed project: every
  subclass of X runs its constructor." (`AttachmentTracer::constructionTip()`, carried in
  `PendingTypedCloneCollector`'s data to `TypedCloneJudgementRule`); a final class states none.
- **The tree's answers carry the tips of the traces behind them** (`ChildAnswer`, `HierarchyOverrides::getTips()`,
  stored in `ChildAnswerStore`; an answer stored without them is not read). The tips are no part of the answer's
  identity: they rest on the hierarchy values the answer records. `ChildExistence::partial()` joins them into the tip a
  finding prints; a read the attachment trace observes states the trace's own (`AttachmentTrace::getClosedTips()`).
- **The forms shapes and the Latte render facts carry no tips.**

### What each site decides

The sites deciding by "no subclass can override, skip or extend this":

| Site | Decides | Closed project | Open project |
|---|---|---|---|
| N1 `AttachmentTracer::constructedAsWritten()`, `constructedClasses()` | the typed-clone proof: the constructor ran as written | certain for a class nothing extends, or one whose concrete scanned subclasses all run its constructor (the core's `runsConstructor`), none anonymous, no counted generated double able to skip it, each proven itself (`ClonedChildren::formsConstructed()`) | possible unless `final` by keyword |
| N2, N11 `HierarchyOverrides::mayOverride()` (attachment, forms, tree and Latte traces) | a first-party helper of a non-final class may run an override | overridden where a scanned subclass overrides it or a counted double replaces it, else `final` with a tip; an abstract class by its subclasses | the same evidence; else as written ([C1](#c1-a-first-party-helper-of-a-non-final-class-is-followed-as-written-assumes)) |
| N3 `ReadPoint::finality()` | `$this->m($form)` is a certain add | unless a scanned subclass overrides `m` | the same |
| N4 `ChildExistence::openness()` | the reason "a subclass may declare its factory" | a scanned subclass declaring the factory | an abstract class or an interface only |
| N7 `ComponentAdds` (constructor reasons, `passesOf()`, `traitResolutions()`, `methodEntries()`, `passedTo()`, `traitUsers()`) | closed-world facts on `PackageType` | used | open |
| N9 `TracedFormShapes::compute()`, `computeFactoryMethod()`, `computeAbstract()` | a factory joined with its subclasses | lax join | strict join |
| N10 `TracedFormShapes::notExtended()`, `subclassMayAccess()` | a protected handler or property written by other code | closed for a class nothing extends, and for a protected property of an extended class no counted subclass accesses (`Finality::accessorsOf()`) | open |
| N12 `HierarchyOverrides::lateStatic()` (`ComponentTreeModel`, `LiteralTypes`, `ChoiceItemKeyResolver`) | `static::CONST`, `static::class` | possible where a scanned subclass redeclares the constant (`Finality::ofConstant()`); a private or final constant exact | the same evidence; else the class ([C3](#c3-staticconst-and-staticclass-name-the-class-itself-assumes)) |
| N13 Latte's `TemplatePathResolver`, `AssignedValueTyper`, `DiscoveryResolver` | `static`, `static::class`, `$this::class` | the traced entry class | the same |
| N15 `HierarchyOverrides::mayOverridePackage()`, `FormFactories::overridesPackage()` | a nette/forms model replaces a body | unless a scanned subclass overrides a method the package calls on its object | the same evidence; else claimed |
| T1 the core's `ScopeFeed::boundByCall()` | PHPStan's side effects of a call are used | bound by a closed `Finality` answer | keyword-only |

- `static::m()`'s single constant return is sound as is (an override's return is covariant).
- The sites not deciding by the index (N5 `ComponentAdds::implementationsOf()`, N6 the fluent assumption of
  `ComponentAdds::returnsThis()`, N8 `ClassProfiles::noContainer()`, N14 the dead-code `possibleDescendant` of
  `TemplateUsageProvider` and `FrameworkUsageProvider`, N16 `MacroSuitability`, N17 `HandlerSenders`) answer by the
  `final` keyword.
- The core's own sites (late-bound calls, the entry class, private properties, abstract targets) are in
  orisai/phpstan-trace `docs/internals/class-hierarchy.md`.

### The fixture project

`tests/Unit/ClosedProject/` measures the four combinations of `projectType` and `orisai.trace.countTestDoubles` on one
project: `App/` is the production code, `Tests/` the test code (`orisai.trace.testPaths`). Every `App` control is a
non-final `Control` whose `build()` creates a form and an input, calls the protected helper
`$this->prepare($form, $input)` (empty: it attaches nothing) and then `$input->getForm()`:

| Class | Extended by |
|---|---|
| `HelperControl` | nothing |
| `OverriddenControl` | `App\OverridingControl` (final, `prepare()` attaches): a production subclass |
| `MockedControl` | `createPartialMock()`, `createMock()`, a mock without the original constructor in `Tests\ClosedProjectRuntimeTest`: generated doubles only |
| `FakedControl` | `Tests\FakeFakedControl` (final, `prepare()` attaches): a hand-written double only |
| `BothControl` | `Tests\FakeBothControl` and a partial mock: both kinds |
| `HelperBaseControl` (abstract) | `HelperBaseChild`, not overriding the helper |
| `OverriddenBaseControl` (abstract) | `OverridingBaseControl`, overriding the helper |

The finding at `$input->getForm()` is `orisai.nette.component.unattachedParentAccess` ("always throws") or
`possiblyUnattachedParentAccess` ("may throw"), pinned by `tests/Unit/ClosedProject/{Closed,Open}{Counted,Uncounted}Test.php`
(the same as a real `phpstan analyse` of the two directories):

| Class | closed, counted | closed, not counted | open, counted | open, not counted |
|---|---|---|---|---|
| `HelperControl`, `HelperBaseControl` | always ¹ | always ¹ | always | always |
| `OverriddenControl`, `OverriddenBaseControl` | may | may | may | may |
| `MockedControl`, `FakedControl`, `BothControl` | may | always ² | may | always |

¹ Tip "Closed project: no subclass of …\HelperControl overrides prepare()." ² The same plus "Its test doubles are not
counted." An open project prints no tip: evidence counts as in a closed project, its absence proves nothing.

- **Runtime** (`Tests\ClosedProjectRuntimeTest`, the real nette classes): every real object of the five production
  classes not overridden in production throws `InvalidStateException`; `OverridingControl`, `FakeFakedControl`,
  `FakeBothControl` and a partial mock whose `prepare()` attaches do not; `createMock()` runs no original method; a mock
  without the original constructor still runs `build()` and throws. So "not counted" is right for production code and
  "counted" is right for every object that reaches the call.
- **Invalidation** (`tests/Integration/Component/Invalidation/ClosedProjectInvalidationTest.php`, forked and spawned
  workers): a subclass overriding the helper, added in a new file nothing names, re-analyses the control and the new
  file and turns "always" into "may"; deleting it turns it back; an unrelated edit re-analyses that file alone; warm
  runs tokenise no file. `ClosedProjectStoresInvalidationTest` pins the stores (`clone`, `clone kept`,
  `forms abstract`, `tree abstract`, `forms double`, `tree double`, `latte double`, `forms static kept`).

### Measured on the benchmark

phpstan-nette-benchmark, a copy per combination with `projectType` and `countTestDoubles` set in `phpstan/app.neon`,
`make findings LIB=<core branch>,<this branch>`, one process at a time: the findings are identical in all four
combinations and equal to the benchmark's `expected/`. Its scanned set (3666 files, 2502 named production classes, 490
final, 9 abstract, 2003 neither) has no class extended by production code, no test code and no `eval` or unknown double;
the generated application extends only its abstract bases and calls no helper whose override decides an attachment.
The precision is available there, no site uses it. A cold run tokenises the 3666 files, a warm run none. Reading every
non-final method as overridable in an open project (the conservative alternative) changed 3 findings, all in
`scripts/forms/locals/main.php`: a `noSuchComponent` became possible and two `phpstan.dumpType` widened to
`IComponent`.

## Where an open project is read as written

Each entry is a place where the open-project answer for a class either *assumes* something a subclass in someone
else's code could legally break (the answer is more precise than the declarations prove), reads a scanned subclass's
*evidence* for the parent (the answer depends on which subclasses the library contains), or is *strict* where a
subclass may legally make the code work (the parent is read as what it declares, so the user sees a finding a
substitution would not trigger). A closed project has none of these. Each gives what is assumed, a legal subclass
breaking it, what the user sees, and the declaration that would settle it; "Sites" name the code and the fixtures.

### C1. A first-party helper of a non-final class is followed as written (*assumes*)

- **Assumed**: a subclass does not override a helper the class's own code calls.
  ```php
  class Grid extends Control {
      public function __construct() { $this->build(); }
      protected function build(): void { $this->addComponent(new Paginator(), 'paginator'); }
  }
  class OrderGrid extends Grid { protected function build(): void {} }
  ```
- **User sees**: `$this['paginator']` in `Grid` (and `{control paginator}`) certain, no finding; on an `OrderGrid` it
  throws. `isset($this['paginator'])` is reported always true.
- **Needed**: a declaration of the component structure the subclass keeps (a class-level
  `@phpstan-nette-component paginator: Paginator`), or `final`/`private` on the helper, read as not overridable.
- Sites: `HierarchyOverrides::mayOverride()`, the traces' `mayOverride()`; `tests/Unit/Component/SubclassRows/` (row 1).

### C2. The lazy read on `$this` runs the class's own factory (*assumes*)

- **Assumed**: `$this['x']` creates what the class's `createComponentX()` returns; a subclass does not override the
  factory with another class or shape.
  ```php
  class Shop extends Control {
      protected function createComponentCart(): Control { return new Cart(); }
      public function handleAdd(): void { $this['cart']->addItem(); }
  }
  class KioskShop extends Shop { protected function createComponentCart(): Control { return new MiniCart(); } }
  ```
- **User sees**: `$this['cart']` is `Cart` (narrower than the declared `Control`), so `->addItem()` passes; a `MiniCart`
  may lack it, and every child read below `cart` follows.
- **Needed**: the factory's declared return type as the contract (it is where the class or the factory is abstract); for
  a concrete factory a way to mark it overridable (`final` works).
- Sites: `TracedComponentChildren`, `ComponentReadTypeResolver`; the forms side is F2.

### C3. `static::CONST` and `static::class` name the class itself (*assumes*)

- **Assumed**: late static binding resolves to the class whose code is read, unless a scanned subclass redeclares the
  constant.
  ```php
  class Panel extends Control {
      public const SLOT = 'body';
      public function __construct() { $this->addComponent(new Box(), static::SLOT); }
  }
  class SidePanel extends Panel { public const SLOT = 'side'; }
  ```
- **User sees**: `$this['body']` in `Panel` certain; on a `SidePanel` the child is `side`.
- **Needed**: `final` constants (PHP 8.1) are exact; for others the structure declaration of C1.
- Sites: `HierarchyOverrides::lateStatic()`.

### C4. `$this->m($form)` counts as a certain add (*assumes*)

- **Assumed**: a helper the read point sees adding to the argument is not overridden.
  ```php
  class PersonaControl extends Control {
      protected function createComponentForm(): Form { $f = new Form(); $this->addFields($f); $f['email']; return $f; }
      protected function addFields(Form $f): void { $f->addText('email'); }
  }
  class AnonPersonaControl extends PersonaControl { protected function addFields(Form $f): void {} }
  ```
- **User sees**: the read of `email` after the call certain, no finding.
- **Needed**: as C1. Sites: `ReadPoint::finality()`.

### C5. A removal by code the analysis does not read is ignored (*assumes*)

- **Assumed**: no subclass elsewhere removes a component the class defines (a package removes its own component through
  its own method).
  ```php
  class Layout extends Control {
      public function __construct() { $this->addComponent(new Menu(), 'menu'); }
      public function render(): void { $this['menu']->render(); }
  }
  class BareLayout extends Layout { public function __construct() { parent::__construct(); $this->removeComponent($this['menu']); } }
  ```
- **User sees**: `$this['menu']` in `Layout::render()` certain; on a `BareLayout` it throws. A scanned `BareLayout` makes
  it possibly missing (row 2, C7); one elsewhere does not.
- **Needed**: a declaration of what a subclass may remove (removals only through the package's own method).
- Sites: `HierarchyOverrides::strict()`, `SubclassRows{Open,Closed}ExistenceTest` (row 2).

### C6. A read of a concrete class certainly misses a name only a subclass could define (*strict*)

- **Assumed**: nothing; the read is strict (rows 3 and 4).
  ```php
  class Page extends Control {
      public function render(): void { $this['sidebar']->render(); }
  }
  class BlogPage extends Page { protected function createComponentSidebar(): Sidebar { return new Sidebar(); } }
  ```
- **User sees**: `orisai.nette.component.noSuchComponent` "Component 'sidebar' does not exist on Page.", also where
  `BlogPage` is scanned (an add in a subclass's own body likewise); on a `BlogPage` the read works.
- **Needed**: an abstract factory (`abstract protected function createComponentSidebar(): Sidebar;`, read as existing,
  row 6) or a structure declaration; the tip suggests typing the value as the subclass.
- Sites: `ChildExistence::openness()`, `ComponentAdds::strict()`; rows 3 and 4 of `SubclassRowsOpenExistenceTest`.

### C7. A scanned subclass may take a name away from its parent (*evidence*)

- **Assumed**: the scanned subclasses are evidence of what the parent's objects may be; row 2 reads a name the parent
  defines as possibly missing where a scanned subclass overrides the factory or helper without it.
  ```php
  class Wizard extends Control { public function __construct() { $this->addComponent(new Step(), 'intro'); } }
  class QuickWizard extends Wizard { public function __construct() {} }  // in Wizard: $this['intro'] "may not exist"
  ```
- **User sees**: the parent's read weakened by a subclass its author may not count as part of its contract; removing
  `QuickWizard` from the library makes the read certain. The evidence only weakens an answer, never narrows it.
- **Needed**: the structure declaration of C1. Sites: `TracedComponentChildren::strictlyJoined()`,
  `FormShape::restrictedTo()`.

### C8. A child read of an abstract class or an interface may not exist (*strict*, compliant)

For contrast: "may not exist" on an abstract class even where a scanned subclass declares the factory
(`possiblyNoSuchComponent`, "type the value as the subclass declaring it") is what the declaration proves. The tip names
the scanned subclasses declaring the factory: evidence in the tip only, not in the answer.

### F1. A form hook of a non-final class is followed as written (*assumes*)

- **Assumed**: as C1, for the forms trace: a non-final, non-abstract class's builder and the helpers it calls are traced
  exactly.
  ```php
  class SignUpControl extends Control {
      protected function createComponentForm(): Form { $f = new Form(); $this->addTerms($f); return $f; }
      protected function addTerms(Form $f): void { $f->addCheckbox('terms')->setRequired(); }
  }
  class InviteSignUpControl extends SignUpControl { protected function addTerms(Form $f): void {} }
  ```
- **User sees**: `$form['terms']` and `$values->terms` certain in the handler and in `{input terms}`; on the invite
  control the field is missing.
- **Needed**: as C1; an `@orisai-nette-form-adds`-style tag on the hook saying what every override adds would make it a
  contract.
- Sites: `TracedFormShapes::compute()`, `computeFactoryMethod()` (strict join of scanned subclasses only),
  `MAbstractHookOverrideFollowed`. The renderer of the form (`getRenderer()`) rides on the same trace.

### F2. A factory of a non-final class is typed by its body (*assumes*)

- **Assumed**: the body's returned classes narrow the declared return type.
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
- **Needed**: the declared return type as the contract for an overridable factory, or the factory `final`.
- Sites: `ComponentModelAccessDynamicReturnTypeExtension::withDeclaredOthers()`, `ReadNarrowing`;
  `tests/Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php`.

### F3. A protected property of a concrete class holds what the class writes (*assumes*)

- **Assumed**: a subclass does not write or mutate the protected property holding a form.
  ```php
  class ContactControl extends Control {
      protected Form $form;
      public function __construct() { $this->form = new Form(); $this->form->addText('email'); }
      public function process(): void { $this->form['email']->getValue(); }
  }
  class PhoneContactControl extends ContactControl { public function __construct() { $this->form = new Form(); } }
  ```
- **User sees**: `$this->form['email']` certain in `ContactControl`; on the subclass it throws. A field only a subclass
  adds is certainly missing in the parent (C6 for forms).
- **Needed**: `private` (read exactly), or `readonly` with a `final` constructor; a declaration of what the property
  holds (`@var Form{email: TextInput}` as a contract).
- Sites: `TracedFormShapes::subclassMayAccess()` (closed only), `PropertyFormVisibilityOpens.php`,
  `DumpTypeSubclassOpen/MChildProperty.php`.

### F4. A nette/forms model stays claimed for a class no scanned subclass changes (*assumes*)

- **Assumed**: a form class's `add*()` and the package's self-called methods are nette/forms' own unless a scanned
  subclass overrides one.
  ```php
  class AppForm extends Nette\Application\UI\Form {}
  final class LegacyForm extends AppForm {
      public function addText(string $name, $label = null, ?int $cols = null, ?int $maxLength = null): TextInput
      { return parent::addText($name . '_x', $label); }
  }
  // a helper typed (AppForm $form) given a LegacyForm by a consumer
  ```
- **User sees**: the helper's `$form['name']` after `addText('name')` certain; a consumer's `LegacyForm` names it
  `name_x`.
- **Needed**: `final` add methods, or a parameter typed by a final class.
- Sites: `HierarchyOverrides::mayOverridePackage()`, `FormFactories::overridesPackage()`.

### F5. An abstract owner's handler reads only what the owner adds (*strict*)

- **Assumed**: nothing; in an open project the handler of an abstract owner gets no answer of the subclasses' forms, so
  the values are what PHPStan declares (`TracedFormShapes::abstractHandler()`, `MAbstractOwnerHandlerParam`).
- **User sees**: no field finding in such a handler, whatever the concrete subclasses build.
- **Needed**: the abstract factory's declared form shape as a contract (row 6's open half through a deeper chain).

### L1. A non-final renderer's render facts are traced as written (*assumes*)

- **Assumed**: as C1, for the Latte trace: the variables, filters, functions and tags a renderer registers come from
  its own methods; an override of a helper (`prepare()`, `createTemplate()`) is not considered.
  ```php
  class ArticleControl extends Control {
      public function render(): void { $this->prepare(); $this->template->render(__DIR__ . '/article.latte'); }
      protected function prepare(): void { $this->template->title = 'News'; }
  }
  class PlainArticleControl extends ArticleControl { protected function prepare(): void {} }
  ```
- **User sees**: `{$title}` defined, no finding; rendered by `PlainArticleControl` it is undefined.
- **Needed**: a typed template class (`ArticleTemplate` with `public string $title;`), the interface Latte stops at; the
  renderer's side is checked against it at the render, so the subclass's own project reports it.
- Sites: `LatteTraceHooks::mayOverride()`.

### L2. The template of a non-final renderer reads a component as the renderer's own read (*assumes*)

- **Assumed**: the template's `$control['x']`, `{control x}` and `{form x}` read what the renderer class's own read
  gives (C2, F2 through the template); a renderer extending another renderer of the same template is read as that
  renderer (L3).
- **Breaking subclass**: C2's `KioskShop` rendering `Shop`'s template: `{$control['cart']->getTotal()}` passes as `Cart`,
  a `MiniCart` may lack `getTotal()`.
- **Needed**: as C2; `{templateType}` declaring `$control` as an interface the components satisfy.
- Sites: `TemplateRenderers::classesOf()`, `RendererReadTypeResolver`.

### L3. A template is typed by the renderers that render it, not by their subclasses (compliant)

For contrast: in an open project a renderer of the template whose class extends another renderer of the same template
is left out, and the parent's read stands for it, so a subclass's factory or override does not reach the parent's
template (`AbstractRendererReadSpawnTest`, `TemplateComponentReadsTest`, `TemplateComponentTipsSpawnTest`). L4 lists
what this leaves unchecked.

### L4. What the template of an abstract or non-final renderer does not check (*strict*)

- **Assumed**: nothing; the template reads what the renderer class declares.
  ```php
  abstract class BaseWidget extends Control {
      abstract protected function createComponentForm(): IComponent;
      public function render(): void { $this->template->render(__DIR__ . '/widget.latte'); }
  }
  final class SignInWidget extends BaseWidget { protected function createComponentForm(): IComponent { return new SignInForm(); } }
  // widget.latte: {$control['form']['email']->getValue()}
  ```
- **User sees**, in an open project:
  - `$control['form']` is the declared `IComponent`: PHPStan's `offsetAccess.nonOffsetAccessible`, and no field finding
    on the form;
  - a name only subclasses declare is `possiblyNoSuchComponent` on the base class;
  - a name nothing declares is `possiblyNoSuchComponent` on an abstract base, so `{try}{control nope}{/try}` is silent;
  - the tip is the class's ("a subclass may declare its factory", naming the scanned subclasses declaring it), not a
    per-renderer count;
  - a concrete non-final base: the subclasses' overrides do not widen the read (C2);
  - the Latte–Forms bridge (`{form x}`, `{input x}`) is unaffected: `FormPairing` reads every discovery record itself
    and keeps the wide type or stays silent where the base does not resolve to one form.
- **Needed**: `{templateType}` (or the abstract factory's declared type) naming the classes the components are;
  `{if $control instanceof SignInWidget}` narrows as PHP does. A closed project keeps the join of the concrete
  renderers.
- Sites: `TemplateRenderers::classesOf()`; `AbstractRendererReadSpawnTest`, `TemplateReadNarrowingSpawnTest`.

### L5. Nette's `<Name>Template` is read for the scanned renderer's own name (*assumes*)

- **Assumed**: the template class a renderer creates is its `formatTemplateClass()` answer for its own class name
  (`<Name>Template` where it exists, else the factory's class; `FactoryProvidedVars::createdClassOf()`).
  ```php
  class GridControl extends Control { public function render(): void { $this->template->render(__DIR__ . '/grid.latte'); } }
  class GridTemplate extends Template { public Paginator $paginator; }
  class OrderGridControl extends GridControl {}   // Nette looks for OrderGridTemplate
  // grid.latte: {$paginator->page}
  ```
- **User sees**: `$paginator` typed `Paginator` and defined; an `OrderGridControl` gets Nette's `DefaultTemplate`
  (`formatTemplateClass()` formats `static::class`), so the variable is unset unless assigned.
- **Needed**: `formatTemplateClass()` overridden to return the class, or `{templateType GridTemplate}`.
- Sites: `FactoryProvidedVars::createdClassOf()`, `TemplateClassCandidates`; `FactoryVariablesRendererShapeSpawnTest`.

### L6. A presenter's per-action template classes are judged per entry action (*assumes*)

- **Assumed**: the action in effect when a presenter's template is created is its entry action and its
  `<Name><Action>Template` is the class, unless the presenter calls `changeAction()`/`switch()` or overrides
  `formatTemplateClass()` in the scanned code.
  ```php
  class ArticlePresenter extends Presenter { public function renderEdit(): void { $this->template->article = $this->load(); } }
  class ArticleEditTemplate extends Template { public Article $article; }
  class DraftArticlePresenter extends ArticlePresenter { public function actionEdit(): void { $this->changeAction('preview'); } }
  ```
- **User sees**: `edit.latte` reads `$article` as `Article`, assigned; a `DraftArticlePresenter` creates the preview
  action's class (or `DefaultTemplate`). The `<Name>` part follows L5.
- **Needed**: as L5, a declared template class per view.
- Sites: `TemplatePropertyJudge::actionClasses()`, `FactoryProvidedVars`.

### L7. A template property is initialised by the scanned renderers' renders (*evidence*, *assumes*)

- **Assumed**: the renders of a template class are those of the scanned renderers that may create it or a subclass; an
  inherited property is judged over the renderers of every subclass.
  ```php
  class BaseTemplate extends Template { public string $title; }
  class PageControl extends Control {
      public function formatTemplateClass(): string { return BaseTemplate::class; }
      public function render(): void { $this->template->title = 'x'; $this->template->render(__DIR__ . '/p.latte'); }
  }
  class QuietPageControl extends PageControl { public function render(): void { $this->template->render(__DIR__ . '/p.latte'); } }
  ```
- **User sees**: `BaseTemplate::$title` reported per scanned renderer; a subclass elsewhere rendering without assigning
  is its own project's finding. A scanned subclass's render decides the answer for the class declaring the property.
- **Needed**: nothing for the contract (the template class is the interface); the evidence part would need the answer
  per renderer class only.
- Sites: `TemplatePropertyJudge`.

### L8. A template parameter of a non-private method is open (compliant)

For contrast: in an open project a public or protected method may be handed any template by outside code, so its
template parameter is open whatever the scanned callers assign; only a private method, and every method of a closed
project, is the join over its call sites ([template parameters](#template-parameters)). A method tagged
`@orisai-nette-latte-generic-render` is checked at each visible call instead ([generic renders](#generic-renders)).

### L9. An uncalled method is a way in of its own (compliant)

For contrast: in an open project a public or protected method the framework does not call renders in its own context,
as outside code may call it. A private method renders only where a call may enter it, which assumes no call from
outside the analysed paths and no vendor code building its name ([uncalled methods](#uncalled-methods)).

### D1. The containers the loader builds are all the configuration there is (*assumes*)

- **Assumed**: an inject member is set where the analysed containers set it, and the answer for a class joins the
  creations of the class and its subclasses in those containers.
  ```php
  class Mailer { /** @inject */ public Logger $logger; }
  // the library's test container registers Mailer without inject: true
  class AuditMailer extends Mailer {}
  // a consumer registers AuditMailer with inject: true, or Mailer through its decorator section
  ```
- **User sees**: `orisai.nette.dic.injectNotConfigured` on `Mailer::$logger` in the library; a consumer's container sets
  it. A scanned subclass's service decides the parent's answer (*evidence*).
- **Needed**: the library's own contract for its services (a NEON section it ships as the one consumers use), or the
  finding limited to a closed project.
- Sites: `Dic\Inject\ContainerInjections`, `InjectNotConfiguredRule` ([dic.md](dic.md#inject-members-the-container-does-not-set)).

### D2. Test code counts as usage in an open project (*evidence*)

- **Assumed**: an open project is a library, so a `new Probed()` in its tests is a creation where nothing may inject.
- **User sees**: `possiblyInjectNotConfigured` for a class only the tests create; a test double extending a class is a
  counted subclass in both project types.
- **Needed**: nothing; an application sets `projectType: closed`.

## Uncalled methods

Outside code may call a public or protected method of an open project, but nothing outside calls a closed project's
code, so there an uncalled method is no way in. Calls are counted as shipmonk/dead-code-detector counts them, so a method
is thrown away only where the absence of a call is provable. The component, forms and Latte domains apply the same rule
(Latte's mechanics: [latte.md](latte.md)).

- **Entries**: a public method of a renderer that is neither a presenter nor a control, and a method of a presenter or a
  control no lifecycle path enters.
- **`@api` is a way in**: a method `@api` marks (on itself, its class, or an ancestor or interface declaring the method
  itself, inside the analysed paths) may be called from outside in a closed project too, as dead-code-detector reads
  `@api`; it stays an entry, and a template parameter of it stays open.
- **Not entries, the framework calls them**: magic methods, lifecycle and factory names, methods with an attribute,
  methods a vendor ancestor or interface declares, test code, magic accessors of a class with `__get()`/`__set()`, and
  methods a DI configuration names.
- **An open project**: a public or protected entry is a way in of its own.
- **A closed project, and a private entry in any**: an entry renders only where a call may enter it.
- **A possible call**: a receiver of no known class (`mixed`, `object`, no type), the class, a subclass inheriting the
  method, an ancestor or interface of the class, an interface a subclass may implement; a name an expression builds, a
  string or first-class callable naming the method, a call in a template, and `ReflectionClass::getMethods()`.
- **No call**: a receiver proven to be an unrelated class or no object.
- **A receiver is typed as PHPStan types it, PHPDoc included**; a type an object of no known class may be (`mixed`,
  `object`, an unbound template type, a union holding one) is any object, which only keeps more methods alive. A
  template type counts as its bound.
- **A call counts where its body may run**: a method only dead methods call is dead too, as is a cycle nothing else
  calls.
- **A method no call may enter contributes nothing**, so a template only it renders is an orphan.
- **An orphan reports only what holds however it is rendered**: the orphan finding, naming the uncalled methods
  rendering it, and what its own source or declarations decide (syntax, unknown tags, includes and classes, the types of
  a `{templateType}` or `{parameters}`). What a renderer decides (variables, filters, functions, providers, blocks) and
  what includers pass is not reported: one finding says the template has no renderer instead of one per variable.
  Suppressing needs proof, so only a template the per-file verdict proves orphan is quiet; a template of a directory
  holding a convention candidate keeps its findings.
- **The method itself is not reported**: dead code is dead-code-detector's.

## Template parameters

A method taking the template in a parameter is an entry whose template the trace holds nothing of; reading it only
where the class creates a template would make the answer depend on file layout.

- **A class with a first-party method taking a template parameter qualifies**; a static such method is an entry too;
  the parameter of an entry is a held template, open (`OPEN_UNATTRIBUTED`).
- **In a closed project, and for a private method in an open one, the method's template is the join over its call
  sites**: every caller assigns → defined, some → possibly undefined with a tip naming a caller that does not, none →
  undefined.
- **Any call site the analysis cannot attribute keeps the method open**: a string or first-class callable naming it, a
  DI configuration calling it, a call outside a named method, a caller passing a template it does not follow, a magic,
  attributed, lifecycle or vendor-declared method name, a body writing the parameter.
- **A call on a receiver proven to be of an unrelated class, or in a body no way in reaches, is no call site**
  ([uncalled methods](#uncalled-methods)); with no call site a closed project's method renders nothing.
- **One hop**: a call site counts only as the outermost entry of a chain; two methods passing the template keep it
  open, unless the relay is a [generic render](#generic-renders).
- **A non-private method in an open project stays open**: the compliant stopping point
  ([L8](#l8-a-template-parameter-of-a-non-private-method-is-open-compliant)).
- **A constructor storing its template parameter into the template property** (promoted too) replaces the template.

## Generic renders

- **`@orisai-nette-latte-generic-render $t` says a method renders, or passes on, what its callers pass in `$t`.** Its
  call sites then stand for the call site inside it, recursively; an untagged relay is a boundary (the one-hop bound).
- **A generic render in an open project is checked at each visible caller**: the template keeps its own findings, as
  outside callers are unseen, and each call passing a followed template reports at the call what the template reads that
  the call does not assign; nothing only callers assign becomes certain in the template.
- **A tag naming no template parameter the method renders or passes on is a finding**, not ignored
  (`GenericRenderAnnotationRule`). Mechanics: [latte.md](latte.md).

## Names a loop or a choice gives

A name among a few known ones closes the container with optional keys instead of opening it: opening it would make
every read of the form a possible finding ("Soundness over precision" does not require throwing away a known set).

- **A name among a few known ones is an optional key, the form stays closed.** An add whose name is provably one of at
  most eight names adds each as `name?` and opens nothing; more open the container for `DYNAMIC_NAME`. Provably one of:
  the key or the value (destructured too, by the literal keys leading to the variable) of a foreach over an array known
  item by item (an array literal, a class constant, a local or bound parameter every write of which is one and whose
  items nothing writes or may take by reference), either arm of a ternary, and in first-party code PHPStan's union of
  constant strings for the argument where no local it reads is written in a way PHPStan types imprecisely
  ([forms.md](forms.md)). The same add call gives every name the same control class. A handler's `$values->street`
  reads a nullable value, as for any optional field. Pinned by `MatrixAssert/LoopNames`, `FormMacroLoopNamesSpawnTest`.
- **Certain presence where the core unrolls the loop**: every key is added exactly once only when the loop variable is
  bound item by item, which the core does for a foreach whose body leaves early nowhere and writes no loop variable
  (`TraceHooks::iteratedItems()`, `ComponentTreeModel::iteratedItems()`). The items are known scope-free for an array
  literal, a class constant, a parameter bound to a known array and a local assigned one once before the loop. Else, in
  first-party code, each constant array PHPStan types the expression as is one variant (`typedItems()`), taken only
  where no element is taken by reference, iterated by reference, destructured into or handed to a call
  (`referencesItems()`), because PHPStan types those imprecisely. An item in every variant is certain, one in some
  optional; a catch around the loop sees each name optional. Pinned by `MatrixAssert/LoopNamesCertain`,
  `MatrixAssert/LoopNamesTyped`, `KnownLoopAddsSpawnTest`.
- **A body that may skip or stop an iteration** (`continue`, `break`, `return`, `throw`) adds each name optional, as a
  loop the core cannot unroll; above eight items the names are dynamic.
- **An array that may change is not known scope-free**: an element written, appended or unset leaves the names to
  PHPStan's type; a by-reference foreach over it, or the array handed to a method, a static call or a `new`, leaves them
  dynamic, because PHPStan keeps `array{'a', 'b'}` after `foreach ($names as &$one) { $one .= '_x'; }`.
- **An empty known array adds nothing** and opens nothing.
- **A name PHPStan types as constant strings outside a loop** (`'preset' . ucfirst($key)`, `array_keys(self::X)`, a
  method declaring `@return array{a: string, b: string}`) is read like a local with several literal writes: each
  optional. A method returning a literal but declaring only `array` stays dynamic: PHPStan does not infer it, and the
  name reading reads no other body.

## Numeric names

Nette's name rule (`^[a-zA-Z0-9_]+$`) admits a name of digits (`'1'`, `'01'`, `'1e3'`); `'1.5'`, `'-1'` and `' 1'` throw
at registration. PHP keys an array by the integer of a canonical decimal string, so the container's components, the
values and every map of names carry `1` for `'1'` and keep `'01'` a string.

- **A name is a string everywhere it is read.** A map keyed by names is typed `array<int|string, …>` and its key cast
  back at the read (`(string) $key`, `array_map('strval', array_keys(…))`); names sort as strings (`SORT_STRING`), so
  the order does not depend on which keys PHP made integers.
- **An int offset is the name of its decimal string**: Nette's `ArrayAccess` casts it (`$form[1]`, `isset($form[1])`,
  `unset($form[1])`); `ComponentPath::offsetNames()` and `offsetName()` read an offset so. A call taking the name
  (`getComponent()`, `addComponent()`, an add method) is typed `string`, so an int there is a `TypeError` under strict
  types. phpstan/phpstan-nette's stub declares the container `ArrayAccess<string, …>`, so the form's type takes an int offset as the string
  before PHPStan's own offset checks see it.
- **No factory answers a numeric name**: Nette calls `createComponent<Name>()` only for a name `ucfirst()` changes.
- **The values carry the integer key as PHP does**: `$values->{'1'}`, `$values['1']` and `$values[1]` read the same
  field; `getValues('array')` is `array{1: …, '01': …}`.
- Pinned by `MatrixAssert/NumericNames`, `DumpType/NumericNamesResolve`, `ComponentExistenceRuleTest`
  (`NumericNamesControl`), `FormMacroNumericNamesSpawnTest` and `ComponentNamesRuntimeParityTest` (Nette's behaviour on
  the installed line).

## Enum names

- **An enum's cases are known item by item** (`EnumCases`): `cases()` lists each case in order; more than eight leave
  the names dynamic.
- **A name read off a case** is its `->name`, its `->value`, or what a method of no parameters returns for it. The
  method's body is read when it is one `return match ($this)`, one `switch ($this)` of returns or one constant array
  indexed by `$this->value` or `$this->name`; else PHPStan's single constant return type is taken.
- **An int-backed `->value` is an integer**, a name only where code makes a string of it: `(string)`, `strval()`, a
  concatenation, an interpolated string, or a `sprintf()` PHPStan folds to constant strings (first-party code).
- **A bare int argument is no name**: Nette's `$name` is a string, so it is a `TypeError` under strict types (PHPStan
  reports `argument.type`); the coercion of a file without strict types is not modelled, the name stays dynamic.
- Pinned by `MatrixAssertPhp81/EnumNames` and `ComponentNamesRuntimeParityTest`.

## Method and class tags

- **A method tag is inherited.** An override without the tag takes the tags of the methods it overrides: its parent
  class's, its interfaces' and the abstract methods of its traits; a private method and a constructor override none, and parameters are matched by position (`Support\Tag\InheritedTags`).
- **An override's own tag is in effect, and compatible with every tag it overrides.** A caller holding the overridden
  method's class relies on its tag. Each tag lists its parts by direction (`MethodTag::getParts()`): what a caller reads
  out an override may narrow, what a caller passes in it may widen, a part that is both it keeps; and
  `MethodTag::incompatibility()` checks them. An incompatible own tag is reported, never dropped:
  `TagOverrideRule` reports a contradiction (`<area>.incompatibleTagOverride`) and, without a tag of the override's
  own, inherited tags that disagree (`<area>.conflictingInheritedTags`). The check stands at the override, whose file
  depends on its ancestors, so a parent's edit re-analyses it.
- **A tag in a stub file is written on the method it declares**, ours and a project's alike: PHPStan reflects the stub's
  docblock, and `Support\Tag\TagFiles` counts the stub files when it skips a class none of whose files spells a tag.
  A stub file added, changed or removed changes the result cache's meta, so everything is re-analysed.
- **An overridden method without the tag promises what the analysis reads without it**
  (`MethodTag::untaggedIncompatibility()`): no modifier, no disabler, the control's read type for every argument, the
  class it returns; a tag in effect at the override that breaks it, its own or one inherited from an interface, is
  reported at the override, one that only narrows is not. A method the analysis knows by its name promises nothing a
  tag could state.
- **An invalid tag is reported once**: where it is written by the tag's own rule, at an override only where an
  inherited tag valid where written does not fit it.
- **A class tag is inherited like a method tag** (`Support\Tag\ClassTag`, `InheritedTags::resolveClass()`): a class
  without the tag takes the nearest declarations of its parent class and its interfaces, its own is in effect, and
  `TagOverrideRule` checks it at the class against each (`ClassTag::incompatibility()`, which also sees the subclass).
  An ancestor without the tag promises nothing a class tag states: a plain `BaseControl` reads `mixed`, a plain `Form`
  is no wizard.
- **A class tag that allows something adds up instead** (`@orisai-nette-component-scope`): the lines of the class, its
  parents and interfaces are all in effect, so an override has nothing to contradict.
- **A bound lets a subclass specialise a type tag** (`@orisai-nette-form-read-type <type> of <bound>`, also on
  `write-type`). With one a subclass's type and its own bound lie within the bound, either way, and a subclass
  narrowing the write type declares its own read type, as what it is written reads back. A type outside its own bound,
  a type or a bound missing, not parsing or naming an unknown class is malformed where written (`FormTypeTagRule`) and not in effect.
- **A type without a bound is fixed for every class below** (`ReadTypeTag`, `WriteTypeTag`), as an argument a class
  gives its parent's template is: a subclass may only read less or accept more, and what it then declares holds below
  it. A class meant to be specialised says so with a bound, `of mixed` for any type. A bound under a fixed write type
  is refused too: it would let a class further down accept less. The nearest declaration
  decides: a wider type below a fixed one may leave the bound above both. A built-in control declares no write type, so a
  `TextInput` may be made to hold `int`. A value contradicting the type in effect at the control's class is reported
  whatever the parents declare (`orisai.nette.forms.writeType`).
- **What PHPStan does with a class template**, which the type tags are measured against (`<type> of <bound>` is
  `@template T of <bound> = <type>`, a type alone `@extends Parent<type>`):

  | Case | PHPStan |
  |---|---|
  | `@template U of <same or narrower>`, `@extends Parent<U>` | allowed, `U`'s bound holds from there on |
  | `U` of a wider, another or no bound; `@extends Parent<outside>` | "is not subtype of template type T" |
  | `@extends Parent<X>`, then another argument below | "class is not generic": `X` stays; a signature varies by the method rules only |
  | no `@extends` | the default, else the bound ("does not specify its types"); not generic below |
  | a method type without a template | a parameter may widen, a return narrow |
  | covariant, contravariant template | the same bound checks; only what is assignable to it differs |
  | several interfaces | each bound is checked; signatures that disagree are reported at the class implementing them |

  The tags depart from it on purpose in two places. A class without the tag passes on the type and the bound it
  inherits, so a plain base class between two controls changes nothing. A bound under a fixed write type is refused,
  where PHPStan accepts a new template over a fixed parameter, although a caller holding the parent then breaks it.
- **Every tag is checked where it is written** (`Support\Tag\TagCheck`). Each area lists its tags with the declarations
  they are read on (`TagChecks::getPlaces()`) and says why one is not read on a class or a method and what is wrong
  with it. `TagCheckRule` reports an unknown name (`orisai.nette.unknownTag`), a tag nothing reads (`misplacedTag`),
  one written twice (`duplicateTag`) and one that does not parse (`malformed`), which is not in effect either. What an
  area's own rule reports of analysed code (`FormAddsAnnotationRule`, `FormTypeTagRule`, `GenericRenderAnnotationRule`)
  is not repeated.
- **A tag opens a docblock line** (the core's `Support\WrittenTags`, `TagOperands`); a mention in a sentence is neither
  read nor checked.
- **An interface may carry any tag of a class or method** for what implements it, a catalog only the tags read by name.
  A trait's method is judged in each class using it; a class inherits no class tag from a trait.
- **A stub file is checked at the end of the run** (`StubTagCheckRule`), as PHPStan runs no rule on one, for the classes
  that exist. The library's own are checked by its tests only: checking them reflects every control they name.
- **A wizard without a first step is reported where nothing can add one**: a final class, in a closed project one
  nothing extends.
- **Every tag the library reads is a method or class tag, or is listed as none, and has a place**
  (`EveryTagIsCheckedTest`), so a new tag states its compatibility and where it is read.

## Standard PHPDoc tags

A tag PHPStan reads too is read as PHPStan reads it: from its resolved PHPDoc (`FileTypeMapper`, reflection) where there is
one, else from the doc comment by `Support\TypeTags`, which holds PHPStan's order of the prefixed tags (`@phpstan-var`
over `@psalm-var` over `@phan-var` over `@var`, whatever their order in the comment). `@template` differs, the first tag
of the strongest prefix counts (`ClassNameScope`). Not known from the text: PHPStan skips a `@psalm-` tag whose type it cannot
resolve. What only the framework reads at runtime (`@inject`, `@persistent`, `@filter`, `@function`, the `@property` tags
behind `SmartObject`'s `__get()`) has no prefixed form there, so none is read.

## Soundness

- **Every pattern is analysed, used or not.** A construct being unused in an application, or forbidden by another rule,
  is never a reason to support it less. Sweep every call, flow and language construct (first-class callables, dynamic
  and nullsafe calls, multiple returns, `if`/`match`/`try`, loops, closures by value and by reference, references,
  destructuring, chained assignments, variable variables, named arguments and spread, traits, `parent::`, recursion).
  Method-access forms analyse the same as their array or operator equivalents.
- **Soundness over precision.** What cannot be followed opens or widens the result. It never crashes, is never
  attributed to something else and is never left closed, because a closed result produces a false "does not exist".
- **Invalid code must be flagged.** Fixtures include code the analysis has to report, proving a soundness fix did not
  suppress real findings.
- **Unknown is reported, not silenced.** A name that may be undefined (filter, function, variable, macro, block,
  provider, component, …) is reported under a separate, weaker identifier than the certainly-undefined one, as calling
  `$object->$variableMethod()` is. A template variable is the exception: PHPStan reports both under
  `variable.undefined`, told apart by the message, and so does the extension. An open or unknown set is no reason to stay silent: a component name present only on
  some paths, and a child set that is open, are `orisai.nette.component.possiblyNoSuchComponent`. What the analysis
  cannot judge at all, where the user can let it, gets an identifier of its own saying what is not known and how to
  state it, once per site (`orisai.nette.latte.fileDiscoveryOpaque`, `orisai.nette.link.*Opaque`,
  `orisai.nette.link.dynamicDestination`, `orisai.nette.latteForms.formOpaque`); where nothing can be wrong it stays silent.
- **Cross-class event handlers are maybe arms.** A handler appended to another object's `on<Event>[]` runs as a maybe
  arm of the step that fires the event, an over-approximation.
- **No template-side guard replication.** A guard in the template (`{if $presenter->getAction() === 'add'}`) does not
  refine definedness; the user's fix is to check the existence of the conditionally added variable.
- **Precise optional key over an open shape.** When the extra key of an `array{…}` shape is known, add it as an optional
  key (`b?: T`); open the shape with `...` only when the extra keys cannot be known.

## Findings

- **No line numbers in messages and tips.** A line moves with every edit above it and says nothing about the problem, so
  a text names another site by its class and method, or by its file and the construct in it (`MessageShapeTest`). The
  position the Latte engine puts into its own messages is left out (`EngineMessage`), the finding's line has it. Output a debug
  function is asked for names lines.
- **The message is the claim, the tip is the explanation.** Which path assigns a variable, or why something is only
  possible, goes into the tip, not after a dash in the message.
- **Application decisions come through an interface the application implements.** Where an application decides
  something in code (the template file of a mail manager, a locator), the library offers an interface, and the
  implementation shares the code the application really uses. Configuration values and formulas are brittle: an
  application change breaks them silently. Declarations such as `{parameters}` or `{templateType}` do not replace this,
  because the file location has to be checked too.

## Caching

- **Cold equals warm.** A run served from caches reports exactly what a run without them reports. CI running cold is no
  excuse: a developer's warm local run must agree. With narrowing on, this holds once the committed store is at its
  fixpoint ([latte.md](latte.md)). How to keep it: [invalidation.md](invalidation.md).
- **A configuration value in a persisted fact is part of its key.** Anything read from `orisai.nette.*` that influences
  a fact a cache keeps belongs in that cache's envelope or salt.
- **A salt covers every file the code it stands for can load.** For first-party code that is the whole directory tree
  of the class, for vendor code the package version, and the salt reaches the result cache too. A salt over the
  extension class file alone goes stale when a sibling file it loads changes, and survives deleting the result cache.

## Configuration

- **Nothing derivable from configuration is hardcoded.** A list duplicating the project's or the framework's
  configuration (analysed directories, scopes, class lineages) drifts silently when that configuration changes, and
  substring matching on paths false-hits (a vendor directory containing `/libs/`). Inject PHPStan's resolved parameter
  through the service config and test containment by realpath directory boundary
  (`$f === $base || str_starts_with($f, $base . DIRECTORY_SEPARATOR)`).
- **Project code is the paths given to PHPStan**, configured or on the command line. "Is this project code?" reads the
  core's `orisai.trace.projectPaths` (`ProjectPaths`) through its `VendorBoundary`, an index over the project's files
  `orisai.trace.givenPaths`, neither the CLI-narrowed `%analysedPaths%` alone, because a run over one file must not
  change what counts as project code, and the stores key on it (`FormsCodeVersion::pathsDigest()` in the shape store). `excludePaths` stay inside it: a vendored library excluded
  from the analysis is still first-party. `%analysedPaths%` answers only "what did this run see", e.g. whether the
  narrowing store may prune a slice without an includer record. A test overrides the service's argument.
- **Structural reflection over configured class lists.** Where reflection can carry a decision, it does: the Latte
  bridge needs no base-control lineage option, because overridden `$template`/`createTemplate()`/`getTemplate()` types
  and the template factory default replace it, and a replicator's row class is read from the code stating it. A
  consumer-specific value the library cannot derive becomes an `orisai.nette.*` option with a generic default.
- **The core's options are `orisai.trace.*`** and the core validates them itself (`Tracing\TraceConfiguration`), never
  through Nette's `Configuration`.

## Acceptance

- **Mechanism correctness, not application effect.** A mechanism that handles an analysable pattern correctly is worth
  shipping even when it changes nothing in an application: real findings are composed of several smaller blockers, and
  one mechanism may show no effect until a complementary one lands. Acceptance is mechanism correctness on fixtures, no
  regression, determinism (cold equals warm) and no widening to `mixed`; the effect on an application is information,
  never a gate and never a reason to roll back. Sorting an application's findings by blocker is a roadmap, not a
  threshold.
- **Every change has a fixture, documentation and its limitations.** A rule, extension or collector change comes with
  at least one fixture for the pattern it handles, user-facing documentation, and a known-limitations entry where the
  shipped state is not the ideal one. A deliberate bail-out gets a fixture pinning that it stays a bail-out.
- **Every analysed pattern has a test that runs the real framework.** For each pattern the analysis models (lifecycle
  order, `setView`, `setFile`, signals, …) a test executes the real Nette code and proves the runtime behaves as the
  analysis says.
- **Fixtures are not the application.** A change that affects resolution is also checked on a whole real project: cold
  and warm runs agree, the warm run re-analyses nothing, and every new finding kind is reviewed for a library fault.
  Fixture suites are single-file scale and miss cross-file cache divergences.
- **Tests never use application code.** The library's tests use minimal fixture replicas.
- **Unit tests assert deterministic counts, never wall-clock or CPU time**, as times vary with load and machine. A test
  pinning that work stays bounded counts what the code does (paths entering a body, traces, store reads); time and CPU
  belong in the Tally benchmarks. The one resource bound,
  `Latte3AdapterTest::testParsesDoNotPileUpWithTheCycleCollectorDisabled()` (memory growth of 400 Latte 3 parses with
  the cycle collector off under 96 MB), pins the adapter's own memory-triggered collection
  (`Latte3Adapter::collectParserCycles()` collects once usage grew by 64 MB); memory does not depend on load or CPU
  speed, and a count of cycles would pin something else (each parse leaves about 1,160 collectable cycles by design).
- **Shape tests assert the whole shape**: the full rendered output (`assertComponent()`, `ShapeSnapshotAssertions`),
  never a few `assertContains()` or `assertArrayHasKey()` probes, which pass while the rest of the shape is wrong
  ([testing.md](testing.md)).
- **Generated NEON is encoded, never concatenated.** Code writing a NEON config at runtime builds a PHP array and passes
  it to `Nette\Neon\Neon::encode($value, true)`, as `IsolatedPhpstanConfig`, `LattePhpstanConfig` and `ScratchProject`
  do. Keys in concatenated NEON are invisible to a search, so a renamed option survives there as a container-build
  failure or, worse, a flag silently defaulted. A hand-concatenated NEON block is a review finding; convert it when
  touching the harness.

## Code style

- **A docblock summary only when the name is not enough**: what, not why, at most two lines; parameter and return
  meanings in `@param`/`@return`.
- **The prose docblocks of the Forms subsystem** (`src/Forms/`, `tests/Unit/Forms/` and the other Forms test
  directories) are its local style: they record soundness constraints and mechanism invariants whose deletion would
  risk bugs. Do not flag or convert them.

## Dependencies

- **Nette packages are hard requirements**, not optional or suggested. Infection is not used (it pins php-parser 4 on
  PHP 7.4). Template discovery is on by default.
- **The primary `vendor/` is the newest resolvable set.** Static analysis runs on the highest supported PHP against it,
  with `phpVersion` fixed to that PHP, so PHPStan sees every feature the code and the vendor it calls use; the PHP floor
  is covered by tests, not by PHPStan. CI runs the newest set on the newest PHPs, `--prefer-lowest` on the lowest PHP,
  and each older-major profile on its highest compatible PHP.
- **Code is not kept parseable on a PHP its dependency excludes**: Latte 3 needs PHP 8.0, so `src/Latte/Version/Latte3/`
  has no PHP 7.4 rule.
- **PHPStan's internal APIs are acceptable where no public one exists**: they rarely change and are rarely removed
  without an alternative, a new minor is not installed until it is reviewed, and the check of the installed releases
  ([supported-versions.md](supported-versions.md)) fails on a patch release that may have changed one until it is
  reviewed.
- **Analysing a project root including its vendor directory is a wrong configuration**, not a case to support.
- **Supported lines**: Latte 2.11, 3.0 and 3.1, nette/application and nette/forms 3.1 to 3.3
  ([supported-versions.md](supported-versions.md)). An unsupported Latte is a configuration guard message, never an
  exception while the container is built; a Latte line whose generated code is not supported is excluded by the Composer
  constraint. The template surface a vendor class declares (`$template`) is a floor, DI metadata comes from the
  container's `$wiring` only, and an uninitialized `#[TemplateVariable]` property counts as present. A Latte 3 engine
  reader the harvest cannot find fails loudly rather than yielding an empty engine.

## Architecture

The layering follows the real dependencies; architecture tests (phpat: `tests/Architecture/LayeringTest.php`,
`TracingApiTest.php`) pin it. The table of layers is in [README.md](README.md).

- **Tracing is the base.** The tracing core (orisai/phpstan-trace) is framework-neutral and depends on no Nette
  package ([tracing.md](tracing.md)); the domains use only its public API, the classes `TracingApiTest` lists.
- **Forms depend on components, never the opposite.** Forms are an extension built on components; what both need
  (presence certainty, component paths) belongs to components.
- **Latte and forms are independent of each other.** The bridge connecting them is referred to by neither and uses
  the extension points of both; if a simpler arrangement is needed, the bridge lives in forms.
- **The component tree model lives in the Nette tracing layer.** Child classes, presence and identity of components
  come from traced paths (`NetteTracing`), not from a per-area walker; forms read the answers through an interface of
  the component area that names no tracing type.
- **Configuration has a base layer.** The base knows no area; each area (forms, Latte, the bridges) contributes its
  own configuration and checks to it.
- **Rules serve the real dependencies.** The application layer and forms depend on the component model directly;
  application and Latte, forms and Latte, application and forms each have a bridge; the component model used in Latte
  is a bridge too (the runtime does not need it, being plain PHP); DI connects everything and is a bridge as well. A
  rule that blocks a feature the real dependencies allow is changed, not worked around: the component model reaches
  Latte through a component–Latte bridge.

## Compatibility and changelog

- **No backward compatibility before the first release.** An option, class or behaviour is removed or renamed
  outright: no deprecated alias, no option kept without effect.
- **Internal changes have their own section**: a change that does not affect the library's user goes under
  `### Internal`, at the same level as Added, Changed and Removed.
- **Unreleased changes are merged, not stacked**: a change built on an unreleased change (no tag since) is merged into
  the original record, as the reader cares only about what changed between releases.
- **Before the first release** the changelog is a short list of the added features.
