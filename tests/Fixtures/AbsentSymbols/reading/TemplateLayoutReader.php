<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class TemplateLayoutReader extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/TemplateLayoutReader.latte');
		$this->template->render();
	}

}
