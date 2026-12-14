<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

/**
 * Whether walked facts qualify their class: the walk resolves a template class only for a qualifying one.
 */
final class Qualification
{

	private function __construct()
	{
	}

	/**
	 * @phpstan-assert-if-true !null $facts->getTemplateClass()
	 */
	public static function qualifies(PhpRenderFacts $facts): bool
	{
		return $facts->getTemplateClass() !== null;
	}

}
