<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

final class DoubleExistenceOpenUncountedTest extends DoubleExistenceCase
{

	protected static function projectType(): string
	{
		return 'open';
	}

	protected static function countsTestDoubles(): bool
	{
		return false;
	}

	protected static function expected(): array
	{
		// A concrete class reads only what it or its parents define (design-rulings.md 2026-12-08), counted doubles or not.
		return [
			self::missing('FakedControl', 'faked', 13),
			self::missing('MockedControl', 'mocked', 14),
			self::missing('FakedControl', 'nope', 14),
		];
	}

}
