<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures;

final class FixtureInvokableFilter
{

	public function __invoke(string $s): string
	{
		return $s;
	}

}
