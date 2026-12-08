<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use Nette\Application\UI\Control;

abstract class RowsAbstractControl extends Control
{

	public function render(): void
	{
		$this['nope']->getName();
	}

}
