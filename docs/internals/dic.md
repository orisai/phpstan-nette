Maintainer documentation; the user-facing guide is ../README.md.

# Nette DI container analysis

`src/Dic/` teaches PHPStan the shape of an application's compiled Nette DI containers: `$container->getService('foo')`
and `getByType(Bar::class)` get precise return types, and container misuse (missing services, types or tags, drift
between the application's runtime profiles) is caught statically instead of as a runtime `MissingServiceException`.

The bridge `src/DicTracing/` (`ContainerEventHandlers`, depending on this area and on `NetteTracing`, neither on it)
reads the compiled containers for the handlers a setup appends to an event of what a factory creates (a service's
factory method, a generated factory's `create()`); the trace of that class or of one it extends runs them where the
object fires the event ([tracing.md](tracing.md)). It parses only the appended expressions (`$service->onStartup[] = …`,
found by their generated line, each tied to the `$service = new …` before it) and keeps them as plain facts per created
class (event, receiver kind, receiver, method), never a syntax tree: a container of a large application parses into
hundreds of megabytes.

## What is analysed

- **One compiled container per runtime profile** (one for the console and one for HTTP, one per API variant), returned
  by the loader of `orisai.nette.dic.containerLoader`. Every query is answered per profile and reported with the
  profiles it concerns, so a service registered only in the HTTP container is caught where console code asks for it.
- **The analysis assumes only what `ContainerRuntimeParityTest` pins against real Nette DI**: the loader never calls
  `initialize()`, so extensions that run only there (session start, request-bound setup) leave no trace.

### Loader contract

- The loader file returns `array<string, Nette\DI\Container>` keyed by profile name; `MultiContainerRegistry` also
  accepts a bare `Container` as `['default' => $container]`. `DiscoveryResolver` and
  `TemplateFactoryDefaultResolver` (the Latte side, `orisai.nette.latte.templateFactoryContainerLoader`) accept the same
  two shapes.
- The services the other areas read are asked through `Support\ContainerServices`: `getByType()`, else the only
  service whose `createService<Name>()` returns the type, as a container compiled with `di › export › types: false`
  has no wiring. Several are not guessed. `Dic\Rule\ContainerContentsRule` reports a service no container of a
  loader gives, once per loader and service, at the end of the analysis (never cached); containers without one are
  fine beside one that has it. Where no container has a service of the type at all, it is reported only if the analysed
  code has a presenter (`PresenterCollector`): a project using the container alone leaves nothing out.
- A relative path resolves against the working directory. `Support\ContainerLoader` runs a loader file once per process,
  after the bootstrap files, for every reader of its containers (the registry, the presenter mappings, the Latte
  readers), and hands each reader a shallow copy: a service one reader creates, or a dynamic parameter it reads, is not
  in the containers of another. What the file throws is thrown to every reader. Each process still runs it, so a loader
  must lock where its rebuild races across processes (Nette's `ContainerLoader` does).
- **The loader must rebuild stale containers.** Vanilla `Nette\Bootstrap\Configurator` couples `autoRebuild` to debug
  mode, so a loader building with debug mode off never recompiles after NEON edits and the analysis reports a freshly
  registered service as `typeNotFound`. Such a loader forces `autoRebuild: true` itself (e.g. by overriding
  `Configurator::loadContainer()`); the cost is one recompile per profile on the first run after a change.

### Coexistence with phpstan/phpstan-nette

`TypeLookupReturnTypeExtension` replaces phpstan/phpstan-nette's `ServiceLocatorDynamicReturnTypeExtension`; a consumer
with both sets `netteServiceLocatorDynamicReturnType: false` (added by the shipped
`patches/phpstan-nette-conditional-dynamic-return-types.patch`), else two `getByType()` extensions run in undefined
order. The library's config does not set it (nor the Forms switches), which would make phpstan/phpstan-nette a hard
requirement (`NoConfigurationTest::testOutOfTheBoxPhpstanNetteShadowsFormsTypingButNotTheExistenceOfAFormComponent`).

### Result-cache dependencies

- **Each file depends on the answers it got.** Every `MultiContainerRegistry` query takes the caller's
  `DependencyTracker` (the scope) and declares `ContainerValueExtension::key($query, $arguments)`; the value extension
  values a key by the answer the current containers give: a type by its precise description, an existence map, a
  lookup's autowired and all names, a receiver's resolved profile list. `resolveReceiver()` is keyed by the receiver's
  class names and whether it covers the base `Container`, the only parts of the receiver type its answer depends on.
  So a service removed from NEON re-flags exactly its call sites, and a rebuild answering every question alike (a
  comment-only edit, nette/di 3.2's random class suffix `Container_3c4ef1ebb9_80c80a31`) re-analyses nothing.
- `DicUsageValueExtension` values each analysed class by the method names the containers call on it;
  `InjectionValueExtension` each class with inject members by what the containers inject
  ([below](#inject-members-the-container-does-not-set)).
- With no loader (`containerLoader: null`) nothing is recorded. A value the registry cannot answer any more (a loader
  that throws, a profile that is gone) is `unavailable:<class>`, unequal to every answer. The registry loads lazily: in
  the main process when a cached value is checked on restore, otherwise in each worker on first use.

## Metadata

- `Metadata/ContainerMetadata` (`ContainerMetadataFactory`): a per-profile snapshot reflected from a live container:
  service names, types, aliases, tags, wiring buckets, `getParameters()`. A service's type is its `createService*()`
  return type; where nette/di < 3.2 compiles no usable one (the `container` service returns the compiled subclass,
  imported services return `void`), it is the most specific class listing the service in a `$wiring` bucket.
  `$types` (removed in nette/di 3.2) is never read. Names come from compiled methods only, so a service added at
  runtime by `addService()` is not indexed, and a compiled service overridden at runtime by a closure keeps its compiled
  type. Imported services whose types are not exported (`di › export › types`) on nette/di < 3.2 are known by name only:
  `getService()` widens to `object`.
- `Metadata/MultiContainerRegistry` loads all profiles once, classifies receivers ([receiver
  classes](#receiver-classes)) and answers profile-subset queries; `Metadata/TypeLookupResult` is a lookup's answer per
  profile (known, the bucket-0 autowired names, all names).

## Receiver classes

A compiled container is regenerated on every change and never hand-edited, so its class name identifies exactly one
snapshot. `MultiContainerRegistry::resolveReceiver()` classifies a receiver by its object class names:

1. **A registry-known generated class**: every query is answered from that profile alone. Messages name only it
   (`… not registered in any analysed container (alpha).`), `hasService()` reports are single-container statements,
   `getService()` drops the cross-profile union, and `getParameters()`/`->parameters` is that profile's shape without
   optional-key merging. A union of known classes resolves to the union of their profiles.
2. **`Nette\DI\Container` exactly**: all profiles; at runtime such a handle points at one of the generated containers.
3. **An unknown container**: any other subclass, a generated container of a foreign build (`Container_<hex>`, on
   nette/di 3.2 `Container_<hex>_<hex>`) or a hand-written one. The registry knows nothing of its services, so every
   rule bails, the type extensions defer to native types and the `hasService()` specifier plants no narrowing.

A union with any unknown member bails entirely, as answering from partial knowledge would misreport that member. A
marker or `hasMethod(...)` intersection does not disturb the classification.

## Rules

All three are active only with a loader, match `MethodCall`s on a receiver typed `Container` or a subtype, resolve the
receiver's profiles (bailing on unknown containers) and skip first-class callables, whose argument cannot be inspected.

### ServiceNameCallRule

`getService`, `getByName`, `createService`, `getServiceType`, `isCreated` (the throwing methods) and `hasService`,
matched case-insensitively.

| Identifier | When |
|---|---|
| `orisai.nette.dic.dynamicServiceName` | the name has no constant-string type (tip: provide a literal name) |
| `orisai.nette.dic.serviceNotFound` | a throwing method, the name missing from every profile |
| `orisai.nette.dic.serviceNotInAllContainers` | a throwing method, the name missing from some profiles |
| `orisai.nette.dic.hasServiceAlwaysFalse` | `hasService()`, the name missing from every profile |
| `orisai.nette.dic.hasServiceAlwaysTrue` | `hasService()`, the name present in every profile |
| `orisai.nette.dic.serviceMissingInBranch` | a throwing method in the negative branch of a `hasService()` guard on the same resolved service |

#### hasService() reporting and guard narrowing

- **A partially present name is not reported**: the call is the boolean probe `hasService()` is for.
- **`HasServiceReturnTypeExtension` folds asymmetrically**: a literal name present (single hop) in every profile of the
  receiver is constant `true`; anything else stays `bool`. Reason: the compiled `createService*` method set never
  shrinks (`addService()` only adds, `removeService()` unsets instances only), so all-profiles presence cannot become
  `false`, while `addService()` can make an absent name present, so `false` is never folded. PHPStan's own always-true
  condition report may then join `hasServiceAlwaysTrue`: an intended redundancy, not a duplicate to suppress.
- **A guard narrows the container** (`HasServiceTypeSpecifyingExtension`, as PHPStan's `method_exists()` narrowing): for
  a constant name it resolves the single-hop alias, computes `Container::getMethodName()` and intersects the receiver
  with `hasMethod(createService<Name>)` in the truthy branch. Keyed by the compiled method, a guard on an alias covers
  calls on the service, through every construct carrying a truthy scope (`if`, early return, ternary, `&&`). Several
  constant names narrow only when they resolve to one method. `ServiceNameCallRule` skips a name where
  `$receiverType->hasMethod($method)->yes()`; a plain `Container` answers `no()`.

#### Negative-branch reporting

- **The negative branch is specified positively**: subtracting `hasMethod(...)` is a no-op (a non-removable accessory,
  absent on the base class), so the falsey context creates, as a sure specification, `ContainerMissingServicesType`
  (`Container` plus a sorted list of excluded `createService…()` names, described as
  `Nette\DI\Container~service:createServiceFoo`).
- **The marker survives scope flow**: its `isSuperTypeOf()` answers `maybe` for plain `Container`, so intersecting keeps
  it; two markers order by inclusion, so nested guards and `elseif` chains merge. In a union it is ignored.
- **The rule reports** when `(new ContainerMissingServicesType([$method]))->isSuperTypeOf($receiverType)->yes()`, with
  the name resolved by the calling method's own hop semantics, so a single-hop guard on a multi-hop alias does not
  condemn a recursive `getService()`. Truthy suppression is checked first, so a contradictory re-check
  (`elseif ($c->hasService('x'))` after `if ($c->hasService('x'))`) stays silent about unreachable code.
- **Safety**: the only origin of the marker is a falsey `hasService()` specification; flows that normalize it away
  (unions, `??`, loops, reassignment) only lose reports, never fabricate one.

### TypeLookupCallRule

`getByType`, `findByType`, `createInstance`.

| Identifier | When |
|---|---|
| `orisai.nette.dic.dynamicType` | the type has no constant-string type |
| `orisai.nette.dic.typeAmbiguous` | `getByType()`, more than one autowired candidate in a profile |
| `orisai.nette.dic.typeNotFound` | the type unknown in every profile (`findByType()`: always an empty array) |
| `orisai.nette.dic.typeNotAutowired` | `getByType()`, registered but `autowired: false` in every profile having it |
| `orisai.nette.dic.typeNotInAllContainers` | mixed failure across profiles, or (`findByType()`) unknown in some |

- A `getByType()` second argument that is not definitely `true` suppresses the not-found and not-autowired checks, as
  the runtime `$throw` does, but not the ambiguity check: `getByType()` throws on ambiguity regardless.
- `createInstance()` gets the dynamic-type check only: it autowires the constructor of any instantiable class without
  consulting the wiring.

### TagCallRule

`findByTag`: `orisai.nette.dic.dynamicTag`, `tagNotFound` (no analysed container), `tagNotInAllContainers` (some).
With the two [inject identifiers](#inject-members-the-container-does-not-set) that is 16 identifiers.

## Type inference

| Method | Return type |
|---|---|
| `getService`/`getByName`/`createService` | union of the service's type across the profiles having it |
| `getByType($literal::class)` | the type, `\|null` unless the second argument is definitely `true` or the type has exactly one autowired candidate in every profile of the receiver (`$wiring` is compiled metadata no runtime API mutates); partial, absent or ambiguous types keep `\|null`; no loader: plain behaviour |
| `getByType($dynamic)` | `object`, narrowed by a class-string argument (`class-string<T>` gives `T`) |
| `createInstance($literal::class)` | the type, never nullable |
| `findByType` | a constant list of names where every profile agrees, else `list<string>` |
| `findByTag` | `array<string, T>`, `T` the widened union of the tag's attribute values; `array{}` for a tag in no container; `array<string, mixed>` for a dynamic tag |
| `getServiceType` | union of `ConstantStringType` per profile having the service; native `string` for a dynamic or unknown name (its misuse is `ServiceNameCallRule`'s) |
| `getParameters()` / `->parameters` | the merged shape ([widening](#widening-policy)); open (`...<string, mixed>`) where a container computes dynamic parameters (`getDynamicParameter()`, nette/di 3.1.10+) |
| `PsrContainer::get($literal)` (nette/di 3.2.7+) | per profile, the service a type with exactly one preferred autowired candidate names, else the service of that name; a throwing profile adds nothing (`PsrContainerGetReturnTypeExtension`) |
| `getParameter($literal)` (nette/di 3.1.10+) | the key's value type in the merged shape; a key no profile compiled and a non-literal key stay `mixed` |

## Widening policy

- **Every scalar leaf widens to its plain type** (`ParameterTypeWidener`): parameter and tag-attribute values are read
  from live containers, and a constant type would leak literals, secrets included, into messages, `assertType`
  fixtures and a committed baseline.
- **Keys stay precise**, as configuration structure is no secret: an empty array widens to `array` (never assumed to
  stay empty), a list to `list<T>`, a non-list array to a constant shape with each value widened.
- **Across profiles** a key present in every profile stays required, one present in some becomes optional (`key?: T`).

## Dead-code coverage

`DicUsageProvider` (`shipmonk.deadCode.memberUsageProvider`, included by `config/dic-dead-code.neon`, kept out of
`extension.neon` so shipmonk/dead-code-detector stays optional) parses each compiled container with nikic/php-parser
(`ContainerUsageExtractor`, `ContainerUsageVisitor`) and marks used:

- the constructor of every `new`-ed class, inline anonymous factory and accessor classes included;
- `$service->method(...)` calls, through a simple local `$var = new Foo(...)` and through the parameter of a lazy
  service's ghost initializer (nette/di 3.2.4+ on PHP 8.4, `newLazyGhost(function ($service) { … })`);
- `$this->getService('<name>')->method(...)` calls (a service a method of another service creates,
  `factory: @maker::make()`), against the class the container's `createService<Name>()` declares to return, wherever
  that method stands in the file;
- static calls, skipping `self`/`static`/`parent`.

- **Read once per run in the main process** before any worker starts (`DicUsageMetaExtension`, a pre-analysis
  `ResultCacheMetaExtension`): a forked worker inherits the usages, a spawned one reads them from PHPStan's cache
  (`ContainerUsages`), kept per container file under its content hash, the extractor's sources (`Dic/DeadCode`),
  `ContainerUsages::FORMAT_VERSION`, the PHP version and the PHPStan and nikic/php-parser versions.
  `ConfiguredMethodNames` reads the same entries; the Latte pre-analysis asks it for the names before its walk workers
  start.
  `DicPreAnalysisSpawnTest` counts the extractions (`dic usages`) per process, forked and spawned.
- **It reads the compiled containers**, so it covers services an extension or a factory defines; the detector's own
  `NetteUsageProvider` (`containerNeonPaths`) reads NEON, and a member marked by both is harmless. It replaces a blanket
  `#^Unused ...__construct$#` ignore.
- **It uses only API the detector's 0.15 and 1.x share** (`MemberUsageProvider::getUsages()`, the positional
  `ClassMethodUsage`/`ClassMethodRef` constructors, `UsageOrigin::createVirtual()`, `VirtualUsageData::withNote()`).
- **Usages resolve through the class hierarchy**: a usage is emitted against the `new`-target class for every method its
  native reflection lists, inherited ones included; the hop to the declaring ancestor is left to the detector's
  aggregate stage, as deciding it while analysing the ancestor's file would cache a verdict PHPStan never requeues when
  the child's `extends` changes (`DescendantUsageInvalidationTest`).
- **`ContainerUsageVisitor` keeps a scope stack**: a `ClassMethod` (an inline class's too) pushes an empty scope, a
  `Closure` a copy of its `use()` variables, an `ArrowFunction` a full copy; the closure's own parameters are unset from
  the copy so they shadow. Each scope pops on leaving the node.

### Framework accesses

`DeadCode\FrameworkUsageProvider`, registered by `config/dead-code.neon` with the Latte area's `TemplateUsageProvider`
([latte.md](latte.md)), passes the framework's property accesses to the detector on the same shared API:

- a call `$x->onFoo(…)` whose name is no method but an event property (`NetteTracing\SmartObjectEvents::isEventOf()`)
  reads it, as a regular origin, so a fire in dead code is dead too; `$x->onFoo[] = …` is the detector's own write;
- a persistent parameter of a `Nette\Application\UI\Component` (public, non-static, `#[Persistent]` or `@persistent` as
  `ComponentReflection::parseAnnotation()` reads it; `PersistentParametersParityTest`) is read and written; a
  `#[Parameter]` property written; a presenter's `#[TemplateVariable]` property read (`Presenter::sendTemplate()`
  copies it; `TemplateFactoryInjectionParityTest`); on PHP 7.4 an attribute is a comment, for the analysis as for the
  framework;
- an inject property is written, and an inject method called, where `ContainerInjections` says so: a property wherever
  the answer does not prove it unset, a method only where a container sets it or a `callInjects()` may (without a loader
  and for a class no container creates, the detector keeps `DicUsageProvider`'s answer). The class's file depends on the
  answer (`InjectionValueExtension`).

Each is a virtual usage with a note ("Persistent parameter loaded by Nette", "Injected by Nette DI"), the event read a
regular one. `FrameworkUsageProviderSpawnTest` pins every kind, `InjectNotConfiguredSpawnTest` the inject members with
and without a loader.

## Inject members

`Dic\Inject\InjectMembers` mirrors nette/di's `InjectExtension::getInjectMethods()` and `getInjectProperties()`
(`InjectMembersParityTest`): public methods starting with `inject`, and public non-static, non-read-only properties
with `#[Inject]` or `@inject` (nette/di refuses a read-only one).

- `InjectConstructorsExtension` (`AdditionalConstructorsExtension`) makes the methods additional constructors, so what
  they assign is initialised; it declares them also where phpstan/phpstan-nette already does (the duplicate is kept).
  The presenter lifecycle runs the public `inject*()` methods after the constructor, in name order
  ([tracing.md](tracing.md#the-nette-lifecycle)).
- `InjectPropertiesExtension` (`ReadWritePropertiesExtension::isInitialized()`, `isAlwaysWritten()`) covers the
  properties, which no method of the class assigns: an additional constructor cannot express that, and PHPStan's
  uninitialised- and never-written-property rules both ask this extension.
- phpstan/phpstan-nette registers the same property answer for `@inject` (`PresenterInjectedPropertiesExtension`); the
  extensions are or-ed, so both installed agree (`InjectMembersWithPhpstanNetteRuleTest`). With a loader ours answer by
  what the containers inject; phpstan/phpstan-nette's stays unconditional, so with it an uninjected `@inject` property
  stays initialised for PHPStan.

### Inject members the container does not set

**When nette/di injects** (`InjectionRuntimeParityTest`, nette/di 3.1 and 3.2, nette/application 3.1 to 3.3):
`InjectExtension` sets the members of a definition tagged `nette.inject` (`inject: true` on a service, the `decorator`
section's `inject: true` for a type, `inject: true` on a generated factory, whose tag moves to the object `create()`
makes). nette/application tags every presenter definition; its presenter factory creates a presenter without a service
with `createInstance()` and `callInjects()` on 3.1 and 3.2 and throws on 3.3. `Container::createInstance()` injects
nothing; `Container::callInjects()` and `InjectExtension::callInjects()` set every member.

**A presenter is judged by what the container does.** The inject tag on presenters is a default nette/application
sets and an extension can override, so with a loader a presenter's service is judged like any other from its compiled
setups (`InjectPresenterSpawnTest`). Without a loader every member counts as injected, a presenter's included. A
presenter no container creates is not judged on any line (injected by the presenter factory on 3.1 and 3.2, impossible
to create on 3.3).

**What the compiled container shows** (`Inject\InjectionSites`, read from the generated code alone, no syntax tree): per
`createService<Name>()` and per `create()` of a generated factory, the class created (a `new`, a lazy ghost's
`ReflectionClass(X::class)`, else the declared return type, a signature wrapped onto the next lines included) and the
methods called and properties assigned on `$service`, the setups `InjectExtension` compiles. An accessor's or an
alias's `getService()` and `return $this` create nothing; a `callInjects()` on `$service` sets everything.

**A service another service's method makes is judged by its compiled setups.** For

```neon
services:
	maker: Maker
	made:
		factory: @maker::make()
```

the container compiles `return $this->getService('maker')->make();`, with `inject: true`
`$service = $this->getService('maker')->make(); $service->injectMade(…); return $service;`. The class judged is the
declared type (what Nette decides injection from): without `inject: true` no member is set. A subclass the method
returns at runtime is judged by its own creations.

**The answer** (`Inject\ContainerInjections::answerFor(C)`, `InjectAnswer`) joins the creations of every profile whose
class is C or a subclass: related by the container's `$wiring` where it lists every service under its own type (the
default `di › export › types: true`; a restricted export may omit any type, so it is not trusted), by
`ReflectionProvider` otherwise and for what a factory creates. A member is injected unless such creations exist and
none sets it. In doubt it counts as injected, since a usage is removed only where the containers prove there is none,
with the reason in the answer's value:

- no loader;
- a class reflection does not know (one the container names that PHPStan does not);
- a presenter no container creates;
- a class a first-party `callInjects()` may be given an object of (`Inject\CallInjectsIndex`: every `%paths%` file
  spelling `callInjects`, per content hash in PHPStan's cache directory; the object's classes as the syntax tells: a
  `new`, a variable every assignment of which in the function is a `new` or `createInstance(X::class)`, a class-typed
  parameter, else any class; related to C either way, an interface always);
- a creation with `callInjects()`;
- no container creating an object of C (`UNSEEN`).

The answer is the value of `InjectionValueExtension`, keyed by the class, so a container edit, a subclass's `extends`
or a new `callInjects()` re-analyses the class's file (`InjectNotConfiguredSpawnTest`, a warm run against a cold one).
The `callInjects()` facts and each container's sites are read once per run in the main process
(`InjectionsMetaExtension`): a forked worker inherits them; the sites are cached per container file under its content
hash, the `Dic/Inject` sources and `ContainerInjections::FORMAT_VERSION` (`inject sites` counts an extraction,
`DicPreAnalysisSpawnTest`); a spawned worker still reads every `%paths%` file for the `callInjects()` facts, cached per
file. Each container's index is built once per process: walking every service per class costs about 0.3 s of a warm
run on the application below.

**Uses:**

- PHPStan's property rules: only an injected member is an additional constructor or initialised, so
  `checkUninitializedProperties` reports what an uninjected `inject*()` method assigns. The file depends on the answer
  through `InjectDeclarationCollector`, which records it for every class with an inject member, own or inherited.
- The dead-code usages above.
- `InjectNotConfiguredRule`, a `CollectedDataNode` rule. `InjectDeclarationCollector` sends, for a class that is no
  trait or interface, each inject member it declares itself with its status: `none` (creations exist, none sets it),
  `some` (those that do not, named), `unseen`; nothing for a member assumed injected for another reason.
  `InjectInstantiationCollector` sends every first-party `new C` and `createInstance(C::class)` of a concrete class
  with inject members, with its ancestors, except in test code of a project (`Trace\Support\TestCode`: `testPaths`,
  the project type). Test code probes the class, so it is no creation evidence in a project; in a library it is
  ([D2](principles.md#where-an-open-project-is-read-as-written)). A `callInjects()` in test code still reaches the class
  in both.

| Identifier | When |
|---|---|
| `orisai.nette.dic.injectNotConfigured` | containers create objects of the class or a subclass, none sets the member |
| `orisai.nette.dic.possiblyInjectNotConfigured` | some creations do not set it, or no container creates the class and first-party code does |

The tip names the creations missing the member (service or factory, and profile) or where the code creates the object,
and the fix (`inject: true` on the service or its factory, or the class in the `decorator` section). An abstract class
whose subclasses nothing creates, a trait, vendor code and a run without a loader report nothing.

**Cost**: a generated application of 1,832 PHP files and 451 templates (150 controls, 100 presenters, 1,000 services,
300 classes with an inject property and method: a third injected, a third registered without `inject: true`, a third
created by generated factories, half of those without it; 30 classes calling `callInjects()`), two profiles of 1,331
services and 100 factory creations each, 16 workers, three interleaved runs each at a load of 1–3, against the build
without the inject analysis: cold 2.69–2.80 s → 2.74–2.79 s (CPU 14.4–14.6 s → 15.2 s), warm 1.54–1.62 s → 1.65–1.66 s,
main process 274–290 MB → 292 MB, result cache 25.0 MB → 25.4 MB. It reports 240 `injectNotConfigured` (the 70
uninjected services no `callInjects()` reaches and the 50 factories without it, two members each) and 120 more
`property.uninitialized` and `neverWritten` each; every other finding is unchanged, and cold equals warm.

## Known limitations

- **A `callInjects()` in vendor code** other than nette/application's presenter factory is not seen: a class a vendor
  library injects by hand gets a false `injectNotConfigured` where a container creates it without injecting.
- **Tests that create an object and inject it by hand**, or call `callInjects()` on it, are not told apart from tests
  leaving it uninjected.
- **A `callInjects()` argument is typed by the syntax**, not by PHPStan's scope: the property extensions answer in the
  worker of the class's file, before any collected data exists.
- **A file PHPStan asks about another class's members** (a read-only property written from outside) does not depend on
  that class's inject answer.
- **Not tracked**: container-derived state outside the registry (a Symfony console application loader), and runtime
  `addService()`/`removeService()` (the registry is a static snapshot).
- **Chained aliases are modelled per method**: `getService()`/`getByName()`/`getServiceType()` resolve `$aliases`
  recursively at runtime, `hasService()`/`isCreated()`/`createService()` a single hop (throwing, or `false` for
  `hasService()`, on a deeper chain). `ContainerMetadata::hasService()`/`getServiceTypeName()` are single-hop,
  `hasServiceRecursive()`/`getServiceTypeNameRecursive()` walk the chain with a cycle guard (a cyclic chain is
  unregistered); `MultiContainerRegistry::getServiceExistence()`/`getServiceType()`/`getServiceTypeNames()` take a
  `$recursiveAliases` flag the rules and extensions set per method.
- **Generated locators and parametric `get($name)`/`create($name)` accessors are not modelled**: only direct calls on
  `Container` or a subtype are.
- **Code a `Statement` assembles through indirection** (variable variables, `call_user_func`) inside a container body
  leaves no usage: `ContainerUsageVisitor` reads literal `new`, method and static calls only.
- **The analysis reflects the machine's configuration**: a loader reading machine-local NEON makes shapes and findings
  differ between machines.

## Testing

- **Fixture containers** (`tests/Unit/Dic/Fixtures/fixture-{alpha,beta}.neon`, compiled into
  `var/tools/PHPUnit.DicFixtures/`): aliases, tags, imported services, factories, non-autowired, ambiguous and
  profile-only services. The `ContainerLoader` key is fixed per profile and vendor directory, so the class names are
  stable (`FixtureContainerFactory::className()`, `ClassNamePattern`); receiver-class fixtures are rendered from
  templates naming `{{alpha}}`/`{{beta}}` (`receiverFixture()`).
- **The library's own analysis runs without a loader**: the DI fixtures name services only the fixture containers hold,
  so they are in `excludePaths` (`tools/phpstan.common.neon`) and run through `RuleTestCase`/`TypeInferenceTestCase`.
- **`ContainerRuntimeParityTest`** (`tests/Integration/Dic/`) pins every analysis assumption against the live fixture
  containers: method-name mapping, existence, types, lookups, alias resolution, parameter merge order, no `initialize()`.
