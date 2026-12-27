<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class ValuePhpdocReader extends Control
{

	public function render(): void
	{
		$this->template->value = Holder::result()->make();
		$this->template->setFile(__DIR__ . '/ValuePhpdocReader.latte');
		$this->template->render();
	}

}
