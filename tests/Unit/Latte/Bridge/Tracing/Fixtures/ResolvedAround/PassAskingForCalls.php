<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing\Fixtures\ResolvedAround;

function answered(int $number): string
{
	return (string) $number;
}

final class PassAskingForCalls
{

	public function two(): void
	{
		$first = answered(1);
		$second = answered(2);
	}

	public function one(): void
	{
		$only = answered(3);
	}

}
