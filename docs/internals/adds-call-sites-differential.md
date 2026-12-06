# Adds following call sites into an untyped parameter: differential (2026-12-06)

What changed in the findings when the adds started to follow the calls proved to give an untyped parameter a component
(design-rulings.md, "Adds follow call sites into an untyped parameter"), and when the removals and the adds started to
count a copy, a deeper level and an array function's callback over such a parameter ("What a removal or an add reads of
an untyped parameter").

## Moved fixture expectations

| Test | Before | After | Why |
| --- | --- | --- | --- |
| `ComponentAddExtractorTest` | `['untyped', E]` | `['untyped', E, 'm', '0']` | the origin carries the method and the position of the parameter (the fact format, `FORMAT_VERSION` 19 and 14) |
| `TypedAddsVolumeTest` | `TypedAddsControl.php: 6 facts, 14 types` | `8 facts, 19 types` | the worker keeps the two adds through an untyped parameter showing no component as fed instead of dropping them |
| `WarmRunCostSpawnTest::COLD_RUN` | `adds collect` 3 | 4 | the new fed fixture (`FedPresenter`): its read is judged once on a cold run; warm runs still compute nothing |

No other expectation moved in `tests/Unit/Component` (188 tests), `tests/Unit/Forms/Inference` (146),
`tests/Integration/Component/Adds` (45), `FormInstanceExistenceSpawnTest` (6) and `TypedCloneInvalidationTest` (5).

## New fixtures, findings by case

`ComponentAddsUntypedSpawnTest::testAnUntypedParameterIsWhatTheCallsGiveIt`, both tiers, with the call sites
(`FedCaller.php`) and without:

| Case | Without the calls | With the calls |
| --- | --- | --- |
| method `attach($parent)` | certain | possibly, tip names `src/FedCaller.php` |
| function `fed_attach($parent, $child)` | certain | possibly |
| static method | certain | possibly |
| override (call on the base, add in the override) | certain | possibly |
| interface (call on the interface, add in the implementation) | certain | possibly |
| setter of an untyped property | certain | possibly |
| element (`foreach ($parents as $p)`, a collection given) | certain | possibly |
| explicit `@param mixed` | certain | certain (data) |
| no call site | certain | certain |
| two hops (passed on untyped) | certain | certain (not followed, follow-ups.md) |

`FormInstanceExistenceSpawnTest::testAFormFilledThroughAnUntypedParameterOfAnotherClass`: a form handed by a signal
handler to `FedFiller::fill($form)` adding `fed`: the PHP read `$this['form']['fed']` moves from certain to possibly
(tip naming the handler's file), the template's `{input fed}` from a finding to none; `unfed` stays certain in both.

`InferenceFormCloneRuleTest::testWhatARemovalReadsOfAnUntypedParameterCounts`: the clone of a final class stays
certain with the helper alone and with only a two-hop caller; with `GivesDeep` (a component, a list and a nested list
given) it is possibly, naming the copy's removal and counting the deeper level's and `array_map()`'s.

## Invalidation and cost

- `ComponentAddsCallSiteInvalidationTest` (collected-data rules run and reused): adding the call in another file makes
  the read possibly re-analysing only that file, a second run re-analyses nothing, a cold run agrees; removing it
  makes the read certain again, re-analysing only that file.
- `WarmRunCostSpawnTest` (forked and spawned workers, project and library): warm and repeated runs compute nothing
  and re-analyse nothing with the fed fixture added.

## Generated benchmark

`make findings` in a copy of the benchmark, from empty stores, against `expected/`: v1.x (0322c497) and this branch,
both with the worktree's tracing core, give identical findings (latte 113, nette 185, phpstan 84, spaghetti 284 lines),
equal to `expected/`. The generated application has one untyped parameter (`addContainer($name)`, a name), so the
benchmark does not exercise the change; the fixtures above are its evidence.
