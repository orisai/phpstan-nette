<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class TemplateStaticReader extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/TemplateStaticReader.latte');
		$this->template->render();
	}

}
