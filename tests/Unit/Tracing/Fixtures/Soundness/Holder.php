<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class Holder
{

	public function __construct(
		public Traced $held,
	)
	{
	}

}
