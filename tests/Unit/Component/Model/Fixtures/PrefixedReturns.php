<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Model\Fixtures;

final class PrefixedReturns
{

	/**
	 * @return static
	 */
	public function plain()
	{
		return $this;
	}

	/**
	 * @phpstan-return $this
	 */
	public function prefixed()
	{
		return $this;
	}

	/**
	 * @phpstan-return $this
	 */
	public function overridden(): object
	{
		return $this;
	}

	/**
	 * @return static
	 * @phpstan-return object
	 */
	public function other()
	{
		return $this;
	}

}
