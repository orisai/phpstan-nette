<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class CheckedOverrideAbstractMixedText extends CheckedOverrideAbstractMixed
{

	protected function createComponentForm(): IComponent
	{
		return new TextInput();
	}

}
