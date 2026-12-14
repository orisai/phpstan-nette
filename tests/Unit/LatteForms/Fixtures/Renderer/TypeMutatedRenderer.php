<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * A builder complete on its own terms whose form is reached from outside, which may remove as well as add.
 */
final class TypeMutatedRenderer
{

	public function createComponentTypedForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('email');
		$form->addContainer('address');

		return $form;
	}

}
