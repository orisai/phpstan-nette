<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * The shared-partial shape for the type checks: the same component names, each one of the other kind; `address` is a
 * control this template addresses correctly, `send` a container.
 */
final class TypeDivergentRenderer
{

	public function createComponentSimpleForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('name');
		$form->addText('address');
		$form->addContainer('email');
		$form->addContainer('send');

		return $form;
	}

}
