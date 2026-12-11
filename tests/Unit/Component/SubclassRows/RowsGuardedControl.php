<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use Nette\Application\UI\Control;

// Its subclasses are declared under guards that are no literal (RowsGuardedChild, RowsConstantGuardedChild): read as
// code that may run, unlike RowsDeadOrderControl's `if (false)` (design-rulings.md 2026-12-11).
class RowsGuardedControl extends Control
{

	public function render(): void
	{
		$this['guarded']->getName();
		$this['constant']->getName();
	}

}
