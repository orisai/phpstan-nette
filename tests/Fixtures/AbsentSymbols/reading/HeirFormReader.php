<?php declare(strict_types = 1);

use function PHPStan\dumpType;

class HeirFormReader
{

	public function read(): void
	{
		dumpType(HeirForm::told());
	}

}
