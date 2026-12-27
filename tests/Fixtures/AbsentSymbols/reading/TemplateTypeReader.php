<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class TemplateTypeReader extends Control
{

	public function render(): void
	{
		$this->template->value = 1;
		$this->template->setFile(__DIR__ . '/TemplateTypeReader.latte');
		$this->template->render();
	}

}
