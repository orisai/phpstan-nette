<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class ClosedOverrideRequiredText extends ClosedOverrideRequired
{

	protected function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}
