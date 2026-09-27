<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Helpers;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BasicFormControl;

final class VBuilderChainNonFormControlInner extends BasicFormControl
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addHidden('id');

		return $form;
	}

}

interface VBuilderChainNonFormControlFactory
{

	public function create(): VBuilderChainNonFormControlInner;

}
