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
| `clone $x` | x's allocations ∪ the hooks' value (forms: a fresh untracked copy id, this branch) | `Values::of`, `ComponentTreeTraceHooks::cloned` |
| method call on the object | a read; the domain hook models the mutation | hooks |
| passing to an unread call | handed: `opaqueCall` (if `handsOver`) or escaped | `Composer` |
| return | the caller's result id; escapes where the caller is unread | `Values::assigned`, `Composer::returnedOutside` |
| property store and read back | union of the stores | `Values::field` |
| array element store and read back | lost except kept arrays (`Values::keptItem`); else the hook answers | `Values` |
| `compact`/`extract`/`$$n`/`eval` | every local's objects exposed (opened), **not rebound** | `ScopeAccess::of`, `Composer::exposedScope` |
| include/require | the locals `IncludeAnswer::getVariables()` names (null = all and `$this`) exposed, not rebound; the included file's writes are not traced into the scope | `IncludeReach`, `Composer::includeReach` |

### Forms rule side (syntactic, flow-insensitive; `SyntaxMemo` walks into closures)

| Construct | `ReadPoint::writesOf()` | `ReadPoint::changedBetween()` |
|---|---|---|
| `=`, `.=`, `??=`, `=&` | write | change |
| `$a['k'] =` | no | no |
| `$o->p =` | **write of `$o`** (and of every variable in the target) | no |
| destructuring, foreach key/value, `use (&$x)` | write | **no** |
| catch, static, global, `++`, by-ref args, compact/extract/`$$`, include | blind | blind |
| `unset(…)`, `removeComponent()` | no | change of everything |

`ReadPoint::aliasOf()` needs exactly one plain `Assign` of a never-written root, no closure between; `addedBefore()`
uses `holders()` (the last `$c = $p->addContainer('c')`) and `changedBetween()`. `VisibleAdds` has no identity: adds
are keyed on the printed receiver text over the whole function.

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
14. `clone`: the core follows the clone as the original (generic decision); the forms domain adds an untracked copy id
    (this branch), the extractor takes the original's origin.

This branch builds only on the existing notions: identities are the core's held ids and the tree's held sets
(`createdHere()` walks the tree's holders, `FormShapeProjection::rows()` reads the tree's holder of a replicator); the
one extension that belongs in the shared definition is the clone arm, made in the forms domain's hooks
(`ComponentTreeTraceHooks::cloned()`) because the core is moving — the shared definition should make a clone a new
identity in `Values::of()`.
