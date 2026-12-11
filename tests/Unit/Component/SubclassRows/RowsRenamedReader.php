<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\SubclassRows;

final class RowsRenamedReader
{

	public function read(RowsRenamedControl $new, RowsRenamedOldControl $old): void
	{
		$new['kept']->getName();
		$new['extra']->getName();
		$new['ghost']->getName();
		$new['nope']->getName();
		$old['kept']->getName();
		$old['extra']->getName();
		$old['ghost']->getName();
		$old['nope']->getName();
	}

}
