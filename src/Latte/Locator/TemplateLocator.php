<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Locator;

interface TemplateLocator
{

	/**
	 * @return list<string>
	 */
	public function getCalls(): array;

	public function locate(LocatorCall $call): ?LocatedTemplates;

}
