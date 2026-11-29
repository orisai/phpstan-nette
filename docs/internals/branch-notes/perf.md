# Branch notes: perf

Two cost items of the profile's follow-ups: the rule side of a large builder (superlinear in the reads), and the
per-process reuse of traces (the profile's step 4). Item 1 is built, with the next superlinear item it found (a body
answer quadratic in size); item 2 is measured, not built (the counts below say why).

## CHANGELOG

### Changed

- A builder of many controls reading each other (`addConditionOn($form['cN'], …)`) is analysed in time and store size
  linear in its controls where both were quadratic: on a generated builder of 800 such controls a first run takes
  about 9 s instead of 15 s (low load), 1.4 GB instead of 2.1 GB, its stored body answer is 14 MB instead of 652 MB (200 controls: 1.3 MB instead of 41 MB), and
  a cold run with the stores kept 1.9 s instead of 6 s.

### Internal

- `ReadPoint` and `EventContextLocator` walk the syntax of a function, statement list and statement once and keep what
  they found on the parsed nodes (`Forms\Inference\SyntaxMemo`, an attribute of the list's first node, so it lives and
  goes with the file's AST; a list is recognised by its first and last node and its length): the writes of every
  variable, the removals, the variable assignments and returns, the statements' positions (a binary search finds the
  statement spanning a read where the list is in position order, a scan where an extension inserted statements out of
  order), the closures of a statement and the calls they are handed to, the closures of a file with the assignments and
  the rule calls taking them. Before, every read walked the whole function (`writesOf()`, `changedBetween()`) and the
  whole file (`innermostEnclosingHandler()`, `enclosingEventName()`, `isInRuleCallback()`): O(reads × function size).
  `VisibleAdds::innermostClosure()` the same. `ReadPointCostTest` counts the visited nodes (`SyntaxMemo::visited()`):
  ≤ 70 per control and linear between 100 and 200 controls (6,147 and 12,272 nodes); before, the same reads walked
  O(n²) nodes (SPX at 800 controls: 23.5 M `NodeTraverser::traverseNode` calls, `writesOf()` 11.2 s and
  `innermostEnclosingHandler()` 10.3 s of a 63 s profile; after: 57.7 K walk visits, neither in the top 40).
- The shapes of a body answer's read positions keep equal slots as one instance (`Forms\Shape\SlotInterner`, applied
  where `TracedFormShapes::eachPositionAnswer()` keeps a new shape): `serialize()` writes each slot once and the
  others as references, and the unserialised answer shares them again. A builder's k-th read position holds the k
  slots added before it, so the answer held n·(n+1)/2 slot copies. Values and findings are unchanged; no format
  version changes (old entries read as before). `SlotInternerTest` counts 200 slot instances for 200 such positions.

## measurements

Machine shared, 1-minute load stated per run; findings compared byte for byte after replacing the library path.

Large builder (`perf2/gen.php`, one class, n controls each reading the one before, a handler reading every fourth),
`--debug`, one process, 9ee97060 (A) against the branch (B):

| n | A first | B first | A cold | B cold | stored body answer A / B |
|---:|---:|---:|---:|---:|---:|
| 200 | 2.5 / 4.3 s | 2.4 s (with the interner) | 1.2 s | 1.1 s | 41 MB / 1.3 MB |
| 800 | 24.4 / 23.1 s (load 27); 14.6 s (load ≈0), 2.1 GB | 16.4 / 16.7 s (load 27) and 9.5 s (load 3) without the interner; 9.1 s (load 14), 1.4 GB with it | 6.0 s, 2.7 GB | 1.9 s, 0.5 GB | 652 MB / 14 MB |

Loads 0–27 during these runs (other agents' suites), so the walls are information only. Findings identical at both
sizes, first and cold.

Generated application `30 50 15 30 300` (no large builder; one process, PHPStan's restart settings, OPcache on),
interleaved A, B, A, B: first run 83.0 / 69.3 / 59.5 / 81.6 s wall (A, B, A, B; loads 12.5, 16, 2.6, 1.6), cold 43.0 /
40.9 s, warm 1.30 / 1.30 s. Noise only: the application's builders are small. Findings identical (first = cold, 8,630
lines `f5a84af3`; warm 7,889 lines).

Next superlinear items at 800 controls after both changes (SPX, exclusive): `FieldRecord::joinedWith` and
`FieldValues::resolution` (641.6 K calls each = 801², the per-position projection, 1.45 + 1.24 s), `BodyPositions::at`
(1.6 K calls scanning every reached statement, 1.22 s), `FormShape::describe` (4.0 K calls, 0.78 s: each read's
`FormShapeType` describes its O(n) shape once for the cache description), `TracedFormShapes::createdHere` (0.36 s).
At 200 controls they are 1/16 of that, about 0.2 s of a 2.4 s run.

## follow-ups

- Replace in follow-ups.md ("the rule side of a large builder is still superlinear …"): done on wip/perf
  (`SyntaxMemo`, `SlotInterner`). Left, O(controls) per read by design (one shape per read position), each about
  1/12 of the 800-control run and 0.05 s at 200 controls:
  - `positionAnswers`' per-position projection (`held()` → `project()`): positions between two writes of the form
    share one state, so a memo of `held()` keyed by the paths' states would project once per write; in a builder
    where every statement adds, every position is a write and only an incremental projection (shape k = shape k−1
    plus the slots of statement k) is linear. Not built: it needs the projection to be split per field record.
  - `BodyPositions::at()` scans every reached statement per read: positions are nested spans, a sorted index with
    parent links (as `ReadPoint::spanning()`) makes it O(log n); contained, not built.
  - `FormShape::describe()` per read (`FormShapeType::describe(cache)`): a description kept per `FormShape` instance
    would share it between the reads of one position.
  - `addedBefore()` scans backwards over the statements before the read until it finds the add (O(distance)), and
    `changedBetween()` filters the function's variable assignments (O(assignments)) per read; linear in a builder
    whose adds precede their reads closely.
- `ReadPoint::addCall()` (and so `addedBefore()`) calls `getArgs()` on a first-class callable statement
  (`$x->addText(...)`): with `zend.assertions=1` php-parser's assertion fails (found by the differential check over
  the fixtures; it predates this branch). `getRawArgs()` with an `Arg` check would fix it.
- Per-process reuse of traces (profile step 4): measured, not built; see "internals docs" below.

## internals docs (tracing.md / forms.md, per-process reuse)

Counts of a first run of the generated application `30 50 15 30 300` in one process (instrumented snapshot:
every body entry with its hooks, entry class, body, depth, state digest with and without the path variables, and the
body entries below it; every tree and forms root trace with its post-constructor state):

- 34,088 body entries (paths entering a body); 3,650 root body entries (depth 0, bodies a trace's program calls).
- A root body entered again with the same hooks, body, entry class and exact state (locals of the activation, heap,
  domain state):
  - without the path variables: 1,557 of 3,650 roots, 7,105 entries below them (21 %);
  - with them: 885 roots, 5,763 entries (17 %).
  - Per domain (without / with variables): tree 720 roots, 2,493 of 8,427 entries (30 %; no difference by
    variables); forms 367 roots, 4,112 of 21,134 entries (19 %) / 165 roots, 3,270 (15 %); Latte 470 roots, 500 of
    2,548 (20 %) / none; attachment none of 1,979.
- Where it comes from:
  - **Tree answers computed again with an identical result**: 607 tree traces for fewer keys; 113 traces repeat a
    (class, path) key with the same tree, 853 entries (10 % of the tree). Example: `P19Presenter` path `grid` traced 7
    times, identical every time. These are provisional answers (computed while a question of their cycle was cut,
    `grid`'s `onReload` closure asks forms) dropped at the end of their generation by rule ("kept only within one
    generation of the open questions, where the same ones are cut"). Reusing them across generations needs a ruling
    (below).
  - **The same constructor prefix per path**: `AppForm` traced 253 times by the tree (253 paths), each trace only
    its constructor (3 entries, 759 in all) with one post-constructor state; presenters 12–13 traces each with one
    post-constructor state. Over all tree and forms root traces: 746 traces, 169 distinct post-constructor states,
    1,390 constructor entries of 16,261; reusing the prefix per class would save about 1,080 entries (7 %).
  - **Vendor and helper bodies at depth**: Kdyby's `attached`/`createDefault`/`loadHttpData` (228 repeats of 392),
    `Container::getForm`/`createOne` (730 of 1,256), `Form::__construct` (323 of 634), `SharedMethods::addSubmit`
    (87 of 550), `BaseGrid::addColumn` (565 of 779), `BaseForm4Control`'s closure (273 of 355).
- What it would save: 7,105 entries at the profile's 0.18–0.25 s per 1,000 entries is 1.3–1.8 s of a ≈70 s first
  run (2–2.5 %), the constructor prefix ≈0.2–0.3 s; a cold run traces nothing (answers stored). Not built in this
  round: a root-body memo must replay everything a body records into its `Composer` besides the returned states (the
  read files, entered and called bodies, callbacks and callback calls, environments, tries, iterated, scope accesses,
  include reaches, magic accesses, hook calls, the observers' positions, the vendor and body budgets), and the prefix
  reuse needs a `Composer` (and its hooks) forked after the constructor; both are core changes in `Composer.php` worth
  about 2 % of a first run.

## rulings to record

None taken. Questions for the owner:

1. **May a provisional answer be reused in a later generation where every question it consulted is cut as it was?**
   Example: `P19Presenter`'s tree path `grid` is computed 7 times in one first run with the same answer, each time
   with `grid`'s `onReload` handler's forms question cut; the rule keeps it only within its generation. Today 10 % of
   the tree's body entries on the generated application.
2. **Is a forked `Composer` after the constructor an acceptable core contract** (`Composer::fork()` with the domain
   hooks' own copy), so tree and forms traces of one class share the constructor prefix? Example: `AppForm` 253 tree
   traces each repeating its constructor; ≈7 % of tree and forms entries.

## user guide

Nothing.
