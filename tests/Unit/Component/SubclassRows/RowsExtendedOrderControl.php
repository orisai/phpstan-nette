<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

final class RowsExtendedOrderControl extends RowsOrderControl
{

	public function __construct()
	{
		// The parent's constructor, adding 'note', does not run.
	}

	protected function createComponentEmail(): RowsLeaf
	{
		return new RowsLeaf();
	}

}
