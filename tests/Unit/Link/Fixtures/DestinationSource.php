<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

final class DestinationSource
{

	public function missing(): string
	{
		return Destinations::MISSING;
	}

}
