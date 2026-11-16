Maintainer documentation; the user-facing guide is ../README.md.

# Path tracing

`src/Tracing/` reads what first-party PHP code does to an object across methods and files, in the order it runs. The
core (`Ir`, `Summary`, `Dispatch`, `Compose`, `VendorBoundary`) knows control flow and calls, nothing of Nette or
Latte; `src/Tracing/Nette/` adds the nette/application lifecycle and the vendor calls it models, and a domain (the
Latte render contexts, `src/Latte/Bridge/Tracing/`) says which statements are effects on its objects.

## Method summaries

`SummaryBuilder` turns one function-like body (a method, a function, a closure, an arrow function, a script's top
level) into a `MethodSummary`: an
ordered program of `Ir` nodes, built from the syntax alone — no `Scope`, no asking class:

| Node | From |
| --- | --- |
| `Leaf` | a statement a domain may read an effect off (an expression, `return`, `echo`, `unset`, `static`) |
| `CallSite` | a method, static or named function call, in evaluation order: receiver and arguments first, so `$this->c($this->b())` is `b` then `c`, and every call of a statement precedes its `Leaf` |
| `Branch` | `if`/`elseif`/`else` (each arm with its condition, a missing `else` an empty arm), `switch` (each case an arm with the condition `subject == case`, falling through until a `break`, `continue`, `return`, `throw` or `exit` ends it, a missing `default` an empty arm), and in expressions a `?:`, `??`, `??=`, `&&`, `\|\|`, `and`, `or` operand or a `match` arm that may not run |
| `Loop` | `for`, `foreach`, `while` (zero or more runs), `do` (at least one) |
| `TryNode` | `try` with its `catch` blocks and `finally` |
| `Jump` | `return`, `throw`, `exit`, `break n`, `continue n` |

A closure or arrow function is not part of the flow: the summary lists it (`getClosures()`), and it has a summary of
its own. `getAllCalls()` lists every call of the body, closures included, in source order; `getLeaves()` flattens the
program into its statements with whether a branch, a loop or a `catch` holds them (a `try` body and `finally` keep the
surrounding certainty).

`MethodSummaries` parses each file once and summarises each body once (keyed by the node, whose file and start line
the per-file method index names). It is one service per analysed process (`orisai.nette.tracing.methodSummaries`, over
PHPStan's rich parser), and every consumer tracing bodies reads it — the render walk, its recognizers and the
composer — so a body several consumers or entry classes reach is parsed and summarised once. Its API names nodes and
files only, nothing of a domain. A file's summaries live as long as the process, as the walk's own did: a run analyses
one state of the files, and what is persisted across runs is the consumers' facts with their read sets
(`PhpFactsCache`), never the summaries.
It also indexes a file's functions by fully qualified name (a conditional declaration included, the first one of a
name winning) and builds a script's top level (`scriptNode()`): the statements outside namespaces' and declares'
declarations, as a synthetic `{main}` function, null for a file that only declares. `BodyNodes` finds the nodes of a
body without descending into a function or class declared inside it, so a script's locals are not a nested
function's.

## Calls

`CallResolver` binds a `CallSite` for the class a program is traced for: `$this->m()` and `static::m()` resolve on that
class — an override, or the implementation of an abstract hook in the asking subclass, answers, traits included through
native reflection — while `self::m()` and `parent::m()` stay with the class whose source holds the call. Any other
receiver, an explicit class name and a dynamic name are not followed. A named function call resolves through
PHPStan's reflection (the namespaced name first, then the global one) and is entered when the function's file is
first-party; a vendor function is a stopping point (a `never` one throws).

## Vendor boundary

`VendorBoundary` is where tracing stops: a body whose file is outside the first-party paths
(`orisai.nette.latte.firstPartyPaths` for the Latte domain) is not entered. The follow table names vendor methods
whose bodies are entered after all — a vendor base class whose `render()` decides what an application subclass
renders, the shape of a data grid control — read for what they build on the traced object; the composer reports
nothing, so nothing inside vendor is ever a finding, and a context it observes there is labelled with the vendor
method. The table is the consumer's (`orisai.nette.latte.followVendor`, `Class::method` entries; the library ships
none), part of the facts cache's envelope, and a followed body's file joins the facts' read set like any entered
body, so a vendor update recomputes the facts. Calls inside a followed body are late-bound like any other: a
`$this->getTemplateFile()` there resolves on the first-party subclass, and the file a vendor fallback computes
(`$this->templateFile ?? $this->getOriginalTemplateFile()`) is read as its alternatives — the override's literal and an
unknown file (`TemplatePathResolver`). `RenderContextTracerTest` and `RendererVariablesSpawnTest::
testAFollowedVendorRenderOfAFirstPartySubclass` pin the mechanism with replicas outside the first-party paths. Every
other vendor call is left to the hooks (below); declarations a typed expression reads in vendor (a return type) are
not in the read set.

## Composing paths

`Composer` runs programs for one class (the class a trace is for) over a set of `PathState`s: the lifecycle's
variables (an action, a view), which keep paths apart, and a `DomainState`, which joins. Every node maps a set of
paths to a `Flow` — the paths leaving it by running on, `return`, `throw`, `exit`, `break n`, `continue n` or a
domain's terminating call (`abort:<kind>`):

- a `Leaf` goes to the hooks; a `CallSite` resolving to a first-party method (or one the follow table names) is
  entered — its returns run on in the caller, a `never` return type makes its exit a throw, and so does the hooks'
  `terminates()` (the Nette model: a first-party method PHPStan's `earlyTerminatingMethodCalls` lists for the traced
  class or an ancestor of it) — while any other call is the hooks' (`boundaryCall()`); a call already on the stack, and
  depth 64, are not entered;
- a `Branch` runs each arm a path can take: the hooks decide an arm's condition per path (`condition()`: true,
  false, or undecided), a decided-true arm closes the later ones, a switch arm falling through feeds the next;
- a `Loop` joins the paths skipping it with those running the body once (a `do` loop runs it), a `break` or
  `continue` leaves it, a deeper one counts down;
- a `TryNode` runs the body, then each `catch` from the paths entering the `try` and those thrown in it, then the
  `finally` on the paths running on;
- paths leaving the same way with the same lifecycle variables join: what one of them lacks becomes maybe, with the
  reason `conditionally in Class::method()` of the body holding the construct.

A function, and a script's top level (`invokeScript()`), is composed in a frame without a class (`Frame::isFree()`):
its entry and lexical class are a class without members (`stdClass`), so no call on `$this`, `self`, `static` or
`parent` resolves, and its label names it (`fill()`, the script's path). A function entered through a call binds its
parameters like a method (`Frame::boundParameter()`); entered from outside (`invokeFunction()`) nothing binds them.

`getEntered()` lists the bodies entered (a function as `function <name>`), `getReadFiles()` their files (added to the
facts' read set).

## The Nette lifecycle

`NetteModel` (verified against nette/application 3.1, 3.2 and 3.3 — `Presenter::run()`, `Component`, `Presenter`)
models the vendor calls a body does not enter: `setView()` and `changeAction()` set the view (and the action) of the
path, a dynamic argument an unknown one; `switch()` (3.2+) aborts to a re-dispatch; `sendTemplate()` aborts with the
template sent (with an explicit template, with another response); `redirect()`, `redirectPermanent()`,
`redirectUrl()`, `forward()`, `sendResponse()`, `sendJson()`, `sendPayload()` and `terminate()` abort with a response
that renders nothing; `error()` and PHPStan's `earlyTerminatingMethodCalls` (of a vendor method) throw. It decides a
condition on the presenter's own action or view — `$this->action`, `$this->view`, `getAction()` (without the
fully-qualified flag), `getView()`, compared (`===`, `==`, `!==`, `!=`) with a literal, `in_array()` with a literal
list, `!`, `&&`, `||` — and `true`/`false`; every other condition is undecided.

`Lifecycle::presenter()` runs one path per action — every method-derived view, every literal view target and every
view a template file gives (an action needs no method): the constructor, the public `inject*()` methods (name
order), `checkRequirements()`, `startup()`, `action<Action>()` of the path's action (a `switch()` re-dispatches, up to
five times), the signal — no signal, or one of the public `handle<Signal>()` methods and the form-event callbacks the
class wires, each an arm whose registrations are maybe `in the signal handler …, which not every request runs` —
`beforeRender()`, `render<View>()` of the path's view (a `switch()` sets the view and re-dispatches), `afterRender()`;
a path aborted with a template, or running to the end, is sent with its view; `shutdown()` runs on every sent or
responded path, and the sent template is rendered after it, as `TextResponse::send()` does after `run()` returns.
`Lifecycle::control()` runs one path per public `render<Part>()` method: the constructor, the public `inject*()`
methods as one arm that may or may not run — the container calls them only when it creates the control as a service
with inject enabled, a control a `createComponent<Name>()` factory creates gets none, and which one a control is, is
container state the trace does not read — the signal, the method; the template renders at its explicit render calls. `Lifecycle::external()` runs a method after the constructor only: for a
class that is neither (every public method), and for every first-party method no path entered — called from outside
at a time nothing proves.

## The Latte domain

The render walk (`PhpRenderWalk`, [latte.md](latte.md)) reads every reached method's leaves and calls through its
summary for the class-wide facts; its recognizers (`TemplateRecognizer`: template and engine receivers, template
writes, callables, `setFile()` and `render()` arguments, view mutations, signal wiring) read the statements.
`RenderContextTracer` composes the lifecycles over the same summaries for the render contexts:

- `TemplateEffects` reads a statement's effects on template objects, named by origin: `own` (`$this->template`,
  `$this->getTemplate()` and locals assigned from them), `created` (inside a `createTemplate()` body), a local assigned
  from `createTemplate()` elsewhere (starting with what the override registers, or empty from a `TemplateFactory`),
  and a template created in place; the engine (`getLatte()`, a local holding it) is its template's. Effects: a filter
  or function registration, an opening (dynamic name, filter loader), `setFile()`, a render, a local's creation.
- `TemplateTraceState` holds a `TemplateRegistry` per object and the `TemplateObservation`s made so far; a
  registration on an object marks every earlier observation of it (shared by the paths continuing from it), which is
  how a registration after the render is told apart.
- The resolved `createTemplate()` override is composed first: what it registers on the template it builds is the
  start of the own template and of every created local; a call to it elsewhere is not entered again.
- A presenter path renders its own template at the end (`sendTemplate`), with the view it was sent with and the file
  `setFile()` gave, or the view's convention template; a control renders at its explicit calls. The own template's
  file is a path variable (`LatteTraceHooks::VAR_FILE`), so a conditional `setFile()` forks the path instead of
  joining two files into an unknown one; a non-literal argument is the opaque file.
- A method no path entered that sets the view or the own template's file is a render-target opener: a caller outside
  may make any path render what it sets ([latte.md](latte.md#which-paths-render-a-candidate)).
- What a method no path entered registers on the own template is added as maybe — `in Class::method(), which no
  lifecycle path of Class calls` — to every render of the own template that lacks it.
- A parameter the body never reassigns is the template object the call passes (`TemplateEffects::boundReceiver()`):
  `fill($this->template)` writes on the caller's own template, a local's template stays that local's, in a method as
  in a function. A local array handed to a by-reference parameter of a resolvable callee may have been changed: a
  render passing it opens its variables.
- A script (`ScriptUnit`: a renderer named by its project-relative path, which no class can be) is traced by
  `RenderContextTracer::contextsForScript()`: its top level as one path from an empty state, then every function it
  declares that the top level did not enter, from outside. An `include`/`require` statement opens every template object
  a local of the body holds (`CallableFact::OPEN_INCLUDE`): the included file runs in that scope and is not followed.
- Template variables ride the same registries: an assignment (`$template->x = …`, `setParameters()`, `add()`, a
  render's parameters) sets the variable with the type `AssignedValueTyper` reads off the expression without a
  scope; joins keep `always` where every path assigns it and union the types, an assignment after a render is late
  for it, a dynamic name or an unreadable array opens the variable set ([latte.md](latte.md#template-variables-assigned-in-php)).

## Cost

Measured on the library's fixture corpus (`tests/Unit/Latte/Bridge/Fixtures/App`, 159 classes, and the generated
`Fleet`, 70 classes): a fresh `PhpRenderWalk` computing every class's facts, PHP 8.4, no Xdebug, 10 passes, mean per
pass. Before the render contexts: 112 ms and 45 ms; with them: 146 ms and 53 ms — parsing stays the largest share
(about half of the walk). With the own template's file as a path variable and template variables in the contexts,
interleaved against the step before them: 146 ms and 52 ms before, 149 ms and 52 ms after (the 159 classes, without
`StressPresenter`, which alone adds about 80 ms per pass: forty paths through twenty-four branches). Facts are persisted per class (`PhpFactsCache`), so a warm run pays none of it for an
unchanged class.
