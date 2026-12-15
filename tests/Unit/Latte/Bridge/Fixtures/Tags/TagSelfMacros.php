<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

final class TagSelfMacros
{

	/**
	 * @param mixed $compiler
	 */
	public static function install($compiler, string $method = 'prepare'): void
	{
		$compiler->$method();
		$compiler->addMacro('own', 'echo 1;');
	}

}
