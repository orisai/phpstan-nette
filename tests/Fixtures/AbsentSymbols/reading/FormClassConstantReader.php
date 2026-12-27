<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

class FormClassConstantReader extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText(AbsentNames::Made);

		return $form;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/FormClassConstantReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this['form']->getValues('array'));
	}

}
