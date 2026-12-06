<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class GivesForwarded
{

	public function give(Holding $holding, DeepHelper $helper): void
	{
		$helper->forward($holding);
	}

}
