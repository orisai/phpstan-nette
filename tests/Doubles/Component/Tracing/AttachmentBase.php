<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

abstract class AttachmentBase extends Control
{

	// An override in a subclass may attach where this does not, so the access may throw, not always.
	public function overridableHelperLeavesItPossiblyDetached(): void
	{
		$input = new TextInput();
		$this->prepare($input);
		$input->getForm();
	}

	// The implementation of an abstract hook is not read here.
	public function abstractHookLeavesItPossiblyDetached(): void
	{
		$input = new TextInput();
		$this->configure($input);
		$input->getForm();
	}

	protected function prepare(IComponent $component): void
	{
	}

	protected function attachInBase(IComponent $component): void
	{
		$this->addComponent($component, 'inBase');
	}

	abstract protected function configure(IComponent $component): void;

}
