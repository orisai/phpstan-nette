<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;

final class SoundnessAttachment84Fixture extends Control
{

	public ?TextInput $attached = null {
		set {
			if ($value !== null) {
				$this->addComponent($value, 'hooked');
			}

			$this->attached = $value;
		}
	}

	public ?TextInput $plain = null;

	public function aSetHookAttaches(): void
	{
		$input = new TextInput();
		$this->attached = $input;
		$input->getForm();
	}

	public function aPlainPropertyDoesNotAttach(): void
	{
		$input = new TextInput();
		$this->plain = $input;
		$input->getForm();
	}

}
