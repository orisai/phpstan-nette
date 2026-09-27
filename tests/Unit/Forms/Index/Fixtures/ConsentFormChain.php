<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

/**
 * A cross-file pass-through chain (the ConsentForm production shape): the createComponent registers
 * an array-callable handler, the handler hands its form to a helper method declared in a trait living
 * in a SEPARATE file (ConsentFormPersistHelper). The store→read seam could not resolve the helper
 * param cold (the registration and the pass-through are collected in an order the reader could race);
 * the index folds both up front, so the helper param resolves closed end-to-end regardless of file
 * order.
 */
class ConsentFormChain
{

	use ConsentFormPersistHelper;

	public function createComponentGdpr(): AppForm
	{
		$form = new AppForm();
		$form->addCheckbox('agreement');
		$form->addText('note');
		$form->onSuccess[] = [$this, 'gdprSucceeded'];

		return $form;
	}

	public function gdprSucceeded(AppForm $form): void
	{
		$this->persistAgreement($form);
	}

}
