# Object identity

The rule, its classes, the allowed patterns and how to test them are the core's
[object identity guide](https://github.com/orisai/phpstan-trace/blob/v1.x/docs/internals/object-identity.md): an object's
id is used only within one process run and only while the object is provably alive — **a** the entry keeps the object
(or a `WeakReference`) and compares it on read, **b** the map's owner holds the objects for the map's lifetime, **c**
the map lives within a call holding the objects, or is looked up only by objects alive when every entry was made. Never
**d** (nothing keeps the object alive: a freed object's id is taken by the next one, which then gets its answer) or
**e** (the id leaves the process: a persisted cache, a stored answer, a message, an output order).
`spl_object_hash()` is not called: it is the same identity, reused the same way, as a longer string.

`Unit\Architecture\ObjectIdentityTest` lists every `spl_object_id()` call of `src/` by file and method with its class
and fails on a call not listed (or listed and gone) and on any `spl_object_hash()` call. A new call is classified in the
table below and in the test.

## Lifetimes and holders

- **A trace**: the hooks (`AttachmentTraceHooks`, `LatteTraceHooks`, `ComponentTreeTraceHooks` and its model,
  `TemplateEffects`, `StatementMentions`) are made per trace with the core's `Composer`. The nodes they key are the
  bodies' nodes `MethodSummaries` holds (nothing releases it during a trace), the nodes the composer makes and holds
  (the calls and bodies it makes for the driver in `invoke()`, `invokeWith()`, `fireEvent()` included, so
  `Frame::getCallSite()` and an opaque call name a live node for the whole trace), and the core's `Frame`s.
- **The summaries' lifetime**: `AssignedValueTyper`'s `$locals`/`$declared` live for the process and are released with
  the summaries (`RenderContextTracer::release()`); each entry keeps a `WeakReference` to its body, as a body the driver
  or the composer makes may be freed before the release (`AssignedValueTyperIdentityTest`). `LatteTraceHooks`' site ids
  (`file\0<id>`) are joined per class by `LifecycleSiteFacts` before the release between classes.
- **One walk**: `ComponentAddExtractor` (one `extract()`, the `$ast` it is given; `$memo` holds every context it
  memoises), node visitors (`FileUses` with its `AttachmentFlow`, `ContainerUsageVisitor`, `TemplateVariableReads`,
  `QualifyingTypeVisitor`, `ImplicitBindingPruner`, `FormCheckMarker`) over the tree they traverse.
- **A body's attribute**: `EventContextLocator`'s and `Selection::handlers()`' memos, `WrittenLocals` (the variables a
  body writes) and `FormsTraceHooks::propertiesRead()` (the properties a statement reads) are attributes of the node,
  freed with it.
- **Facts decoded where they are asked about** are freed after: a memo over them is keyed by what the fact says, never
  by its id (`Instances::happens()`, `elsewhere()`, `InstancesIdentityTest`).
- **Names the core's declaration memo keeps** under a body's id (`DeclaredClasses::frameKey()`) are taken only while the
  call and the body are the nodes they were made for (`DeclaredClasses::rememberedName()`).
- **PHPStan's syntax tree** (`UnattachedParentAccessRule` hands its closures and functions to `AttachmentTracer::trace()`):
  the tracer's memos (`$traces`, `$judged`, `$constructions`) are keyed by class, file and position; the process-long
  maps on the path are `MethodSummaries`' (`$summaries`, `$summarised`, `$collected`), which keep the nodes, so a file
  PHPStan parses again gets new ids and no old answer. The cost is memory: a worker keeps every body of PHPStan's trees
  it traced for its life (the summaries are released only in the main process's pre-analysis build).

## The calls

| File::method | Keyed | Lifetime | Class, holder |
| --- | --- | --- | --- |
| `Component/Access/Position::describe` | call of a getter | one comparison of the positions holding it | c |
| `Component/Adds/ComponentAddExtractor::callback`, `callbackOrigins` ×2 | closure node | one `extract()` | b: `$ast` |
| `Component/Adds/ComponentAddExtractor::reference`, `sites`, `targets` | `Array_`/`List_` node | one `extract()` | b: `$ast` |
| `Component/Adds/ComponentAddExtractor::variableOrigins` ×2 | context | one call (`$following`), one `extract()` (`$variables`) | c; b: `$memo` (`memoOf()` before the store) |
| `Component/Adds/ComponentAddExtractor::heldBy` | context | one `extract()` (`$held`, `$holding`, `$holdingItself`) | b: `$memo` (`memoOf()` before the store) |
| `Component/Adds/ComponentAddExtractor::evidenceOf` | context | one `extract()` | a: the entry keeps the context |
| `Component/Model/EventSenders::sites` ×6 | expressions of the class | one call | c |
| `Component/Tracing/AttachmentTraceHooks::leaf` | statement | trace | a (`$leaves`) |
| `Component/Tracing/AttachmentTraceHooks::ended`, `mentions` | statement | trace | b: summaries (`$includeReaches`, `$mentions`) |
| `Component/Tracing/AttachmentTraceHooks::listening` ×3, `detachOf`, `value` | detaching call, the expressions standing for its detach | trace | b: `$detaches` holds the call and the expressions |
| `Component/Tracing/AttachmentTraceHooks::ended` ×3 | assignment target | one call (`$delivered`) | c |
| `Component/Tracing/StatementMentions::assignment`, `isConditional` | assignment | trace | b: summaries |
| `Support/ResolvingExpressions::key`, `LatteComponent/RendererReadTypeResolver::getType`, `LatteForms/FormMacroTypeResolver::offsetType` | expression | one call (a guard set and unset in `finally`) | c |
| `Component/Tree/HandlerSenders::compute` ×2 | expression | one call | c |
| `Dic/DeadCode/ContainerUsageVisitor::enterNode`, `recordGhostInitializer` | closure | one traversal | b: the statements traversed |
| `Forms/Component/ContainerModel::returnsVariable`; `Forms/Graph/ContainerRegistrationDetector::branchInnerNodeIds`, `registrations` ×2; `Forms/Graph/PropertyFormAccess::onlyReadsProperty` ×4; `Forms/Index/RegistrationRecognizer::eventReceiverRoot` | nodes | one call | c |
| `Forms/Graph/FunctionNodes::visit`, `Forms/Index/RegistrationRecognizer::componentGetters`, `returnedVariableNamesOf` | nodes of a body | the `FunctionNodes` | b: the body, held by the `ClosureScope` caller for its call, by `RegistrationRecognizer` next to its last `FunctionNodes` |
| `Forms/Component/ContainerModel::nodesInMethodBody` | method | process, cleared on a file change | a: the entry keeps the method |
| `Forms/Inference/EventContextLocator::*` ×3, `Forms/Rule/Effects/Selection::handlers` ×2 | closure | the body's attribute | b: the body |
| `Forms/Rule/Effects/Selection::changes`, `handlers` ×2, `removedNames` ×2, `variables`, `writes` | nodes | one call | c (`variables` sorts by position after) |
| `Forms/Tracing/FieldRecord::itemsKey`, `withClick` | expression | the value | a |
| `Latte/Bridge/TemplateProperties/AttachmentFlow::rendered` | nodes | one walk | b: the tree `FileUses` walks |
| `Latte/Bridge/TemplateProperties/FileUses::record` ×6, `useOf` | nodes | one walk | b: the tree walked |
| `Latte/Bridge/Tracing/AssignedValueTyper::assignmentsOf`, `declaredOf` | frame's body | summaries' lifetime | a: `WeakReference`, `===` |
| `Latte/Bridge/Tracing/AssignedValueTyper::assignmentsOf` ×4 | nodes | one call | c |
| `Latte/Bridge/Tracing/AssignedValueTyper::enclosingFrame` | closure | frame key `closure:<id>` | b: the frame |
| `Latte/Bridge/Tracing/LatteTraceHooks::statement` (`$bodies`) | method | trace | a |
| `Latte/Bridge/Tracing/LatteTraceHooks::statement`, `applied`, `assigned`, `called`, `handsOver`, `opaqueCall`, `sited` | statement, assignment, call (and `Frame::getCallSite()`) | trace; site ids until the class is joined | b: summaries and the composer |
| `Latte/Bridge/Tracing/RenderContextTracer::lifecycleStatesOf` ×2, `withoutFailed` ×2 | `PathState` | one call | c |
| `Latte/Bridge/Tracing/TemplateEffects::fresh`, `value`, `isEngineValue`, `originIdentity`, `createdBy`, `locatedRenders` ×2, `recordBindings` | call, `new` | trace | b: summaries (`locatedRenders` and `recordBindings` dedup in insertion order) |
| `Latte/Bridge/Tracing/TemplateEffects::namedCalls` ×2 | expression | trace | a |
| `Latte/Bridge/Tracing/TemplateEffects::arrayVariable` ×2, `TemplatePathResolver::inClosure` ×2 | nodes | one call | c |
| `Latte/DeadCode/TemplateVariableReads::enterNode`, `write`, `Latte/Declarations/QualifyingTypeVisitor::enterNode` ×3 | nodes | one traversal | b: the tree traversed |
| `Latte/Postprocess/Eliminator/IteratorEliminator::readsIteratorTemp` ×2, `Latte/Version/Latte2/Latte2EngineReader::macroSets` | nodes, macros | one call | c (dedup, first seen) |
| `Latte/Postprocess/FormCheckMarker::enterNode`, `leaveNode`, `under`, `check` | nodes | one traversal | b: the tree marked |
| `Latte/Postprocess/ImplicitBindingPruner::collect` ×4, `readNames` ×4 | nodes | one call | c ×6; a ×2 (`$candidates` keeps the node) |
| `Latte/Postprocess/ImplicitBindingPruner::leaveNode` ×2, `expression`, `chain` ×2 | nodes | one prune | b: the tree pruned |
| `Latte/Throws/RenderCalls::read` ×2 | call nodes | one call | c: the method read |
| `NetteTracing/ComponentTree/ComponentAdds::add` | call | the hooks', trace | a: the entry keeps the call |
| `NetteTracing/ComponentTree/ComponentTreeModel::definitions`, `writesItems`, `referencesItems`, `stores` ×2 | function-like, statement | the hooks', trace | a |
| `NetteTracing/ComponentTree/ComponentTreeTraceHooks::construction` | call | trace | b: summaries, the composer |
| `NetteTracing/SignalWiring::of` ×2 | method | one call | c |

Counts: 137 calls; a 18, b 52, c 67; no d, no e. No id orders output: a map keyed by ids is iterated in insertion
order, `LifecycleSiteFacts` sorts sites by file, line and kind, `Selection::variables()` by position.
