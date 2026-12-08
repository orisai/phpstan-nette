# Closed project: the four combinations of project type and test doubles (2026-12-06)

The owner's rulings: in a `closed` project "no scanned subclass of X (overriding m)" is equivalent to `final`; an open
project is read as written, a subclass in someone else's code assumed not to change which components exist (2026-12-07,
replacing "the optimistic sites become conservative for open projects and for extended classes" of 2026-12-06); test
doubles count by default.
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
| `HelperControl` (nothing extends it) | always throws ¹ | always throws ¹ | always throws ³ | always throws ³ |
| `OverriddenControl` (production subclass) | may throw | may throw | may throw | may throw |
| `MockedControl` (generated doubles) | may throw | always throws ² | may throw | always throws ³ |
| `FakedControl` (hand-written double) | may throw | always throws ² | may throw | always throws ³ |
| `BothControl` (both kinds) | may throw | always throws ² | may throw | always throws ³ |

¹ Tip: "… Closed project: no subclass of …\HelperControl overrides prepare()."
² Tip: the same, plus "Its test doubles are not counted."
³ No tip: without evidence of a subclass an open project reads `prepare()` as written (the practical assumption of
2026-12-07). Evidence counts in both project types since 2026-12-08 (design-rulings.md "Evidence of a subclass counts
in every project type"): a scanned subclass or a counted double overriding `prepare()` makes the finding "may throw" in
an open project too (it was "always throws" from 2026-12-07 to 2026-12-08, "may throw" for every class before).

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

The optimistic sites made conservative, measured as a cost before 7e35b039 (and reverted on 2026-12-07): the forms,
tree and Latte traces' `mayOverride()` (N11) answering true for every non-final method in an open project changed 3
benchmark findings, all in `scripts/forms/locals/main.php`: one `noSuchComponent` became `possiblyNoSuchComponent`,
two `phpstan.dumpType` widened (`TextInput` to `IComponent`, `*ERROR*` to `IComponent`).

## The consumers on this branch

- N2, `AttachmentTraceHooks::mayOverride()`: asks `Finality::ofMethod()` when the trace is given the analysed scope
  (`AttachmentTracer::trace(…, $scope)`; `traceAt()` and `construction()` pass it too since 2026-12-07); a final answer
  rules the override out and its tip joins the certain finding; the answer's value dependency is tracked on the scope.
- The core's T1, `ScopeFeed::boundByCall()`: in phpstan-trace.
- Since 2026-12-07 (closed-project-audit.md, "Status", with the table of each site in an open and a closed
  project): N1 for a class nothing extends, N3, N4 (with the tip), N10 (protected members), N11 and N12 (the stores
  carrying the hierarchy values), N15 (closed project only). An open project is read as written at N2, N3, N4, N11,
  N12 and N15 (the owner's practical assumption of 2026-12-07). N9 stays: `Forms\Index\SubclassUniverse` is
  collected over the analysed set, not the scanned set (the fold-in follow-up).

Benchmark, 2026-12-07 (copy of phpstan-nette-benchmark, `make findings` against `expected/`): the findings of
`wip/closed-sites` equal v1.x's in an open and in a closed project, and the closed project's equal the open one's —
the generated application holds no non-final helper, `static::` constant or protected handler these sites decide.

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
