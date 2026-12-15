<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

final class TagRootMacros
{

	/**
	 * @param mixed $compiler
	 */
	public static function install($compiler): void
	{
		parent::install($compiler);
	}

}
