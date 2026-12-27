<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

class FormFactoryReader extends Control
{

	protected function createComponentForm(): Form
	{
		return AbsentFactory::create();
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/FormFactoryReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this['form']->getValues('array'));
	}

}
