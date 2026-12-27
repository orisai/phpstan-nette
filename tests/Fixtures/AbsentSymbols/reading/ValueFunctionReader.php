<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class ValueFunctionReader extends Control
{

	public function render(): void
	{
		$this->template->value = absent_value();
		$this->template->setFile(__DIR__ . '/ValueFunctionReader.latte');
		$this->template->render();
	}

}
