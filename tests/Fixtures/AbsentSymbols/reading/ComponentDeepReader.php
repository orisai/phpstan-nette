<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

class ComponentDeepReader extends Control
{

	protected function createComponentX(): Control
	{
		$x = new Known();
		Builder::attach($x);

		return $x;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/ComponentDeepReader.latte');
		$this->template->render();
	}

	public function check(): void
	{
		dumpType($this['x']['made']);
	}

}
