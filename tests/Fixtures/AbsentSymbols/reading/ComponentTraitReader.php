<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

class ComponentTraitReader extends Control
{

	use AbsentComponents;

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/ComponentTraitReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this->getComponent('made'));
		$this['other'];
	}

}
