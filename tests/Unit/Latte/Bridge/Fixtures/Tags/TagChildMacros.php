<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

final class TagChildMacros extends TagMacros
{

	/**
	 * @param mixed $compiler
	 */
	public static function install($compiler): void
	{
		parent::install($compiler);
		$compiler->addMacro('child', 'echo 2;');
	}

}
