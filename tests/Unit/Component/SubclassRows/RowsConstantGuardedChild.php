<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use const PHP_VERSION_ID;

if (PHP_VERSION_ID > 0) {
	final class RowsConstantGuardedChild extends RowsGuardedControl
	{

		protected function createComponentConstant(): RowsLeaf
		{
			return new RowsLeaf();
		}

	}
}
