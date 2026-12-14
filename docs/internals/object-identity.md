# Object identity

The rule, its classes, the allowed patterns and how to test them are the core's
[object identity guide](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/object-identity.md): an object's
id is used only within one process run and only while the object is provably alive — **a** the entry keeps the object
(or a `WeakReference`) and compares it on read, **b** the map's owner holds the objects for the map's lifetime, **c**
the map lives within a call holding the objects, or is looked up only by objects alive when every entry was made. Never
**d** (nothing keeps the object alive) or **e** (the id leaves the process: a persisted cache, a stored answer, a
message, an output order). `spl_object_hash()` is not called: it is the same identity, reused the same way, as a
longer string (`AttachmentTraceHooks` names it only as a function that never detaches a component).

`Unit\Architecture\ObjectIdentityTest` lists every `spl_object_id()` call of `src/` by file and method with its class
and fails on a call not listed (or listed and gone) and on any `spl_object_hash()` call.

## Lifetimes and holders

- **A trace**: the hooks (`AttachmentTraceHooks`, `LatteTraceHooks`, `ComponentTreeTraceHooks` and its model,
  `TemplateEffects`, `StatementMentions`) are made per trace with the core's `Composer`. The nodes they key are the
  bodies' nodes `MethodSummaries` holds (nothing releases it during a trace), the nodes the composer makes and holds, and
  the core's `Frame`s, which hold their bodies.
- **The summaries' lifetime**: `AssignedValueTyper`'s `$locals`/`$declared` live for the process and are released with
  the summaries (`RenderContextTracer::release()`); `LatteTraceHooks`' site ids (`file\0<id>`) are joined per class by
  `LifecycleSiteFacts` before the release between classes.
- **One walk**: `ComponentAddExtractor` (one `extract()`, the `$ast` it is given; `$memo` holds every context it
  memoises), node visitors (`FileUses` with its `AttachmentFlow`, `ContainerUsageVisitor`, `TemplateVariableReads`, `QualifyingTypeVisitor`,
  `ImplicitBindingPruner`) over the tree they traverse.
- **A body's attribute**: `EventContextLocator`'s and `Selection::handlers()`' memos are attributes of the body's node,
  freed with it.

## The calls

| File::method | Keyed | Lifetime | Class, holder |
|---|---|---|---|
| `Component/Adds/ComponentAddExtractor::callback`, `callbackOrigins` ×2 | closure node | one `extract()` | b: `$ast` |
| `Component/Adds/ComponentAddExtractor::reference`, `sites`, `targets` | `Array_`/`List_` node | one `extract()` | b: `$ast` |
| `Component/Adds/ComponentAddExtractor::variableOrigins` | context | one call (`$following`), one `extract()` (`$variables`) | c; b: `$memo` (`memoOf()` before the store) |
| `Component/Adds/ComponentAddExtractor::evidenceOf` | context | one `extract()` | a: the entry keeps the context |
| `Component/Model/EventSenders::sites` ×6 | expressions of the class | one call | c |
| `Component/Tracing/AttachmentTraceHooks::leaf`, `ended`, `mentions` | statement | trace | b: summaries (`$includeReaches`, `$mentions`); a (`$leaves`) |
| `Component/Tracing/AttachmentTraceHooks::ended` ×3 | assignment target | one call (`$delivered`) | c |
| `Component/Tracing/StatementMentions::assignment`, `isConditional` | assignment | trace | b: summaries |
| `Component/Tree/ComponentReadTypeResolver::getType`, `LatteComponent/RendererReadTypeResolver::getType`, `LatteForms/FormMacroTypeResolver::offsetType`, `Forms/Component/ComponentAccessTypeResolver::getTypeUntracked`, `Forms/Component/FormControlGetValueTypeResolver::getTypeUntracked`, `Forms/Inference/FormAccessExpressionTypeResolver::*` ×7 | expression | one call (a guard set and unset in `finally`) | c |
| `Component/Tree/HandlerSenders::compute` ×2 | expression | one call | c |
| `Dic/DeadCode/ContainerUsageVisitor::enterNode`, `recordGhostInitializer` | closure | one traversal | b: the statements traversed |
| `Forms/Analyzer/*` ×3, `Forms/Component/ContainerModel::returnsVariable`, `Forms/Graph/*` ×3, `Forms/Index/RegistrationRecognizer::*` ×4 | nodes | one call | c |
| `Forms/Graph/FunctionNodes::visit`, `Forms/Index/RegistrationRecognizer::returnedVariableNamesOf` | nodes of a body | the `FunctionNodes` | b: the body, held by the `ClosureScope` caller for its call, by `RegistrationRecognizer` next to its last `FunctionNodes` |
| `Forms/Component/ContainerModel::nodesInMethodBody` | method | process, cleared on a file change | a: the entry keeps the method |
| `Forms/Inference/EventContextLocator::*` ×3, `Forms/Rule/Effects/Selection::handlers` ×2 | closure | the body's attribute | b: the body |
| `Forms/Rule/Effects/Selection::changes`, `handlers` ×2, `variables`, `writes` | nodes | one call | c (`variables` sorts by position after) |
| `Forms/Tracing/FieldRecord::created`, `withItems`, `withClick` | expression | the value | a |
| `Latte/Bridge/TemplateProperties/AttachmentFlow::rendered` | nodes | one walk | b: the tree `FileUses` walks |
| `Latte/Bridge/TemplateProperties/FileUses::record` ×6, `useOf` | nodes | one walk | b: the tree walked |
| `Latte/Bridge/Tracing/AssignedValueTyper::assignmentsOf`, `declaredOf` | frame's body | summaries' lifetime | a: `WeakReference`, `===` |
| `Latte/Bridge/Tracing/AssignedValueTyper::assignmentsOf` ×4 | nodes | one call | c |
| `Latte/Bridge/Tracing/AssignedValueTyper::enclosingFrame` | closure | frame key `closure:<id>` | b: the frame |
| `Latte/Bridge/Tracing/LatteTraceHooks::statement` (`$bodies`) | method | trace | a |
| `Latte/Bridge/Tracing/LatteTraceHooks::statement`, `applied`, `assigned`, `called`, `handsOver`, `opaqueCall`, `sited` | statement, assignment, call (and `Frame::getCallSite()`) | trace; site ids until the class is joined | b: summaries and the composer (its `$driven` since this audit) |
| `Latte/Bridge/Tracing/RenderContextTracer::lifecycleStatesOf` ×2, `withoutFailed` ×2 | `PathState` | one call | c |
| `Latte/Bridge/Tracing/TemplateEffects::fresh`, `value`, `isEngineValue`, `originIdentity`, `createdBy`, `locatedRenders` ×2 | call, `new` | trace | b: summaries (identities compared in process only; `locatedRenders` dedups, insertion order) |
| `Latte/Bridge/Tracing/TemplateEffects::arrayVariable` ×2, `TemplatePathResolver::inClosure` ×2 | nodes | one call | c |
| `Latte/DeadCode/TemplateVariableReads::*` ×2, `Latte/Declarations/QualifyingTypeVisitor::enterNode` ×3 | nodes | one traversal | b: the tree traversed |
| `Latte/Postprocess/Eliminator/IteratorEliminator::readsIteratorTemp` ×2, `Latte/Version/Latte2/Latte2EngineReader::macroSets` | nodes, macros | one call | c (dedup, first seen) |
| `Latte/Postprocess/ImplicitBindingPruner::collect` ×4, `readNames` ×4 | nodes | one call | c ×6; a ×2 (`$candidates` keeps the node) |
| `Latte/Postprocess/ImplicitBindingPruner::leaveNode` ×2, `expression` | nodes | one prune | b: the tree pruned |
| `NetteTracing/ComponentTree/ComponentTreeModel::definitions`, `writes`, `writesItems`, `referencesItems` | function-like | the hooks' | a |
| `NetteTracing/ComponentTree/ComponentTreeModel::stores` ×2 | statement | trace | a |
| `NetteTracing/ComponentTree/ComponentTreeTraceHooks::construction` | call | trace | b: summaries / the composer |
| `NetteTracing/SignalWiring::of` ×2 | method | one call | c |

Counts: 128 calls; a 15, b 50, c 63; no d, no e. No id orders output: a map keyed by ids is iterated in insertion
order, `LifecycleSiteFacts` sorts sites by file, line and kind, `Selection::variables()` by position.

## Fixed with this audit (2026-12-11)

- `Instances::happens()`, `elsewhere()` (d): memos by a fact's id for the run, while the facts are decoded afresh where
  they are asked about and freed after; a fact decoded later took a freed one's id and its answer — whether its method
  runs, which objects it acts on — a missed or a spurious reason of a component add's judgement. Both are computed from
  the fact (the calls they ask stay memoised by name) (`InstancesIdentityTest`).
- `ComponentAddExtractor::evidenceOf()` (d): the evidence of a context the walk never memoised (a `func_get_args()` body
  without parameters) was kept by its id after the context was freed; a later body's context taking the id got it, and
  the add facts carrying it are persisted in the component add index. The entry keeps the context.
- `AssignedValueTyper::$locals`, `$declared` (d): kept until the summaries' release, keyed by the frame's key and its
  body's id; a body freed before the release — a frame the driver or the composer makes (`new ClassMethod('entry')`) —
  gave its locals to a body taking its id under the same key. The entry keeps a `WeakReference` to the body
  (`AssignedValueTyperIdentityTest`).
- `LatteTraceHooks` `$memo`, `$handsOver`, `$opaque` and `ComponentTreeTraceHooks::construction()`, through the core: a
  call or a body the composer made for the driver (`invoke()`, `invokeWith()`, `fireEvent()`) was freed when the call
  returned and named by its id for the rest of the trace (`Frame::getCallSite()`, the opaque call); the composer now
  keeps them. `ComponentTreeTraceHooks`' made classes, kept in the process's `DeclarationMemo` under the body's id
  (`DeclaredClasses::frameKey()`), are now taken only while both the call and the body are the nodes they were made for
  (`DeclaredClasses::rememberedName()`).

## Nodes of PHPStan's syntax tree (`UnattachedParentAccessRule`)

The rule hands closures and functions of the analysed file's syntax tree to `AttachmentTracer::trace()`. The tracer's
own memos (`$traces`, `$judged`, `$constructions`) are keyed by class, file and position, not by identity; the hooks,
the composer and `StatementMentions` live for the trace; `VariableEffects` and the `Selection` memos are attributes of
the nodes. The process-long maps on the path are `MethodSummaries`' `$summaries`, `$summarised` and `$collected`, which
keep the nodes (core commit 52c745d): when PHPStan drops the file and parses it again, the new nodes are other objects
with other ids, so nothing is answered for them from the old ones. The cost is memory: the summaries are released only
in the coordinator (the pre-analysis build), so a worker keeps every body of PHPStan's trees it traced for its life;
the summary's program already referenced most of the body's statements before 52c745d, so what is added is mostly the
function-like node itself.
