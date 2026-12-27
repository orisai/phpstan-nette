<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class TemplateImportReader extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/TemplateImportReader.latte');
		$this->template->render();
	}

}
