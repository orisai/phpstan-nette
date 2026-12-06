<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Forms\Controls\Button;

final class GivesComponent
{

	public function give(Holding $holding, UntypedHelper $helper): void
	{
		$helper->drop($holding);
	}

	public function giveOther(Removing $removing, Button $button, UntypedHelper $helper): void
	{
		$helper->drop($removing);
		$helper->dropChild($removing, $button);
		$helper->drop('data');
	}

}
