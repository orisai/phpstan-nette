<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class Invokable
{

	/**
	 * @param mixed $value
	 */
	public function __invoke($value): void
	{
		mark('invoked', $value);
	}

}
