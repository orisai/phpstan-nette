<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Form as UiForm;

class ClosedOverrideChainMid extends ClosedOverrideChain
{

	protected function createComponentForm(): UiForm
	{
		$form = new UiForm();
		$form->addText('name');

		return $form;
	}

}
