Maintainer documentation; the user-facing guide is ../README.md.

# Variable effects inventory (phpstan-nette, 2026-11-29)

Input for a design study of one shared definition of variable writes, reads and aliases in orisai/phpstan-trace;
phpstan-spaghetti keeps its own inventory. Moved verbatim from the local-shapes branch notes (wip/local-shapes,
3f0d22c4); class names are those of that branch (the core is `OriPhpstan\Trace` since).

## Variable writes, reads and aliases as this library defines them today

(Coordinator request: one shared definition in the tracing core. Inventory, read from the code on this branch.)

### Tracing core (flow-sensitive, per path; `PathState::withLocal`, `Ir/Leaf::getAssignments`)

| Construct | Treatment | Decided in |
|---|---|---|
| `$a = e` | write: rebound to e's ids (UNKNOWN when e may be an object) | `Values::assignment`, `Values::stored` |
| `.=`, `+=` | write: rebound to no object | `Values::assignment` |
| `??=` | write: old ∪ new | `Values::of` (Coalesce) |
| `$a['k'] = …` | ignored, except a kept array local (`ArrayLocals`, literal keys only) | `Values`, `ArrayLocals::allowed` |
| `$o->p = …` | modification of the held object: field union (never replaces) | `Values` (property store), `PathState::withField` |
| `[$a, $b] = …` | write by key from a literal/kept array, else cleared | `Values`, `ArrayLocals::targets` |
| foreach value | write per iteration (iterated property elements / hook's `iterated()` / UNKNOWN), small literal loops unrolled | `Composer::iterating`, `Composer::unrolled`, `SummaryBuilder` |
| foreach by reference | write: UNKNOWN, no reference link | `SummaryBuilder` |
| `catch (E $a)` | **blind**: keeps the ids from before the try | (`SummaryBuilder` never reads the catch var) |
| `static`, `global` | cleared and untracked; later writes escape | `Values::assigned`, `Values::untracked` |
| `$a = &$b` | alias: reference group, a write to one is unioned into the others; a reference to a property/element is untracked | `Values::referenced`, `Values::toLocal` |
| `++`/`--` | ignored | `Leaf::collect` |
| `unset($a)` | cleared, leaves its reference group | `Values::cleared` |
| by-ref argument, entered first-party body | write: the callee parameter's final ids | `Composer::referencedArguments`, `Composer::leaving` |
| by-ref argument, native/unread callee | handed (opened), **not rebound**; `@param-out` never read | `Composer::nativeHanded`, `Composer::opaque` |
| `use ($x)` | copy of the outer ids when the closure runs (an all-assigns approximation where the frame is gone) | `Composer::captured`, `Composer::environment` |
| `use (&$x)` | in, and written back from the closure's final value | `Composer::capturedBack` |
| arrow function | copy of every outer non-parameter local | `Composer::captured` |
| `clone $x` | an allocation of its own per original (the core since orisai/phpstan-trace 0a37355; before: x's allocations ∪ the forms domain's untracked copy id) | `Values::of`, `Values::cloneOf` |
| method call on the object | a read; the domain hook models the mutation | hooks |
| passing to an unread call | handed: `opaqueCall` (if `handsOver`) or escaped | `Composer` |
| return | the caller's result id; escapes where the caller is unread | `Values::assigned`, `Composer::returnedOutside` |
| property store and read back | union of the stores | `Values::field` |
| array element store and read back | lost except kept arrays (`Values::keptItem`); else the hook answers | `Values` |
| `compact`/`extract`/`$$n`/`eval` | every local's objects exposed (opened), **not rebound** | `ScopeAccess::of`, `Composer::exposedScope` |
| include/require | the locals `IncludeAnswer::getVariables()` names (null = all and `$this`) exposed, not rebound; the included file's writes are not traced into the scope | `IncludeReach`, `Composer::includeReach` |

### Forms rule side: a consumer of the core's facts (since 2026-11-30)

`ReadPoint`, `EventContextLocator` and `VisibleAdds::innermostClosure()` walk no syntax of their own: they ask
`Forms\Rule\Effects\Selection` over the tracing core's `VariableEffects` of the body (`Effects\Bodies`: a
function-like's, or statements no function-like holds as a `{main}` function kept on the list's first node).
`SyntaxMemo` is deleted. What each question asks now:

| Question | Facts | Domain kept here |
|---|---|---|
| writes of a variable (`aliasOf()`, `holders()`, `seenThrough()`, the callee's parameter) | write effects at assignments, destructurings, `foreach`, `use (&$x)`; a property or offset target writes no variable | — |
| changed between an add and the read | assignments, `unset($v)` and the other writes (`foreach`, list, `catch`, `++`, include, `extract()`, `=&`) between, of the body holding the read or of a closure enclosing it; a variable bound by reference anywhere in the body is always changed | `unset()` of an offset or property, `removeComponent()`: a removal, every name |
| the closure between and the call it is handed to | `declarations()`, `calls()` (method calls) | — |
| statements holding a `return` (callee adds) | `flow()->stoppingPoints()` of the body and its function-likes | — |
| event handlers, rule callbacks | closures of every body, the assignment whose value one is (its effect's point), method calls taking one first | `on*` property, `addRule`/`addFilter`/`addCondition` |

What is still read off the syntax: an add's or removal's own syntax (`addText('x')`, `$form['x'] = …`). The statements
holding a read are the core's since 2026-12-04 (below).

### Steps 2 and 3 for the rule side (2026-11-30)

**Stage 1, byte-identical.** The old answers were reproduced as named selections first, quirks included (a property
target as a write of every variable it names, by-reference arguments ignored, `unset()` of anything changing every
variable, a write in a closure body as an outer change; a closure in a written place counted its parameters), and a
differential test ran the old walks (kept in `tests/` for it) beside them over every PHP file of the tests, `src` and
the installed vendor directory, comparing the read point's location of every read (the enclosing lists, the scope, the
closures and the calls they are handed to, the class), `addedBefore()`, `readBefore()`, `aliasOf()`, the event
locator's five answers, the innermost closure, and per body the write sets of every name, the changes, the removals
and the returns: PHP 8.4, 6,149 files (9 unparsed), 44,468 bodies, 170,375 reads, 976,019 decisions; PHP 7.4
(`vendor-php74`), 5,933 files, 42,816 bodies, 163,437 reads, 938,800 decisions; **0 differences** (commit 8e674501;
the test and the old walks were deleted with Stage 3). Node visits of `ReadPointCostTest`'s builder (reads of every
control and a handler reading every fourth): 100 controls 6,345 → 1,463 (the core's effects pass plus the statement
lists scanned), 200 controls 12,670 → 2,913. The profiling application (`generate.php … 30 50 15 30 300`): first and
cold run output md5 `9b77d799673633b3032cbd5408ac7059`, prime and warm `07a2842759bc083de9ac91f2052c26a7`, before and
after.

**Stage 2, the corrections** (each its own commit; design-rulings.md, "Coordinator's defaults of 2026-11-30"):

| Class | Fixture failing before | Answers changed (the tests' corpus) | Moved expectations |
|---|---|---|---|
| (a) bound by reference | `ReadPointEffects::createComponentByReference()`: `use (&$form)` replacing the form, called between add and read | 5 `addedBefore()` | `'a' does not exist` (34) appears: corrected (the add was on the replaced form) |
| (b) ignored writes | `createComponentIgnoredWrites()`: `[$form] = [new Form()]` | 4 more | `'list' does not exist` (54): corrected; the `foreach` read moves to "not proven" with no finding (the trace's shape decides) |
| (d) closure bodies | `Type/ReadPointEffects::closureBody()`: `$form = null` in a handler body | 3 more | the read is `TextInput`, was `IComponent`: more precise |
| (e) property stores | `ReadPointEffects::succeeded()`: `$form->action = …` before an alias guarded by `isset()` | 4 `aliasOf()` | `'submit' may not exist` (130) disappears: more precise |
| (f) `unset($other)` | `Type/ReadPointEffects::unsetOther()` | 2 more | `TextInput`, was `IComponent`: more precise |

The profiling application's output is unchanged after every class (md5 above): its generated code has none of these
constructs between an add and a read. No answer is stored (FORMAT_VERSION unchanged).

**Remaining.** (c) by-reference arguments: done 2026-12-05 ("By-reference arguments" below); before, still ignored (a call between an add and the read never changes the
receiver's variable), since the syntax tier makes every variable argument a possible write (1,271 differences in the
core's validation, 1,000 of them by-value at the scope tier) and the read point has no scope tier yet: the rule would
have to feed `ScopeFeed::feed()` every call of the body before the read, which needs node types the rule does not visit
today (an always-rerun path) and makes an answer depend on what was fed when it is asked. The switch of
`changedBetween()` from positions to `ControlFlow::changedBetween()` (a write after the read in a loop reaching it on
the next iteration) waits for it. Beyond the rule side: `VisibleAdds::addsIn()`/`root()` still find adds by walking the
syntax (domain code over syntax the core's `calls()` could give), and the trace's own locals in the core's
`Composer`/`Values` and the component tree's identities (`ComponentAddExtractor`, `TracedFormShapes::reads()`) are later
steps of the migration.

**Requests to the core.**

1. The statements enclosing a node: the statement list and index of each statement on the way from the body to the
   node (`foreach ($xs as $x) { if ($c) { $form['a']; } }` → body index 0, foreach list index 0, if list index 0), and
   whether a statement is an earlier sibling of one of them. Done: `Facts\Structure` (below).
2. Closures in constant expressions (PHP 8.5: `public $h = static function () {};`, a parameter default): not a
   declaration of any body, so neither the old walk's answer nor the facts' match for a read inside one. Done: a
   declaration with `Declaration::getConstantExpression()` (below).

### The statements holding a node (2026-12-04)

`ReadPoint::point()` asks `VariableEffects::structure()` instead of searching statement lists by position
(`spanning()`, `positions()`, `innerList()` and the position memo on a list's first statement are deleted): from the
statements handed to it (a file's, or a closure's alone, as `VisibleAdds` asks) it enters the body whose structure
`knows()` the read, else the closure around it (`closureAround()`; the call it is handed to is `Selection::callTaking()`),
else the function, method or property hook declared there whose span holds it; the statements before the read are
those before each position of `chainOf()` (the read in its body, then each closure in the body around it), and the
structural `ranBefore()` is `isEarlierSibling()` in the body that knows the write. Results: the rule tests and every
expectation are unchanged; two cases the position search got wrong change, both pinned by
`Fixtures/Type/ReadPointDeclarations.php`:

- a read in a method of an anonymous class was taken as a read at the statement creating the class (the search looked
  through such a method for a closure and, finding none, stopped at the outer statement), so an add before that
  statement on a same-named variable of the outer function proved it: `$form->addText('c'); $reader = new class { …
  read(Form $form) { $form['c']; } }` typed `TextInput`, now `IComponent`. The method is a body of its own;
- a closure of a constant expression (a property default, a parameter default, a class constant, an attribute) starts
  a chain of its own, as nothing of a body ran before it in a known order. Asked with the file's statements, the
  search found no point for a read in a parameter default's closure (no statement spans a parameter), so
  `readBefore()` there was false; now the closure's own statements before the read count. (`addedBefore()` asked with
  the file's statements stays false in such a closure, as its parameter is no capture; `VisibleAdds` asks again with
  the closure's statements.) `VisibleAdds` takes a property default's closure as the read's root (it took the file's
  top level without the class and found no closure), so `$form->addSelect('a'); $form['a']` there is `SelectBox`, was
  `IComponent`. `ReadPointDeclarationsTest` pins the event locator's and the read point's answers inside both.

`ReadPointCostTest`'s builder (node visits of the core's effects pass; the statements the position search scanned are
no longer counted, as there is no search): 100 controls 1,463 → 1,331, 200 controls 2,913 → 2,656.

### Component-tree identities

- `ComponentTreeTraceHooks::leaf()`/`stores()`: an assignment into a non-variable target or of an array literal opens
  the held containers (except a tracked container's offset, a kept `$this->prop`, holder objects, kept arrays);
  `escaped`/`exposed`/`opaqueCall` → `ComponentTreeModel::opened`; `handsOver` true when the values reach `@this`, an
  allocation or a child. `ComponentTreeState`: `withPresent` replaces a child's held set, `withMaybePresent`/`joinedWith`
  unite.
- `Component/Adds/Instances` tokens from `ComponentAddExtractor` origins (flow-insensitive union over all writes,
  `computeVariableOrigins`): `=`/`??=` → origin of the right side; `=&`, static, global, destructuring → unknown;
  foreach → `iter(expr)`; catch → `type`; `use ($x)` → the outer origins; `use (&$x)` → unknown; clone → the original;
  `.=`, `++`, foreach key, unset → ignored; extract/`$$`/include/eval/by-ref arguments (it reads
  `isPassedByReference`) → "elsewhere" (unknown).

### LocalAnswer / TracedFormShapes

`TracedFormShapes::reads()`: every `Variable` occurrence but `$this` and the parameters (a reassigned parameter is never
answered); inside a closure only a captured one, answered with the form where the body is left; the target of a
statement-level `=`/`=&` or an `offsetSet()` receiver is answered with the left form too (`writtenAt()`); any other
occurrence with the core's ids at the reached statement (`BodyPositions::at()`). The answer is the projection of those
ids (this branch: plus rows / control), taken where `createdHere()` holds.

### Where they disagree or are blind

1. `catch`: the core keeps the old ids, `ComponentAddExtractor` takes a typed write, `ReadPoint` is blind.
2. Destructuring, foreach, `use (&$x)` between an add and a read: writes for `writesOf()`, no change for
   `changedBetween()` — `$form->addText('x'); foreach ($others as $form) {} $form['x'];` still proves the add.
3. `$o->p = 1`: `ReadPoint` takes it as a write of `$o` (defeats `aliasOf()`/`holders()`); core and extractor take it as
   an object change.
4. By-ref arguments to native/unread callees: core does not rebind, the extractor makes the variable unknown,
   `ReadPoint` is blind.
5. `extract`/`$$`/include: the core only opens the objects (a local overwritten by `extract(['form' => $other])` keeps
   its ids), the extractor makes it unknown, `ReadPoint` is blind; no mechanism traces the included file's writes.
6. `.=`/`+=`: the core rebinds to nothing, `ReadPoint` counts a change, the extractor ignores it.
7. `static`/`global`: core untracks, extractor unknown, `ReadPoint` blind.
8. Closure by value: the core takes the value where the closure runs, the extractor all outer origins, `LocalAnswer`
   the form where the body is left — three different positions.
9. Parameters: never answered by `TracedFormShapes::reads()` even when reassigned to a `new Form()`.
10. Array element store: the core drops it, the tree hook opens the container, `VisibleAdds` still collects
    `$a['x'] = new C()` textually.
11. `++`/`--`: ignored everywhere except `SummaryBuilder::writesAny` (blocks unrolling).
12. `$a = &$this->p`: core untracks and escapes, extractor marks the variable unknown, `ReadPoint` a plain write.
13. Field stores never replace (`PathState::withField` unites): `$o->f = $a; $o->f = $b; $o->f` is {a, b}.
14. `clone`: the core followed the clone as the original, the forms domain adding an untracked copy id; since
    orisai/phpstan-trace 0a37355 the core makes it an allocation of its own and the forms hook is gone. The extractor
    takes the original's origin.

This branch builds only on the existing notions: identities are the core's held ids and the tree's held sets
(`createdHere()` walks the tree's holders, `FormShapeProjection::rows()` reads the tree's holder of a replicator); the
one extension that belongs in the shared definition is the clone arm, made in the forms domain's hooks
(`ComponentTreeTraceHooks::cloned()`) because the core is moving — the shared definition should make a clone a new
identity in `Values::of()`.

## The template value typer on the core's scope pass (2026-12-05)

`Latte\Bridge\Tracing\ScopeValueTyper` (the core's `Compose\ExpressionTypes` for every trace: Latte's template values,
the forms trace's receivers and constant strings) types an expression with PHPStan's scope at it, from one PHPStan walk
of the PHP body holding it. The ASTs are PHP files the trace reads (first-party bodies, vendor bodies a trace enters),
parsed by `orisai.trace.sharedRichParser` (the analysed files' own AST); compiled Latte templates are never typed here
(PHPStan analyses them itself). A trait method is walked per using class; the closures and arrow functions a body
declares are walked with it. What it answers, and where the answer comes from since this round:

| Question | Today (before) | Core fact / gap |
|---|---|---|
| the scope at each node of a method or function, entered for its declaring class (a trait's for the using class, under the using class's alias) | its own walk: `NodeScopeResolver::processStmtNodesInternal()`, `enterNamespace()`/`enterClass()`/`enterTrait()`, `toWalkScope()`, an `ExpressionResultStorage`, suspended node gatherers, `asUsed()` | **moved**: `Facts\ScopeWalks::ofBody()` (`NodeScopeWalk`), run through `ScopePass::stage()` with the typer's observer |
| the scope at each node of a script (no method or function holds the expression) | `processFileNodes()` | **moved**: `ScopeWalks::ofFile()`, walked directly (observer only; the top level's facts are not fed: a gap below) |
| the files the types depend on | `DependencyResolver::resolveFileDependencies()`, file and used-trait dependencies | **moved**: the walk returns them (`ScopeWalk::walk()`, `ScopeStage::dependencies()`), sorted, the body's own file left out; the typer adds its own file and hashes each |
| the values extensions declare (`DependencyTracker`) | `ValueDependencyCollector` frame saved/restored around the walk, `noteClassDependency()` of the resolved classes | domain, around the core's walk (the core checklist's item 4): `NodeScopeWalk::dependedOnClasses()` hands the classes |
| which body holds the expression | `locate()`: the innermost method of a class-like by span, else a function, else the script (`NodeFinder`) | **gap**: no core query "the function-like declared in a file that holds a position"; the core knows a body's declarations (`declarations()`) but has no facts of a file it was not asked about |
| the class context | the declaring class (`namespacedName`), the trace frame's class for a trait | domain (the frame) |
| which expressions are kept | `wanted()`: assigned values (`=`, `op=`, `=&`), array item values, argument values, the variable a method is called on (not `$this`) | partly the core's (assigned values are the WRITE/UPDATE/BIND effects' `getValue()`, arguments `calls()`), **gap** for array items and method receivers; kept as a selection (`NodeFinder`), unchanged |
| the type at an expression | `Scope::getType()` in the walk's callback, unioned per expression, described (`describe()`) | domain: the observer of the core's walk (`ScopePass::stage(…, $observe)`); the scope tier keeps no expression types (per context, described and persisted here) |
| the store key's rest of the file | `context()`: the file without the bodies of its other methods and functions (`NodeFinder`) | **gap** (as "which body"), kept |
| a pass cut by an open question | `OpenQuestions` frame `pass\0<memo key>`, `computing('scope pass')`, provisional variants per generation | domain, and what the walk fed is staged (`ScopeStage`) and kept only when the pass is storable (`keep()`), so a provisional walk feeds no body's scope tier |
| the scope tier of the body (by-reference arguments, never-returning calls, decided conditions and loops, clones) | none | **new**: fed by the same walk, completed in the context (`''`, or the using class of a trait method), closures included |

Memo and store keys (unchanged): `$bodies[file \0 kind \0 topStart \0 scopeClass \0 usingClass]`, `$contextual` (the
provisional variants: generation, consulted questions, cut, taint), `$parsed[description]`; on disk
`LatteAnalysisCache::readContentAddressed(sha1([FORMAT_VERSION, salt, file, kind, scopeClass, usingClass, bodyText]),
'scope-values|' . file)` holding the context hash, the files with hashes, the values and the consulted questions.
`FORMAT_VERSION` stays 5, `codeVersion()` and the salt are unchanged: every stored entry is still valid.

Cost counters: `OpenQuestions::computing('scope pass')` per pass computed (`WarmRunCostSpawnTest` pins none on a warm
run), the core's `ScopePass::passes()` and `fed()` per walk feeding a body.

**Cost, counted** (`tools/profiling/generate.php … 30 50 15 30 300`, one process): v1.x 0 core passes (the typer's 60
walks uncounted), this branch 60 passes feeding 5024 nodes, identical findings (8632 lines), wall 43.8 s and 44.0 s; a
warm run walks nothing on either side.

### By-reference arguments (2026-12-05)

`ReadPoint::addedBefore()` takes the completer of the body's scope tier (`FormReadJudge` passes
`Effects\ScopedBodies::complete()`, so the rule and the type of a read decide alike; `VisibleAdds` passes none and
does not ask). Between the add and the read, `Selection::byReferenceWrites()` lists the variables passed by reference
(`VariableEffect::MAY_WRITE` with reason `byReference`, or the scope tier's WRITE): asked at the syntax tier first
(every variable argument), and only when one of the receiver's names is among them the body's scope tier is completed
by the tracing core's whole-body pass (`ScopeWalks::ofBody()` through `ScopePass::stage()`, once per body and process,
under the open question `read point scope\0<file>\0<position>`; a read typed inside that pass asks again and is cut,
answering at the syntax tier, and the pass is kept only when nothing but itself was cut). No `computing()` kind is
counted: the pass is no stored answer.

| Fixture (`Fixtures/Rule/ReadPointEffects.php`) | Syntax tier | Scope tier | Finding |
|---|---|---|---|
| `replacedForm($form)` (`?Form &$form`, `@param-out Form`) between `addText('c')` and `$form['c']` | changed | changed (WRITE CERTAIN) | `'c' does not exist` (79): **corrected**, the read is on the new form |
| `filledByReference($form)` (`Form &$form`, no out type) | changed | changed (may-write) | none: not proven, the trace's shape holds `fill` |
| `filledByValue($form)`, `$this->keep($form)`, `preg_match('~x~', 'x', $matches)` | changed | not changed | none: proven as before |

`ReadPointByReferenceTest` asks the three reads without the completer (proven, the old answer), with a completer that
never completes (the syntax tier: none proven) and with `ScopedBodies` (only `value` proven), three passes for the
three methods and none on the second ask. The forms suites (`tests/Unit/Forms`, 680 tests) move no other expectation.
