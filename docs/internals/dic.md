Maintainer documentation; the user-facing guide is ../README.md.

# Nette DI container analysis

Components in `src/Dic/` teach PHPStan the shape of an application's compiled Nette DI containers,
so calls like `$container->getService('foo')` or `$container->getByType(Bar::class)` get precise
return types and container misuse (missing services/types/tags, drift between the application's
runtime profiles) is caught statically instead of surfacing as a runtime `MissingServiceException`.

The bridge `src/DicTracing/` (`ContainerEventHandlers`, depending on both this area and `NetteTracing`, neither on it)
reads the compiled containers for the handlers a setup appends to an event of what a factory creates — a service's
factory method, a generated factory's `create()` — and the trace of that class or of one it extends runs them where the
object fires the event ([tracing.md](tracing.md#known-limitations)). It parses only the appended expressions
(`$service->onStartup[] = …`, found by their generated line, each tied to the `$service = new …` before it) and keeps
them as plain facts per created class — event, receiver kind, receiver, method — never a syntax tree: a container of a
large application parses into hundreds of megabytes.

## What is analysed

The loader configured in `orisai.nette.dic.containerLoader` returns one compiled container per
runtime *profile* — e.g. one for the console and one for HTTP, or one per API variant. Every query
is answered per profile and reported with the profiles it concerns, so a service registered only in
the HTTP container is caught where console code asks for it.

How the application builds those containers is its own business. What the analysis assumes is only
what `ContainerRuntimeParityTest` pins against real Nette DI: `initialize()` is never called by the
loader, so extensions that only run on `initialize()` (e.g. session start, request-bound setup) leave
no trace in the analysed container.

### Loader contract

The loader file returns `array<string, Nette\DI\Container>` keyed by profile name.
`MultiContainerRegistry` also accepts a bare `Nette\DI\Container` as shorthand for
`['default' => $container]`; `DiscoveryResolver::doResolveMapping()` and
`TemplateFactoryDefaultResolver` (the Latte side, which reads
`orisai.nette.latte.templateFactoryContainerLoader`) accept the same two shapes. A relative loader path
resolves against the working directory, not against the config file. The loader may be required more
than once per process, so it must be idempotent.

This feature's `getByType()` typing (`TypeLookupReturnTypeExtension`) replaces phpstan-nette's own
`ServiceLocatorDynamicReturnTypeExtension`. A consumer with phpstan-nette installed disables it via
the `netteServiceLocatorDynamicReturnType: false` parameter, which the patch shipped in
`patches/phpstan-nette-conditional-dynamic-return-types.patch` adds — otherwise two competing
`getByType()` extensions coexist with undefined ordering. The library's own config does **not** set
the switch: that would make phpstan-nette a hard requirement. The same holds for the Forms switches
(`NoConfigurationTest::testOutOfTheBoxPhpstanNetteShadowsFormsTypingButNotTheExistenceOfAFormComponent` pins what an unpatched setup
looks like).

### Cache freshness

Two mechanisms keep analysis results in sync with DI config changes; both were added after a
stale-cache incident (a freshly registered service reported as `orisai.nette.dic.typeNotFound`):

- **The loader must rebuild stale containers.** This is the consumer's side of the contract.
  Vanilla `Nette\Bootstrap\Configurator` couples `autoRebuild` to debug mode, so a loader that
  builds with debug mode off never recompiles its cached containers after NEON edits. A loader that
  wants debug mode off (no debug-only services, a stable container cache key) has to force
  `autoRebuild: true` itself, e.g. by overriding `Configurator::loadContainer()`. Cost: one recompile
  per profile on the first run after a config/DI-relevant class change.
- **Each file depends on the answers it got.** Every `MultiContainerRegistry` query takes the
  caller's `DependencyTracker` (the scope) and declares `ContainerValueExtension::key($query, $arguments)`;
  the extension (tag `phpstan.resultCacheValueExtension`) values a key by the answer the current containers
  give - a type by its precise description, an existence map, a lookup's autowired and all names, a
  receiver's resolved profile list. `resolveProfiles()` is keyed by the receiver's class names and whether
  it covers the base `Container`, the only parts of the receiver type the answer depends on. A service
  *removed* from NEON re-flags exactly its call sites; a rebuild that answers every recorded question
  alike - a comment-only edit, nette/di 3.2's random class suffix (`Container_3c4ef1ebb9_80c80a31`) -
  re-analyses nothing. `DicUsageProvider` declares `DicUsageValueExtension` per analysed class, valued by
  the method names the compiled containers call on it; `InjectionValueExtension` per class with inject members, by what
  the containers inject into its objects ([below](#inject-members-the-container-does-not-set)). With no loader configured
  (`orisai.nette.dic.containerLoader: null`) no question is asked and nothing is recorded; a value the
  registry cannot answer any more (a loader that throws, a profile that is gone) is `unavailable:<class>`,
  which differs from every answer.
- **Where the containers are loaded.** The meta extension used to load them in the coordinator on every
  run, before any worker started. The registry still loads lazily: in the coordinator when a cached value
  is checked on restore, otherwise in each worker on first use. A loader whose rebuild races itself across
  processes must lock (Nette's `ContainerLoader` does).

## Components

- `Metadata/ContainerMetadata` (+ `ContainerMetadataFactory`) — a per-profile snapshot built via
  reflection on a live `Container` instance: service names, resolved types, aliases, tags, wiring
  buckets, and `getParameters()`. A service's type is its `createService*()` method's return type;
  where nette/di < 3.2 compiles no usable one (the `container` service returns the compiled
  subclass, imported services return `void`), it is the most specific class listing the service in
  any `$wiring` bucket. `$types` (removed in nette/di 3.2) is never read. Names were only ever
  taken from compiled methods, so services added at runtime via `Container::addService()` were
  never indexed; the loss is the type of a compiled service overridden at runtime by a factory
  closure (nette/di < 3.2 recorded the closure type), which is now its compiled type. Imported
  services whose types are not exported (`di › export › types`) on nette/di < 3.2 stay known by
  name but are not type-indexed; their `getService()` type widens to `object`.
- `Metadata/MultiContainerRegistry` — loads all profiles once (lazily, memoized), classifies
  receiver types into profile subsets (`resolveProfiles()`, see *Receiver classes*) and answers
  profile-subset queries: service/type/tag existence per profile, merged service/tag/parameter
  types.
- `Metadata/ParameterTypeWidener` — widens a runtime parameter value to a PHPStan `Type`.
- `Cache/ContainerValueExtension` — `phpstan.resultCacheValueExtension` valuing every registry
  question a file asked by its current answer (see *Cache freshness*); `DeadCode/DicUsageValueExtension`
  does the same for the dead-code provider's per-class answer.
- `Metadata/TypeLookupResult` — per-profile result of a wiring lookup: whether the type is known,
  the bucket-0 (autowired) candidate names, and all candidate names across buckets.
- `Type/*ReturnTypeExtension` (7 classes) — `phpstan.broker.dynamicMethodReturnTypeExtension` /
  `expressionTypeResolverExtension` implementations typing `Container`'s dynamic methods and the
  `->parameters` property.
- `Rule/*CallRule` (3 classes) — `Rule<MethodCall>` implementations flagging container misuse.
- `DeadCode/ContainerUsageExtractor` (+ `ContainerUsageVisitor`) and `DeadCode/DicUsageProvider` —
  a `shipmonk.deadCode.memberUsageProvider` that marks constructors/setup methods invoked by the
  compiled containers as used.

## Receiver classes

Compiled containers are regenerated on every app change and never hand-edited, so a generated
container class is effectively *final*: its class name identifies exactly one snapshot the registry
already holds. `MultiContainerRegistry::resolveProfiles()` classifies every receiver type by its
object class names into three categories:

1. **Registry-known generated class** — the receiver's class name equals a loaded profile's
   container class name: every query (existence, types, tags, parameters) is answered from *that
   profile alone*. Messages name only the relevant profile (`… not registered in any analysed
   container (alpha).`), `hasService()` constant reports become exact single-container statements,
   `getService()` types drop the cross-profile union, and `getParameters()`/`->parameters` return
   that profile's widened shape with no optional-key merging. A union of known classes resolves to
   the union of their profiles, with subset semantics everywhere.
2. **Base class `Nette\DI\Container` exactly** — all profiles, the application convention: at
   runtime such a handle always points at one of the generated containers.
3. **Unknown container** — any proper subclass of `Nette\DI\Container` whose class name the
   registry doesn't know, whether it matches the generated naming pattern
   (`Container_<hex>`, or `Container_<hex>_<random hex>` on nette/di 3.2, i.e. a generated container from a *foreign*
   build) or is a
   hand-written subclass. The registry says nothing about its service universe: all rules bail
   (reporting registry facts against a foreign container would be a false positive), all
   registry-based type extensions defer to native types, and the `hasService()` specifier plants
   no narrowing. Both flavours behave identically; the naming pattern only matters for describing
   the situation.

A **mixed union** containing any unknown member bails entirely — answering from partial knowledge
would misreport the unknown member's side. Guard-narrowing accessories don't disturb
classification: a marker or `hasMethod(...)` intersection on a base-class receiver still resolves
to all profiles, and one on a known-class receiver stays with that class's profile.

## Rules

All three rules only activate when `$registry->isActive()` (i.e. `orisai.nette.dic.containerLoader` is
configured), only match `MethodCall`s on a receiver typed `Nette\DI\Container` (or a subtype),
resolve the receiver's profile subset per *Receiver classes* above (bailing on unknown
containers), and skip first-class callables (`$container->getService(...)`) — the callable escapes
and its argument can't be inspected.

### ServiceNameCallRule

Covers `getService`, `getByName`, `createService`, `getServiceType`, `isCreated`, `hasService`
(case-insensitive method match).

The `serviceNotFound` / `serviceNotInAllContainers` identifiers below cover the five throwing
methods (`getService`, `getByName`, `createService`, `getServiceType`, `isCreated`); `hasService`
gets its own two identifiers, described after the table.

| Identifier | When | Example message |
|---|---|---|
| `orisai.nette.dic.dynamicServiceName` | first argument has no constant-string type | `Dynamic service name in Nette\DI\Container::getService() cannot be analysed.` (tip: `Provide a literal service name.`) |
| `orisai.nette.dic.serviceNotFound` | literal name missing from every profile | `Service 'foo' is not registered in any analysed container (alpha, beta).` |
| `orisai.nette.dic.serviceNotInAllContainers` | literal name missing from some but not all profiles | `Service 'foo' is not registered in container(s): beta.` |
| `orisai.nette.dic.hasServiceAlwaysFalse` | (`hasService` only) literal name missing from every profile | `Service 'foo' is not registered in any analysed container (alpha, beta); hasService() always returns false.` |
| `orisai.nette.dic.hasServiceAlwaysTrue` | (`hasService` only) literal name present in every profile | `Service 'foo' is registered in every analysed container (alpha, beta); hasService() always returns true.` |
| `orisai.nette.dic.serviceMissingInBranch` | (five throwing methods) call inside the negative branch of a `hasService()` guard on the same resolved service | `Service 'foo' is excluded by the hasService() guard in this branch; the call always throws here.` |

#### `hasService()` reporting and guard narrowing

`hasService()` never reports `serviceNotFound` / `serviceNotInAllContainers`. Instead it reports a
constant result only when the outcome is the same in every profile: `hasServiceAlwaysFalse` when the
name resolves nowhere (a dead branch) and `hasServiceAlwaysTrue` when it resolves everywhere (a
redundant guard). A *partially* present name (some profiles have it, some don't) is intentionally
**not** reported — the call is exactly the boolean existence probe `hasService()` is for.

The return type of `hasService()` is folded **asymmetrically** by `HasServiceReturnTypeExtension`:
a literal name that exists (single-hop, matching the runtime lookup) in *every* profile of the
receiver's resolution types as constant `true`; everything else — partial existence, a name present
nowhere, dynamic names, unknown containers — stays plain `bool`. The asymmetry is a monotonicity
argument over the runtime API: `hasService()` checks the compiled `createService*` method set plus
registered instances (`Container::hasService`), `addService()` only *adds* (a closure lands in
`$methods`, an object in `$instances`), and `removeService()` unsets `$instances` only — the
compiled method set never shrinks, so all-profiles presence can never become `false` at runtime.
Absence is *not* monotone: `addService()` can make a nowhere-name available (on base-typed and
concrete generated containers alike), so `false` is never folded, for any receiver category.

Two consequences to be aware of: conditions probing always-present names may now get PHPStan's
*native* always-true condition reports in addition to this feature's `hasServiceAlwaysTrue` — that
is intended redundancy (the rule report was explicitly requested and names the analysed
containers), not duplication to suppress. And the fold does not disturb the guard narrowing below —
the type specifier runs on the call expression regardless of its constant-typed result.

A `hasService()` *guard* narrows the container variable inside the guarded scope, so the guarded
service calls become analysis-clean. `HasServiceTypeSpecifyingExtension`
(`phpstan.typeSpecifier.methodTypeSpecifyingExtension`) mirrors PHPStan's own `method_exists()`
narrowing: for a constant name it resolves the single-hop alias (matching the runtime `hasService()`
lookup), computes `Container::getMethodName()`, and intersects the receiver with
`hasMethod(createService<Name>)` in the truthy branch. The narrowing is alias-aware and keys on the
resolved *method name*, so a guard on an alias covers calls on the underlying service (guarding
`hasService('fooRealAlias')` clears `getService('foo')`). Because the join key is the compiled
`createService…()` method, it flows through every construct that carries a truthy scope:

```php
if ($c->hasService('optional')) { $c->getService('optional'); }        // clean
if (!$c->hasService('optional')) { return; } $c->getService('optional'); // clean
$c->hasService('optional') ? $c->getService('optional') : null;          // clean
$c->hasService('optional') && doSomething($c->getService('optional'));   // clean
```

`ServiceNameCallRule` consumes the narrowing by checking `$receiverType->hasMethod($method)->yes()`
before reporting any name: a plain `Nette\DI\Container` receiver answers `no()` for a
`createService…()` method (the base class has no per-service methods), while a receiver narrowed by a
guard answers `yes()`, suppressing the report. When multiple constant names reach the guard, the
extension only narrows if they all resolve to the same method name.

#### Negative-branch reporting (`serviceMissingInBranch`)

The *negative* branch of a guard cannot be narrowed by subtraction: `hasMethod(...)` is a
non-removeable accessory type and the base `Container` class never had the per-service method, so
PHPStan's falsy-branch removal is a no-op and the type would collapse back to plain
`Nette\DI\Container`, indistinguishable from unguarded code. Instead, the extension *positively*
specifies the negative branch with a marker type: `ContainerMissingServicesType extends ObjectType`
(`Nette\DI\Container` plus a sorted list of excluded `createService…()` method names, rendered as
`Nette\DI\Container~service:createServiceFoo` by `describe()`). The falsey-context invocation
returns `$typeSpecifier->create($receiver, $marker, TypeSpecifierContext::createTruthy(), $scope)`
— a *sure* (positive) specification applied while building the falsy scope.

The marker survives scope flow because its `isSuperTypeOf()` answers `maybe` (not `yes`) for plain
`Container`, so `TypeCombinator::intersect(Container, marker)` eliminates the plain type and keeps
the marker; between two markers it orders by excluded-set inclusion, so nested negative guards merge
into one marker carrying both names. In a union (e.g. after the `if`/`else` join, or the negation of
`&&` where either operand may have failed) the marker is only a union member — never a guarantee —
and the rule ignores it there.

`ServiceNameCallRule` detects the guard with a semantic probe: a call on `getService`/`getByName`/
`createService`/`isCreated`/`getServiceType` (never `hasService` itself) reports
`serviceMissingInBranch` when `(new ContainerMissingServicesType([$resolvedMethod]))
->isSuperTypeOf($receiverType)->yes()` — true for a marker receiver listing the method and for any
intersection containing one, never for plain `Container`, its subclasses, or unions. The name is
resolved with the *calling* method's own hop semantics, so the report only fires when the guard's
single-hop resolution and the call's resolution land on the same compiled method — a
`hasService()`-false guard on a multi-hop alias correctly does *not* condemn a recursive-resolving
`getService()` on the same name.

The composition extends to `elseif` chains automatically (an `elseif` is a nested `if`/`else` to
the TypeSpecifier): each `elseif` branch carries the accumulated markers of every earlier failed
condition plus its own guard's `hasMethod(...)`, and the final `else` carries one merged marker
listing every name from the chain. A contradictory re-check
(`if ($c->hasService('x')) { … } elseif ($c->hasService('x')) { … }`) produces a scope carrying
*both* the marker and `hasMethod(...)` for the same method — the rule checks truthy suppression
before the marker probe, so calls in such dead branches stay deliberately *silent* rather than
reporting about unreachable code.

Safety property: the only origin of the marker is the falsey specification of a `hasService()`
guard, and the rule fires only when the marker is provably present with the method name in its
list. Complex flows (unions, `??`, loops, reassignment) may silently *normalize the marker away* —
that direction only loses negative-branch reports; it can never fabricate one on unguarded code.

### TypeLookupCallRule

Covers `getByType`, `findByType`, `createInstance`.

| Identifier | When | Example message |
|---|---|---|
| `orisai.nette.dic.dynamicType` | first argument has no constant-string type | `Dynamic type in Nette\DI\Container::getByType() cannot be analysed.` (tip: `Provide a literal ::class type.`) |
| `orisai.nette.dic.typeAmbiguous` | (`getByType` only) more than one autowired candidate in a profile | `Type Foo\Bar is ambiguous in container(s): alpha (FooImpl, BarImpl); getByType() throws.` |
| `orisai.nette.dic.typeNotFound` | type unknown in every profile | `getByType`: `Type Foo\Bar is not registered in any analysed container (alpha, beta).` — `findByType`: `Type Foo\Bar is never resolvable; findByType() always returns an empty array.` |
| `orisai.nette.dic.typeNotAutowired` | (`getByType` only) type registered but `autowired: false` in every profile that has it | `Type Foo\Bar is registered but not autowired in container(s): alpha; getByType() throws.` |
| `orisai.nette.dic.typeNotInAllContainers` | mixed failure across profiles (some unknown, some not autowired) or (`findByType`) unknown in some but not all | `getByType`: `Type Foo\Bar is not autowirable in container(s): alpha; getByType() throws there.` — `findByType`: `Type Foo\Bar is not registered in container(s): alpha.` |

Any `getByType($type, ...)` second argument that isn't *definitely* `true` — a literal `false`,
a `bool`-typed variable, anything short of the constant `true` — suppresses the not-found/not-
autowired checks, mirroring the runtime `$throw` parameter — but **not** the ambiguity check,
since `getByType()` throws on ambiguity regardless of `$throw`. `createInstance()` only gets the
dynamic-type check: unlike the other two methods it doesn't consult the container's wiring at
all — it autowires the constructor of *any* instantiable class, registered or not — so registration
status is irrelevant to its misuse.

### TagCallRule

Covers `findByTag`.

| Identifier | When | Example message |
|---|---|---|
| `orisai.nette.dic.dynamicTag` | first argument has no constant-string type | `Dynamic tag in Nette\DI\Container::findByTag() cannot be analysed.` (tip: `Provide a literal tag name.`) |
| `orisai.nette.dic.tagNotFound` | literal tag present in no analysed container | `Tag 'foo' is not present in any analysed container (alpha, beta).` |
| `orisai.nette.dic.tagNotInAllContainers` | literal tag present in some but not all containers | `Tag 'foo' is not present in container(s): beta.` |

With the two of [inject members the container does not set](#inject-members-the-container-does-not-set) that's 16
identifiers in total.

## Type inference

| Method | Return type |
|---|---|
| `getService`/`getByName`/`createService` | union of the service's `ObjectType` across the profiles that have it (imported services are typed from the container's `$types`, same as the reflected-method fallback) |
| `getByType($literal::class)` | the literal type; `\|null` added unless the second argument is a definite `true` — or unless the type has exactly one autowired candidate in *every* profile of the receiver's resolution, in which case the lookup can never miss and `\|null` is dropped even with `$throw = false` (`$wiring` is compiled metadata no runtime Container API mutates — `addService()` touches `$methods`/`$instances`/`$types` only on nette/di 3.1, `$instances`/`$factories` only on 3.2; partial, absent, or ambiguous types keep `\|null`, and ambiguity still gets its rule report; with no loader configured the extension keeps the plain behavior) |
| `getByType($dynamic)` | `object`, narrowed via the argument's class-string object type — a `class-string<T>` parameter types the call as `T` |
| `createInstance($literal::class)` | the literal type, never nullable (it either returns an instance or throws) |
| `findByType` | a constant list of service names when every profile agrees on the set, else `list<string>` |
| `findByTag` | `array<string, T>` where `T` is the widened union of that tag's attribute values across profiles; `array{}` when the literal tag exists in no analysed container; `array<string, mixed>` for a dynamic tag argument |
| `getServiceType` | union of `ConstantStringType` per profile that has the service; falls back to the native `string` return type if the name is dynamic or unknown everywhere (existence misuse for `getServiceType` is reported by `ServiceNameCallRule`, not a separate identifier) |
| `getParameters()` / `->parameters` | the merged parameter shape (see widening policy below); open (`...<string, mixed>`) when a container computes dynamic parameters (`getDynamicParameter()`, nette/di 3.1.10+), whose keys and values no snapshot enumerates |
| `PsrContainer::get($literal)` (nette/di 3.2.7+) | per profile of any container, the service a type with exactly one preferred autowired candidate names, else the service of that name, as `get()` resolves it; a profile where it throws adds nothing (`PsrContainerGetReturnTypeExtension`) |
| `getParameter($literal)` (nette/di 3.1.10+) | the value type of that key in the merged shape; a key no profile compiled (a dynamic parameter, or none, which throws) and a non-literal key stay `mixed` |

## Widening policy

Parameter and tag-attribute values are read once from the live containers, so an unwidened type
would leak concrete literals — including secrets — into rule messages, `assertType` fixtures, and
a committed PHPStan baseline. `ParameterTypeWidener` widens every scalar leaf to its plain type
(`string`, `int`, `float`, `bool`, `null`) — never a `ConstantStringType`/`ConstantIntegerType`/…
— so no value ever appears verbatim in analysis output.

Shape (keys), by contrast, is kept precise, because keys are configuration structure, not secret
values:

- An empty array (in every profile, or as a single profile's value) widens to plain `array`
  (`ArrayType<mixed, mixed>`) — the analysis never assumes an array stays empty.
- A list value (sequential integer keys) widens to `list<T>` with `T` the union of its widened
  members.
- A non-list array widens to a constant shape (`array{key: T, ...}`) with each value recursively
  widened.
- Merging the *same* parameter across multiple profiles keeps working with constant shapes: a key
  present in every profile stays required, a key present in only some profiles becomes optional
  (`key?: T`) rather than collapsing to `list<T>` or a bare `array`.

## Dead-code coverage

`DicUsageProvider` (tagged `shipmonk.deadCode.memberUsageProvider`) parses each profile's compiled
container file with `nikic/php-parser` (`ContainerUsageExtractor` + `ContainerUsageVisitor`) and
marks as used:

- constructors of every `new`-ed class, including classes declared inline (the anonymous
  factory/accessor classes Nette compiles for `implement`-based factories and accessors);
- `$service->method(...)` calls, tracked through simple local `$var = new Foo(...)` assignment
  (used for the container's own setup calls, e.g. `(new FooService)->setBar($x)`), and through the parameter of a lazy
  service's ghost initializer (nette/di 3.2.4+ on PHP 8.4: `new ReflectionClass(Foo::class)->newLazyGhost(function
  ($service) { $service->__construct(...); $service->setBar(...); })`);
- static calls (`Foo::method(...)`), skipping special class names (`self`/`static`/`parent`).

The containers are read once per run, in the main process before any worker starts (`DicUsageMetaExtension`, a
`ResultCacheMetaExtension` like the other pre-analysis builds): a forked worker inherits the usages, a spawned one reads
them from PHPStan's cache, where they are kept per container file under the file's content hash, the extractor's sources
(`Dic/DeadCode`), `DicUsageProvider::FORMAT_VERSION`, the host PHP version and the PHPStan and nikic/php-parser
versions. A later run reads them there too, a warm run included, whose main process values every class's usage
(`DicUsageValueExtension`). `DicPreAnalysisSpawnTest` counts the extractions (`dic usages`) per process, forked and
spawned.

shipmonk/dead-code-detector's own `NetteUsageProvider` (1.2+) can also mark the constructors of the services it finds
in NEON files (its `containerNeonPaths` option), and from 1.5 the classes a NEON statement creates (`App\Foo(…)`)
and the static methods a factory or setup calls (`App\Foo::create()`); with both on, such a member is marked used
twice, which is harmless.
`DicUsageProvider` reads the compiled containers instead, so it also covers services an extension or a factory
defines. It stays compatible with the detector's 0.15 line and is activated by including `config/dic-dead-code.neon`.

This replaces a blanket `#^Unused ...__construct$#` ignore that would otherwise suppress *every*
unused-constructor finding project-wide. Consumers include it through `config/dic-dead-code.neon`,
which is kept out of `extension.neon` so that shipmonk/dead-code-detector stays optional. The provider
uses only API both supported detector majors share (0.15 and 1.x: `MemberUsageProvider::getUsages()`, the
positional `ClassMethodUsage` and `ClassMethodRef` constructors, `UsageOrigin::createVirtual()`,
`VirtualUsageData::withNote()`), so it needs no version switch; 1.x moved member and access types to enums,
which it never reads.

`ContainerUsageVisitor` tracks local variable-to-class bindings with a scope stack, not one flat
map: entering a `ClassMethod` (including an inline anonymous class's methods) pushes a fresh empty
scope so a nested method body can't wipe or leak into the enclosing one; entering a `Closure`
pushes a scope copied from only the variables named in its `use()` clause; entering an
`ArrowFunction` pushes a full copy of the enclosing scope (its implicit capture semantics); in
both cases the closure's own parameter names are then unset from the copy so a same-named
parameter shadows rather than inherits the outer binding. Each is popped, restoring the exact
prior scope, on leaving the node.

### Framework accesses (`config/dead-code.neon`)

`DeadCode\FrameworkUsageProvider`, registered by `config/dead-code.neon` with the Latte area's `TemplateUsageProvider`
([latte.md](latte.md#dead-code-usages)), passes the property accesses the framework makes to the detector, on the
same shared API (floor 0.15.0):

- a call `$x->onFoo(…)` whose name is no method of a receiver class but an event property
  (`NetteTracing\SmartObjectEvents::isEventOf()`, the event model's own test: public, non-static, `on` and an
  uppercase letter, a class using `Nette\SmartObject`) reads it, with the call as a regular origin, so a fire in dead
  code is dead too. `$x->onFoo[] = …` is the detector's own write. A first-party redeclaration of a vendor event (a
  form's `$onSuccess`) is used by the detector's vendor provider already;
- a persistent parameter of a `Nette\Application\UI\Component` — public, non-static, `#[Persistent]` or the `@persistent`
  annotation as `ComponentReflection::parseAnnotation()` reads it (`PersistentParametersParityTest` compares with
  `getPersistentParams()` per line) — is read and written; a `#[Parameter]` property written; a presenter's
  `#[TemplateVariable]` property read (`Presenter::sendTemplate()` copies it, pinned by
  `TemplateFactoryInjectionParityTest`); on PHP 7.4 an attribute is a comment, for the analysis as for the framework;
- an inject property (`InjectMembers::isProperty()` below) is written, and an inject method of the class called, where
  `ContainerInjections` says so ([below](#inject-members-the-container-does-not-set)): a property wherever the answer
  does not prove it unset (no loader, a class no container creates, a presenter, a reaching `callInjects()`), a method only where a container sets it or a `callInjects()` may (without a loader and for a class no
  container creates the detector keeps its own answer, `DicUsageProvider`'s calls). The class's file depends on the
  answer (`InjectionValueExtension`).

Each is a virtual usage with a note ("Persistent parameter loaded by Nette", "Injected by Nette DI"), the event read a
regular one. `FrameworkUsageProviderSpawnTest` pins every kind and a property with none, `InjectNotConfiguredSpawnTest`
the inject members with and without a loader.

## Inject members

`Dic\Inject\InjectMembers` mirrors nette/di's `InjectExtension::getInjectMethods()` and `getInjectProperties()`
(3.1 and 3.2, pinned on the real container by `InjectMembersParityTest`): public methods starting with `inject`, and
public non-static, non-read-only properties with `#[Inject]` or a `@inject` tag (a read-only one nette/di refuses). `InjectConstructorsExtension`
(`AdditionalConstructorsExtension`) makes the methods additional constructors, so what they assign is initialised;
`InjectPropertiesExtension` (`ReadWritePropertiesExtension::isInitialized()` and `isAlwaysWritten()`) covers the
properties, which no method of the class assigns — an additional constructor cannot express that, and PHPStan's
uninitialised- and never-written-property rules both ask this extension. phpstan/phpstan-nette registers the same
property answer for `@inject` (`PresenterInjectedPropertiesExtension`) and no additional constructors; the
extensions are or-ed, so both installed give the same result (`InjectMembersWithPhpstanNetteRuleTest`). With a
container loader both answer by what the containers inject (below); phpstan/phpstan-nette's property answer stays
unconditional, so with it installed an uninjected `@inject` property stays initialised for PHPStan.

### Inject members the container does not set

When nette/di injects, pinned on every supported line by `InjectionRuntimeParityTest` (nette/di 3.1, 3.2, nette/application
3.1 – 3.3): `InjectExtension` sets the members of a definition tagged `nette.inject` — `inject: true` on a service, the
`decorator` section's `inject: true` for a type, `inject: true` on a generated factory (`implement:`), which injects the
object its `create()` makes (the tag moves to the result definition). nette/application's extension tags every presenter
definition; its presenter factory creates a presenter without a service with `createInstance()` and `callInjects()` on
3.1 and 3.2 and throws on 3.3. `Container::createInstance()` injects nothing; `Container::callInjects()` and
`InjectExtension::callInjects()` set every member. The members are `InjectMembers`'.

What the compiled container shows (`Inject\InjectionSites`, read from the generated code alone, as `ContainerEventHandlers`
reads appends, so no syntax tree of a container is built): per `createService<Name>()` and per `create()` of a generated
factory's class, the class created — a `new`, a lazy ghost's `ReflectionClass(X::class)`, else the declared return type,
the signature wrapped onto the next lines included — and the methods called and properties assigned on `$service`, the
setups InjectExtension compiles (`$service->injectFoo(…)`, `$service->foo = …`). An object another service's method makes
(`$service = $this->getService('maker')->make()`, `return $this->getService('maker')->make()`) is the service's declared
type (the method's return type), what Nette decides injection from, and gets the setups compiled for it like any other
(ruling 2026-11-26): without `inject: true` none; a subclass the method may return at runtime keeps its own answer. An
accessor's or an alias's `getService()` and `return $this` create nothing; a `callInjects()` on `$service` sets
everything.

`Inject\ContainerInjections::answerFor(C)` (`InjectAnswer`) joins the creations of every profile whose class is C or a
subclass: a service's class is related to C by the container's `$wiring` where it lists every service under its own type
(the default `di › export › types: true`; a restricted export may omit any type, so it is not trusted), by
`ReflectionProvider` otherwise and for what a factory creates. A member is injected unless such creations exist and none
sets it; the answer is assumed injected, with a reason in its value, without a loader, for a class reflection does not
know, for a presenter no container creates (the presenter factory injects it on nette/application 3.1 and 3.2, and 3.3
cannot create it; a registered presenter is judged by its service like any class, so an extension overriding the inject
tag nette/application adds is seen, `InjectPresenterSpawnTest`), for a class a first-party `callInjects()` may be given an object of
(`Inject\CallInjectsIndex`: every `%paths%` file spelling `callInjects`, per content hash in PHPStan's cache directory;
the object's classes as the syntax tells — a `new`, a variable every assignment of which in the function is a `new` or
a `createInstance(X::class)`, a class-typed parameter — else any class; related to C either way, an interface always),
for a creation with `callInjects()`, and where no container creates an object of C (`UNSEEN`). The answer
is the value of `InjectionValueExtension`, keyed by the class: the creations with their members, or the reason; so the
file of a class whose answer a container edit, a subclass's `extends` or a new `callInjects()` moves is analysed again,
as `InjectNotConfiguredSpawnTest` pins on a warm run against a cold one (`inject: true` added to a service).

What every answer reads, the `callInjects()` facts and each container's sites, is read once per run, in the main process
before any worker starts (`InjectionsMetaExtension`, a pre-analysis `ResultCacheMetaExtension`): a forked worker
inherits it. The sites of a container are kept in PHPStan's cache per container file under the file's content hash, the
`Dic/Inject` sources and `ContainerInjections::FORMAT_VERSION`, so a spawned worker and a later run read them there
(`inject sites` counts an extraction, `DicPreAnalysisSpawnTest`); a spawned worker still reads every `%paths%` file for
the `callInjects()` facts, whose extraction is kept per file.

Uses:

- PHPStan's own property rules (`InjectConstructorsExtension`, `InjectPropertiesExtension`): only an injected member is
  an additional constructor or initialised, so `checkUninitializedProperties` reports what an uninjected `inject*()`
  method assigns. The file depends on the answer through `InjectDeclarationCollector`, which records it for every class
  with an inject member, its own or inherited.
- The dead-code usages above.
- `InjectNotConfiguredRule`, a `CollectedDataNode` rule: `InjectDeclarationCollector` sends, for a class that is no
  trait or interface, each inject member it declares itself (not one of a trait) with its status — `none` (creations
  exist, none sets it), `some` (the ones that do not, named), `unseen` — and nothing for a member assumed injected for
  another reason; `InjectInstantiationCollector` sends every first-party `new C` and `createInstance(C::class)` of a
  concrete class with inject members, with its ancestors, except in test code of a project (`Tracing\Support\TestCode` with no
  option of its own: `testPaths`, the project type; ruling 2026-11-26). A `callInjects()` in test code still counts.

| Identifier | When | Example message |
|---|---|---|
| `orisai.nette.dic.injectNotConfigured` | containers create objects of the class or a subclass, none sets the member | `Property App\Mailer::$logger is marked to be injected, but no service of App\Mailer is configured to inject.` |
| `orisai.nette.dic.possiblyInjectNotConfigured` | some creations do not set it, or no container creates the class and first-party code does | `… but some services of App\Mailer may not be configured to inject.` / `… but App\Mailer is created where nothing may inject it.` |

The tip names the creations missing the member (service or factory and profile) or where the code creates the object,
and the fix (`inject: true` on the service or its factory, or the class in the `decorator` section). An abstract class
whose subclasses nothing creates, a trait, vendor code and a run without a loader report nothing.

In doubt, the member counts as injected (soundness: a usage is removed only where the containers prove there is none):

- a class no container creates — `new Foo()` in a test, a class only reflection instantiates;
- a `callInjects($x)` with `$x` of no class the syntax can tell — `callInjects($this->componentFor($name))` reaches every
  class;
- a presenter no container creates — the presenter factory injects it on nette/application 3.1 and 3.2, 3.3 cannot
  create it;
- a class reflection cannot find — a class the container names that PHPStan does not know.

The cost (2026-11-26), measured on a generated application of 1,832 PHP files and 451 templates (150 controls, 100
presenters, 1,000 services, 300 classes with an inject property and an inject method — a third injected, a third
registered without `inject: true`, a third created by generated factories, half of those without it — and 30 classes
calling `callInjects()`), two profiles of 1,331 services and 100 factory creations each, 16 workers, interleaved against
2791ea5, three runs each at a load of 1–3: a cold run (result cache deleted) 2.69–2.80 s before and 2.74–2.79 s after,
14.4–14.6 s of CPU before and 15.2 s after; a warm run 1.54–1.62 s and 1.65–1.66 s, the main process 274–290 MB and
292 MB; the result cache 25.0 MB and 25.4 MB. A first version walking every service of each container for every class
took a warm run to 1.92–1.94 s; the index of each container read once per process removed that. The run reports 240
`injectNotConfigured` findings (the 70 services registered without `inject: true` and not reached by a `callInjects()`,
the 50 factories without it, two members each) and 120 more `property.uninitialized` and `neverWritten` each; every
other finding is the same, and a cold run reports what a warm one does.

## Known limitations

- **Inject members (`ContainerInjections`).** A `callInjects()` in vendor code other than nette/application's presenter
  factory is not seen: a class a vendor library injects by hand gets a false `injectNotConfigured` where a container
  creates it without injecting. Test code is first-party code: a class only tests create with `new` is
  `possiblyInjectNotConfigured` in a project too (the component adds' test-code convention, `component.adds.fromTests`,
  is not applied; the DI analysis does not depend on the component area). PHPStan may ask the extensions about a class
  while analysing another file (a read-only property written from outside); that file does not depend on the answer.
- **Container-derived state outside the registry is invisible to the result cache.** Only the
  registry's queries are tracked (see *Cache freshness*); anything else derived from the containers
  (e.g. a Symfony console application loader) keeps its own invalidation caveats.
- **Runtime `addService()`/`removeService()` calls are not tracked.** The registry is a static
  snapshot of what the compiled containers declare; services added or removed dynamically at
  runtime aren't reflected.
- **Chained aliases (`alias → alias → service`) are modeled per-method with runtime-exact
  semantics.** `Container::getService()`/`getByName()`/`getServiceType()` resolve `$aliases`
  recursively at runtime; `hasService()`/`isCreated()`/`createService()` resolve a single hop and
  throw `MissingServiceException` (`isCreated()`/`createService()`) or return `false`
  (`hasService()`) on a chain deeper than one hop. `ContainerMetadata` exposes both: the existing
  `hasService()`/`getServiceTypeName()` stay single-hop, and `hasServiceRecursive()`/
  `getServiceTypeNameRecursive()` walk the chain with a cycle guard — a cyclic alias chain (which
  would recurse forever at runtime) is treated as unregistered rather than looping.
  `MultiContainerRegistry::getServiceExistence()`/`getServiceType()`/`getServiceTypeNames()` take a
  `$recursiveAliases` flag, and `ServiceNameCallRule` / the type extensions pick the flag that
  matches each method's runtime behavior.
- **Generated locators and `OriNette\DI\Services\ServiceManager`-style parametric `get($name)` /
  `create($name)` accessors are not modeled.** Only direct calls on `Nette\DI\Container` (or a
  subtype) are analysed.
- **`hasService()` partial-existence is intentionally unreported.** A name missing in only some
  profiles is a legitimate boolean check there and isn't flagged (see `ServiceNameCallRule`
  above).
- **Negative-branch (`serviceMissingInBranch`) reports are best-effort.** The marker type that
  carries the guard through the negative branch (see *Negative-branch reporting* above) may be
  silently normalized away by complex flows — unions, `??`, loops, reassignment through merge
  points. When that happens the report is simply not produced; the safe failure direction is
  losing a report, never fabricating one on unguarded code.
- **Dead-code usage resolves through the class hierarchy.** `ContainerUsageExtractor` records
  `new`/setup-call usages under the `new`-target (concrete) class, and `DicUsageProvider` emits them
  against that class for every method its native reflection lists, inherited ones included
  (`new ChildService(...)` where `ChildService extends ParentService` and does not redeclare
  `__construct` or the setup method). The hop to the declaring ancestor is left to the dead-code
  detector's aggregate stage, which resolves it from collected class definitions; deciding it while
  analysing the ancestor's file would cache a verdict PHPStan never requeues when the child's
  `extends` clause changes (`DescendantUsageInvalidationTest`).
- **Dynamic `Nette\DI\Definitions\Statement`-generated code inside a container body isn't
  statically resolvable.** `ContainerUsageVisitor` only recognises literal `new`/method-call/
  static-call syntax; any construction or call assembled at compile time through indirection it
  doesn't parse (e.g. variable variables, `call_user_func`) leaves no trace to mark as used.
- **The library analyses its own tests without a container loader.** The fixtures under
  `tests/Unit/Dic/**/Fixtures` are in `excludePaths` of `tools/phpstan.neon`: they reference
  services and types that exist only in the fixture containers, so they are exercised through
  `RuleTestCase`/`TypeInferenceTestCase` with the fixture loader, never through the library's own
  analysis.
- **Analysis reflects the machine's config.** A loader that reads machine-local NEON files the way
  the application does makes parameter shapes and rule findings differ between machines or CI when
  those files differ.

## Testing

Unit tests live under `tests/Unit/Dic/`, the runtime parity and invalidation tests under
`tests/Integration/Dic/`. Fixtures under `tests/Unit/Dic/Fixtures/App/` use their own namespace:

- **Fixture containers** — two profiles, `alpha` and `beta`, compiled at test time from fixture
  NEON configs into `var/tools/PHPUnit.DicFixtures/`, exercising dotted/numeric-ish service names,
  aliases, tags, imported services, factory/accessor definitions, non-autowired services,
  ambiguous types, and profile-only services. The `ContainerLoader` key is fixed per profile
  (`['dic-fixture', $profile]`), so the generated class names are stable
  (`FixtureContainerFactory::AlphaClassName` / `BetaClassName`, drift fails loudly in both the
  factory and the parity test) and fixtures can type receivers with them for receiver-class tests;
  `autoRebuild` still recompiles the same class on NEON changes via the `.meta` mtime check.
- **`ContainerRuntimeParityTest`** — plain PHPUnit assertions against the *live* fixture
  containers, pinning every analysis assumption (method-name mapping, existence matrix, service
  types, `getByType`/`findByType`/`findByTag` behavior, alias resolution, parameter merge order,
  and that the loader never calls `initialize()`) to actual Nette DI runtime behavior. It lives in
  `tests/Integration/Dic/`.
- **Per-component unit tests** for the `Metadata/`, `DeadCode/` and `Cache/` classes.
- **`DicTypeInferenceTest`** — `assertType()` fixtures per return-type extension.
- **Three `RuleTestCase` suites**, one per rule, asserting exact identifier + message + line.
