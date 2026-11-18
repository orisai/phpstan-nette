<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use LogicException;
use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;
use RuntimeException;

final class SoundnessCatchFixture extends Control
{

	public function anUncaughtThrowReachesTheOuterCatch(): void
	{
		$input = new TextInput();
		try {
			$this->inner($input);
		} catch (LogicException $e) {
			$input->getForm();
		}
	}

	private function inner(TextInput $input): void
	{
		try {
			throw new LogicException();
		} catch (RuntimeException $e) {
			$this->addComponent($input, 'caught');
		}
	}

}
