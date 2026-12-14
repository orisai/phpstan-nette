<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject\App;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

/** Abstract, its subclass (OverridingBaseControl) overrides the helper. */
abstract class OverriddenBaseControl extends Control
{

	public function build(): void
	{
		$form = new Form();
		$input = new TextInput();
		$this->prepare($form, $input);
		$input->getForm();
	}

	protected function prepare(Form $form, TextInput $input): void
	{
		// Attaches nothing; an override may.
	}

}
