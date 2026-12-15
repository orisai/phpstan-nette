<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Fixtures\MissingAlias;

final class MissingAliasReader
{

	public function read(MissingAliasControl $control): void
	{
		$control['child']->getName();
	}

}
