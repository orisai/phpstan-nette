<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * Declares the component name SelfMutatingRenderer's is mutated under; keyed on (class, component), it stays closed.
 */
final class UntouchedRenderer
{

	public function createComponentLateForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('early');

		return $form;
	}

}
