<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class RemovesExactly
{

	public function drop(Holding $holding): void
	{
		$holding->removeComponent($holding['form']);
	}

}
