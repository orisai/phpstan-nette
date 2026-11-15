Maintainer documentation; the user-facing guide is ../README.md.

# Path tracing

`src/Tracing/` reads what first-party PHP code does to an object across methods and files, in the order it runs. It
knows control flow and calls, nothing of Nette or Latte; a domain (the Latte render facts, `src/Latte/Bridge/Tracing/`)
says which statements are effects on its objects.

## Method summaries

`SummaryBuilder` turns one function-like body (a method, a closure, an arrow function) into a `MethodSummary`: an
ordered program of `Ir` nodes, built from the syntax alone — no `Scope`, no asking class:

| Node | From |
| --- | --- |
| `Leaf` | a statement a domain may read an effect off (an expression, `return`, `echo`, `unset`, `static`) |
| `CallSite` | a method or static call, in evaluation order: receiver and arguments first, so `$this->c($this->b())` is `b` then `c`, and every call of a statement precedes its `Leaf` |
| `Branch` | `if`/`elseif`/`else` (each arm with its condition, a missing `else` an empty arm), `switch` (each case an arm with the condition `subject == case`, falling through until a `break`, `continue`, `return`, `throw` or `exit` ends it, a missing `default` an empty arm), and in expressions a `?:`, `??`, `??=`, `&&`, `\|\|`, `and`, `or` operand or a `match` arm that may not run |
| `Loop` | `for`, `foreach`, `while` (zero or more runs), `do` (at least one) |
| `TryNode` | `try` with its `catch` blocks and `finally` |
| `Jump` | `return`, `throw`, `exit`, `break n`, `continue n` |

A closure or arrow function is not part of the flow: the summary lists it (`getClosures()`), and it has a summary of
its own. `getAllCalls()` lists every call of the body, closures included, in source order; `getLeaves()` flattens the
program into its statements with whether a branch, a loop or a `catch` holds them (a `try` body and `finally` keep the
surrounding certainty).

`MethodSummaries` parses each file once and summarises each body once per tracing pass (keyed by the node, whose file
and start line the per-file method index names); the render walk owns one, so the summaries live as long as the walk.

## Calls

`CallResolver` binds a `CallSite` for the class a program is traced for: `$this->m()` and `static::m()` resolve on that
class — an override, or the implementation of an abstract hook in the asking subclass, answers, traits included through
native reflection — while `self::m()` and `parent::m()` stay with the class whose source holds the call. Any other
receiver, an explicit class name and a dynamic name are not followed.

## Vendor boundary

`VendorBoundary` is where tracing stops: a body whose file is outside the first-party paths
(`orisai.nette.latte.firstPartyPaths` for the Latte domain) is not entered.

## Consumers

The render walk (`PhpRenderWalk`, [latte.md](latte.md)) reads every reached method's leaves and calls through its
summary; its recognizers (`TemplateRecognizer`: template and engine receivers, template writes, callables, `setFile()`
and `render()` arguments, view mutations, signal wiring) read the statements.
