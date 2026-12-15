<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Tags;

final class TagDynamicChildMacros extends TagDynamicMacros
{

	/**
	 * @param mixed $compiler
	 */
	public static function install($compiler, string $name = 'dynamic'): void
	{
		parent::install($compiler, $name);
		$compiler->addMacro('child', 'echo 2;');
	}

}
