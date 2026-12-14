<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

// A declaration that never runs, without an alias, is no class: RowsOrderControl's
// 'nope' stays certainly missing.
if (false) {
	final class RowsDeadOrderControl extends RowsOrderControl
	{

		protected function createComponentNope(): RowsLeaf
		{
			return new RowsLeaf();
		}

		protected function createComponentSummary(): RowsLeaf
		{
			return new RowsLeaf();
		}

	}
}
