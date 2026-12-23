<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Throwable;

final class ExtendedReader
{

	public function param(ExtendedControl $control): void
	{
		$control['holding']['nope']->getName();
		$control['holding']->setParent(null)['nope']->getName();
		$control['holding']['held']->getName();
		$control->offsetGet('holding')->offsetGet('nope')->getName();
	}

	public function alternatives(ExtendedControl $control, HoldingControl $plain, bool $flag): void
	{
		$first = $flag ? $plain : $control['holding'];
		$first['nope']->getName();
		$second = $copy = $first;
		$second['nope']->getName();
		$third = null;
		$third ??= $control['holding'] ?? $plain;
		$third['nope']->getName();
	}

	public function closures(ExtendedControl $control): void
	{
		$grid = $control['holding'];
		$closure = static function () use ($grid): void {
			$grid['nope']->getName();
		};
		$closure();
		$arrow = static fn () => $grid['nope'];
		$arrow();
	}

	public function items(ExtendedControl $control): void
	{
		[$first] = [$control['holding']];
		$first['nope']->getName();
		foreach ([$control['holding']] as $second) {
			$second['nope']->getName();
		}

		$list = [$control['holding']];
		$list[0]['nope']->getName();
	}

	public function exact(): void
	{
		$control = new ExtendedControl();
		$control['nope']->getName();
		$control['holding']['nope']->getName();
	}

	public function throughACertainOverride(
		ExtendedControl $control,
		NestedReadControl $certain,
		DeclaringReadControl $declaring,
		bool $flag
	): void
	{
		$control['wide']['grid']['nope']->getName();
		$certain['extended']['holding']['nope']->getName();
		$either = $flag ? $control['holding'] : $certain['grid'];
		$either['nope']->getName();
		$other = $flag ? $certain['grid'] : $control['holding'];
		$other['nope']->getName();
		$declared = $flag ? $declaring['same'] : $control['holding'];
		$declared['nope']->getName();
		try {
			$control['wide']['nope']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

}
