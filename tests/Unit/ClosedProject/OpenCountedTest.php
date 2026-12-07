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
		return [
			self::certain(),
			self::certain(),
			self::certain(),
			self::certain(),
			self::certain(),
			self::certain(),
			self::certain(),
		];
	}

}
