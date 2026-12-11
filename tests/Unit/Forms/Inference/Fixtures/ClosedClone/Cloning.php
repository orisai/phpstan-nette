<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedClone;

final class Cloning
{

	public function lone(LoneHolding $holding): LoneHolding
	{
		return clone $holding;
	}

	public function base(BaseHolding $holding): BaseHolding
	{
		return clone $holding;
	}

}
