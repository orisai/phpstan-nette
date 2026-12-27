<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

class FormTraitReader extends Control
{

	use AbsentFields;

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$this->addFields($form);

		return $form;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/FormTraitReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this['form']->getValues('array'));
	}

}
