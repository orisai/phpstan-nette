# Branch notes: call-index

Notes of `wip/call-index` for the coordinator to integrate (CHANGELOG, follow-ups.md, design-rulings.md, component.md).

## CHANGELOG

Under `### Internal` (no user-facing option; findings only become more precise):

- Outside adds: a call of a method the receiver's declared or inferred type does not declare (nor `__call()`), such
  as `$form[$name]->setItems($items)` on the `IComponent` a computed name reads or `$form->getRenderer()->renderPair()`
  on `FormRenderer`, runs the methods of that name the subtypes of the type and the traits outside first-party code
  declare, found in the directories and files the registered Composer autoloaders load (less first-party paths,
  packages that do not relate to the component model and the `Nette\` and library prefixes); a final class has none.
  Each is judged as a call of that method is (nette/* adds nothing, a parameter that takes no object takes nothing),
  so such a call is no longer "a call the analysis does not read" by itself.
- Outside adds: `func_get_args()` and `func_get_arg()` hold a function-like's parameters and, beyond them, what its
  callers pass, judged as an untyped parameter (component evidence of the body, ruling 2026-11-25); the array itself is
  no object, and an argument unpacked from it hands its elements.

## follow-ups

Replace the consumer entry (component.md T5, "outside adds, the openers of a consumer application", the paragraph
ending "three are expected per presenter pair …") by:

- The three reasons left per presenter pair after 2026-11-26 go with the call index round of 2026-11-28 (classified
  from the application's sources, not replayed):
  - `$cb(...$args)` with `$args = func_get_args()` in the condition callback of `BaseDataGridControl` (line 97): the
    closure's arguments are untyped parameters, and its body shows no component evidence (`new ReflectionFunction`,
    `Closure::fromCallable()`, `getParameters()`, `getType()`, `Validators::isNumericInt()`, the dynamic call);
  - `$this['baseProfileForm'][$key]->setItems($tmpArr)` (`UserPresenter.php:1108`, `BranchPresenter.php:301`): the
    receiver is the `IComponent` of a computed name; outside nette/* and first-party code no file the autoloaders
    load declares `setItems()` (nette's `ChoiceControl`/`MultiChoiceControl` add nothing);
  - `$form->getRenderer()->renderPair(…)`/`renderPairMulti(…)` in templates (`sendEmailTemplateControl.latte:62,68`
    and the other form templates): `FormRenderer` declares neither; nette's `DefaultFormRenderer` and the first-party
    `InternationalFormRenderer` are the only declarations.
  Expected: `UserPresenter` `regzecForm` and `emailGroupHistory`, `CommunicationPresenter::emailGroupMailsHistory`
  and `ProjectTestControl::projectFilterForm` (all four final) become certain `noSuchComponent`; the `@layout.latte`
  reads of `menu`, `crumbNavigation` and `projectBar` stay `possiblyNoSuchComponent` on `GuestPresenter` because
  50 renderers extending `BasePresenter` hold them (the renderer join, not the adds); their tip loses the outside adds.
- Not built: (b) as briefed, the callables that can reach a call of a value with unknown arguments (a `$callback(...$x)`
  whose `$x` is not `func_get_args()`, `call_user_func_array()`) — the arguments stay unknown; (c) typing the facts of
  compiled templates that read no extracted variable — after (a) none of the four pairs needs it (the template's
  reason was the callee, now resolved), and a fixture of the consumer's shape (`{form}` + `renderPair($form['users']->
  setOption(…))`) was certain before and after this round on Latte 2 and Latte 3, so no fixture pins what it would
  change; it stays for a reason that needs it.
- Implementations: a class implementing an interface receiver that inherits the method from an ancestor not
  implementing it (`class Picker extends Vendor\Base implements IComponent`, `Base::setItems()`) is not seen. Counting
  every non-final class declaring the method or `__call()` instead keeps such calls reasons on the consumer
  (gettext-latte's `MagicObject` and grido's `DataSources\Model` declare `__call()`), see the rulings below.
- Local tests in a `git worktree` whose `vendor*` are symlinks to another checkout load that checkout's `src/` and
  `tests/` (Composer's autoloader resolves `__DIR__` through the symlink): in-process `RuleTestCase` tests see the
  Doubles under the other checkout's paths (first-party checks fail), spawned analyses run the other checkout's code.
  This branch ran its tests with an `auto_prepend_file` (via `PHP_INI_SCAN_DIR`) prepending the worktree's PSR-4 roots.

## rulings to record

Under "Outside adds" (coordinator's defaults of 2026-11-28, owner to confirm):

- **A method the receiver's type does not declare runs its implementations** (the call index, part (a)). The candidates
  are the subtypes of the type and the traits outside first-party code whose files declare the method or `__call()`,
  among the files the Composer autoloaders load; first-party ones are read; nette/*, the library and packages that do
  not relate add nothing. Assumptions: a class only a non-Composer autoloader or a bootstrap file loads is not
  enumerated; a class implementing an interface receiver that inherits the method from an ancestor not implementing
  it is not seen (example above). Both tiers: the typed receiver decides among them as for an untyped receiver.
- **`func_get_args()` is the parameters** (instead of the briefed (b), owner to confirm): its elements are the
  function-like's parameters' current values and the untyped values its callers pass beyond them, which count only
  with the body's component evidence. Example: `function () use ($cb) { $args = func_get_args(); $cb(...$args); }`
  passed to a vendor grid's `setCondition()` gives no reason; with `$args[] = new Form()` in the body it does. A
  variadic or by-reference parameter keeps the old unknown.

## user guide

Nothing (no option).

## internals docs

component.md, "Outside adds" (the bullet "an object that may be of C handed to code the index does not read: … a call
it cannot resolve (a dynamic call, a method a class does not declare)"): replace "a method a class does not declare" by
"a method a class does not declare where neither a subtype nor a trait outside first-party code declares it
(`MethodImplementations`)" and add after rule 9:

10. A call of a method the receiver's type does not declare, nor `__call()`, runs the methods of that name the subtypes
    of the type and the traits outside first-party code declare (`ComponentAdds::implementationsOf()`): the files the
    registered Composer autoloaders load — class map, PSR-4, PSR-0 and fallback directories — less first-party paths,
    packages that do not relate to the component model and the `Nette\`/library prefixes, read once per process by a
    plain search for the names they declare (`MethodImplementations`; 731 files and 33 ms on the consumer application);
    a final class has none. The worker marks such a call (`Resolved`'s index 14), so a typed receiver decides among them
    as for an untyped receiver (`typedReceiverDecides()`), and the typed facts stay a subset of the syntactic ones: an
    implementation of a subtype is one of the supertype.
11. `func_get_args()` in a function-like is an array of its parameters' current values and of what its callers pass
    beyond them (`['untyped', E]`, the body's evidence); an element read, an iteration and an unpacked argument give
    those values, the array itself is no object (`ComponentAddExtractor::argumentOrigins()`); `func_get_arg()` gives
    them directly. A variadic or by-reference parameter keeps them unknown.

Cost (2026-11-28, profiling generator `120 200 60 120 2000`, 2,960 PHP files, 8 processes, interleaved A = 31ff0ca0,
B = 0532b39f (the last commit only narrows the enumeration, which this application never reaches), three rounds, load 14–120 (other agents), wall / user CPU):

| | A | B |
|---|---|---|
| cold (empty tmpDir) | 71.2 / 345 s, 70.9 / 357 s, 57.1 / 290 s | 195.1 / 377 s (load 119), 54.2 / 265 s, 53.8 / 271 s |
| warm | 6.73 / 5.64 s (load 119), 5.39 / 4.67 s, 5.36 / 4.63 s | 5.69 / 4.98 s, 5.36 / 4.63 s, 5.43 / 4.62 s |
| result cache | 225.59 MB | 225.59 MB (+0.6 kB) |

Findings identical (51,071 lines, paths normalised). The generated application has no call that reaches the
enumeration (an instrumented cold run of B logged no scan), so its cost there is the extra check per unresolved call
only; the warm runs are equal and the end-of-run judgement records no class lookup for the new shapes
(`ComponentAddsWorkerResolvedTest` pins `SelectingPresenter`/`ConditionGridControl` at 0/0/0).
