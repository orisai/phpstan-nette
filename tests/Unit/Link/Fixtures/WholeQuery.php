<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

final class WholeQuery
{

	public function getQuery(): string
	{
		return 'SELECT 1';
	}

}
