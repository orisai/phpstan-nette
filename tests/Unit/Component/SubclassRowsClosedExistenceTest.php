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
		$tip = static fn (string $class, string $factory): string => "No path holds it here, and $class declares no $factory()."
			. " Closed project: no subclass of $class declares $factory().";

		// Row 6: the children of an abstract factory's child are what every concrete subclass's factory adds ('inner'),
		// possibly what some add ('some').
		return [
			["Component 'nope' does not exist on $abstract.", 12, $tip($abstract, 'createComponentNope')],
			[
				"Component 'some' may not exist on $child.",
				15,
				$open . 'the subclass ' . self::NS . 'RowsFactoryTwo may not hold it; the subclass ' . self::NS
					. 'RowsFactoryOne declares createComponentGrid(); the subclass ' . self::NS
					. 'RowsFactoryTwo declares createComponentGrid()' . $check('some'),
			],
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
