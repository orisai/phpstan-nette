<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

final class RowsRenamedChild extends RowsRenamedOldControl
{

	protected function createComponentExtra(): RowsLeaf
	{
		return new RowsLeaf();
	}

}
