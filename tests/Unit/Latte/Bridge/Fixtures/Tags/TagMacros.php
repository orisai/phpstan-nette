<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

class TagMacros
{

	/**
	 * @param mixed $compiler
	 */
	public static function install($compiler): void
	{
		$compiler->addMacro('base', 'echo 1;');
	}

}
