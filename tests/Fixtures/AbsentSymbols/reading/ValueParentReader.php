<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class ValueParentReader extends Control
{

	public function render(): void
	{
		$this->template->value = HeirValue::make();
		$this->template->setFile(__DIR__ . '/ValueParentReader.latte');
		$this->template->render();
	}

}
