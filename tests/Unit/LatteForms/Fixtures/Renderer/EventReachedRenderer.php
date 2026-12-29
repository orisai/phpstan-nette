<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * The renderer half of the event hand-over: the form is handed to $this->onReach(), a property holding callables.
 *
 * @orisai-nette-component-generic
 */
final class EventReachedRenderer extends PairingControl
{

	public function createComponentEventForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('early');

		return $form;
	}

}
