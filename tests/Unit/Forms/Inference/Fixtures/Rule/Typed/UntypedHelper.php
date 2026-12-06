<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

class UntypedHelper
{

	public function drop($holder): void
	{
		unset($holder['form']);
	}

	public function dropChild($holder, $child): void
	{
		$holder->removeComponent($child);
	}

}
