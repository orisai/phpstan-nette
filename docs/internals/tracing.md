Maintainer documentation; the user-facing guide is ../README.md.

> The tracing core moved to [orisai/phpstan-trace](https://github.com/orisai/phpstan-trace) on 2026-11-29; its
> `docs/internals/tracing.md` is the maintained copy of this text. This file is kept for the anchors the domains'
> documents link to and describes the core as it was at the move.

# Path tracing

`trace/src/` (`OriPhpstan\Trace`) reads what first-party PHP code does to an object across methods and files, in the order it runs. The
core (`Ir`, `Summary`, `Dispatch`, `Compose`, `Parse`, `Model`, `Includes`, `VendorBoundary`) knows control flow,
calls and the identity of objects, nothing of a framework: it offers extension points ([Extending the tracer](#extending-the-tracer)), and
framework support lives outside and implements them. `src/NetteTracing/` adds the nette/application lifecycle and the
vendor calls it models, and a domain (the Latte render contexts, `src/Latte/Bridge/Tracing/`) says which statements
are effects on its objects.

## Direction

The core is to move into a repository of its own, `phpstan-trace`, which this library and phpstan-spaghetti both
depend on (owner, 2026-11-28: "When we are completely done with phpstan-nette and phpstan-spaghetti, it will become
time to separate tracing into new repository phpstan-trace so both can depend on the shared core."), and a later
domain — a query builder's SQL, "something like staabm/phpstan-dba with our tracing and cache invalidation mechanics"
— may collect its data on the same run as the others ("we already walk the legacy files and components that build the
queries, so we might as well collect data for these queries at the same time"). What follows for the code, in the
coordinator's reading ([design rulings](design-rulings.md#the-profile-of-2026-11-27-owners-answers)):

- nothing under `trace/src/` (`OriPhpstan\Trace`) names Nette, forms or Latte; a new neutral contract is added there, domain behaviour
  stays in the hooks;
- a new core interface or store does not assume one domain per walk: per-domain state keyed by domain and a per-domain
  "opaque here" answer, so several domains' states can ride one walk later, even while each domain runs its own;
- a store of traced results below a finished answer is keyed by owner or body, never by a domain's question;
- the merged owner walk is the last step of the [profile's sequence](profile-2026-11-27.md#recommended-sequence),
  expected, not optional.

## Extending the tracer

A tracer extension is the code driving a `Composer` over a class, with the hooks it needs:

- `TraceHooks` — everything a domain or a framework model adds to control flow: the effects of a statement
  (`leaf()`), the objects an expression names (`value()`), whether a call hands over a traced value (`handsOver()`), a
  tested model of vendor methods (`models()`, `boundaryCall()`, `callsBack()`, `undeclaredCall()` for a method the
  receiver's class does not declare), terminating methods (`terminates()`,
  `mayTerminate()`), branch conditions it decides (`condition()`), event handlers (`eventHandlers()`), the objects of
  its own whose fields the core keeps (`holdsFields()`), what
  happens to values the trace loses sight of (`opaqueCall()`, `escaped()`), objects of its own a `new` creates
  whether or not a traced value is handed to the constructor (`allocation()`), the paths reaching a call before it
  runs (`beforeCall()`), whether a call resolving to a method may run an override the trace does not read
  (`mayOverride()`), and the statements of a running body no path reaches, handed to the paths that left it before
  them (`unreachable()`);
- `DomainState` — what the extension knows on one path, joined where paths meet; a `ConvergingState` asks for every
  way into a block, a `PartitionedState` keeps paths holding different values apart (below,
  [Composing paths](#composing-paths));
- `PathState` variables — the extension's own state that keeps paths apart (a presenter's action and view);
- `BodyCollector` — a pass over a body's summary whose result `MethodSummaries::collected()` keeps beside the summary,
  run once per body whichever trace or class asks (the Nette model's `SignalWiring`);
- `ValueId` — the core's identities (the traced object, allocations); an extension names its own objects by any
  string without the core's `@` prefix.

The core never names a framework concept: the Nette lifecycle (`NetteTracing\Lifecycle`) drives the composer
through `invoke()`/`invokeNamed()`, the Nette model (`NetteTracing\NetteModel`) answers `models()`, `boundaryCall()`,
`callsBack()`, `terminates()` and `condition()` for the Latte hooks, and SmartObject events
(`NetteTracing\SmartObjectEvents`) answer `eventHandlers()`. An extension is composed in code by the area that
needs it, as the Latte domain composes `LatteTraceHooks` over the Nette model and the component attachment domain
`AttachmentTraceHooks` ([below](#the-component-attachment-domain)) and the component tree `ComponentTreeTraceHooks`
([below](#the-component-tree)); there is no registry of extensions through DI yet, so another cross-method concept
(forms) is added the same way, by its own hooks over the same core.

## Method summaries

`SummaryBuilder` turns one function-like body (a method, a function, a closure, an arrow function, a script's top
level) into a `MethodSummary`: an
ordered program of `Ir` nodes, built from the syntax alone — no `Scope`, no asking class:

| Node | From |
| --- | --- |
| `Leaf` | a statement a domain may read an effect off (an expression, `return`, `echo`, `unset`, `static`), and a condition or loop header (`if`, `elseif`, `switch`, `while`, `do`, `for`, `foreach`) as an expression statement after its calls |
| `CallSite` | a method, static or named function call, in evaluation order: receiver and arguments first, so `$this->c($this->b())` is `b` then `c`, and every call of a statement precedes its `Leaf`; a pipe (`$value \|> $callable`, PHP 8.5) is the call of its callable with the value (`SummaryBuilder::piped()`: a first-class callable as the call it names, anything else as an invocation), whose result is the pipe's value |
| `Branch` | `if`/`elseif`/`else` (each arm with its condition, a missing `else` an empty arm), `switch` (each case an arm with the condition `subject == case`, falling through until a `break`, `continue`, `return`, `throw` or `exit` ends it, a missing `default` an empty arm), `match` (an arm per condition with `subject === condition`, a missing `default` an arm throwing), and in expressions a `?:`, `??`, `??=`, `&&`, `\|\|`, `and`, `or` operand that may not run, a nullsafe call (its arm with the condition `receiver !== null`, its arguments' calls inside) and a call a nullsafe operator in its chain may cut short (`$a?->b->c()`); the condition of an `elseif`, a later `case` or `match` arm is the arm's test, which runs only on the paths no earlier arm took |
| `Loop` | `for`, `foreach`, `while` (zero or more runs), `do` (at least one) |
| `TryNode` | `try` with its `catch` blocks and `finally` |
| `Jump` | `return`, `throw`, `exit`, `break n`, `continue n` |
| `MagicCall` | a method PHP calls on a value by itself: `__toString()` of a string conversion (a cast, a concatenation, an interpolation, `echo`, `print`), `count()` of `count()`, the iterator methods of a `foreach` (`getIterator()`, `rewind()`, `valid()`, and maybe `current()`, `key()`, `next()`), `offsetGet()`/`offsetSet()`/`offsetExists()`/`offsetUnset()` of an element access (`unset($a['x'])` calls `offsetUnset()` alone, after
the reads of `$a` and `'x'`; it reads no element); run, as a call would be, on the traced object or an allocation whose class declares it — `__get()`/`__set()` run the same way for a property no class of the chain declares (`PropertyAccess`), a read or write the domain names a getter or setter of (`TraceHooks::magicAccessor()`) running that method — the attachment and Latte domains answer nette/utils' SmartObject properties (`Support\MagicProperties`) |
| `PropertyAccess` | a property read or written by name (`$x->p`, `$x->p = …`, a compound assignment reading first), where its hook runs when it has one |

A body yielding is a generator (`MethodSummary::isGenerator()`): calling it runs nothing, its value is the generator,
not what the body returns. It runs where the value is iterated in place — the expression of a `foreach`, `yield from`,
the first argument of `iterator_to_array()`, `iterator_count()`, `iterator_apply()` (`CallSite::isIterated()`) — up to
any statement holding a `yield`, before which it may stop (an arm returning), as an iteration may end there. A call
whose value is kept or dropped instead is an opaque call (`deferred`) handed what the call is; a closure generator
lets what it captured out of sight.

A body jumping to a label (`goto`, `MethodSummary::jumps()`) is not read: its program does not say which statements a
forward jump skips or a backward one repeats. A call of it is an opaque call (`unreadable`), a closure of it lets what
it captured and its `$this` out of sight, a script's top level of it renders nothing the trace sees.

A closure or arrow function is not part of the flow: the summary lists it (`getClosures()`), and it has a summary of
its own. `getAllCalls()` lists every call of the body, closures included, in source order; `getLeaves()` flattens the
program into its statements with whether a branch, a loop or a `catch` holds them (a `try` body and `finally` keep the
surrounding certainty).

`MethodSummaries` reads each file once and summarises each body once (keyed by the node, whose file and start line
the per-file method index names). It is one service per analysed process (`orisai.trace.methodSummaries`), and
every consumer tracing bodies reads it — the render facts, their recognizers and the composer — so a body several consumers
or entry classes reach is parsed and summarised once. Its API names nodes and files only, nothing of a domain. A file
inside the first-party paths is the shared rich parse ([below](#parses)), every other file is parsed by PHPStan's PHP 8
parser (`php8Parser`), so a project analysed as PHP 7.4 follows vendor bodies written in PHP 8. A file its parser
rejects, or one that cannot be read, holds no bodies: a call into it is an opaque call (`unreadable`), never a crash — a
first-party file included, whose syntax error PHPStan reports itself (`ForeignParserTest`). A file's summaries live as
long as the process: a run analyses one state of the files, and what is persisted across runs is
the consumers' facts with their read sets (`PhpFactsCache`), never the summaries. A `BodyCollector` an extension
hands to `collected()` runs over a body's summary once, its result kept with the summary: an extension reads what it
needs of each body without a walk of its own.
It also indexes a file's functions by fully qualified name (a conditional declaration included, the first one of a
name winning) and builds a script's top level (`scriptNode()`): the statements outside namespaces' and declares'
declarations, as a synthetic `{main}` function, null for a file that only declares. `BodyNodes` finds the nodes of a
body without descending into a function or class declared inside it, so a script's locals are not a nested
function's.

## Parses

`SharedRichParser` (`orisai.trace.sharedRichParser`) is the one rich parse of a file per process for every
consumer reading bodies: the summaries above and Forms (`formShapeRecordingRichParser`, through which
`CalleeShapeResolver`, `FileFactIndex` and `ContainerModel` parse).
What it returns, for any file, first-party or not:

- the AST `currentPhpVersionRichParser` returns: the configured PHP version's grammar, names resolved, every
  `phpstan.parser.richParserNodeVisitor` applied (Forms' tagging visitors, the component visitors);
- the same node objects for the same file (by real path) while it is kept;
- no statements for a file no parser reads (a syntax error, unreadable), never an exception: a body there is one that
  is not read — an opaque call for tracing, an unresolved callee or method for Forms (`UnparsableBodyFileTest`), never a
  body that adds nothing.

An anonymous class in that AST has no name: PHPStan's `AnonymousClassVisitor` replaces the `Class_` the `NameResolver`
named by an `AnonymousClassNode` whose typed `namespacedName` stays uninitialized, until PHPStan reflects that class in
the same process (which sets it to `null`). A process reading a file it did not analyse — the coordinator's discovery
build, the template-property judge reading the test code of a library or any first-party file outside the render
paths — finds it uninitialized, and reading the property throws. A declaration's name is therefore read through
`Support\DeclaredNames` only (`null` for an anonymous class); `DeclaredNamesTest` fails on a direct read of
`namespacedName` anywhere else in `src/` and pins the rich parse's anonymous class (2026-12-05, a consumer's crash with
`projectType: open`, `TemplatePropertiesAnonymousClassSpawnTest`).

A file PHPStan analyses in this run (`PathRoutingParser::returnsSimplifiedAst()` is false) comes from PHPStan's own
`cachedRichParser`, so its body is parsed once together with PHPStan's analysis of it; every other file from the
uncached `currentPhpVersionRichParser`. PHPStan's cache keys an AST by its source, so two files of one source share
nodes there; a consumer keying a fact by node identity would then attribute it to the wrong file, so the second file is
parsed on its own (`SharedRichParserTest`). Reusing PHPStan's nodes is safe because nothing mutates them: the rich
visitors set their attributes while parsing, Forms clones a method before it rewrites one (`PropertyFormAccess`,
`ExternalComponentAccess`), and the Latte postprocessors change only the compiled template's own AST, which
`currentPhpVersionSimpleDirectParser` parses apart. Forms already read the analysed file of its scope from that cache.

A file is kept until it is the least recently used past the limits of PHPStan's own AST cache
(`cache.nodesByStringCountMax` files and `cache.nodesByStringSourceBytesMax` bytes of source, never below 32 files),
then parsed again when asked for. The summaries keep every file they read until they are released; they read through
`RetainingParser`, which keeps the file in the service too, so Forms gets the same nodes for no extra memory. Each
process — a worker, the coordinator — has its own service; nothing is shared across processes or runs, and no persisted
format changed.

The coordinator releases them when the pre-analysis discovery build is over (`PreAnalysisIndexBuilder::build()`): the
build walked every class of the configured paths, its facts are in the Latte analysis cache, and the workers walk on
their own, so keeping its parses and summaries only raised the coordinator's peak for the rest of the run. A release
forgets every node, summary and collected value at once, with the memos keyed by node identity outside the summaries
(`AssignedValueTyper`'s locals and declarations, `SmartObjectEvents`' handlers): a freed node's identity can be taken by
a new node, so a memo outliving its nodes would answer for another body. The released files of the analysed paths stay
in the shared service as recent ones, within its limits, so a `--debug` run, which analyses in the coordinator, parses
again only what fell out of them; a file outside them stays in the summaries, its parser keeps nothing. The build also
releases between two classes once the walks read more files since the last release than PHPStan's AST cache keeps
(`cache.nodesByStringCountMax`), so its own peak no longer grows with the project; the ancestors the next classes share
are then usually still among the recent parses. On the `tests/Unit` tree as one project (1718 files), the coordinator
kept 403 MB after the build before and 267 MB after, the build peaked at 400 MB before and 292 MB after, as fast, with
2 of 1451 files parsed once more, and a `--debug` analysis of it peaked at 818 MB before and 635 MB after; findings and
the persisted caches unchanged.

Before its walks the build reads every first-party file once, in the order of its path
(`PreAnalysisIndexBuilder::readAhead()`): each area reading every file (`Tracing\Support\FirstPartyFileReader`, tagged
`orisai.nette.firstPartyFileReader`) gets the file while its parse is the recent one, and is told when every file was
read (`finish()`, where the component adds write their one cache entry), and the classes and the script it
declares that render nothing get their facts there (`DiscoveryRecordSource::nonRenderingFactsFor()`; a computation
returning null keeps nothing, `PhpFactsCache::rememberUnlessDeferred()`). A renderer is walked afterwards, in the order
it always was. Forms reads its registration facts there (`RegistrationFactsReader`, `RegistrationIndex::prime()`, the
files of its universe in the order of the fold, so the first of two files of one source records the shared entry's
dependencies as in the fold), and the fold a template value reading a form component needs during the walks parses
nothing; before, it parsed every file, and the walks parsed again those that fell out of the kept files. A file no
renderer reads is parsed once however few files are kept, and nothing is parsed twice while the kept files hold the
project (`DiscoveryBuildParseCountTest`); a renderer's file they no longer hold when its walk comes is parsed again.
Each reader keeps what it takes under its own keys and salts, so no persisted format changed; Forms writes its per-file
entries also when nothing folds, as the first folding worker would.

On `tests/Unit` (1760 files, folding through `Fixtures/ReadAhead`), interleaved three times at load 4 → 2: 21.6–21.9 s
before and 18.7–18.9 s after, peak 303 → 261 MB, held after 275 → 222 MB, files parsed twice 1268 → 674. Without the
fold (the same tree minus that fixture, 1746 files, load 1–1.4): 15.8–16.4 s before and 19.5–19.7 s after, the price of
reading ahead (the registration facts of every file, and 670 walked files parsed in the pass and again in their walk),
peak 295 → 262 MB; a whole `--debug` analysis of it took 93.4 s before and 93.1 s after, its fold no longer parsing, and
persisted the same caches.

Forms' `RecordingParser` sits above the service and records every read file, a parse served from memory included, so
what a shape depends on is recorded as before.

The tracing core and Forms read a file outside the first-party paths differently: tracing with `php8Parser` (PHP 8
grammar, no rich visitors), Forms with the shared rich parse (the configured grammar). Such a file is parsed once per
parser. One rich PHP 8 parse for both would change what Forms reads on a project analysed below PHP 8, so it is not done.

`OneParsePerFileTest` analyses a corpus Forms and the Latte tracing both read in one process with counting parsers and
asserts that no file is parsed twice by one parser, PHPStan's analysis included; `SharedParseParityTest` pins that the
wired summaries compute the same render facts as summaries over their own parses (`App` and `Fleet`).

## Calls

`SummaryBuilder` makes every call a `CallSite`: a method call (nullsafe too), a static call, a function call (a dynamic
name too) and a `new`; a first-class callable is no call, it creates a value ([Callable values](#callable-values)). The composer binds it for the class a program is traced for:

- A trait method a class uses under an alias is read from its body under the original name
  (`CallResolver::bodyName()`): reflection names the method by its alias, while the trait's source declares it under
  the name the alias stands for, so the alias is resolved through the class's and its traits' alias tables. This holds
  for every alias form — `use T { m as n; }`, with a visibility change (`m as protected n`), the method `insteadof`
  leaves out aliased (`B::m as otherM`), an alias in a trait another trait uses, and a static method
  (`PrecisionTest::testTraitMethodsCalledUnderAnAliasAreFollowed`).
- `CallResolver` resolves `$this->m()` and `static::m()` on that class — an override, or the implementation of an
  abstract hook in the asking subclass, answers, traits included through native reflection — while `self::m()` and
  `parent::m()` stay with the class whose source holds the call. Such a call is always entered or followed (below):
  the traced object is its receiver.
- A call on another object — an explicit class (`Helper::decorate($template)`), a receiver the domain types without a
  scope (`receiverClass()`; the Latte domain uses `AssignedValueTyper`: a typed property, a local, a parameter, a
  `new`), a `new X(…)` constructor — is entered only when the hooks say it is handed a traced value (`handsOver()`).
  Its body runs in a foreign frame (`Frame::isForeign()`): `$this` there holds what the receiver holds in the caller
  ([Identity](#identity)), and the bodies it enters are not counted as entered for the traced class. A call handed
  nothing traced runs on; it cannot change what the trace follows.
- A named function resolves through PHPStan's reflection (the namespaced name first, then the global one); a `never`
  one outside the first-party paths throws.
- A property with a hook (PHP 8.4) runs it where it is read or written (`PropertyAccess`): the hook, virtual or backed,
  a hook of a promoted constructor parameter included, is read as a method named as reflection names it
  (`$name::get`, `$name::set`; `MethodSummaries` builds it: a short `get` returns its expression, a short `set` stores
  it, a `set` declaring no parameter takes `$value`), bound like a call on the object — on `$this` always, on another
  object when it is handed a traced value —, with the value assigned bound to its parameter; what a `get` hook returns
  is the value of the read. `parent::$name::get()` and `::set()` run the parent's hook. A hook inside itself reads the
  backing value, as the hook already on the stack is not entered again; one without a body (abstract) is an opaque
  call handed the object and the value.

A closure (or an arrow function) passed as an argument of any call may run there, later or never: its body runs as an
arm the path may skip before the call (`in a callback … passes to a call, which may not run it`), composed where it is
written, so a variable it captures by `use`, or any variable of an arrow function, starts with what that frame's local
holds there, and one it captures by reference holds afterwards what the closure left in it. A closure run after the
frame it is written in returned (an event handler appended elsewhere) captures what any assignment of that frame's
body may leave in the variable.

### Callable values

Creating a callable runs nothing: a closure, an arrow function, a first-class callable (`$this->m(...)`,
`static::m(...)`, `Foo::m(...)`, `strlen(...)`) and a callable array (`[$this, 'm']`, `[$object, 'm']`,
`[Foo::class, 'm']`, `CallableCreation`) is a value, named by where it is created (`ValueId::callable()`), whose fields
hold what it captures by value and the object it is bound to when that is not the traced object
(`CallableComposition`). It runs:

- where it is invoked (`$callback(…)`, `$this->m(...)(…)`, `(function () {…})()`, `'Class::method'(…)`,
  `call_user_func()` and `call_user_func_array()` with an array literal of arguments), with its parameters bound to
  the arguments: certainly when it can be no other callable — written in place, or read from a local the body
  writes once, with a callable, and never otherwise (no alias, by-reference use, list, `extract()`, variable
  variable, `include`, nor passing it as an argument) —, otherwise each callable it may be runs as an arm the path
  may skip and the invocation is also an opaque call handed the arguments, and the callee when it may hold an object
  that is no known callable (`in a callable … calls, which may be another one`). An object invoked (`$object(…)`,
  `(new Invokable())(…)`) runs its `__invoke()`: certainly for a `new` in place, as an arm for an allocation or a
  receiver the domain types. Arguments `call_user_func_array()` gets in a value the trace does not read are bound to
  nothing and handed to the hooks as unbound;
- where it is handed to a call, as an arm the path may skip, like a closure written in the arguments; a string naming
  a function or a static method passed to a callable parameter of an internal function too. Code the trace does not
  read that holds a callable whose body the trace reads (a first-party closure, method or function) can only invoke
  it, and the arm runs that body, so what the callable captures by value and the object it is bound to stay in sight:
  handed to such code (`releasedHanded()`) or kept by it for later — PHPStan's later-invoked callable parameters
  (`ExtendedParameterReflection::isImmediatelyInvokedCallable()`: no for `@param-later-invoked-callable`, maybe for
  a method's parameter by default) — the callable lets out of sight only what it captures by reference, which may
  change at any later point (`releasedBy()`). A callable whose body is not read (a vendor or internal method, an
  unresolvable name, a body using `goto`) lets everything it holds out of sight;
- where it is stored where the trace does not follow it — a property of an object it does not keep, a static or a
  global, an element of such, a value a body entered from outside returns — as an arm the path may skip, like one
  unread code keeps (`storedCallables()`). A callable whose body the trace reads is marked so (`Values::READABLE`), and
  what it captures by value and the object it is bound to are held in fields `Values::reachable()` does not follow
  (`Values::HELD`): such a store lets out only what it captures by reference. A store into a property of the traced
  object runs nothing there: its class runs what it keeps there (its events, its signals), and the Latte domain keeps
  opening a template a closure stored there captures. A callable whose body is not read is reached whole;
- as a handler of an event the class appends it to (`$this->onChange[] = $this->m(...)`).

A method of the traced object runs as its own call would (`own`: entered, late-bound, its `never` and the model's
effects applied); a method of another object runs on what the callable is bound to, followed when it is handed a
traced value; a closure runs with what it captured where it was created, by reference with what the creating frame
holds while that frame runs. A callable returned to a caller the trace does not read runs as an arm there and lets out
of sight only what the code holding it could change (above); one handed to a modelled call runs there as an arm, as it
does at any call.

A closure handed where its `$this` may be bound to another object — the closure of `Closure::bind()` to anything but
`$this`, an argument of a parameter PHPStan knows binds it (`@param-closure-this`,
`ExtendedParameterReflection::getClosureThisType()`) — does not run as an arm: its `$this` would be the wrong object,
so what it captured is let out of sight instead (`escaped()`), and the object it is bound to is what the call is handed.

## Identity

The core follows objects, not expressions (`Values`, `ValueId`). An object is named by an abstract identity, so the
set of them stays finite:

- `ValueId::ENTRY` — the traced object itself, `$this` of every body that runs on it;
- an allocation, `ValueId::allocation()` — an object created where a traced value is handed to its constructor, one
  per `new` in the source and the calls entering its body, up to `ValueId::CONTEXT_DEPTH` (3) calls out: a helper
  called twice creates two objects, so a modifier through one call does not reach the other's, while a recursion
  (a body already on the stack is not entered again) and a deeper chain still name finitely many; whatever path or
  loop iteration reaches it through the same calls, it is one object. The same `new` reached in a body a model calls
  back is one more (`callsBack()`: a factory the lazy read runs is another object than the one a direct call of the
  factory returns). A domain naming an object positioned at a call (the tree's container a call creates, a control
  nette/forms' factory adds) passes the frame, so its objects are told apart the same way;
- an object the trace has no identity for, `ValueId::UNKNOWN` — what a local or a return holds where the value may be
  an object and the trace knows none (`Values::stored()`: an untraced call's result, a foreach value of an iterable
  the trace does not read, a property it does not keep), so a join with a path holding a known object keeps that it
  may be another one: the component tree holds it as the child of unknown object (`cmp:<parent>/<name>`), a call on
  it besides a known receiver changes the known one only maybe (an add is `maybe`, a removal is not exact), a
  factory's body returning only it creates the open container of the declared class, as an unread one does, and a
  form that may be it has every field possibly present (`UNRESOLVED_ORIGIN`);
- a domain's object — whatever the hooks' `value()` names for an expression the core does not read: the Latte domain
  names the renderer's own template (`own`), the one an override of `createTemplate()` builds (`created`), a template
  `createTemplate()` returns elsewhere (named by the local it is assigned to, or by the call when it is not), an engine
  of a template, an engine of its own.

Each path (`PathState`) carries the locals of every body live on it, by activation (`Frame::activation()`: the body
under the chain of calls entering it): a local holds the set of objects it may hold. An assignment replaces what a local
held, a join of paths unions; a list, `unset`, `static`, `global` or a compound assignment leaves it holding nothing
traced; a foreach value starts each run of the body holding nothing traced, the objects held by the property it
iterates, or for any other expression what the domain says iterating it yields (`TraceHooks::iterated()`: the children
of a `getComponents()` for the component domains). Parameters start with what the caller's arguments hold (a variadic parameter, or one after an unpacked argument,
with nothing), `$this` of a foreign body with what its receiver holds, an alias shares the objects. A by-reference
parameter bound to a local of the caller leaves in that local what the body left in it, on every way out of the body.
A reference (`$a = &$b`) makes the names one variable: what either is assigned the other may hold from then on (a
join of paths may hold a reference only some of them made, so the other name gains the objects, never loses its own);
`unset()` ends it, and a reference to anything but a local — a property, an element, a `static` or `global`
variable — lets what the name is assigned out of sight (`escaped()`).
A `return` gives the body's returned objects, which become the call's value in the caller, unless the domain names the
object the call returns (`getTemplate()`); a body left another way returns nothing. A loop's body runs once per path;
when a run leaves a local or a field holding an object it did not hold entering the loop, the run is repeated with
those objects added, until nothing grows, so a value one iteration leaves for the next is seen. The domain reads a
statement against these locals: its readings are memoized by the statement, the frame and the locals of the body
(`PathState::localsKey()`).

Fields are kept only for allocations and for the objects of a domain its hooks name (`holdsFields()`: a component the
tree names by its parent and name) (the heap of `PathState`): a value stored into a field of one (`$this->grid =
$grid` in its constructor, `$column->next = $other`, an element of an array field) is added to what the field may hold,
never replacing it; reading the field gives them back. An allocation holding a traced value is itself a value the
domain follows: a call on it is handed what it reaches (`Values::reachable()`), so its body runs with `$this` bound to
it and `$this->grid` there is the traced object again. A cycle of holders terminates, as reachability keeps a visited
set and a body already on the stack is not entered again.

Whatever identity cannot represent stays open, as before it existed. An object holding a traced value leaves the
trace's sight - and every domain object it reaches opens, through the hooks' `escaped()` or the domain's own store
handling - where it is stored anywhere but in a local or a field of an allocation (a property of the traced object, a
static property, an array, a closure), handed to code whose body is not read (an opaque call, a by-reference parameter
of unread code), handed to a modelled call (`addComponent()`), or returned to a caller the trace does not read. The
traced object's own fields are not kept: a method an outside caller runs starts from no path's state, so what one path
stores there is not what another reads. A modelled method may name calls it makes on its arguments that the trace runs
first (`callsBack()`), asked per path, each with its arguments and whether what it returns becomes the modelled call's
value: Nette's `sendResponse($response)` runs the response's `send()`, so a response whose readable `send()` renders the
template it keeps is a render of that template where it is sent, and the component tree's lazy read runs
`createComponent<Name>($name)` on a path whose container does not hold the child yet, its result the read's value.

A domain plugs in the same way: the component tree names a component by its parent and name (`cmp:<parent>/<name>`),
an object its `value()` introduces and whose fields `holdsFields()` keeps like an allocation's; forms would name a
container or a field as a child identity of its form the same way.

## Scope access

A statement reaching the locals of its body by other means than their names (`ScopeAccess`) — a variable variable
(`$$name`), `extract()`, `compact()`, `get_defined_vars()`, `parse_str()` or `eval()`, the last reaching `$this` too —
is handed what every local holds, and what an array literal it passes to such a function holds: the hooks' `exposed()`
lets it out of sight (the Latte domain opens it, by `include` for an included file or evaluated code, as stored
otherwise; the attachment domain as escaped). An `include`/`require` is handed what its answer names
([below](#includes)), every local and `$this` without one. A local it may replace keeps what it held; the attachment
domain takes it as possibly replaced (poisoned), each one the include's answer names.

## Includes

An outside party tells the trace what an include site may reach of the including scope
(`Tracing\Includes\IncludeResolver`, services tagged `orisai.trace.includeResolver`, asked in order through
`IncludeResolvers`, service `orisai.trace.includeResolvers`, the first answer deciding; `MethodSummaries::
includeAnswer()` is the seam, as `modelOf()` is for models). The contract, all framework-neutral:

```php
interface IncludeResolver
{
	public function resolve(IncludeSite $site): ?IncludeAnswer; // null: no answer here
	public function fingerprint(): string; // the answers' inputs besides their files, constant for a run
}

// file, line, byte offset of the include expression (getStartFilePos()), Include_::TYPE_*, top-level code or not
new IncludeSite(string $file, int $line, int $position, int $type, bool $topLevel);

// targets: the files it may run (null unknown, [] none); variables: the locals the targets may read or write,
// transitively over what they include into the same scope, 'this' for $this (null: any); dependencies: the files the
// answer depends on, the targets added
IncludeAnswer::of(?array $targets, ?array $variables, array $dependencies = []);
IncludeAnswer::unknown();
```

What the trace does with an answer (`IncludeReach`, the union over the includes of one statement, computed once per
statement and trace):

- variables null, or no resolver answering: today's exposure, every local and `$this`;
- a list: only the locals named there are handed to `exposed()` (and with them whatever they reach: the hooks open
  what is reachable from a handed value), `$this` only where `this` is named; a local not named keeps its value and
  stays closed. An include in a method shares the method's `$this` with the included file, as PHP does, so a
  resolver names `this` where a target mentions `$this` (or `self::`/`static::`/`parent::` calling an instance method,
  or a closure binding `$this`);
- the dependencies join the trace's read files (`getReadFiles()`), so every stored answer of every domain records
  them with their content hashes and is recomputed when one changes, and a reader in another file depends on them
  as on any traced body. A dependency PHPStan does not analyse (a `.html` target, a file outside the paths) is not
  seen by PHPStan's result cache: the resolver's `fingerprint()` must cover its content. The registry's digest
  (class and fingerprint of every resolver) salts the stores (`PhpstanConfigSalt`'s `saltDigests`, `FormShapeCache`'s
  code version) and the result cache (`IncludeResolversMetaExtension`); a warm run asks no resolver, it reads
  persisted answers.

The exposure is in the core, so every domain follows it: the forms trace (a local form, a `createComponent<Name>()`
form), the component tree (`$this` exposed in a constructor opens the tree), the Latte domain (`$this` reaches the
renderer's own template) and the component attachment domain (its poisoning of locals). Pinned by
`IncludeResolverSpawnTest` with a fixture resolver (targets named by a comment on the include's line, variables those
the targets spell), one fixture per domain, and `IncludeAnswerInvalidationSpawnTest` (an edit of a target changing
the answer reaches the warm run as the cold one, a target PHPStan analyses and one it does not).

Not built yet (phpstan-spaghetti's design, `docs/internals/forms-bridge.md` there, step 2): running the targets'
code in the including frame, which needs the targets only and so no change of this contract; the answer of an
included file's own reads from the traces of its includers would come through a separate contract (the bodies
running a file), not through this one.

A clone (`clone $holder`, `clone($holder, [...])` with properties in PHP 8.5) is an object of its own, an allocation at
the clone site whose fields are copied from the original's where the clone is assigned or returned (a clone shares what
its fields hold); properties a clone with is given are stored into the copy's fields, the original keeping its own.
A `foreach` over an array literal starts each variable it assigns, a destructured one included, holding any object
the items hold. An argument no parameter binds (one past the parameters, read by `func_get_args()`) is handed to the
hooks as unbound.

## Opaque calls

A call whose body is not read never passes silently: the hooks' `opaqueCall()` gets an `OpaqueCall` naming what the
call is handed — its receiver (`$this` for a call on `self`, `static` or `parent`), its callee value (`$callback()`,
`new $class`) and its arguments — and the reason:

- `unresolved`: no method or function of that name is found, the name is dynamic (`$this->$method()`), or the receiver
  cannot be typed;
- `unreadable`: the body exists but is not read — no source (an internal class or function), code evaluated at runtime,
  an abstract method or an interface method without a known implementation, no parsed node;
- `limit`: the depth (64 bodies) or the vendor budget (below) is spent;
- `unbound`: the body is entered, but these arguments are not bound to a parameter it traces — passed by reference,
  collected by a variadic parameter, unpacked — so they may have changed when it returns (a first-party callee as a
  vendor one);
- `deferred`: the body is a generator whose value is not iterated where the call is made (below), so it runs later,
  if at all;
- `overridable`: the body is entered, but the hooks' `mayOverride()` says an override the trace does not read may
  run instead — a call on `$this` or `static::` in a body of the traced object, or on a receiver the domain typed
  (`receiverClass()`) rather than one the trace created; the paths running the read body and those handing the
  call's values to the override join. Each concrete renderer is traced for its own class, so for the Latte domain
  it matters for an abstract renderer's abstract hook and a closed project's overridden helper.

An internal function changes what it is handed only through a by-reference parameter or a callable it runs: only those
arguments are handed, and every argument when it takes a callable (`array_map()`); `call_user_func()` and
`call_user_func_array()` run the callable they are given ([Callable values](#callable-values)). So does a method
or constructor of the reflection family (`new ReflectionClass($this)`), except where it writes a property, calls a
method or creates an object (`setValue()`, `invoke()`, `newInstance()`); any other internal object may keep what it is
handed and give it out again (`ArrayObject`), so it is handed every argument. Internal code calling back the magic
methods of an object it is handed (`strlen($object)` converting it, `array_map()` iterating it) is not modelled; PHP's
own conversions and accesses are (`MagicCall`).

An abstract method the traced object calls on itself while it is an abstract class has no body to read; each concrete
subclass is traced on its own with its implementation, so the call hands nothing over. A static call on an expression
(`$grid::create($this)`) resolves on the class the domain types the expression with.

A nette/utils SmartObject event (`$this->onChange($value)`: no method of that name, a public `$onChange` property;
`SmartObjectEvents`, pinned by `SmartObjectEventsParityTest` against the real `SmartObject::__call()`) runs every handler
the property holds with the arguments given: each closure the class's own first-party bodies append
(`$this->onChange[] = function () {…}`) runs as an arm the path may skip, composed in the frame it is written in; the
handlers appended by code the trace does not read are handed the arguments only, so an event called without a traced
argument opens nothing. A handler such code appends that captured a template is open where it is stored (below). A recursive
call (the body already on the stack) stays silent: its effects are the body's own.

A receiver typed nullable or with null in a union resolves on its class, and a value that is the traced renderer
(`$this`, or a parameter bound to it through `checkAll($this)`) dispatches on the renderer's own class.

The Latte domain opens every template object the call is handed: the template or its engine itself, the renderer
holding its own template (`$service->setUp($this)`), one nested in an array, captured by reference by a closure
(`use (&$template)`), or reached through an object holding it — each opens its variables, filters, functions and tags
(`CallableFact::OPEN_UNREAD_CALL`).
`[$this, 'method']` names a method of the renderer to call, which runs as an arm where it is handed over
([Callable values](#callable-values)), so it hands nothing. A template method the domain reads by its effect (`TemplateApi::METHODS`: `render()`,
`addFilter()`, `setParameters()`, …) called on a template object is never opaque, whatever class the receiver is typed
with. A template object assigned anywhere but to a local or to a field of an object the trace keeps — a property of
the renderer, a static property, an array element — is out of sight from there on and opens the same way
(`CallableFact::OPEN_STORED`), and so is one a
stored closure captures by value (`$this->onChange[] = function () use ($template) {…}`): the closure may run at any
time. A stored closure capturing only the renderer is read where it runs (a signal, an event), not opened. Consumers then
report `possibly…` instead of a certain finding: a variable is possibly undefined, a filter possibly unknown, with the
tip `hands the template to code the trace does not read` or `stores the template where the trace does not follow it`,
and `hands itself …` or `stores itself …` (`CallableFact::OPEN_RENDERER_*`) when it is the renderer that is handed or stored.

## Vendor bodies

`VendorBoundary` knows the first-party paths (`the first-party paths (the configured `paths`)` for the Latte domain); nothing in a
body outside them is ever reported, and a context observed there is labelled with the vendor method. A vendor body is
followed when the traced object runs it (a call on `$this`, `self`, `static`, `parent`, a lifecycle method the vendor
base class declares) or a traced value is handed to it, unless a tested model answers for it:

1. `skipsCall()` — what the domain accounts for apart (the resolved `createTemplate()` override).
2. `models()` — a tested model claims the method run on an object of the receiver's class (the hooks are handed it);
   `boundaryCall()` gives its effect and the body is not entered. The
   Nette model (`NetteModel::models()`) claims every method declared by `NetteModel::MODELLED_CLASSES`
   (nette/component-model's `IComponent`, `IContainer`, `Component`, `Container`, nette/application's `Component`,
   `Control`, `Presenter`, their `SignalReceiver`, `StatePersistent`, `Renderable` interfaces, the template factory,
   whose template is a fresh one `FactoryProvidedVars` models, and the value objects that keep a component only to
   read it: `Link`, `LinkGenerator`, `ComponentReflection`, `MethodReflection`). Responses (`TextResponse` renders the
   template it keeps), `Nette\Utils\Callback` (it can invoke what it is given) and forms are not modelled: what the
   modelled methods do to the request is `boundaryCall()`'s (below), what they do to a domain's objects is nothing. A
   method PHPStan's `earlyTerminatingMethodCalls` names outside those classes is followed like any other and then ends
   the path. The Latte domain claims the template and engine methods it reads by their
   effects (`TemplateApi`); every other template method (`setTranslator()`) is followed. The component tree claims
   nette/forms (`Component\Model\FormFactories`, [below](#the-component-tree)).
3. Otherwise the body is followed: calls inside it are late-bound like any other, so a `$this->getTemplateFile()` there
   resolves on the first-party subclass, and the file a vendor fallback computes
   (`$this->templateFile ?? $this->getOriginalTemplateFile()`) is read as its alternatives — the override's literal and
   an unknown file (`TemplatePathResolver`). A body that cannot be read is an opaque call.

Models are pinned against the installed vendor: `ModelledNetteMethodsParityTest` runs a real presenter — the methods the
model takes as changing no template (`link()`, `getParameter()`, `redrawControl()`, `getComponent()`, …) leave the sent
template's parameters and filters as they are, the responses it aborts with (`redirectUrl()`, `sendJson()`,
`sendPayload()`, `sendResponse()`, `terminate()`, `detectedCsrf()`) render nothing, `error()` throws, `sendTemplate()` sends the template
it is given — next to the lifecycle parity tests (`ViewMutationParityTest`: `setView()`, `changeAction()`; `SetFileParityTest`;
`LifecycleStepsParityTest`: the constructor, the inject methods, `checkRequirements()`, `afterRender()`, `switch()`, a
control's signal).
`NetteModelFreshnessTest` reads the installed sources of the modelled classes: a method reaching a template or running
code it is handed (a dynamic call, `Arrays::invoke()`) must be one the model was reviewed against, so a vendor upgrade
adding one fails. `TemplateApiParityTest` runs the claimed template methods.

Following is bounded: at most `Composer::MAX_VENDOR_DEPTH` (8) vendor bodies nested in one another and
`Composer::MAX_VENDOR_ENTRIES` (512) vendor bodies entered by one trace; past either, the call is opaque (`limit`).
Every trace is bounded too: past `Composer::MAX_BODY_ENTRIES` (4,096) bodies entered, closures included, the trace is
spent (`getSpent()` says why): every further call is opaque (`limit`), a closure unread, and hooks implementing
`BudgetListener` are told once. A domain answers a spent trace open, never certain: the forms projection opens every
container for `ComponentTreeState::BUDGET` (`UnknownReason::TRACE_BUDGET`, one of the reasons a listed name may mean
something else, which `dumpComponent()` names), `TracedComponentChildren` opens every container of the tree, the
attachment and template domains keep the opaque calls' answers. `TraceBoundsTest` pins a fixture entering more than the
budget (`TracedFormShapes::spentTraces()` counts the spent traces). The cap is a guard, not a tuning knob: the largest
legitimate traces enter 1,371 bodies (the Forms inference fixtures) and 151 (a generated application with a vendor data
grid per two grid controls); a runaway used to grow until PHP died. A
followed body's file joins the facts' read set like any entered body (`getReadFiles()`), so a vendor update recomputes
the facts and a warm run over unchanged files re-reads nothing; declarations a typed expression reads in vendor (a
return type) are not in the read set. Vendor files are parsed and summarised by the same `MethodSummaries` as first-party
ones. A followed vendor file is an input of the facts but never a class a generated template references: the
template's discovery references name first-party read-set files only (a vendor update re-analyses everything anyway),
so nothing about vendor is reported and no vendor class is loaded at runtime. Where the analysis does load a class at
runtime on purpose — a `{templateType}` class, a template factory's class — it goes through `Tracing\Support\RuntimeClasses`,
which answers a class whose file fails to load (a parent another version of a package provides) as one that does not
exist instead of aborting (`VendorFollowingWarmRunTest` runs a consumer-like project cold and warm).

The template class is read off the same bodies: a `createTemplate()` a class inherits from outside the first-party
paths and the Nette model does not claim runs as the class's own and is read for the class it creates
(`parent::createTemplate(LibTemplate::class)`, `return new LibTemplate(…)`) and the control it gives the factory, its
file in the read set; a template
surface (the `$template` property, the return type of `createTemplate()` or `getTemplate()`) only nette/application's
own classes declare is the floor, one any other class declares — a library's base control — is a binding.
`OpaqueCallTracingTest` pins every pattern on replicas outside the first-party paths (`Fixtures/Outside`).

## Body models

A model replaces the body of a method (owner's ruling of 2026-11-27, [design rulings](design-rulings.md)): the core
contract is `Tracing\Model\BodyModels` (public, a service tagged `orisai.trace.bodyModels` naming per modelled
class a file of one class whose methods are the models, `FileBodyModels` taking the map from the configuration), the
registry `BodyModelRegistry` (service `orisai.trace.bodyModels`), and one seam: `Composer::enter()` asks
`MethodSummaries::modelOf()` for the method and, where a model exists, enters the model's `ClassMethod` from the model
file instead of the body, in a frame of the same entry and lexical class (so `$this`, `self`, `static` and private
members are the modelled class's), its parameters bound to the call's arguments, its file a read file of the trace.
Everything else is unchanged: every domain's hooks see the model's statements as they would see the body's, nothing
domain-specific is in the contract, and a model's calls are traced or modelled again. A model matches the method the
modelled class declares, so a subclass inheriting it runs it and a subclass overriding it runs its own body, unless
the model's method has `@trace-model-overrides`. A model stands in for the body it replaces and carries that body's
standing (owner's ruling of 2026-11-27): the frame of a model keeps the modelled body's file as its standing
(`Frame::getStandingFile()`, inherited by a closure written in the model), which decides the budget and every
first-party judgement a hook makes of the frame (the forms domain types a written value only in first-party code), so
a model of a first-party method is first-party code and a model of a vendor method vendor code. The add index reads it
the same way (`Component\Adds\ReplacedBodies`, implemented by `Component\Tracing\ModelledMembers`): the bodies a
model replaces are not read (`ComponentAddExtractor`'s replaced methods), and the model file of a first-party class is
read as that class's code (its class named as the modelled one, spelled as the model's source spells it: a
lower-cased name is located only once the class was loaded under its own, so a lookup by it would answer by what the
process reflected first), so an object of the class read where no trace reaches
it may hold what the model adds (`ModelMaker::create() adds it`) and not what the replaced body adds.

A model states what is uncertain with a small vocabulary (`Tracing\Model\ModelVocabulary`, declared in
`trace/src/Model/functions.php`, a `scanFiles` entry so PHPStan reading a model file knows them): `maybe()` (a
condition both arms of which run; `while (maybe())` is the loop of zero or more runs), `anyName()` (a value of no known
name, so a child added under it opens its container for a dynamic name), `unread(...$values)` (the values handed to
code the analysis does not read). `Composer::functionCall()` recognises them by name before resolving the function and
answers each as an opaque call: no body is entered, `unread()` hands its arguments, the others hand nothing. Pinned by
`ModelVocabularyTest` on a first-party model.

Models derived from declarative tags: `TraceHooks::replaces()` answers a first-party method in place of its body
(`Composer` asks it before entering one); the forms domain says yes for an add method with one `@form-adds` or a
`@form-replicator` (on the method, or on the replicator class it declares it returns:
`ControlAnnotationValueTypeReader::replicatorMetaForMethod()`) for which the catalog's container factory exists
(`CatalogContainerFactories`), so the call creates the declared class under the name argument and, for a replicator,
keeps the row factory of the tag's argument (`FormsTraceHooks::keepRowFactory()`). Pinned by
`TracedFormShapesTest::testATaggedAddMethodIsItsTag()` (a body adding another child is not read).

Trusted input: `orisai.trace.traceModelledBodies` turns every model off (the registry is empty), which is also
the differential check — the fixture suites pin what the full trace gives, and with the models on they must stay
green. The model set salts every store: `PhpstanConfigSalt` hashes the model files (`saltFiles`), `FormShapeCache`'s
code version takes `BodyModelRegistry::digest()`, and `BodyModelsMetaExtension` puts the digest into the result-cache
meta, so a changed, added or removed model re-analyses the project (`BodyModelSpawnTest`).

The library's own models are the contract's first consumers (`NetteTracing\Model\NetteBodyModels`, files under
`models/`): Kdyby's replicator (`createOne()`, `createDefault()`, `getContainers()`, `attached()`, `loadHttpData()`:
the next free index `anyName()`, the forced rows of a submitted form a `while (maybe())` loop, the rows by the
package's own filter, the attach guard of an application form as the body has it with `getForm()` for the
SmartObject `$this->form`, the rows the submitted data names a `while (maybe())` loop of `anyName()` rows), pinned against
the package on 2.0 and 3.0 by `KdybyReplicatorBodyModelTest`; the constructor of nette/forms controls (caption, rules,
value and the monitor loading the submitted value, without the `Html` elements), pinned per nette/forms line by
`NetteFormsBodyModelTest`. `SubmitButton::setValidationScope()` is not modelled: the scope it keeps is what the
validated values of a handler read, and nette/forms 3.1 throws on a name where 3.2 reads it, so one model fits no line.

## Composing paths

`Composer` runs programs for one class (the class a trace is for) over a set of `PathState`s: the lifecycle's
variables (an action, a view), which keep paths apart, and a `DomainState`, which joins. Every node maps a set of
paths to a `Flow` — the paths leaving it by running on, `return`, `throw`, `exit`, `break n`, `continue n` or a
domain's terminating call (`abort:<kind>`):

- a `Leaf` goes to the hooks; a `CallSite` is entered, modelled, followed or opaque (above) — an entered body's
  returns run on in the caller, a `never` return type makes its exit a throw, and so does the hooks' `terminates()`
  (the Nette model: a method PHPStan's `earlyTerminatingMethodCalls` lists for the receiver's class or an ancestor of
  it) — after the body ran, as it may change a traced value before it ends the request; a call handed nothing traced
  is not entered but still ends the path when it is a static call on a named class or its name is one
  `mayTerminate()` admits (a never-returning instance method of another object handed nothing runs on); a call already on the stack is not entered;
- a `Branch` runs each arm a path can take: the paths no earlier arm took run the arm's test, the hooks decide its
  condition per path (`condition()`: true, false, or undecided), a decided-true arm closes the later ones, a switch
  arm falling through feeds the next;
- a `Loop` joins the paths skipping it with those running the body once (a `do` loop runs it), a `break` or
  `continue` leaves it, a deeper one counts down;
- a `TryNode` runs the body, then each `catch` from the paths entering the `try` and those thrown in it that it may
  take — a path thrown by `throw new Class(…)` carries its class (`Jump::getThrown()`, the path variable `\0thrown`):
  the first catch of a class it is an instance of takes it alone, one of an unrelated class lets it pass; a path of an
  unknown class, or a catch of a class that cannot be resolved, enters the catch and also passes; a catch of
  `Throwable` takes every path — and a path no catch provably takes leaves the `try` by its throw; then the
  `finally` on every path leaving them — running on, returning, throwing, breaking, continuing, aborted — except an
  `exit`, which runs no `finally`; a path the `finally` leaves by itself (a `return` or `throw` in it) replaces the
  way it was leaving;
- paths leaving the same way with the same lifecycle variables join: what one of them lacks becomes maybe, with the
  reason `conditionally in Class::method()` of the body holding the construct. A domain state that is a
  `PartitionedState` adds its `partition()` to the path's key: paths of different partitions do not join, up to
  `Flow::MAX_PARTITIONS` (8) of them leaving one way with the same variables; one more joins them all through
  `joinedApart()`, which drops the correlation the partitions kept rather than inventing one.

A domain whose state is a `ConvergingState` (`covers()`) gets every way into a block: a loop body runs again while its
entry does not cover the domain state a run leaves for the next one (as it already does for locals and fields), and a
`catch` starts also from the paths after every statement and call of its `try` in the same body, any of which may be
where an exception is thrown. The component attachment domain asks for it; the Latte domain does not (its observations
are created per run, so a re-run would duplicate them).

A `new` of a class the hooks' `allocation()` claims creates an allocation whether or not a traced value is handed to
its constructor, with the domain's state for it; the constructor, when there is one, is then dispatched like any call
on the new object.

A function, and a script's top level (`invokeScript()`), is composed in a frame without a class (`Frame::isFree()`):
its entry and lexical class are a class without members (`stdClass`), so no call on `$this`, `self`, `static` or
`parent` resolves, and its label names it (`fill()`, the script's path). A function entered through a call binds its
parameters like a method (`Frame::boundParameter()`); entered from outside (`invokeFunction()`) nothing binds them.

`getEntered()` lists the bodies of the traced object entered (a function as `function <name>`), `getReadFiles()` the files
of every body entered or followed (added to the facts' read set).

### Recording a trace

`Composer::record(?TraceRecorder)` attaches a `TraceRecorder` next to the `PathObserver` (`observe()`); the default is
none and every call to it sits behind a single `if ($this->recorder !== null)`, so a trace nobody records does no work
for it. A recorder is told three things: `entered(Frame, ?string $model)` for each body entered (method, function,
model; the frame carries the call and its caller), `recursionCut(string $callee, ?CallLike)` for a call of a body
already on the stack, and `block(Node, ?int $arm, bool $entering, Frame, PathState): PathState` for each path entering
and leaving an arm of a `Branch` or the body of a `Loop` (arm null) — the only call that may change a path, which a
recorder uses to keep the arms a path is inside on the path itself. Everything else a recorder learns through the
ordinary hooks: `Debug\TraceRecording` is a `TraceHooks` domain of its own (history in `Debug\TraceHistory`, a
`DomainState` whose join keeps an event certain only when both paths have it, so "on every path" falls out of the
composer's ordinary joins), a `BudgetListener` and the `PathObserver` reading the paths reaching the dump call.

Rules: a recording is made on demand, by `Debug\TraceDump` for one `dumpTrace()` call (`Debug\TraceDumpRule`,
`orisai.trace.traceDump`), with its own composer; its results are returned as the dump's text and stored
nowhere (no shape or answer store); domains label calls through `Debug\TraceLabeller` services (tag
`orisai.trace.traceLabeller`: `Forms\Tracing\FormsTraceLabeller`, `NetteTracing\ComponentTree\
ComponentTreeTraceLabeller`), which see only the call and the method the trace resolved it to, never a domain's state.
`dumpTrace()` is declared in `config/component.neon`'s `scanFiles` and listed in `Composer::ANALYSIS_ONLY_FUNCTIONS`,
so the domains' own traces run nothing for it and a file with dumps gives every other rule the same findings
(`TraceDumpNeutralityTest`). The dump traces the body holding the call again; it follows first-party bodies and the
library's models of vendor bodies and reads no other vendor body, and only methods bind their parameters
(`invokeFunction()` binds none).

## The Nette lifecycle

`NetteModel` (verified against nette/application 3.1, 3.2 and 3.3 — `Presenter::run()`, `Component`, `Presenter`)
models the vendor calls a body does not enter: `setView()` and `changeAction()` set the view (and the action) of the
path, a dynamic argument an unknown one; `switch()` (3.2+) aborts to a re-dispatch; `sendTemplate()` aborts with the
template sent (with an explicit template, with another response); `redirect()`, `redirectPermanent()`,
`redirectUrl()`, `forward()`, `sendResponse()`, `sendJson()`, `sendPayload()`, `terminate()` and `detectedCsrf()` (a
`redirect('this')`, or `error()` without a link) abort with a response
that renders nothing; `error()` and PHPStan's `earlyTerminatingMethodCalls` (of a vendor method) throw. It decides a
condition on the presenter's own action or view — `$this->action`, `$this->view`, `getAction()` (without the
fully-qualified flag), `getView()`, compared (`===`, `==`, `!==`, `!=`) with a literal, `in_array()` with a literal
list, `!`, `&&`, `||` — and `true`/`false`; every other condition is undecided.
Its request effects apply to a call on the traced object only: in a foreign body (a call on another object the trace
follows) they run on.

What ends a path, and only the arm making it: `throw`, `exit`/`die`, a call of a method whose return type (native or
`@return never`) is `never`, a method PHPStan's `earlyTerminatingMethodCalls` names for the receiver's class or an
ancestor (an override such as `sendResponse()` too), each after its body ran when it is read
(`PrecisionTest::testNeverReturningMethodsRunBeforeTheyEndThePath`), and the modelled calls above (`redirect*()`, `forward()`,
`send*()`, `terminate()`, `error()`, `switch()`). Each is a call site of its own arm: a conditional call, or one in a
`catch` block, leaves the other paths running (`PrecisionTest::testTerminatingCallsEndOnlyTheArmsMakingThem`).

`Lifecycle::presenter()` runs one path per action — every method-derived view and every view a template file gives
(an action needs no method); a view a `setView()` writes is no action of its own, it is reached from the path writing
it, and an action `changeAction()` or `switch()` writes is the path's action from there on, so written before the
action step it decides which `action<Name>()` runs (`LifecycleStepsParityTest`); a presenter none names an action of runs one path for an action nothing names
(`Lifecycle::UNKNOWN_ACTION`, whose convention template is no template the analysis knows, so the path renders what
a step sets and nothing else, and which no condition on the action decides), abstract or not: the constructor, the public `inject*()` methods (name
order) — after which the path's action and view are set again, as `Presenter::run()` sets them only then, so a view
written in the constructor or an inject method has no effect (`LifecycleStepsParityTest`) —, `checkRequirements()`,
`startup()`, `action<Action>()` of the path's action (a `switch()` re-dispatches, up to
five times; one anywhere but in an action or a render method fails the request, nette/application 3.2+), the signal — no signal, or one of the public `handle<Signal>()` methods and the callbacks the
class wires to a form or button event, or to an `on<Event>` list of another object (`$grid->onReload[] = …` in a
component factory, whose component's signal may fire it after the action) (`SignalWiring`: a pass over each body of the class — its own and inherited first-party methods, the
private ones of its ancestors, the overridden ones a `parent::` call reaches —, no body no path runs), each an arm whose registrations are maybe `in the signal handler …, which not every request runs` —
`beforeRender()`, `render<View>()` of the path's view (a `switch()` sets the view and re-dispatches), `afterRender()`;
each action, render and signal method runs as `Component::tryCall()` runs it — only when it is public, not static and
not abstract, after `checkRequirements()` is given its reflection (`Lifecycle::tryCall()`); on nette/application 3.2+
`#[Requires(actions: …)]` of the presenter class (checked before `checkRequirements()`) or of the method about to run
fails a path whose action it does not list, as `AccessPolicy` does with `error()` (`RequiresParityTest`; the other
arguments depend on the request and leave the path running); a path aborted with a
template, or running to the end, is sent with its view (on nette/application 3.3 after a first-party
`completeTemplate()` override ran with the template bound to its parameter, `Composer::invokeWith()`,
`CompleteTemplateParityTest`); `shutdown()` runs on every sent or
responded path, and the sent template is rendered after it, as `TextResponse::send()` does after `run()` returns.
A path that redirects renders nothing and takes no part in the class-wide join of what the paths register
(`RenderContextTracer::rendering()`), unless no path sends a template; a response the trace cannot tell from a
template render (`sendResponse()`) still takes part.
Each path carries the lifecycle step it is in (`NetteModel::VAR_PHASE`, `Lifecycle::PHASE_*`: construct, inject,
checkRequirements, startup, action, signal, beforeRender, render, afterRender, shutdown, and external for a method
called from outside), set before each step; a path ending the request with a response keeps how
(`VAR_RESPONDED`: a response or a redirect), in which step (`VAR_RESPONDED_IN`) and at which call
(`VAR_RESPONDED_AT`), so paths ending differently stay apart where they meet in `shutdown()`.
`Lifecycle::control()` runs one path per public `render<Part>()` method: the constructor, the public `inject*()`
methods as one arm that may or may not run — the container calls them only when it creates the control as a service
with inject enabled, a control a `createComponent<Name>()` factory creates gets none, and which one a control is, is
container state the trace does not read — the signal, the method; the template renders at its explicit render calls. `Lifecycle::external()` runs a method after the constructor only: for a
class that is neither (every public method), and for every first-party method no path entered — called from outside
at a time nothing proves; a presenter's own lifecycle hook no path entered (a presenter with no action) runs in its
own step (`Lifecycle::presenterPhaseOf()`).

## The Latte domain

`RenderContextTracer` composes the lifecycles over the method summaries for the render contexts, for the class-wide
registrations — the template variables, filters, functions, the sites opening those sets and the render sites — and
for the lifecycle sites below. `RenderFactsAssembler` ([latte.md](latte.md)) assembles the render facts from what
the trace observes and follows no call of its own; `TemplateRecognizer` (template receivers, callables, `setFile()`
arguments) reads the statements for the hooks.

- A lazy read (`$this['grid']`, `getComponent('grid')`, `isset($this['grid'])`) of a child the path does not hold runs
  its `createComponent<Name>()` there, entered for `$this` ([The component tree](#the-component-tree)), so the
  template variables, filters and functions the factory sets on the renderer's own template are set on the paths
  reading the child before the render, `maybe` where the read is conditional; a later read on the path runs nothing.
  A held child is the object its factory returned; a child the path does not hold names no object of the domain.
  Every factory the class declares also runs as a signal arm (`in a signal of the component <name> of Class, which not
  every request runs`): a signal of the child creates it before the render, so a factory no lifecycle path reads
  still reaches the render as `maybe`, as `in Class::createComponent<Name>(), which no lifecycle path of Class calls`
  did before (`LazyReadFactoryTest`). A form's `onSuccess` closure a factory appends also runs in that arm, so a
  `setView()` in it is effective as one in a handler method is.

- `LatteTraceHooks` keeps the methods of the traced object a path ran (`getBodies()`): `TemplateClassCandidates` reads
  the template class and the control `createTemplate()` is given off their statements and calls, which a per-body
  pass keeps (`TemplateClassSites`, a `BodyCollector`), first-party ones and the resolved `createTemplate()` wherever
  it is declared, in the order of the class chain, the files and the lines. A body no path runs — an overridden
  ancestor method nothing calls, a static method nothing calls — names nothing (`TemplateClassParityTest`).

- `LatteTraceHooks` records each `setView()`, `changeAction()`, `switch()` the presenter runs on itself
  (`boundaryCall()`), each `setFile()` on a template object and each render with a file argument (`leaf()`) as a
  lifecycle site (`getSites()`: kind, file, line, the literal view or the classified file argument) and marks it run
  on the path, in the step the path is in (`TemplateTraceState::withSite()`; a join keeps a site certain only where
  both paths ran it). A site reached in the constructor, an inject method or `shutdown()` through a public method an
  outside caller may also call at any time is also run from outside. The tracer hands back where every path ended
  (`getLifecycleStates()`: the way into the class, the view a presenter path sent, how it responded, whether it
  failed, the sites it ran); the `createTemplate()` override's own paths are a step of their own.
- `LifecycleSiteFacts` reads the view, mutation and `setFile()` facts off them ([latte.md](latte.md#lifecycle-sites)):
  the step of a mutation and whether it is effective, the views the paths send that a mutation they ran writes, the
  candidates of a `setFile()` per view the paths running it send, certain where every path rendering that view ran
  it.

- `TemplateEffects` reads a statement's effects on template objects, named by origin: `own` (`$this->template`,
  `$this->getTemplate()` and locals assigned from them), `created` (inside a `createTemplate()` body), a local assigned
  from `createTemplate()` elsewhere (starting with what the override registers, or empty from a `TemplateFactory`),
  and a template created in place; the engine (`getLatte()`, a local holding it) is its template's. Effects: a filter
  or function registration, an opening (dynamic name, filter loader), `setFile()`, a render, a local's creation.
- `TemplateTraceState` holds a `TemplateRegistry` per object and the `TemplateObservation`s made so far; a
  registration on an object marks every earlier observation of it (shared by the paths continuing from it), which is
  how a registration after the render is told apart.
- The resolved `createTemplate()` override is composed first: what it registers on the template it builds, on the paths
  returning from it (a path leaving it by a throw creates no template), is the start of the own template and of every
  created local; a call to it elsewhere is not entered again.
- `sendTemplate($template)` and `sendResponse(new TextResponse($template))` (whose constructor is then not followed:
  the response is sent at once and renders the template, `ModelledNetteMethodsParityTest`) render that template object
  where the call is made, and so does a render in the arguments of a call the model answers for that ends the request
  (`sendJson(['html' => (string) $template])`). Elsewhere a template object converted to a string renders wherever the
  expression stands — `(string) $template`, `"{$template}"`, `'' . $template`, `$template->__toString()`,
  `renderToString()`, `echo` — in an assignment to any target, an array, an argument, a `return` or a condition, never
  inside a closure, which runs where it is called. A template object `createTemplate()` returns carries what the
  override registers, a trait method it calls under an alias and its `parent::createTemplate()` included: a body
  named `createTemplate` is the template's creation whatever name it is called by.
- A template object other than the renderer's own that a path hands on — stores, or hands to code the trace does not
  read — is kept as it is where the path ends (`getEndContexts()`): one per way into the class and file, joined over
  the paths of the way that hold it, never over a path that ends by a throw or an exit. A path that never created the
  object takes nothing from it when paths join (`TemplateTraceState::joinedWith()`): only the renderer's own template,
  the one `createTemplate()` builds and the `anywhere` registry exist on every path. A presenter whose lifecycle has
  paths is `isLifecycleTraced()`: a template no render or end of it reaches is rendered elsewhere if at all, and one
  no path of which sends a template renders no view and no layout, so it is no renderer of the templates its discovery
  links to it (`RenderContextSelection::rendersNoView()`). Paths joining where no construct of the code decides
  between them (the paths entering `shutdown()`) give the reason `conditionally`: a reason is never empty.
- A presenter path renders its own template at the end (`sendTemplate`), with the view it was sent with and the file
  `setFile()` gave, or the view's convention template; a control renders at its explicit calls. The own template's
  file is a path variable (`LatteTraceHooks::VAR_FILE`), so a conditional `setFile()` forks the path instead of
  joining two files into an unknown one; a non-literal argument is the opaque file. Another template object (the
  one `createTemplate()` builds included) keeps its file in the domain's partition (`TemplateTraceState` is a
  `PartitionedState`): paths setting different files on it stay apart, so each file renders with what the path
  setting it assigned; past the bound they join with the file unknown, as before the partition. The paths returning
  from the `createTemplate()` override join as the alternatives of their files.
- A method no path entered that sets the view or the own template's file is a render-target opener: a caller outside
  may make any path render what it sets ([latte.md](latte.md#which-paths-render-a-candidate)).
- What a method no path entered registers on the own template is added as maybe — `in Class::method(), which no
  lifecycle path of Class calls` — to every render of the own template that lacks it.
- A parameter holds the template object the call passes ([Identity](#identity)): `fill($this->template)` writes on the
  caller's own template, a local's template stays that local's, in a method as in a function. A value that may be one
  of several template objects on a path (`$t = $cond ? $this->template : $other`) takes an assignment as conditional,
  a registration as opening what it registers, and `setFile()` as an unknown file, on each of them. A local array handed to a by-reference parameter of a resolvable callee may have been changed: a
  render passing it opens its variables.
- A script (`ScriptUnit`: a renderer named by its project-relative path, which no class can be) is traced by
  `RenderContextTracer::contextsForScript()`: its top level as one path from an empty state, then every function it
  declares that the top level did not enter, from outside. An `include`/`require` statement or `eval()` opens every
  template object a local of the body holds, and the renderer's own template in a method (`CallableFact::OPEN_INCLUDE`):
  the included file runs in that scope and is not followed ([Scope access](#scope-access)).
- Every effect on a template object of the renderer other than an engine of its own is also applied to the path's
  `anywhere` registry (`TemplateTraceState::ANYWHERE`, seeded with the `createTemplate()` override's registrations).
  Joined per way into the class over the paths returning from it (a lifecycle path ending by a throw or an exit
  excluded, `Lifecycle::presenter()`'s `$failed`), then across the ways (`happens` where one way
  always registers), it is the class-wide registration set a consumer falls back to where no render of the renderer
  reaches a template ([latte.md](latte.md#render-time-filters-and-functions)); `LatteTraceHooks` keeps every site an
  effect is applied at and every render it observes.
- Template variables ride the same registries: an assignment (`$template->x = …`, `setParameters()`, `add()`, a
  render's parameters) sets the variable with the type PHPStan's scope gives the expression (`ScopeValueTyper`, a
  pass per body kept per body and configuration, [latte.md](latte.md#template-variables-assigned-in-php)); joins keep `always` where every path assigns it and union the types, an assignment after a render is late
  for it, a dynamic name or an unreadable array opens the variable set ([latte.md](latte.md#template-variables-assigned-in-php)).

## The component attachment domain

`src/Component/Tracing/` traces one body at a time for the parent accessor calls in it
([component.md](component.md)): `AttachmentTracer` drives a `Composer` over the method, function or closure from a
state in which nothing is known of its parameters, `AttachmentTraceHooks` over the Nette model:

- `allocation()` creates every component a `new` makes detached (and follows objects without a constructor, so a
  component stored into one stays in sight); `boundaryCall()` applies the component model's transitions
  (`AttachmentTransitions`), `leaf()` the component model's `offsetSet()`; a strong update needs the one object an
  expression is on every path (`exactOf()`: a must-alias map of locals and call results kept in
  `AttachmentTraceState`, each entry checked against the core's locals), otherwise each object it may be gets the
  attachment added;
- `leaf()` also reads where a statement lets objects out of sight (`StatementMentions`: a store the core does not
  keep, a reference, a conversion, an internal function keeping its argument; what a closure captures is the
  closure value's, which the core runs or lets out of sight itself), `opaqueCall()` and
  `escaped()` what calls the trace does not read are handed; such an object may be attached by any later call
  (`beforeCall()`);
- a lazy read on a container the tree follows (`$this`, a container a `new` of the body created) runs its factory
  (`ComponentTreeModel`): entered for `$this`, followed for an allocation; what it returns is attached to the
  container, and a later read of the same child runs nothing and returns it again. A read on a container the tree does
  not follow still weakens the receiver, as its factory might attach it (`AttachmentTransitions::CREATES_CHILD`);
- `beforeCall()` records, for each accessor call of the traced body itself, what its receiver may be
  (`AttachmentVerdict`); `condition()` decides `$x !== null` for an object the trace knows, so the nullsafe
  `$parent?->addComponent($this)` in a constructor runs for a parent the caller passes;
- `mayOverride()` (`HierarchyOverrides`, shared by every trace) is true for an abstract first-party method, and for a
  method a scanned subclass of a closed project overrides or a counted test double replaces; an open project is read
  as written;
- `models()` claims the component model's operations (`ComponentTree::operation()`), so their vendor bodies are not
  followed, also on a first-party class using the `ArrayAccess` trait; `boundaryCall()` records, for each read of a
  named child in the traced body itself, whether the receiver holds the child once the read has run
  (`ComponentTreeModel::readPresence()`), which the existence rule reads ([component.md](component.md#orisainettecomponentnosuchcomponent)).

## The component tree

`src/NetteTracing/ComponentTree/` is the component model on the core, framework code but no feature: `ComponentTree`
names the operations of nette/component-model (`getComponent()`, `addComponent()`, `removeComponent()` of `Container`,
and `offsetGet()`/`offsetExists()`/`offsetSet()`/`offsetUnset()` of its `ArrayAccess` trait, modelled in every class
using it, nette/forms' containers included) and the lazy read on one path (`ContainerLazyRead`'s vendor body), and
`ComponentTreeState` is what a path knows of the children of each container it follows: per name a presence
(`Certainty`) and the objects the child may be, and the reasons the container may hold a child the path does not
name. Paths join as conditional means maybe (present on one path only is `maybe`, the objects and reasons are unions);
removing or unsetting the one child of the one container a call is on makes it `never`, anything less precise `maybe`.
A child whose object the trace does not know is `cmp:<parent>/<name>` (`cmp:<parent>/*` for a name that is no literal),
up to `ComponentTree::MAX_DEPTH` levels. A name is a literal, a class constant, or a parameter handed one unchanged
through the bodies the trace entered (`addText($name)` to `$this[$name] = …` to `addComponent()`); anything else opens
the container (`DYNAMIC_NAME`).

The domain driving it is `Component\Tracing\ComponentTreeTraceHooks`, run by `TracedComponentChildren`
([component.md](component.md#the-component-tree)): a `new` of a container starts it closed and empty before its
constructor runs, the traced object starts so before its constructor and is opened after it (`LATER`), a container
handed to code the trace does not read is opened (`ESCAPED`), and a lazy read runs, on each path, nothing for a held
child, the factory named for the child (entered for `$this`, followed for an allocation; what it returns becomes the
child), the overriding `createComponent()` as any body (a body returning nothing known opens the container,
`OVERRIDE`), or, with no factory, throws where the child is not held (or gives null with `$throw = false`). A read
no path holds certainly throws, yet the path goes on past it with a value the trace does not know: the read is reported
where it stands, and the code after it is analysed as if it had succeeded, as PHPStan goes on after an error (a handler
handing its form on after a read of a missing name still binds the helper's parameter, `HandlerHelperVariations`); `offsetUnset()` reads lazily, then removes. The per-class answer
reads its path with `$throw = false`, so a name held on some paths only is `maybe` rather than the presence of the paths the read survives.
A `foreach` over `getComponents()` (no arguments, or `false`) of a container the tree follows yields each child it may
hold, and a child of an unknown name where it is open (`ComponentTreeModel::iteratedChildren()`); a deep or filtered
iteration yields nothing known. A factory reading another child runs that one's factory
inside its own, and a cycle stops where a body already on the stack is not entered again. A method call that may return a
container (its declared return type is one) is followed on the class its receiver declares (`$this`, a property, a
method chain; `TraceHooks::receiverClass()`), and when its body is not entered its result is a container of that
class, an allocation positioned at the method name for the core, open (`UNREAD_CREATOR`).

The hooks (`NetteTracing\ComponentTree\ComponentTreeTraceHooks`) type a receiver without a scope through the core's
`Tracing\Dispatch\DeclaredClasses` (`$this`, a `new`, a parameter by its declaration, a local assigned once, a
property, a method or static call by its declared result; in the forms domain, a local of a script or function in
first-party code it declares no class for is the class PHPStan's scope gives it at the read, `ExpressionTypes`, so a
service an included bootstrap's container gives — `$f = $container->getByType(F::class); $f->create()->createForm()`
— is followed), follow a static call and a call on a local or a parameter
that may create a container, construct the product of a generated factory (an interface declaring only `create()`
returning a class: a body-less method the core offers to `models()`, whose construction `callsBack()` names as a `new`
with an empty method name), and decide a parameter's null check where its binding is a literal (`new Form()`). A
container stored in an array or a property the trace does not keep is let out of sight (`ESCAPED`), a child whose
object the trace does not know is held as `cmp:<parent>/<name>` so a join with a known object keeps both, and
`offsetGet()` reads a child as `getComponent()` does. An area adds factories of its own through
`ContainerFactories` (the Forms catalog's, used by the forms domain only); a method the receiver's class does not
declare reaches them through `TraceHooks::undeclaredCall()`. The forms domain runs over these hooks
([forms.md](forms.md#the-forms-domain-on-the-tracing-core)).

The receivers they type are declarations only, so `TracedComponentChildren` keeps them for all its answers in a
process (`Tracing\Dispatch\DeclarationMemo`: the class of an expression per class and body, a method's declared
result per class, and whether a call creates a container, each with the files it read, which a later answer taking
it depends on too). Measured at the hooks' move (cold `--debug` analyses, interleaved, load below 3): on the `DumpType`
fixtures 460 answers took 3.12–3.19 ms each before the move, 3.36–3.45 ms after it and 3.07–3.11 ms with the memo
(bodies entered 12,887, 12,129, 12,129, of them vendor 10,146, 9,304, 9,304; paths kept apart by partitions 9,945
each); on a generated application of 150 presenters, each with a form from a generated factory, one a trait method
builds, one a static factory returns and a control with a form (1,653 answers), 0.91–0.94, 1.07–1.11 and 0.97–0.98
ms. The rest is reflection PHPStan does anyway: the whole analysis of that application with 16 workers took
15.85–16.09 s of CPU before, 16.04–16.09 s after the move and 15.71–15.76 s with the memo, `tests/Unit` as one
project 44.2, 43.8–44.5 and 43.5–43.7 s.

The tree's operations are `NetteTracing\ComponentTree\ComponentTreeModel`, which any domain whose state carries the
tree (`ComponentTreeHolder`) runs: the tree domain itself, and the Latte and attachment domains, which each embed a
`ComponentTreeState` in their state, joined with it. A lazy read in their traces runs the factory once per path as
here and a later read of the same path runs nothing; a held child stays held through a join where both paths hold it
and is `maybe` (its factory runs again where the path reads it) where one does not.

nette/forms is a tested model of the tree (`Component\Model\FormFactories`), not followed: a factory of `Container`
(`addText()` … `addContainer()`, each with the class it creates) adds a new control of that class under the name it
is given and returns it, an allocation positioned at the method name (a container one closed and empty, as a `new`
starts it), `Form::addProtection()` adds its control under `_token_`, `Container::addComponent()` adds the component
it is given and returns the container, and every other method of the package changes no child and returns its
receiver where it declares `static`, `self` or `$this` (natively or in its PHPDoc; the condition branches of `Rules`
return another object). Not claimed, and so followed: a constructor, a magic method, an abstract one, the methods that
run code they are handed, read a child lazily or remove one (`FOLLOWED`: validation, handlers, rendering, `getValues()`
mapping into an object), and every method on an object of a class overriding, outside the package, a method its bodies
call on themselves (`SELF_CALLED`; nette/application's form is reviewed), whose override a claimed body would run. A
first-party or vendor override of a factory is the call's target, entered or followed as any body. Pinned by
`FormFactoriesFreshnessTest` (the installed sources: every method changing a tree or running handed code is modelled
or followed, through other methods of the package of that name too; every `add*()` of a container is a factory;
`SELF_CALLED` and the returns of the receiver) and `FormFactoriesParityTest` (the real forms: each factory's class
and name, also on a subclass; every claimed public method of a form, a container, each control and the rules leaves
the form's tree as it was and returns its receiver exactly where the model says). On the DumpType fixtures of the
Forms suite, the tree's answers entered 37,093 vendor bodies and spent the budget 52 times before, 13,233 and never
after; the answers took 10.4–10.9 ms each before and 4.9–5.1 ms after (469 answers, three cold runs interleaved,
load below 0.4), the whole analysis 10.1–10.6 s of CPU before and 7.6–7.7 s after.

## Handlers other classes append

`Component\Tracing\Events\CrossClassEventHandlers` is the second `NetteTracing\EventHandlerSource` beside the DI
bridge: a handler first-party code of any class appends to an event of an object other than `$this` runs where a traced
class fires the event, at every fire, as an arm the event may skip, a method no path calls included (ruling 2026-11-22,
an over-approximation until a call index exists). `EventAppendIndex` keeps, per project file (`%paths%`), plain facts
of every `$x->on<Event>[] = <callable>`, `$x->on<Event> = [<callable>, …]` and `array_push($x->on<Event>, …)` in a
method body (not in a closure of it): the class, the method and its line, the event, the handler's position, the
variable holding `$x`, and where `$x` may come from — a `new`, a child of `$this` (`$this['grid']`,
`getComponent('grid')`), a property of `$this`, a parameter's declared type, a call's declared result
(`$this->gridFactory->create()`, a static call), and in a `createComponent<Name>()` returning the variable the child
`<name>`. The read-ahead pass hands it every first-party file (`EventAppendsReader`, a `Tracing\Support\FirstPartyFileReader`);
the facts are kept in PHPStan's cache directory under the file's content hash (`EventAppendIndex::FORMAT_VERSION`
and the PHP version salt them), so a worker and a warm run parse nothing, and a file without `->on` is not parsed.

At a fire of event E on class C every append of E whose object may be of C — one of its classes is C, an ancestor or a
subclass of it — is answered: the classes come from reflection (declared types, PHPDoc included), for a child from
`Component\Tree\ComponentChildren::childOf()` on the appending class. The handler node is found again in the method's
summary, so the arm runs it as the trace runs any callable, in a foreign frame of the appending method: the variable
holding the object appended to holds the firing object (`ValueId::ENTRY`), `$this` of the appending class holds nothing
the trace follows (an opaque instance: calls on it run only when handed a traced value, the template of the appending
class is not the firing class's), `[$this, 'm']` and a first-class callable run the method on that object, a static
method (`[self::class, 'm']` included) as itself; the fired arguments bind the handler's parameters. A handler the
trace saw appended in a frame it follows keeps that frame's captures (`Composer::appendedHandlers()` does not let a
source's handler shadow it). The appending file and the files the classes of the object were read from join the facts'
read set.

The facts of a class firing an event also depend on the whole set of appends that may reach it, as a value: every
`EventHandlerSource` answers `handlersValue()` — here a digest of every append of the event whose object may be of the
class, over the whole index (file, class, method, line, handler, variable), the DI bridge the same over the compiled
containers (profile, file, created class, each append of the event and the class and method it resolves to) —, and
`NetteTracing\EventHandlerValues` (a `ResultCacheValueExtension` keyed by class and event) combines them. The Latte
hooks record it into the envelope being computed (`ValueDependencyLog`), which re-asks it on validation, and so does
PHPStan's result cache through the facts' hash (`LatteRenderFactsValueExtension`): an append added in a file the facts
did not read, a removed one, a factory's declared return type now reaching the class, or a container setup added to a
service of the class re-traces the class on a warm run as on a cold one (`CrossClassEventHandlersInvalidationTest`,
`ContainerEventHandlersInvalidationTest`). A value is computed once per class and event in a process
(`SmartObjectEvents`, the log's memo); it walks the appends of one event and reads no body; a validation builds the
append index once per process from the per-file facts. The sources are asked by class name
(`EventHandlerSource::handlersValue()`), since the facts are validated in the coordinator before anything reflects
the class.

What an append's object may be is kept across runs (`ResolvedAppendStore`, in PHPStan's cache directory, one entry
per appending class and origins): the classes, the tree answer's read files, and per class its own name with its parents
and interfaces in lower case, which decide whether it may be the firing class, an ancestor or a subclass of it; the
firing class's own supertypes are kept the same way. An entry records the content hash of every file it was resolved
from — the tree answer's read files, and the files declaring each class it reflected (the appending class, the
receivers of the calls whose declared results it read, each class named) with their ancestors and traits and the classes
they import PHPDoc types from — and the classes it found absent; it is valid while each file has its hash and each
absent class is still absent, and its key's variable part is `ResolvedAppendStore::FORMAT_VERSION`, the code
version of the areas the resolution can load (`ComponentTracingCodeVersion`: `Component`, `Configuration`, `NetteTracing`,
`Support`, `Tracing`) and the PHPStan configuration salt (`Tracing\Support\PhpstanConfigSalt`, the installed packages
included). A validation of unchanged facts so hashes files — once per run for every kept answer, `Tracing\Support\FileHashes`,
shared with the facts' read sets — and reflects and traces nothing; a changed file resolves again only the appends
that read it (`ResolvedAppendStoreTest`, `CrossClassEventHandlersTest`, and in
`CrossClassEventHandlersInvalidationTest` the hierarchy of an appended class and a file the tree answer read). On a
generated application of 150 presenters appending to their forms' `onSuccess` and their grids' `onReload` in the
factories (warm library caches, PHPStan's result cache deleted, 16 workers, A/B ×3 at load below 3), the
coordinator's validation of those values took 314–328 ms and 55 MB before and 15 ms and 2 MB after, its memory at the
fork 94.5 MB and 49.7 MB, the largest worker 988 MB and 954 MB, the run 4.99–5.07 s and 4.86–4.98 s; a run with every
cache warm 1.72–1.73 s and 1.62–1.67 s, the coordinator's peak 146 MB and 114 MB.

On `tests/Unit` as one project (1,596 files): 132 files hold `->on`, 157 appends of 11 events (`onSuccess` 124), 67.6 KB
of facts; a cold index without the shared parse 379 ms, warm 6.8 ms. Over the Latte fixture corpora (`App`, 229
classes; `Fleet`, 70) the source was asked 242 times and answered one handler; no class's facts changed.

## Known limitations

- `$this` of the appending class is never the traced object, also when the appender is the firing object's parent
  (`$this['grid']->onReload[] = function () { $this['grid']->… }`): the core has no identity for the parent of the
  traced object.

- The trace follows at most five `switch()` hops of one request (`Lifecycle::MAX_SWITCHES`), where nette/application
  3.3 allows twenty at runtime (`Presenter::MaxSwitches`; 3.2 has no limit). The bound is a loop guard: `switch()`
  re-dispatches the same presenter instance with its state, so a cycle of switches would otherwise be traced without
  end; a state left after the last hop is not traced further. `forward()` creates a new presenter and is not followed.
- `onStartup`, `onRender` and `onShutdown` run where `Presenter::run()` fires them (`Composer::fireEvent()`,
  `LifecycleOrderParityTest`), but only the handlers the presenter's own first-party bodies append, each an arm the
  request may skip, bound to the fired arguments; so do the handlers an `EventHandlerSource` answers. The DI bridge
  (`DicTracing\ContainerEventHandlers`) is a source for every SmartObject event, not the presenter's only: it reads what
  the factories of the compiled containers append to an event of the object they create — a service's factory method, a
  generated factory's `create()`, a service of the traced class or of a subclass of it (each a possible arm) — such as a
  setup
  `- '$onStartup[]' = [@handler, started]` (compiled `[$this->getService('handler'), 'started']`), a type
  (`getByType()`), a class or an object created there runs as a method of an object of that class, a static method as
  itself, each as an arm the event may skip, and the compiled container joins the read set. A handler the compiled code
  does not name that way — a closure, an expression, a dynamically built setup — and a handler appended by other code
  the trace does not read are not run, as before: no opaque arm stands for them. nette/application's
  `PresenterFactoryCallback` creates a presenter from the one service `findByType()` names (the one of the exact class when
  several fit; up to 3.2 a presenter of no service by `createInstance()`, without any setup), which the match by created
  class covers; a replaced `IPresenterFactory` is not read, so handlers of a presenter it creates otherwise are not run.
- A SmartObject event (`$this->onChange($x)`) runs the handlers its class appends and those code the trace reads
  appends to the firing object (`$widget->onChange[] = …`, held in the object's field: only an object of a first-party
  class declaring an event is followed for this), each an arm the path may skip, bound to the fired arguments. A handler
  appended by code the trace does not read — a presenter appending to a component's event while the component's own
  render is traced — runs there through `Component\Tracing\Events\CrossClassEventHandlers`, the second
  `EventHandlerSource` ([below](#handlers-other-classes-append)); in the appending class's own trace it stays the
  callback arm `SignalWiring` gives every handler a class appends to another object.
- An AJAX request rendering snippets sends its response inside `run()`, before `onShutdown` and `shutdown()`; the trace
  renders every path after `shutdown()`, so what `shutdown()` sets reaches the snippets too.
- `canonicalize()`, `lastModified()` and `restoreRequest()` may send a response or let the request run on, and both
  are paths (`NetteModel::MAY_RESPOND`, `ModelledNetteMethodsParityTest`); the trace does not decide which by the request.

- A response a path sends before or instead of rendering joins the paths sending another response at the same call
  and step: the trace does not tell a response rendering a template from one that does not, so a `setFile()` the
  other path runs is only possibly what the action renders.
- A template value is typed by a scope entered for the class declaring the body: an inherited body traced for a
  subclass types `static::m()` and `$this->m()` as the declaring class's methods, not the subclass's overrides.
- A presenter nothing names an action of, abstract or not, runs the path of an action nothing names, which is not
  taken as one whose lifecycle says what the class renders (`isLifecycleTraced()`).
- A `setFile()` in a presenter's constructor fails at runtime (the template factory is injected later,
  `LifecycleStepsParityTest`); the trace takes it as setting the file every path renders.

- A value a call whose body is not entered returns is not traced as the object it may be: `$this->getPresenter()` in
  a control is not the traced renderer's presenter.
- The traced object's own fields are not kept: a column stored in the grid's property (`$this->columns[] = new
  Column($this)`) and called later through it opens the grid's template, as a method an outside caller runs starts
  from no path's state. Objects created without a traced value handed to their constructor and arrays are not followed
  either: a template in one opens.
- A name a reference binds (`$a = &$b`) only gains what the other is assigned: a later assignment does not replace it.
  What a callee writes into a by-reference argument that is not a local (`$this->items`, `$list['x']`) is not read.
- A destructor is not run, and an allocation is one object for every loop iteration reaching its `new` through the
  same calls, and for every chain of calls agreeing in the last three.
- A `throw` or `exit` nested in an expression (`$a ?: throw …`, `$ok or die()`) ends no path: the paths taking it run
  on, which only adds paths. A closure handed to `new Fiber()` runs as an arm where the fiber is created, not where it
  is started or resumed. A closure in a constant expression (a parameter's default) is no callable the trace created:
  invoking it is an opaque call handed its arguments.
- A body using `goto` is not read: its effects open what it is handed, and its own calls are not judged.
- Unread code reading what a closure captured through reflection (`ReflectionFunction::getStaticVariables()`) is not
  modelled: a closure whose body the trace reads keeps its by-value captures in sight wherever it is handed.
- A generator whose value is not iterated where it is created is not run where it is iterated later: what it is handed
  opens instead.
- A closure handed to a call, or appended to an event the class itself calls, runs once, as an arm the path may skip, at
  the call; its parameters are bound to nothing. One a class appends to an `on<Event>` list of another object runs in
  the signal step, as an arm (above), wherever it is appended: not after the statement appending it, not in another
  step (a render). An event handler appended from another class runs where the firing class fires it
  ([below](#handlers-other-classes-append)), at every fire, as a maybe arm.
  A callable handed to unread code runs there once, as an arm the path may skip, never at a later point: an effect it
  makes after a later statement of the caller is seen before that statement.
- A template object passed as a `string` parameter is not taken as converted to a string there.
- A response a presenter sends is run only through `sendResponse()`; one handed to the application another way, or
  whose `send()` is not read, opens the template it keeps.
- A handler a `createComponent<Name>()` factory appends to the child it creates (`$grid->onReload[] = function () {…}`)
  runs in the signal step from its own frame, as before (`SignalWiring`), not with what the factory's run captured: the
  child's event fires in the child's trace, not in the renderer's.
- The Latte domain's tree of `$this` is open from the start (`ComponentTreeState::LATER`): a read of a name with no
  factory may throw, never certainly does, and a child the path does not hold is no object the domain follows.
- A signal of a nested component (`grid-filter-submit`) runs the factory of the first level only.
- Every public method no lifecycle path calls is run as a way to render (`Lifecycle::external()`), as a library's
  method may be called by a package depending on it. The package type is known (`Tracing\Support\PackageType`: PHPStan's
  `projectType`, `closed` a project, part of the facts' envelope), but a project still gets the
  library treatment: telling that no call to such a method exists in the project needs a call index over the whole
  project, which is not built yet.
- The vendor budget is per trace: which call spends it depends on the order the lifecycle reaches the calls in, which
  is deterministic. A budget per call would bound each call but no longer the trace (a trace of n calls could enter n
  times as many bodies); the tested models (`NetteModel`, `FormFactories`) keep the common vendor bodies out of it
  instead.

## Cost

The share of each trace in a whole analysis of an application (first run, cold, warm) and what recurs: [the profile
of 2026-11-27](profile-2026-11-27.md). Below, the cost of single steps on the fixtures.

Measured on the library's fixture corpus (`tests/Unit/Latte/Bridge/Fixtures/App`, 159 classes, and the generated
`Fleet`, 70 classes): a fresh `RenderFactsAssembler` computing every class's facts, PHP 8.4, no Xdebug, 10 passes, mean per
pass. Before the render contexts: 112 ms and 45 ms; with them: 146 ms and 53 ms — parsing stays the largest share
(about half of the walk). With the own template's file as a path variable and template variables in the contexts,
interleaved against the step before them: 146 ms and 52 ms before, 149 ms and 52 ms after (the 159 classes, without
`StressPresenter`, which alone adds about 80 ms per pass: forty paths through twenty-four branches). With opaque calls,
foreign bodies, closure arms and vendor following, interleaved A/B/A/B/A/B against the step before them (the 151
classes of `App`'s top level with `StressPresenter`, and `Fleet`; median of 10 passes): 207–220 ms before and 230–248 ms
after for `App` (about +14 %: the vendor replicas it now reads and the receivers it types), 69–80 ms before and
70–78 ms after for `Fleet` (no change). Facts are persisted per class (`PhpFactsCache`), so a warm run pays none of it
for an unchanged class.

With object identity (per-path locals, the fields of allocations, returns), interleaved A/B ×6 against the step before
it, PHP 8.4, the garbage collector off as PHPStan runs, a fresh `RenderFactsAssembler` over every class, median of 10 passes:
`App` without `StressPresenter` 297 ms before and 304 ms after (+2.5 %), `Fleet` 60 ms and 61 ms (+1 %),
`StressPresenter` alone 130 ms and 141 ms (+8 %: its forty paths carry their locals and the reruns of loops whose locals
grow); path states created over both corpora +9 %, peak memory unchanged. The Latte hooks hold their effects' back
reference weakly (`TemplateEffects::attach()`): a reference cycle per traced class would otherwise stay in memory under
PHPStan, which disables the collector (it did: 250 MB instead of 90 MB over the measured passes).

Allocations told apart per call site and objects the trace does not know (both of slice 8e), interleaved A/B ×2 at
load below 2, cold `--debug` analyses of the Forms `DumpType` fixtures: the component tree's 460 answers took 3.02–3.13
ms each before and 3.25–3.29 ms after (each half about half of it: 3.13–3.17 ms with the unknown objects alone,
3.14–3.15 ms with the call sites alone), the bodies entered 12,129 and 12,133, the analysis 6.79–6.98 s and 6.93–7.00 s
wall. Without leaving out the variables a loop assigns when it compares what a run leaves for the next one (they start
each run anew), a foreach value holding the unknown object reran every such loop: 13,733 bodies.

### Per-process reuse of traces

Measured 2026-11-29, not built (deferred by the owner, the two designs in orisai/phpstan-trace's [follow-ups.md](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/follow-ups.md#deferred-by-the-owner)). Counts of a
first run of the generated application `30 50 15 30 300` in one process (instrumented snapshot: every body entry with
its hooks, entry class, body, depth, state digest with and without the path variables, and the body entries below it;
every tree and forms root trace with its post-constructor state):

- 34,088 body entries (paths entering a body); 3,650 root body entries (depth 0, bodies a trace's program calls).
- A root body entered again with the same hooks, body, entry class and exact state (locals of the activation, heap,
  domain state):
  - without the path variables: 1,557 of 3,650 roots, 7,105 entries below them (21 %);
  - with them: 885 roots, 5,763 entries (17 %).
  - Per domain (without / with variables): tree 720 roots, 2,493 of 8,427 entries (30 %; no difference by
    variables); forms 367 roots, 4,112 of 21,134 entries (19 %) / 165 roots, 3,270 (15 %); Latte 470 roots, 500 of
    2,548 (20 %) / none; attachment none of 1,979.
- Where it comes from:
  - **Tree answers computed again with an identical result**: 607 tree traces for fewer keys; 113 traces repeat a
    (class, path) key with the same tree, 853 entries (10 % of the tree). Example: `P19Presenter` path `grid` traced 7
    times, identical every time. These are provisional answers (computed while a question of their cycle was cut,
    `grid`'s `onReload` closure asks forms) dropped at the end of their generation by rule ("kept only within one
    generation of the open questions, where the same ones are cut"). Reusing them across generations needs a ruling.
  - **The same constructor prefix per path**: `AppForm` traced 253 times by the tree (253 paths), each trace only
    its constructor (3 entries, 759 in all) with one post-constructor state; presenters 12–13 traces each with one
    post-constructor state. Over all tree and forms root traces: 746 traces, 169 distinct post-constructor states,
    1,390 constructor entries of 16,261; reusing the prefix per class would save about 1,080 entries (7 %).
  - **Vendor and helper bodies at depth**: Kdyby's `attached`/`createDefault`/`loadHttpData` (228 repeats of 392),
    `Container::getForm`/`createOne` (730 of 1,256), `Form::__construct` (323 of 634), `SharedMethods::addSubmit`
    (87 of 550), `BaseGrid::addColumn` (565 of 779), `BaseForm4Control`'s closure (273 of 355).
- What it would save: 7,105 entries at the profile's 0.18–0.25 s per 1,000 entries is 1.3–1.8 s of a ≈70 s first
  run (2–2.5 %), the constructor prefix ≈0.2–0.3 s; a cold run traces nothing (answers stored). A root-body memo must
  replay everything a body records into its `Composer` besides the returned states (the read files, entered and
  called bodies, callbacks and callback calls, environments, tries, iterated, scope accesses, include reaches, magic
  accesses, hook calls, the observers' positions, the vendor and body budgets), and the prefix reuse needs a
  `Composer` (and its hooks) forked after the constructor; both are core changes in `Composer.php` worth about 2 % of
  a first run.
