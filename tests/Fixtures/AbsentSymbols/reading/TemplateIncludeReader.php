<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class TemplateIncludeReader extends Control
{

	public function render(): void
	{
		$this->template->value = 1;
		$this->template->setFile(__DIR__ . '/TemplateIncludeReader.latte');
		$this->template->render();
	}

}
