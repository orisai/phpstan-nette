<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

final class DoubleExistenceClosedUncountedTest extends DoubleExistenceCase
{

	protected static function projectType(): string
	{
		return 'closed';
	}

	protected static function countsTestDoubles(): bool
	{
		return false;
	}

	protected static function expected(): array
	{
		$faked = self::NS . 'App\\FakedControl';
		$mocked = self::NS . 'App\\MockedControl';
		$uncounted = static fn (string $class): string => "no class extends $class. Its test doubles are not counted.";

		// Neither double counts, the hand-written one in the analysed test code neither (it did as a subclass of the adds
		// index until 2026-12-11).
		return [
			self::missing('FakedControl', 'faked', 13, $uncounted($faked)),
			self::missing('MockedControl', 'mocked', 14, $uncounted($mocked)),
			self::missing('FakedControl', 'nope', 14, $uncounted($faked)),
		];
	}

}
