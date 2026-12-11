<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

final class SubclassRowsClosedExistenceTest extends SubclassRowsExistenceCase
{

	protected static function projectType(): string
	{
		return 'closed';
	}

	protected static function expected(): array
	{
		$open = 'The container may hold children the analysis does not name: ';
		$check = static fn (string $name): string => ". Check isset(\$container['$name']) before reading it.";
		$child = self::NS . 'RowsChild';
		$order = self::NS . 'RowsOrderControl';
		$extended = self::NS . 'RowsExtendedOrderControl';
		$summary = self::NS . 'RowsSummaryOrderControl';
		$abstract = self::NS . 'RowsAbstractControl';
		$renamed = self::NS . 'RowsRenamedControl';
		$old = self::NS . 'RowsRenamedOldControl';
		$renamedChild = self::NS . 'RowsRenamedChild';
		$guarded = self::NS . 'RowsGuardedControl';
		$guardedChild = self::NS . 'RowsGuardedChild';
		$constant = self::NS . 'RowsConstantGuardedChild';
		$extra = $open . "the subclass $renamedChild may hold it; the subclass $renamedChild declares createComponentExtra()"
			. $check('extra');
		$oldTip = static fn (string $factory): string => "No path holds it here, and $old declares no $factory()."
			. " Closed project: no subclass of $renamed declares $factory().";
		$tip = static fn (string $class, string $factory): string => "No path holds it here, and $class declares no"
			. " $factory(). Closed project: no subclass of $class declares $factory().";

		// Row 6: the children of an abstract factory's child are what every concrete subclass's factory adds ('inner'),
		// possibly what some add ('some').
		// RowsRenamedOldControl is an alias of RowsRenamedControl, its declaration under `if (false)` (declaring
		// createComponentGhost()) never runs: both names answer alike (design-rulings.md 2026-12-11).
		return [
			["Component 'extra' may not exist on $renamed.", 11, $extra],
			["Component 'ghost' does not exist on $renamed.", 12, $tip($renamed, 'createComponentGhost')],
			["Component 'nope' does not exist on $abstract.", 12, $tip($abstract, 'createComponentNope')],
			["Component 'nope' does not exist on $renamed.", 13, $tip($renamed, 'createComponentNope')],
			// A guard that is no literal is read as code that may run (RowsGuardedChild, RowsConstantGuardedChild).
			[
				"Component 'guarded' may not exist on $guarded.",
				14,
				$open . "the subclass $guardedChild may hold it; the subclass $guardedChild declares"
					. ' createComponentGuarded()' . $check('guarded'),
			],
			[
				"Component 'constant' may not exist on $guarded.",
				15,
				$open . "the subclass $constant may hold it; the subclass $constant declares createComponentConstant()"
					. $check('constant'),
			],
			["Component 'extra' may not exist on $old.", 15, $extra],
			[
				"Component 'some' may not exist on $child.",
				15,
				$open . 'the subclass ' . self::NS . 'RowsFactoryTwo may not hold it; the subclass ' . self::NS
					. 'RowsFactoryOne declares createComponentGrid(); the subclass ' . self::NS
					. 'RowsFactoryTwo declares createComponentGrid()' . $check('some'),
			],
			["Component 'ghost' does not exist on $old.", 16, $oldTip('createComponentGhost')],
			["Component 'nope' does not exist on $old.", 17, $oldTip('createComponentNope')],
			[
				"Component 'note' may not exist on $order.",
				18,
				$open . "the subclass $extended may not hold it; the subclass $summary may hold it" . $check('note'),
			],
			[
				"Component 'email' may not exist on $order.",
				19,
				$open . "the subclass $extended may hold it; the subclass $extended declares createComponentEmail()"
					. $check('email'),
			],
			["Component 'nope' does not exist on $order.", 20, $tip($order, 'createComponentNope')],
			// An add in a subclass's own body counts as its createComponentSummary() would (design-rulings.md 2026-12-11).
			["Component 'summary' may not exist on $order.", 21, $open . "the subclass $summary may hold it" . $check('summary')],
		];
	}

}
