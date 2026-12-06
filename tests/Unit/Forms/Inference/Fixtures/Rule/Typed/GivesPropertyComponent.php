<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class GivesPropertyComponent
{

	public function give(Holding $holding, UntypedPropertySetter $setter): void
	{
		$setter->setHolder($holding);
	}

}
