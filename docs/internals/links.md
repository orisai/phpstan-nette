# Links

Maintainer documentation for the `Link` area; the user guide is [../links.md](../links.md).

## Model

- `Destination\DestinationGrammar` reads a destination as the installed nette/application line does: the regular
  expression of `LinkGenerator::createRequest()` (3.2 and newer) or `Presenter::createRequest()` (3.1), the 3.1
  `LinkGenerator::link()` expression, the signal of every destination a component other than a presenter makes,
  `@alias` from 3.2. A destination it refuses is a `DestinationProblem`.
- The cases of `tests/Integration/Link/Parity/DestinationCases.php` feed both the grammar's unit test and its parity
  test against the real nette/application, so the model and Nette cannot drift.
- `Support\Presenter\PresenterNames` answers names and classes of one container's presenter factory, for links
  (`Mapping\PresenterMapping`, which adds the private aliases) and for template discovery. A container without an
  `IPresenterFactory` and a loader that fails make the mapping unknown.
- Name → class is always the factory's answer. Nette's `getPresenterClass()` looks for the class of
  `formatPresenterClass()`, which loads nothing and is asked directly (a subclass overriding it included). Any other
  `getPresenterClass()` runs under an autoloader of `PresenterClassLookup` put before the others: the first class it
  asks for that PHPStan reflects as a presenter ends the lookup, so no analysed presenter is loaded; other classes
  load as usual, as the factory may need them. A refused name whose classes do not exist is answered by the last one
  asked for. An exception other than `InvalidPresenterException` is no refusal (`presenterClassOpaque`).
- Class → name has no method in the interface. The candidates are, in this order, the factory's own inverse
  (`unformatPresenterClass()`, `formatMappedPresenterName()`; not Nette's own one, which is deprecated, triggers an
  error and is gone since 3.2), the project's `PresenterNaming` services, the masks of Nette's factory
  (`MaskedPresenterNames`: every star of a mask is the same name, `**` from 3.2.3 is `*\*`, 3.3 maps to `**Presenter`
  by default) and the class itself. The first one the factory maps back to the class is its name, so a wrong inverse
  gives no name instead of a wrong one, and a class is a name only for a factory that takes classes.
- `Target\NetteLinkRuntime` calls Nette's own conversion (`ParameterConverter` from 3.2, `ComponentReflection` on 3.1)
  with sample values; `Target\ArgumentJudge` answers compatible, possible or incompatible per union member.

## Judging

- One link is read once per destination of a constant-string union, per class of the linking object and per container.
  A kind of finding every reading gives is certain; a kind only some give is the `possibly` variant.
- Nothing certain comes from an unknown mapping, a non-constant destination part, unpacked arguments or an array of
  unknown keys, a query in the destination (`?x=1`), `this`, or a subcomponent signal.
- A reading the analysis cannot judge, where the user can let it, is an `UnjudgedReading` (`LinkJudge::judge()`), not
  `null`: a relative destination or an own signal of a class whose object's class is not known
  (`linkingClassOpaque`, its reason from `LinkJudge::runtimeClasses()`), a relative destination or a signal of an
  unknown presenter (`presenterOpaque`), a destination relative to a presenter no container maps (`presenterNameOpaque`,
  only where no container's reading of that class maps it: a container not mapping the class never creates it), a
  subcomponent signal (`subcomponentSignalOpaque`). `LinkReadings` reports the first one of a link, once, beside the
  findings of the judged readings; it still counts as a reading, so those are `possibly`. A destination whose constant
  strings are not all known (a non-constant string, `mixed`, an unpacked destination, one of more than
  `DestinationValues::LIMIT`) is `dynamicDestination`, in PHP and in templates.
- `Destination\DestinationValues` gives the strings: PHPStan's type of the expression first, where every string of it is
  constant (`'a:b'|class-string` is not known, `'a:b'|null` is one string), else the syntax: the arms of a ternary, a
  `match` and `??`, a concatenation, the writes reaching a local (`VariableEffects`), the returns of a method. One part
  not known makes the whole not known: judging the known ones only would say nothing of the rest.
- A method is read where the call runs that very method (`Finality::ofMethod()`; `self::`, `parent::` and a private
  method of the calling class by the language), its declared type first, and its file is a dependency of the link. What
  the closed project decides is the tip of every finding. The arguments of the call are not bound to its parameters: a
  parameter gives strings only by its type.
- The limit is higher than the one of component names (8, [forms.md](forms.md)): each name there is an optional key every
  read of the form meets, here each string is one more judgement of one link.
- Every unjudged reading and every `dynamicDestination` is reported, each wherever it applies: no option turns one off
  and none is narrowed to fewer links. Where the analysis learns to judge such a link, it stops being unjudged; a
  project that accepts a kind ignores its identifier.
- `null` stays where nothing can be wrong or the user configured the check off: the arguments of `this` but undeclared ones and `*` (any action of the
  current presenter; of `Presenter:*` only the presenter is judged, as Nette resolves it first), an abstract class no concrete subclass extends in a closed project (no object
  runs the link), an unknown DI loader, containers giving no presenter factory (`ContainerContentsRule` says it once), a presenter overriding
  `formatActionMethod()`, `formatRenderMethod()` or `formatSignalMethod()`, an alias whose target is no action.
  Unjudged arguments (unpacked, an array of unknown keys, a target reading its parameters whole or overriding
  `loadState()`) leave the destination judged and give no finding of their own: a value the target may read is no
  error, and PHPStan reports no unpacked argument either.
- A relative destination or an own signal of a linking class that may have subclasses (abstract, or open per the
  closed project's `Finality`) is read, in a closed project, once per class an object of it may be: itself where it is
  concrete and each concrete subclass of the class hierarchy (`LinkJudge::runtimeClasses()`), each as the class of the
  object; a finding of every one is certain, and its tip states the classes. An open project, a class outside the
  scanned set (a receiver typed as Nette's `Presenter`), a subclass PHPStan does not reflect (an anonymous class) and a
  generated or unknown test double of the class leave such a link unjudged (`linkingClassOpaque`, the reason in the
  tip).
- A receiver typed as a class Nette's `Presenter` extends (`Component`, `Control`) is read both as a presenter and as a
  component.
- A required parameter is missing only where nette/application throws: `isset()` of the argument fails (a `null`
  counts as missing) and no persistent parameter of that name can fill it. `isLinkCurrent()` and `canonicalize()` skip
  the check as Nette's `test` mode does; a component's own signal skips it, as the attaching presenter's state may fill
  it.
- A named argument is possibly undefined where neither the method, a persistent property nor a `#[Parameter]` property declares
  it and the target does not read it; `action`, `presenter`, `do`, `#` and keys of a subcomponent (`grid-x`) are
  Nette's. A read is a literal name in `getParameter()` or in an offset of `getParameters()` or `$this->params`
  (nullsafe calls too) anywhere in the target class, its parents below Nette's and its traits; for a signal the target
  is the component that handles it. A name not known statically, `getParameters()` or `$this->params` read whole and an
  own `loadState()` leave the target's named arguments unjudged. A receiver
  `$this->m()` or `$this->p` whose declared type can be neither a component nor a `Request` (the DI container) reads no
  request, and its type's files are tracked; any other receiver, one the syntax cannot type included, reads it.
  A literal name in `getQuery()` of any receiver is a read, as the parameter travels in the URL; the whole query is read
  by `getQuery()` of `getHttpRequest()` or of a property typed as the HTTP request only, as query builders have a method
  of that name.
- A `this` destination runs an unknown action of the linking presenter: a name is possibly undefined where no action or
  render method of it declares it, and only where no subclass may be the presenter; positional and missing arguments are
  not judged.
- The reads of a callee the target passes `$this` to are the target's reads (`PassedReads`): the function or method a
  call resolves to by a class name, `new`, `$this`, or the native type of `$this->p`, `$this->m()` or a parameter of the
  calling function, read on the parameter receiving the object, a local assigned it and a private property holding it,
  and followed into the calls it is passed on to, 16 calls deep; their files are tracked. A callee not known (an
  interface, an untyped receiver, a magic method, PHP's or Nette's own code taking a callback) and the object leaving
  otherwise (returned, put into an array or a property not private) leave the named arguments unjudged; Nette's and
  PHP's own code taking no callback reads nothing. A callee is read as the method of the declared class, not of a
  subclass overriding it. A read of an object the target never passes (a component's `getPresenter()`, a template's
  `$presenter`, an event handler Nette calls) is not seen.
- No undefined parameter is certain (`possiblyUndefinedParameter`), as no target has all its readers known from its own
  code. `getParameter()`, `getParameters()` and `getRequest()` are public and final, and Nette itself hands the object
  out: `Application::getPresenter()` and the `onPresenter` handlers give any service the presenter, each of its
  components and its template reach it, a component is held by its parent and its parameters are in the presenter's
  request under its path. Neither `final`, a class without components or a template, nor a closed project closes these
  ways; only the reads of the whole project, gathered in one index, would. An argument a followed read names is not
  reported, and one of a target whose reads cannot be told stays unjudged.
- A `mixed` argument is judged as PHPStan's `RuleLevelHelper` judges one: an explicit `mixed` only with
  `checkExplicitMixed`, an implicit one only with `checkImplicitMixed`, a union member as well as a whole argument.
  A benevolent union (an array key of no stated type) fits by its best member without `checkBenevolentUnionTypes`.
- `forward()` and `isLinkCurrent()` (`{ifCurrent}` too) on 3.2 and newer hand the destination to the link generator
  without parsing its URL parts: Nette splits a destination with `//`, `?` or `#` at its last `:` and reads the rest as
  the action (`'show?id=1'`, which the forwarded request refuses as no valid action name and `isLinkCurrent()` never
  matches) or the presenter name (`'//Front'`, an `InvalidLinkException`). Such a destination is `invalidDestination`,
  judged no further.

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
- The trace knows the action from `$this->action` and `getAction()`, the view from `$this->view` and `getView()`, and
  the `action` parameter of `$this` (`getParameter()`, an offset of `getParameters()` or `$this->params`) as the entry
  action once `run()` has set it, or no value where the entry action is `default`; a comparison it may equal loosely
  (numeric names, `''` or `'0'` with no value) is not decided. `NetteModel` decides these conditions. A statement
  writing `$this->params`, its `action` or a key not spelled leaves the parameter unknown from there on
  (`NetteModel::afterStatement()`, called by every set of trace hooks).
  `ActionParameter::decidedReads()` names the reads that leave the answer known: those in `if` and `elseif` conditions
  of `checkRequirements()`, `startup()` and `beforeRender()`, outside of closures. The trace may never enter a closure
  or another method (a callback, a dynamic call), whose response it then misses. A test keeps the two in step, as the
  layers keep them apart. Any other read of the `action` parameter by name in a
  class, parent or trait (`ParameterReads::readsAction()`: `'action'` or
  `ActionKey`/`ACTION_KEY` in `getParameter()` or an offset of `getParameters()` of any receiver, of `$this->params`,
  of the parameter of an own `loadState()`, of a local assigned the whole parameters, or of a parameter of a method of
  the hierarchy they are passed to, matched by the method's name and the position or the name of the argument, or of
  a callee `$this` is passed to, as `PassedReads` reads it) leaves
  the answer open, its files tracked. A whole `getParameters()` passed elsewhere does not: base presenters pass it on,
  and the check would be off for the whole application.

## Templates

- Latte compiles `{link}` and `n:href` to the control's `link()` and `{plink}` to the presenter's; the eliminator keeps
  them apart as `Helpers::uiLink()` and `Helpers::uiPresenterLink()`.
- The linking classes of a template link are the classes rendering the template, or any template it is reached from by
  whatever tag, through Nette's template factory, whatever variables its template class declares
  (`TemplateRenderers::linkingClassesOf()`, remembered per template, so a link costs no comparison of the classes):
  the factory gives Latte the `uiControl` and `uiPresenter` providers the tags link through, not the `$control`
  variable. Each is a reading in its own context (presenter or component), so a finding of a shared template is
  certain only where every renderer has it.
- A presenter link is made by the rendering presenter; where a control renders the template, or no class is known to,
  by an unknown presenter, even when the control's template declares `$presenter`: an absolute destination does not
  depend on it and is judged; a relative destination and a signal are `presenterOpaque`, also in a template no class
  renders (beside `orphanTemplate`). A template at the top of an include chain no renderer is known of is one more,
  unknown linking class, unless it is certainly an orphan: the link is judged for the known ones and reported as not
  checked for it, the tip naming the template (`TemplateRenderers::rootsWithoutRenderer()`). For a `{link}` the known
  renderers' findings stay as they are, certain ones included, beside `linkingClassOpaque`; for a `{plink}` the unknown
  presenter is a reading of its own, which makes them possible. A `{link}` of a template
  no class renders is `linkingClassOpaque`, except `{link this}`, which cannot be wrong.
- `isLinkCurrent()` and `{ifCurrent}` are presenter links in Nette's `test` mode; the eliminator keeps the arguments
  of `{ifCurrent}` as those of `Helpers::uiIsLinkCurrent()`. Latte 2 wraps them in one array, Latte 3.0 passes them
  as arguments, named ones by name: the eliminator makes those `Helpers::uiIsLinkCurrentNamed()` with their names and
  their values unpacked from an array, so the values stay analysed. A name `isLinkCurrent()` declares no parameter of
  is refused by PHP and reported (`ifCurrentNamedArgument`); with declared names only (`args`) the arguments are
  unknown.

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
