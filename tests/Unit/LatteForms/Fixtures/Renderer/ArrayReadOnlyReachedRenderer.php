<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * The negative control of the array unwrap: the same literal-array hand-over to a callee that only reads its elements.
 *
 * @orisai-nette-component-generic
 */
final class ArrayReadOnlyReachedRenderer extends PairingControl
{

	public function createComponentArrayReadOnlyForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('early');

		return $form;
	}

}
