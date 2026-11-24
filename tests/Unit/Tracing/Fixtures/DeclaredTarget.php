<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures;

final class DeclaredTarget
{

	public function next(): self
	{
		return $this;
	}

	/**
	 * @return static
	 */
	public static function make(): self
	{
		return new static();
	}

}
