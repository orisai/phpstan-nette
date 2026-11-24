<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Stringable;

final class ParityStringable implements Stringable
{

	public function __toString(): string
	{
		return 's';
	}

}
