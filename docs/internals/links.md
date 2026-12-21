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
  unknown keys, a query in the destination (`?x=1`), `this`, or a subcomponent signal.
- A relative destination or an own signal of a linking class that may have subclasses (abstract, or open per the
  closed project's `Finality`) is read, in a closed project, once per class an object of it may be: itself where it is
  concrete and each concrete subclass of the class hierarchy (`LinkJudge::runtimeClasses()`), each as the class of the
  object; a finding of every one is certain, and its tip states the classes. An open project, a subclass PHPStan does
  not reflect (an anonymous class) and a generated or unknown test double of the class leave such a link unjudged.
- A required parameter is missing only where nette/application throws: `isset()` of the argument fails (a `null`
  counts as missing) and no persistent parameter of that name can fill it. `isLinkCurrent()` and `canonicalize()` skip
  the check as Nette's `test` mode does; a component's own signal skips it, as the attaching presenter's state may fill
  it.
- A named argument is undefined where neither the method, a persistent property nor a `#[Parameter]` property declares
  it and the target does not read it; `action`, `presenter`, `do`, `#` and keys of a subcomponent (`grid-x`) are
  Nette's. A read is a literal name in `getParameter()` or in an offset of `getParameters()` or `$this->params`
  (nullsafe calls too) anywhere in the target class, its parents below Nette's and its traits; for a signal the target
  is the component that handles it. A name not known statically, `getParameters()` or `$this->params` read whole and an
  own `loadState()` leave the target's named arguments unjudged. A receiver
  `$this->m()` or `$this->p` whose declared type can be neither a component nor a `Request` (the DI container) reads no
  request, and its type's files are tracked; any other receiver, one the syntax cannot type included, reads it.
- A `mixed` argument is judged as PHPStan's `RuleLevelHelper` judges one: an explicit `mixed` only with
  `checkExplicitMixed`, an implicit one only with `checkImplicitMixed`, a union member as well as a whole argument.
  A benevolent union (an array key of no stated type) fits by its best member without `checkBenevolentUnionTypes`.
- `forward()` and `isLinkCurrent()` on 3.2 and newer hand the destination to the link generator without the URL
  parts: a destination with `//`, `?` or `#` is not judged there.

## The page of an action

- `Link` does not depend on Latte: `Target\ActionPages` asks whether a presenter renders a page for an action without
  its methods, `LatteLink\TemplateActionPages` answers it; without an implementation `actionNotFound` is off.
- The page exists where a file `DiscoveryResolver::viewTemplates()` lists for the presenter name and the action exists.
  It certainly does not where none exists and the lifecycle of the action, traced on its own
  (`RenderContextTracer::actionEnds()`), renders the presenter's own template with no file set and the action as the
  view on a path that does not fail. A path that redirects, responds or sets another view does not count; the others
  still reach the missing file, as a guest redirect in `startup()` leaves the other requests.
- The answer is open for a presenter overriding a method that runs the action or finds its template (Nette's `run()`,
  `tryCall()`, `sendTemplate()`, `completeTemplate()`, `findTemplateFile()`, the method name formatters), a
  `formatTemplateFiles()` without a formula, and one whose classes or traits lie outside the first-party paths or
  whose first ancestor outside them is not Nette's: the trace does not see their bodies.
- The trace knows the action from `$this->action` and `getAction()`, the view from `$this->view` and `getView()`. A
  class, parent or trait reading the `action` parameter by name (`ParameterReads::readsAction()`: `'action'` or
  `ActionKey`/`ACTION_KEY` in `getParameter()` or an offset of `getParameters()` of any receiver, of `$this->params`,
  of the parameter of an own `loadState()`, of a local assigned the whole parameters, or of a parameter of a method of
  the hierarchy they are passed to, matched by the method's name and the position or the name of the argument) leaves
  the answer open, its files tracked. A whole `getParameters()` passed elsewhere does not: base presenters pass it on,
  and the check would be off for the whole application.

## Templates

- Latte compiles `{link}` and `n:href` to the control's `link()` and `{plink}` to the presenter's; the eliminator keeps
  them apart as `Helpers::uiLink()` and `Helpers::uiPresenterLink()`.
- The linking classes of a template link are the template's renderers of `$control`, as the component–Latte bridge
  resolves them (the link bridge needs it); each is a reading in its own context (presenter or component), so a finding
  of a shared template is certain only where every renderer has it.
- A presenter link is made by the rendering presenter; where a control renders the template, or no class is known to,
  by an unknown presenter, even when the control's template declares `$presenter`: an absolute destination does not
  depend on it and is judged; a relative destination and a signal give no finding.
- `isLinkCurrent()` and `{ifCurrent}` are presenter links in Nette's `test` mode; the eliminator keeps the arguments
  of `{ifCurrent}` as those of `Helpers::uiIsLinkCurrent()`. Latte 2 wraps them in one array, Latte 3.0 passes them
  as arguments, named ones by name, which PHP refuses (the method has no such parameter): those are unpacked from an
  array of their values, so they stay analysed and the arguments are unknown.

## Result cache

- A link tracks the classes it reads (`trackClassDependency()`): an edited target method, persistent property or parent
  class re-judges the links in unchanged files.
- A link with named arguments tracks the files of the target class, its parents and its traits
  (`trackFileDependency()`): a read added to or removed from any method, private ones included, re-judges the link.
- `LatteLink\ActionPageValueExtension` keys a page question (the presenter class, its name and the action) and values
  it by the answer computed again: a template created or deleted, or a change the trace reads, re-judges the link. The
  trace runs again only for an action whose template does not exist.
- `LinkValueExtension` keys each mapping question (a presenter name, a class's name, an alias) and values it by every
  container's answer, so a mapping change re-judges only the links whose answer moved.
