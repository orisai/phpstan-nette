<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject;

final class ClosedUncountedTest extends ClosedProjectCombinationCase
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
		return [
			self::certain(self::closedTip('BothControl', true)),
			self::certain(self::closedTip('FakedControl', true)),
			self::certain(self::closedTip('HelperBaseControl')),
			self::certain(self::closedTip('HelperControl')),
			self::certain(self::closedTip('MockedControl', true)),
			self::possible(),
			self::possible(),
		];
	}

}
