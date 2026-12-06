<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject;

final class ClosedCountedTest extends ClosedProjectCombinationCase
{

	protected static function projectType(): string
	{
		return 'closed';
	}

	protected static function countsTestDoubles(): bool
	{
		return true;
	}

	protected static function expected(): array
	{
		// BothControl, FakedControl, HelperControl, MockedControl, OverriddenControl.
		return [
			self::possible(),
			self::possible(),
			self::certain(self::closedTip('HelperControl')),
			self::possible(),
			self::possible(),
		];
	}

}
