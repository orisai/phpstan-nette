<?php declare(strict_types = 1);

namespace Fixture;

final class TwoBlocks
{

	public function first(bool $a): int
	{
		// @codeCoverageIgnoreStart the first reason
		if ($a) {
			return 1;
		}

		// @codeCoverageIgnoreEnd
		return 0;
	}

	public function between(): int
	{
		return 2;
	}

	public function second(bool $b): int
	{
		// @codeCoverageIgnoreStart the second reason
		if ($b) {
			return 3;
		}

		// @codeCoverageIgnoreEnd
		return 4;
	}

}
