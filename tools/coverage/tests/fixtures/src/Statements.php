<?php declare(strict_types = 1);

namespace Fixture;

final class Statements
{

	public function condition(?int $value, int $limit = 10): bool
	{
		if ($value !== null
			&& $value > 0
			&& $value < $limit
		) {
			return true;
		}

		return false;
	}

	public function label(int $value): int
	{
		switch ($value) {
			case PHP_INT_SIZE:
				return 2;
			default:
				return 0;
		}
	}

	private function __construct()
	{
	}

}
