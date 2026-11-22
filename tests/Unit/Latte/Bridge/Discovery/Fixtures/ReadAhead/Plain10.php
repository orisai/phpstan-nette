<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\ReadAhead;

final class Plain10
{

	public function value(): int
	{
		return strlen((string) 10);
	}

}
