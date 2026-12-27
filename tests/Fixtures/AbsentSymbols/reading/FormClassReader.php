<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

class FormClassReader extends Control
{

	protected function createComponentForm(): Form
	{
		return new AbsentForm();
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/FormClassReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this['form']->getValues('array'));
	}

}
