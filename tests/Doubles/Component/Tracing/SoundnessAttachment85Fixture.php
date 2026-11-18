<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class SoundnessAttachment85Fixture extends Control
{

	public function aPipeAttaches(): void
	{
		$input = new TextInput();
		$input |> $this->attach(...);
		$input->getForm();
	}

	public function aPipeToAMethodNotAttaching(): void
	{
		$input = new TextInput();
		$input |> $this->describe(...);
		$input->getForm();
	}

	private function attach(IComponent $component): void
	{
		$this->addComponent($component, 'piped');
	}

	private function describe(IComponent $component): string
	{
		return $component->getName() ?? '';
	}

}
