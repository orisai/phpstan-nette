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
		$renamed = self::NS . 'RowsRenamedControl';
		$old = self::NS . 'RowsRenamedOldControl';
		$guarded = self::NS . 'RowsGuardedControl';
		$none = static fn (string $class, string $factory): string => "No path holds it here, and $class declares no $factory().";
		$subclass = 'a method running after the constructor may add a child; a subclass may declare its factory';

		// Row 6: a parent reads only what the declared return type's class defines ('own', RowsChild's constructor).
		// RowsRenamedOldControl is an alias of RowsRenamedControl: both names answer alike (design-rulings.md 2026-12-11).
		return [
			["Component 'extra' does not exist on $renamed.", 11, $none($renamed, 'createComponentExtra')],
			["Component 'ghost' does not exist on $renamed.", 12, $none($renamed, 'createComponentGhost')],
			["Component 'nope' may not exist on $abstract.", 12, $open . 'a subclass may declare its factory' . $typed('nope')],
			["Component 'nope' does not exist on $renamed.", 13, $none($renamed, 'createComponentNope')],
			["Component 'guarded' does not exist on $guarded.", 14, $none($guarded, 'createComponentGuarded')],
			["Component 'inner' may not exist on $child.", 14, $open . $subclass . $typed('inner')],
			["Component 'constant' does not exist on $guarded.", 15, $none($guarded, 'createComponentConstant')],
			["Component 'extra' does not exist on $old.", 15, $none($old, 'createComponentExtra')],
			["Component 'some' may not exist on $child.", 15, $open . $subclass . $typed('some')],
			["Component 'ghost' does not exist on $old.", 16, $none($old, 'createComponentGhost')],
			["Component 'nope' does not exist on $old.", 17, $none($old, 'createComponentNope')],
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
