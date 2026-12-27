<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class ValueConstantReader extends Control
{

	public function render(): void
	{
		$this->template->value = ABSENT_VALUE;
		$this->template->setFile(__DIR__ . '/ValueConstantReader.latte');
		$this->template->render();
	}

}
