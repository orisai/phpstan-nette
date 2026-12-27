<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class GivesNotPassedOn
{

	public function give(Holding $holding, Removing $removing, PassingHelper $helper): void
	{
		$helper->forward($removing);
		$helper->forwardTyped($removing);
		$helper->forwardAsData($holding);
	}

}
