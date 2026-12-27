<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class ValueStaticCallReader extends Control
{

	public function render(): void
	{
		$this->template->value = AbsentValue::make();
		$this->template->setFile(__DIR__ . '/ValueStaticCallReader.latte');
		$this->template->render();
	}

}
