<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

final class DoubleExistenceClosedCountedTest extends DoubleExistenceCase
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
		$faked = self::NS . 'App\\FakedControl';
		$fake = self::NS . 'Tests\\FakeFakedControl';
		$mocked = self::NS . 'App\\MockedControl';

		// The hand-written double declaring the factory is a reason; the generated one never is (R3), its class's name
		// stays certainly missing.
		return [
			[
				"Component 'faked' may not exist on $faked.",
				13,
				"The container may hold children the analysis does not name: the subclass $fake may hold it; the subclass"
					. " $fake declares createComponentFaked(). Check isset(\$container['faked']) before reading it.",
			],
			self::missing('MockedControl', 'mocked', 14, "no subclass of $mocked declares createComponentMocked()."),
			self::missing('FakedControl', 'nope', 14, "no subclass of $faked declares createComponentNope()."),
		];
	}

}
