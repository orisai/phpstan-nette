Maintainer documentation; the user-facing guide is ../README.md.

# Design rulings

Decisions by the library's owner that bind every area. They are requirements, not descriptions of the current code:
where the code differs, the code is wrong or the migration is not finished. Each ruling names its date so a later one
can supersede it. Read this before designing or reviewing a rule, a finding or a tracing change.

## Soundness

- **Every pattern is analysed, used or not.** A construct being unused in an application, or forbidden by another
  rule, is never a reason to support it less. Sweep every call, flow and language construct (first-class callables,
  dynamic and nullsafe calls, multiple returns, `if`/`match`/`try`, loops, closures by value and by reference,
  references, destructuring, chained assignments, variable variables, named arguments and spread, traits,
  `parent::`, recursion). Method-access forms analyse the same as their array or operator equivalents.
- **Soundness over precision.** What cannot be followed opens or widens the result. It never crashes, is never
  attributed to something else and is never left closed, because a closed result produces a false "does not exist".
- **Invalid code must be flagged.** Fixtures include code the analysis has to report, proving a soundness fix did not
  suppress real findings.
- **Unknown is reported, not silenced** (2026-11-15). A name that may be undefined (filter, function, variable,
  macro, block, provider, …) is always reported, under a separate, weaker identifier than the certainly-undefined
  one — "like calling `$object->$variableMethod()`". An open or unknown set is not a reason to stay silent.
- **Conditional means maybe** (2026-11-15). A conditional definition counts as possibly defined, unless the
  condition is provably always true or always false. A finding is certain only when every way of reaching the code
  agrees.
- **No template-side guard replication** (2026-11-15). A guard in the template
  (`{if $presenter->getAction() === 'add'}`) does not refine definedness. The user's fix is to check the existence of
  the conditionally added variable.
- **Precise optional key over an open shape.** When the extra key of an `array{…}` shape is known, add it as an
  optional key (`b?: T`). Open the shape with `...` only when the extra keys cannot be known.

## Tracing

- **One tracing engine** (2026-11-16). All analysis across files, classes and methods runs on the shared core in
  `src/Tracing`. This covers components in general — the component tree, forms, containers, fields — not only Latte
  templates. A separate per-area walker is a deviation to migrate, not a design to extend. Data from the same paths
  is collected once and shared by the areas that need it; Latte consumes form shapes, so collecting them twice is
  also a performance cost.
- **Types are traced across files by default** (2026-11-15). Template variables assigned in PHP are typed without a
  flag. Tracing stops only at a declared interface, such as a template class.
- **Nested values are traced** (2026-11-16): form containers and fields, objects assigned to template properties,
  and values passed by reference, which count as possibly changed by the callee.
- **Vendor is a stopping point that is reached often** (2026-11-15, 2026-11-16), for example forms inside data
  grids. Vendor code is followed automatically when a traced object flows into it, as an argument or as the
  receiver. Nothing inside vendor is ever reported. A body that cannot be read leaves the result open.
- **A tested model takes precedence over following** (2026-11-16). Where the library has a cheaper model of vendor
  behaviour — the presenter lifecycle — the vendor body is not entered. Such a model is backed by tests that run
  the real vendor logic, so a vendor upgrade that changes it fails a test.
- **Presenter lifecycle.** Constructor, inject methods, `startup`, action, signals, `beforeRender`, render,
  `afterRender`. The default path is `actionA` then `renderA`; the template file existing is the only requirement.
  Rendering files, configuring template variables and adding filters, functions and macros all follow the same
  tracing and can all be possibly undefined.

## Findings

- **No line numbers in messages** (2026-11-15). A message never names a line or a `file:line` of another site; it
  refers to a class and a method. A shifted line would invalidate the baselined message.
- **The message is the claim, the tip is the explanation** (2026-11-15). Which path assigns a variable, or why
  something is only possible, goes into the rule error tip, not after a dash in the message.
- **Application decisions come through an interface the application implements** (2026-11-15). Where an
  application decides something in code — the template file of a mail manager, a locator — the library offers an
  interface, and the implementation shares the code the application really uses. Configuration values and formulas
  are brittle: an application change breaks them silently. Declarations such as `{parameters}` or `{templateType}`
  do not replace this, because the file location has to be checked too.

## Acceptance

- **Library style.** A mechanism that handles an analysable pattern correctly is worth shipping even when it changes
  nothing in a consumer application today. Real findings are composed of several smaller blockers, and one mechanism
  may show no effect until a complementary one lands. Acceptance is mechanism correctness on fixtures, no regression
  and determinism; the effect on an application is information, never a gate, and never a reason to roll back.
- **Every change has a fixture, documentation and its limitations.** A rule, extension or collector change comes
  with at least one fixture for the pattern it handles, user-facing documentation, and a known-limitations entry
  where the shipped state is not the ideal one. A deliberate bail-out gets a fixture pinning that it stays a bail-out.
- **Fixtures are not the application.** A change that affects resolution is also checked on a whole real project:
  cold and warm runs agree, the warm run re-analyses nothing, and every new finding kind is reviewed for a library
  fault. Fixture suites are single-file scale and miss cross-file cache divergences.
- **Tests never use application code.** The library's tests use minimal fixture replicas. An application's own
  PHPStan tooling may use its classes directly.
