<?php declare(strict_types = 1);

// The models of Nette\Forms\Controls\BaseControl (nette/forms 3.1 and 3.2) the trace runs in place of its bodies
// (BodyModels). Parsed, never loaded. Pinned against the package by NetteFormsBodyModelTest.

namespace OriPhpstan\Nette\Models;

final class NetteFormsBaseControl
{

	// Creates no child: sets the caption, the rules and the value, and loads the submitted value once attached to a
	// submitted form. The rules are given the control, as the body gives them.
	public function __construct($caption = null)
	{
		$this->caption = $caption;
		$this->rules = new \Nette\Forms\Rules($this);
		$this->setValue(null);
		$this->monitor(\Nette\Forms\Form::class, function (\Nette\Forms\Form $form): void {
			if (!$this->isDisabled() && $form->isAnchored() && $form->isSubmitted()) {
				$this->loadHttpData();
			}
		});
	}

}
