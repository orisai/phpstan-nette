<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class ValueDeepReader extends Control
{

	public function render(): void
	{
		$this->template->value = 1;
		Builder::give($this->template);
		$this->template->setFile(__DIR__ . '/ValueDeepReader.latte');
		$this->template->render();
	}

}
