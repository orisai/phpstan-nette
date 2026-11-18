<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class SoundnessAttachmentFixture extends Control
{

	public function aFirstClassCallableInvokedInPlaceAttaches(): void
	{
		$input = new TextInput();
		$this->attach(...)($input);
		$input->getForm();
	}

	public function aFirstClassCallableInvokedThroughALocalMayAttach(): void
	{
		$input = new TextInput();
		$attach = $this->attach(...);
		$attach($input);
		$input->getForm();
	}

	public function aFirstClassCallableCreatedOnlyAttachesNothing(): void
	{
		$input = new TextInput();
		$attach = $this->attach(...);
		$input->getForm();
	}

	public function aFinallyBlockRunsOnTheReturn(): void
	{
		$input = new TextInput();
		try {
			return;
		} finally {
			$input->getForm();
		}
	}

	private function attach(IComponent $component): void
	{
		$this->addComponent($component, 'attached');
	}

}
