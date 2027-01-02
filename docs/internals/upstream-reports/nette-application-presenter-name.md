# nette/application: the presenter name of a class

Draft of a feature request for nette/application.

> **Title:** An official way from a presenter class to its name
>
> `IPresenterFactory::getPresenterClass()` maps a presenter name to a class. The inverse,
> `PresenterFactory::unformatPresenterClass()`, was deprecated and then removed in 3.2, and nothing replaced it.
>
> Tools need it: a static analyser resolving the relative link `Detail:show` of a presenter class needs its module, one
> pairing presenters with `formatTemplateFiles()` its name; the same goes for IDE plugins, route and sitemap listings.
> Each of them reads the private `$mapping` by reflection and repeats the mask rules (`**` since 3.2.3, the default
> mapping of 3.3), which breaks with every change of the rules and ignores factories of other packages.
>
> Proposal: a method of `PresenterFactory`, and optionally a small interface other factories can implement:
>
> ```php
> /** Returns the presenter name mapped to the class, or null if the mapping gives it no name. */
> public function getPresenterName(string $class): ?string;
> ```
>
> - It returns a name only when `formatPresenterClass($name)` gives the class back.
> - It does not load the class.
> - Where more names map to the class, the one of the most specific module wins.
>
> I can send a pull request with tests for string and array masks, `**`, modules and the default mapping.
