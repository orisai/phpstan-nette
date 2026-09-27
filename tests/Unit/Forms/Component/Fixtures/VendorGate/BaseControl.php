<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\VendorGate;

use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

abstract class BaseControl extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('note')->setRequired();
		$form->onSuccess[] = [$this, 'formSucceeded'];

		return $form;
	}

	abstract protected function formSucceeded(AppForm $form): void;

}
