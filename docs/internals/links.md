# Links

Maintainer documentation for the `Link` area; the user guide is [../links.md](../links.md).

## Model

- `Destination\DestinationGrammar` reads a destination as the installed nette/application line does: the regular
  expression of `LinkGenerator::createRequest()` (3.2 and newer) or `Presenter::createRequest()` (3.1), the 3.1
  `LinkGenerator::link()` expression, the signal of every destination a component other than a presenter makes,
  `@alias` from 3.2. A destination it refuses is a `DestinationProblem`.
- The cases of `tests/Integration/Link/Parity/DestinationCases.php` feed both the grammar's unit test and its parity
  test against the real nette/application, so the model and Nette cannot drift.
- `Mapping\PresenterMapping` asks the real `PresenterFactory` of each container (`formatPresenterClass()`, the private
  aliases), and maps a class back to its name by round trip. A container whose presenter factory is not Nette's, and a
  loader that fails, make the mapping unknown.
- `Target\NetteLinkRuntime` calls Nette's own conversion (`ParameterConverter` from 3.2, `ComponentReflection` on 3.1)
  with sample values; `Target\ArgumentJudge` answers compatible, possible or incompatible per union member.

## Judging

- One link is read once per destination of a constant-string union, per class of the linking object and per container.
  A kind of finding every reading gives is certain; a kind only some give is the `possibly` variant.
- Nothing certain comes from an unknown mapping, a non-constant destination part, unpacked arguments or an array of
  unknown keys, a query in the destination (`?x=1`), `this`, a subcomponent signal, or a linking class that may have
  subclasses (abstract, or open per the closed project's `Finality`); a relative destination and an own signal then
  give no finding.
- A required parameter is missing only where nette/application throws: `isset()` of the argument fails (a `null`
  counts as missing) and no persistent parameter of that name can fill it. `isLinkCurrent()` and `canonicalize()` skip
  the check as Nette's `test` mode does; a component's own signal skips it, as the attaching presenter's state may fill
  it.
- A named argument is undefined where neither the method, a persistent property nor a `#[Parameter]` property declares
  it and the target does not read it; `action`, `presenter`, `do`, `#` and keys of a subcomponent (`grid-x`) are
  Nette's. A read is a literal name in `getParameter()` or in an offset of `getParameters()` anywhere in the target
  class, its parents below Nette's and its traits; for a signal the target is the component that handles it. A name
  not known statically or `getParameters()` read whole leaves the target's named arguments unjudged.
- A `mixed` argument is judged as PHPStan's `RuleLevelHelper` judges one: an explicit `mixed` only with
  `checkExplicitMixed`, an implicit one only with `checkImplicitMixed`, a union member as well as a whole argument.
- `forward()` and `isLinkCurrent()` on 3.2 and newer hand the destination to the link generator without the URL
  parts: a destination with `//`, `?` or `#` is not judged there.

## Result cache

- A link tracks the classes it reads (`trackClassDependency()`): an edited target method, persistent property or parent
  class re-judges the links in unchanged files.
- A link with named arguments tracks the files of the target class, its parents and its traits
  (`trackFileDependency()`): a read added to or removed from any method, private ones included, re-judges the link.
- `LinkValueExtension` keys each mapping question (a presenter name, a class's name, an alias) and values it by every
  container's answer, so a mapping change re-judges only the links whose answer moved.
