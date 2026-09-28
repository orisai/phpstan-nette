<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

final class NexusManageRenderer extends PairingControl
{

	public function createComponentNexusForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('title');
		$form->addSubmit('save');

		return $form;
	}

}
