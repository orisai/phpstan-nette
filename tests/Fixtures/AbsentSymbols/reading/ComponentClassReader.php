<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

class ComponentClassReader extends Control
{

	protected function createComponentX(): AbsentChild
	{
		return new AbsentChild();
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/ComponentClassReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this->getComponent('x')['made']);
	}

}
