<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

final class SubclassRowsOpenExistenceTest extends SubclassRowsExistenceCase
{

	protected static function projectType(): string
	{
		return 'open';
	}

	protected static function expected(): array
	{
		$open = 'The container may hold children the analysis does not name: ';
		$check = static fn (string $name): string => ". Check isset(\$container['$name']) before reading it.";
		$typed = static fn (string $name): string => ". Check isset(\$container['$name']) before reading it, or type the"
			. ' value as the subclass declaring it.';
		$child = self::NS . 'RowsChild';
		$order = self::NS . 'RowsOrderControl';
		$extended = self::NS . 'RowsExtendedOrderControl';
		$abstract = self::NS . 'RowsAbstractControl';
		$subclass = 'a method running after the constructor may add a child; a subclass may declare its factory';

		// Row 6: a parent reads only what the declared return type's class defines ('own', RowsChild's constructor).
		return [
			["Component 'nope' may not exist on $abstract.", 12, $open . 'a subclass may declare its factory' . $typed('nope')],
			["Component 'inner' may not exist on $child.", 14, $open . $subclass . $typed('inner')],
			["Component 'some' may not exist on $child.", 15, $open . $subclass . $typed('some')],
			["Component 'note' may not exist on $order.", 18, $open . "the subclass $extended may not hold it" . $check('note')],
			[
				"Component 'email' does not exist on $order.",
				19,
				"No path holds it here, and $order declares no createComponentEmail().",
			],
			[
				"Component 'nope' does not exist on $order.",
				20,
				"No path holds it here, and $order declares no createComponentNope().",
			],
			// A parent reads only what it or its parents define, not a subclass's own add (design-rulings.md 2026-12-11).
			[
				"Component 'summary' does not exist on $order.",
				21,
				"No path holds it here, and $order declares no createComponentSummary().",
			],
		];
	}

}
