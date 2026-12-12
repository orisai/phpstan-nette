<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class ClosedOverrideNonFormSub extends ClosedOverrideNonForm
{

	protected function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}
