<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject;

final class OpenCountedTest extends ClosedProjectCombinationCase
{

	protected static function projectType(): string
	{
		return 'open';
	}

	protected static function countsTestDoubles(): bool
	{
		return true;
	}

	protected static function expected(): array
	{
		// BothControl, FakedControl, HelperBaseControl, HelperControl, MockedControl, OverriddenBaseControl,
		// OverriddenControl: evidence of a subclass counts as in a closed project, its absence proves nothing (no tip).
		return [
			self::possible(),
			self::possible(),
			self::certain(),
			self::certain(),
			self::possible(),
			self::possible(),
			self::possible(),
		];
	}

}
