<?php declare(strict_types = 1);

// phpcs:disable PSR1.Files.SideEffects.FoundWithSymbols

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

use function class_alias;

class_alias(RowsRenamedControl::class, RowsRenamedOldControl::class);
if (false) {
	class RowsRenamedOldControl extends RowsRenamedControl
	{

		protected function createComponentGhost(): RowsLeaf
		{
			return new RowsLeaf();
		}

	}
}
