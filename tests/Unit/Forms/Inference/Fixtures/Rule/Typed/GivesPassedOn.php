<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class GivesPassedOn
{

	public function give(Holding $holding, PassingHelper $helper): void
	{
		$helper->forward($holding);
	}

}
