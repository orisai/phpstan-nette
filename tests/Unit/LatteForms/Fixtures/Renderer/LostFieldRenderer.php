<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

// A removal of a name the trace cannot read: what it takes away can be added back as anything, so a
// component the shape lists may be something else at runtime - unlike a dynamic add, which can never
// rebind a name (addComponent throws on a duplicate).
final class LostFieldRenderer
{

	private string $gone;

	public function __construct(string $gone)
	{
		$this->gone = $gone;
	}

	// The same names ClosedRenderer's simpleForm carries, under the same removal: a second linked
	// renderer that resolves the form but can say nothing about what its components ARE.
	public function createComponentSimpleForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('name');
		$form->addText('email');
		$form->addSubmit('send');
		$address = $form->addContainer('address');
		$address->addText('street');
		$form->removeComponent($form[$this->gone]);

		return $form;
	}

	public function createComponentLostForm(): PairingForm
	{
		$form = new PairingForm();
		$form->addText('email');
		$form->addContainer('address');
		$form->removeComponent($form[$this->gone]);

		return $form;
	}

}
