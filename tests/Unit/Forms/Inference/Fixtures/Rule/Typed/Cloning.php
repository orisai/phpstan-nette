<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class Cloning
{

	public function copy(Holding $holding): Holding
	{
		return clone $holding;
	}

}
