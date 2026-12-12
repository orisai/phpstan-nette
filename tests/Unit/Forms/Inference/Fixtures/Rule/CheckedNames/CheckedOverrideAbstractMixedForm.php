<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;

final class CheckedOverrideAbstractMixedForm extends CheckedOverrideAbstractMixed
{

	protected function createComponentForm(): IComponent
	{
		return new UiForm();
	}

}
