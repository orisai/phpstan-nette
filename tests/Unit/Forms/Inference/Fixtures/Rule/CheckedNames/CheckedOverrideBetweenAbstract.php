<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;

abstract class CheckedOverrideBetweenAbstract extends CheckedOverrideBetween
{

	protected function createComponentForm(): UiForm
	{
		$form = new UiForm();
		$form->addText('name');

		return $form;
	}

}
