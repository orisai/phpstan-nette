<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;

final class CheckedOpenOverride extends CheckedOpen
{

	protected function createComponentForm(): UiForm
	{
		$form = new UiForm();
		$form->addComponent(new TextInput(), 'inner');

		return $form;
	}

}
