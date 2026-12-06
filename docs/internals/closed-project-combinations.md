# Closed project: the four combinations of project type and test doubles (2026-12-06)

The owner's rulings: in a `closed` project "no scanned subclass of X (overriding m)" is equivalent to `final`; the
optimistic sites become conservative for open projects and for extended classes. Undecided: whether test doubles count.
This page measures the four combinations of PHPStan's `projectType` (`closed`, `open`) and the tracing core's
`orisai.trace.countTestDoubles` (`true`, `false`) on a fixture project and on the benchmark. The index and
the decision are the core's: orisai/phpstan-trace `docs/internals/class-hierarchy.md`.

## (a) The fixture project

`tests/Unit/ClosedProject/`: `App/` is the production code, `Tests/` the test code (`orisai.trace.testPaths`). Every
`App` control is a non-final `Control` whose `build()` creates a form and an input, calls the protected helper
`$this->prepare($form, $input)` (empty: it attaches nothing) and then `$input->getForm()`. What differs is who extends
it:

| Class | Extended by | Kind of extension |
|---|---|---|
| `HelperControl` | nothing | — |
| `OverriddenControl` | `App\OverridingControl` (final, `prepare()` attaches) | production subclass |
| `MockedControl` | `createPartialMock(MockedControl::class, ['prepare'])`, `createMock()`, `getMockBuilder()->disableOriginalConstructor()` in `Tests\ClosedProjectRuntimeTest` | generated doubles only |
| `FakedControl` | `Tests\FakeFakedControl` (final, `prepare()` attaches) | hand-written double only |
| `BothControl` | `Tests\FakeBothControl` (final, `prepare()` attaches) and `createPartialMock(BothControl::class, ['prepare'])` | both kinds |

Findings at `$input->getForm()` (line 18 of each), `orisai.nette.component.unattachedParentAccess` ("always throws",
certain) or `possiblyUnattachedParentAccess` ("may throw"), pinned by
`tests/Unit/ClosedProject/{Closed,Open}{Counted,Uncounted}Test.php` (the same findings as a real `phpstan analyse` of
the two directories):

| Class | closed, counted | closed, not counted | open, counted | open, not counted |
|---|---|---|---|---|
| `HelperControl` (nothing extends it) | always throws ¹ | always throws ¹ | may throw | may throw |
| `OverriddenControl` (production subclass) | may throw | may throw | may throw | may throw |
| `MockedControl` (generated doubles) | may throw | always throws ² | may throw | may throw |
| `FakedControl` (hand-written double) | may throw | always throws ² | may throw | may throw |
| `BothControl` (both kinds) | may throw | always throws ² | may throw | may throw |

¹ Tip: "… Closed project: no subclass of …\HelperControl overrides prepare()."
² Tip: the same, plus "Its test doubles are not counted."

Runtime, pinned by `Tests\ClosedProjectRuntimeTest` (PHPUnit, the real nette classes):

| Class | Through the real object | Through the double |
|---|---|---|
| `HelperControl` | throws `InvalidStateException` | — |
| `OverriddenControl` | throws (`OverridingControl` does not) | — |
| `MockedControl`, generated | throws | a partial mock whose `prepare()` does nothing throws; one whose `prepare()` attaches does not; `createMock()` runs no original method (nothing throws); a mock without the original constructor still runs `build()` and throws |
| `FakedControl`, hand-written | throws | `FakeFakedControl` does not throw |
| `BothControl`, both | throws | `FakeBothControl` does not throw; the partial mock behaves as `MockedControl`'s |

Reading: in production every one of the four non-overridden-in-production classes throws, so "always throws" is
right for production code in "not counted"; "counted" reports "may throw" for them, which is sound for every object
that can reach the call, test doubles included, and loses the certainty for production. With "not counted", a test that
calls `build()` on a double attaching in `prepare()` does not throw although the finding says "always throws" — which
is why its tip states the assumption.

The analysis OF test code always counts its own doubles (the consumer file is test code), so a test file is never told
"always" about a class its doubles extend. Tests outside the scanned set (outside `paths`, `scanFiles`,
`scanDirectories` and `orisai.trace.testPaths`, or excluded from scanning) are invisible: their doubles never count, in either setting.

Invalidation: `tests/Integration/Component/Invalidation/ClosedProjectInvalidationTest.php` (forked and spawned
workers): a subclass overriding the helper, added in a new file nothing names, re-analyses the control and the new file
on the next warm run and turns "always" into "may"; deleting it turns it back; an edit of an unrelated file
re-analyses that file alone; warm runs tokenise no file (they hash the scanned files and list the directories).

## (b) The benchmark

phpstan-nette-benchmark, copied to a scratch directory (the original untouched), `make findings
LIB=<core branch>,<this branch>` once per combination with `projectType` and `countTestDoubles` set in the copy's
`phpstan/app.neon`; one process at a time.

Findings per identifier, the same in all four combinations (and equal to the benchmark's `expected/`):

| Part | Identifier | closed, counted | closed, not counted | open, counted | open, not counted |
|---|---|---|---|---|---|
| nette | `orisai.nette.forms.possiblyWriteWiderThanRead` | 120 | 120 | 120 | 120 |
| nette | `orisai.nette.forms.writeUnknownKey` | 48 | 48 | 48 | 48 |
| nette | `orisai.nette.forms.unannotatedRegistrar` | 6 | 6 | 6 | 6 |
| nette | `orisai.nette.component.getComponentsArguments` | 6 | 6 | 6 | 6 |
| nette | `orisai.nette.latte.templatePropertyPossiblyUninitialized` | 2 | 2 | 2 | 2 |
| nette | `orisai.nette.latte.templatePropertyUninitialized` | 1 | 1 | 1 | 1 |
| nette | `orisai.nette.forms.writeUnknownValues` | 1 | 1 | 1 | 1 |
| nette | `orisai.nette.component.noSuchComponent` | 1 | 1 | 1 | 1 |
| latte | `orisai.nette.latteForms.labellessControl` | 105 | 105 | 105 | 105 |
| latte | other (7 identifiers) | 9 | 9 | 9 | 9 |
| phpstan | PHPStan's own (6 identifiers) | 84 | 84 | 84 | 84 |
| spaghetti | all (27 identifiers) | 284 | 284 | 284 | 284 |
| | `unattachedParentAccess` / `possiblyUnattachedParentAccess` | 0 | 0 | 0 | 0 |

The class hierarchy of the benchmark's scanned set (`app`, `scripts`, `lib`; `.php` and `.latte`):

| | Count |
|---|---|
| scanned files / directories | 3666 / 153 |
| classes (named, production) | 2502 |
| final | 490 |
| abstract | 9 |
| non-final, non-abstract | 2003 |
| … extended by production code | 0 |
| … extended only by test-declared subclasses | 0 |
| … with a generated test double | 0 |
| interfaces / traits / enums / anonymous classes | 310 / 1 / 0 / 0 |
| `eval`, unreadable `class_alias()`, unknown doubles | 0 |
| files tokenised cold / warm | 3666 / 0 |

Why nothing moves: the generated application extends only its abstract bases (`BaseForm`, `BasePresenter`,
`BaseGrid`, …), never widened; it calls no helper whose override would decide an attachment, and it has no test code,
so "counted" and "not counted" cannot differ. Its 2003 non-final classes are all "closed" in a closed project — the
precision is available, the benchmark exercises no site that uses it.

The optimistic sites made conservative, measured as a cost (not on this branch, see below): the forms, tree and Latte
traces' `mayOverride()` (N11) answering true for every non-final method in an open project changes 3 benchmark
findings, all in `scripts/forms/locals/main.php`: one `noSuchComponent` becomes `possiblyNoSuchComponent`, two
`phpstan.dumpType` widen (`TextInput` to `IComponent`, `*ERROR*` to `IComponent`).

## The consumers on this branch

- N2, `AttachmentTraceHooks::mayOverride()`: asks `Finality::ofMethod()` when the trace is given the analysed scope
  (`AttachmentTracer::trace(…, $scope)`, from `UnattachedParentAccessRule`); a final answer rules the override out and
  its tip joins the certain finding; the answer's value dependency is tracked on the scope. `traceAt()` and
  `construction()` (the typed-clone proof, `ComponentExistenceRule`) keep the previous behaviour: they have no scope to
  record the dependency on.
- The core's T1, `ScopeFeed::boundByCall()`: in phpstan-trace.

Listed with what blocks them (not changed):

| Site | Today | Blocker |
|---|---|---|
| N11, forms / tree / Latte `mayOverride()` = false | optimistic in every project | the traces' answers are persisted across files (FormShapeCache, the component tree store, the Latte stores); a value dependency must be recorded in their envelopes and replayed to the asking file, which the stores do not carry yet; then the open-project churn above is the price (owner's call) |
| N12, `static::` read as the lexical class (`ComponentTreeModel`, `LiteralTypes`, `ChoiceItemKeyResolver`, `LocalVariableClassTracker`) | optimistic | the same persisted stores; the core's own `static::` (ScopeFeed) is converted |
| N15, `FormFactories::overridesPackage()` | checks the known receiver only | needs `Finality` in `FormFactories` and the store dependency above |
| N9, non-abstract form factories traced exact | optimistic | `Forms\Index\SubclassUniverse` is collected data over the analysed set, not the scanned set; joining with the core's index is the fold-in follow-up |
| N1, the typed-clone proof | not touched (owner) | — |

## Summary

Neutral: "not counted" gives production code its certainty (four certain findings on the fixture that hold for every
real object) at the price of a certain finding a test double can contradict, with the assumption stated in the tip.
"Counted" never contradicts any object at runtime, and any class with a mock or a fake falls back to "may". Generated
and hand-written doubles behave the same way at runtime for the question asked (both can replace the helper); the
only difference the index can see is precision: a hand-written double declares which methods it overrides, a generated
one may override any non-final method. On the benchmark nothing differs between the four combinations.

My recommendation (the agent's, ACCEPTED by the owner 2026-12-06: "Agreed"): keep `countTestDoubles: true` as the default — a "certain" finding
must be provable under stated assumptions, and test code is code that runs; offer `false` for projects that want
production-only certainty, as now, with the tip. One switch for both kinds: they are the same runtime fact (an object of
a subclass the production code never creates), and splitting them would let a fake contradict a finding a mock would
not, without a principled reason. Hand-written doubles are already counted precisely, so "counted" costs less for
them than for generated ones.
