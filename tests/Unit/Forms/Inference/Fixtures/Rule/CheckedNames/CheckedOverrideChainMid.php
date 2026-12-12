<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;

class CheckedOverrideChainMid extends CheckedOverrideChain
{

	protected function createComponentForm(): UiForm
	{
		$form = new UiForm();
		$form->addText('name');

		return $form;
	}

}
