<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class TemplateFileReader extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/absent-view.latte');
		$this->template->value = 1;
		$this->template->render();
	}

}
