<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * This form is handed, array-wrapped, to a callee no fold sees declared: no callee fact means assumed clean.
 */
final class UnscannedCalleeRenderer extends PairingControl
{

	public function createComponentUnscannedForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('early');

		return $form;
	}

}
