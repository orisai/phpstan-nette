<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use Nette\Application\UI\Control;

abstract class RowsAbstractFactoryControl extends Control
{

	public function render(): void
	{
		$this['grid']->getName();
		$this['grid']['own']->getName();
		$this['grid']['inner']->getName();
		$this['grid']['some']->getName();
	}

	abstract protected function createComponentGrid(): RowsChild;

}
