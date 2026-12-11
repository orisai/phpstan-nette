<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use function class_exists;

if (!class_exists(RowsGuardedChild::class, false)) {
	final class RowsGuardedChild extends RowsGuardedControl
	{

		protected function createComponentGuarded(): RowsLeaf
		{
			return new RowsLeaf();
		}

	}
}
