<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

class TagDynamicMacros
{

	/**
	 * @param mixed $compiler
	 */
	public static function install($compiler, string $name = 'dynamic'): void
	{
		$compiler->addMacro($name, 'echo 1;');
	}

}
