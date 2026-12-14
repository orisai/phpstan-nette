<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * A builder complete on its own terms whose form gains a component elsewhere (OutsideMutator, ParentPresenterReplica).
 */
final class ExternallyMutatedRenderer
{

	public function createComponentSupplierForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('name');
		$form->addText('country');

		return $form;
	}

}
