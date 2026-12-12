<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;

final class CheckedOverrideRequiredForm extends CheckedOverrideRequired
{

	protected function createComponentForm(): IComponent
	{
		return new UiForm();
	}

}
