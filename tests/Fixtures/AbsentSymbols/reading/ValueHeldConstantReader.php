<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

class ValueHeldConstantReader extends Control
{

	public function render(): void
	{
		$this->template->value = Holder::Value;
		$this->template->setFile(__DIR__ . '/ValueHeldConstantReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType(Holder::Value);
	}

}
