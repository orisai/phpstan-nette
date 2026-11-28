# Branch notes: dump-trace (`wip/dump-trace`)

## CHANGELOG

### Added

- `OriPhpstan\Nette\Tracing\Testing\dumpTrace($value)` reports, at the call, the objects the value holds there, where
  each came from (created at a line, a parameter, a property, a call whose body the trace did not read, unknown), every
  call made on them or handed them on the paths reaching the call - how the trace resolved it and whether it happened on
  every path or only under the conditions of the arms and loops it is in - and every point where the trace lost sight
  of them (`orisai.nette.tracing.traceDump`). The forms and component-model domains label the calls in their words
  ("adds child 'name' (TextInput)", "sets required", "attaches child 'header'").
- Public API: `OriPhpstan\Nette\Tracing\Debug\TraceLabeller` (tag `orisai.nette.tracing.traceLabeller`) labels a call
  for `dumpTrace()`.

### Internal

- `Composer::record(?TraceRecorder)`: a recorder told of entered bodies, recursion cuts and the paths entering and
  leaving arms and loops, called only behind `if ($this->recorder !== null)`; only a dump attaches one.
- `dumpTrace()` is declared in `config/component.neon`'s `scanFiles` (a copied `extension.neon` keeps the config includes absolute). It is an analysis-only function of the core (`Composer::ANALYSIS_ONLY_FUNCTIONS`): a trace runs nothing
  for it, found or not, so a dump changes no other answer (pinned by `TraceDumpNeutralityTest`).

## User guide: "Debugging the analysis"

The library answers from traces of your code; when an answer surprises you, these functions show what the analysis
holds at a point. Each is a no-op at runtime and reported as a non-ignorable error at its call, so remove them when
done. Call them in any analysed PHP file (the `dumpLatte*` ones also in a template, `{do dumpLatteIncluders()}`).

| Function                                                  | Shows                                                                                   | Identifier                                 |
|-----------------------------------------------------------|-----------------------------------------------------------------------------------------|--------------------------------------------|
| `Forms\Testing\dumpComponent($form)`                      | the component tree inferred for the expression, with control value types                | `orisai.nette.forms.componentShapeDump`    |
| `Forms\Testing\dumpFormValues($form)`                     | what `getValues()` returns                                                              | `orisai.nette.forms.formValuesDump`        |
| `Forms\Testing\assertComponent($form, '…')`               | a mismatch only, against the `dumpComponent()` text (for tests)                         | `orisai.nette.forms.componentShapeAssert`  |
| `Forms\Testing\assertFormValues($form, '…')`              | a mismatch only, against the `dumpFormValues()` text                                    | `orisai.nette.forms.formValuesAssert`      |
| `Component\Testing\dumpComponentAdds(Foo::class, 'name')` | everything that may add a child of the name to an object of the class                   | `orisai.nette.component.addsDump`          |
| `Latte\Testing\dumpLatteIncluders()`                      | every include/extends/import/embed/sandbox site reaching the current template           | Latte debug dump                           |
| `Latte\Testing\dumpLatteVarOrigin($var)`                  | the variable's type in every context the template is analysed in, and its origin        | Latte debug dump                           |
| `Latte\Testing\dumpLatteCustoms()`                        | filters, functions and tags read from your engine                                       | Latte debug dump                           |
| `Latte\Testing\dumpLatteRenderFacts(Foo::class)`          | what the class assigns to its template and which files it sets                          | Latte debug dump                           |
| `Latte\Testing\dumpLattePairing(Foo::class)`              | the template class the class renders with and the channel that decided it               | Latte debug dump                           |
| `Latte\Testing\dumpLatteDiscovery(Foo::class)`            | the class's views and the candidate template files of each                              | Latte debug dump                           |
| `Tracing\Testing\dumpTrace($value)`                       | the HISTORY of the value: where it came from, what happened to it, where knowledge was lost | `orisai.nette.tracing.traceDump`       |

The other dumps show results; `dumpTrace()` shows how the trace came to them, so a construct it misreads (a condition
it ignored, a call it did not follow) is visible:

```php
use function OriPhpstan\Nette\Tracing\Testing\dumpTrace;

$qb = new QueryBuilder();
$qb->select('a');
if ($onlyActive) {
	$qb->where('x');
}

foreach ($columns as $column) {
	$qb->orderBy($column);
}

dumpTrace($qb);
```

```
dumpTrace($qb):
Origin: created at line 17 (App\QueryBuilder)
Events:
  line 18: $qb->select('a') -> entered App\QueryBuilder::select(); on every path
  line 20: $qb->where('x') -> entered App\QueryBuilder::where(); only when `$onlyActive`
  line 24: $qb->orderBy($column) -> entered App\QueryBuilder::orderBy(); only in a loop (body at line 24), zero or more times
Knowledge lost: nowhere
```

For a form, the calls carry what the forms domain makes of them:

```
  line 21: $form->addText('name', 'Name') [adds child 'name' (TextInput)] -> vendor, not read by the dump: Nette\Forms\Container::addText(); on every path
  line 23: $form->addEmail('email') [adds child 'email' (TextInput)] -> vendor, not read by the dump: Nette\Forms\Container::addEmail(); only when `$withEmail`
Knowledge lost:
  line 45: handed to `App\FormConfigurator::configure()`, not followed (its body cannot be read); on every path
```

- `Origin` - each object the value may be: `created at line N (Class)`, `arrived as parameter #N $name of Class::method()`,
  `read from property Class::$name`, `returned by `…` at line N, whose body the trace did not read`, or `unknown origin`;
  `or an object of unknown origin` when a path brings one.
- `Events` - each call made on the object (or a store into a property, a write of one of its properties) and each call
  it is handed to, in the order the trace met them, with how the call resolved (`entered Class::method()`,
  `modelled by <model file>: …`, `vendor, not read by the dump: …`, `not followed (<reason>)`, `not entered again: …
  already runs on the path`), the domain's label in brackets, and `on every path` or `only when `<condition>``,
  `only when not `<condition>``, `only in a loop (body at line N), zero or more times`, `only on some paths`. A call made
  in another body says `(in Class::method())`.
- `Knowledge lost` - each point where the trace stopped knowing what happens to the object: handed to a call it does
  not follow (with the reason), exposed to code reaching the scope (`include`, `extract()`, …), out of sight, and a spent
  budget. These are what make an answer "possibly".
- At most 20 lines per section, then `… N more`.

The dump traces the body holding the call again for the dump only; it follows first-party bodies and the library's
models of vendor bodies, and reads no other vendor body (a domain answers those by its own models - the bracketed label
says how). Only methods bind their parameters; in a function a parameter's object is of unknown origin.

## Internals docs (tracing.md): the recorder contract

`Composer::record(?TraceRecorder)` attaches a `TraceRecorder` next to the `PathObserver` (`observe()`); the default is
none and every call to it sits behind a single `if ($this->recorder !== null)`, so a trace nobody records does no work
for it. A recorder is told three things: `entered(Frame, ?string $model)` for each body entered (method, function,
model; the frame carries the call and its caller), `recursionCut(string $callee, ?CallLike)` for a call of a body
already on the stack, and `block(Node, ?int $arm, bool $entering, Frame, PathState): PathState` for each path entering
and leaving an arm of a `Branch` or the body of a `Loop` (arm null) - the only call that may change a path, which a
recorder uses to keep the arms a path is inside on the path itself. Everything else a recorder learns through the
ordinary hooks: `Debug\TraceRecording` is a `TraceHooks` domain of its own (history in `Debug\TraceHistory`, a
`DomainState` whose join keeps an event certain only when both paths have it, so "on every path" falls out of the
composer's ordinary joins), a `BudgetListener` and the `PathObserver` reading the paths reaching the dump call. Rules:
a recording is made on demand, by `Debug\TraceDump` for one `dumpTrace()` call, with its own composer; its results are
returned as the dump's text and stored nowhere (no shape or answer store); domains label calls through
`Debug\TraceLabeller` services (tag `orisai.nette.tracing.traceLabeller`), which see only the call and the method the
trace resolved it to, never a domain's state. `dumpTrace()` is in `Composer::ANALYSIS_ONLY_FUNCTIONS`, so the domains'
own traces run nothing for it.

## Follow-ups

- Domain-faithful replay: the dump runs its own neutral domain, so a vendor call reads "vendor, not read by the dump"
  and a domain's label, not what the forms trace itself did (its `boundaryCall()` models, `@form-*` tags -
  "tag-derived" - and its open reasons). Next step: let a domain run its trace of the body with the recorder attached
  (`TracedFormShapes` would build its composer for the owner as `local()` does and call `record()`; the history then
  needs to ride beside the domain's state, e.g. a `PathState` slot for the recorder instead of the domain state). Needs
  a small hook in `TracedFormShapes` (hot) and a `PathState` field (core).
- Latte would need a labeller (`LatteTraceLabeller`: `setFile()`, template assignments) and, for domain-faithful
  output, the same replay hook in `RenderContextTracer`.
- Explicit "joined here" lines: a branch join or a loop widening shows today only through the events it makes
  uncertain (`only when …`); a separate line per join point would repeat them.
- Reads of a field holding the object are not events (stores are); `value()` cannot change a path.
- A callable value's call (`$extend($form)`) reads "runs the callables the trace knows the value to be": closure bodies
  have no `entered()` (`invokeClosure()`), the events inside them are listed with `(in …{closure}())`.
- Functions: `invokeFunction()` binds no parameters, so a parameter's object is of unknown origin there.

## Rulings to record

- A dump is a debugging aid: it records on demand, stores nothing, and a file with dumps gives every other rule the
  same findings as without them (`TraceDumpNeutralityTest`); `dumpTrace()` runs nothing in any trace.
- The trace core stays the owner of the recording; domains only label (one line per call, from the call and the
  resolved method).

## Local test environment note (for the coordinator)

In a working copy whose `vendor` symlinks to the main checkout, PHP and PHPStan load `OriPhpstan\Nette\` and
`Tests\OriPhpstan\Nette\` from the main checkout (Composer's `$baseDir` resolves through the symlink), so new classes
are not found and fixture classes resolve to the main checkout's files. I ran my tests with an `auto_prepend_file`
re-pointing the PSR-4 roots (PHPStan's own reflection still maps test classes to the main checkout, so several
existing Tracing/Forms tests fail locally both with and without this branch's changes - identical failure sets).
Also: PHPStan's test container does not find the functions declared in `scanFiles` (`dumpComponent` neither), so in
tests every dump function is an unknown function.
