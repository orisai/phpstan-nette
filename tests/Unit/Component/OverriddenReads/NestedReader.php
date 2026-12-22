<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

final class NestedReader
{

	public function param(NestedReadControl $control): void
	{
		$control['grid']['nope']->getName();
		$control['grid']->setParent(null)['nope']->getName();
		$control['grid']['held']->getName();
	}

	public function alternatives(NestedReadControl $control, HoldingControl $plain, bool $flag): void
	{
		$first = $flag ? $plain : $control['grid'];
		$first['nope']->getName();
		$second = $copy = $first;
		$second['nope']->getName();
		$third = null;
		$third ??= $control['grid'] ?? $plain;
		$third['nope']->getName();
		$fourth = $plain;
		$fourth['nope']->getName();
	}

	public function reassigned(NestedReadControl $control, HoldingControl $plain): void
	{
		$grid = $control['grid'];
		$grid = $plain;
		$grid['nope']->getName();
	}

	public function closures(NestedReadControl $control): void
	{
		$grid = $control['grid'];
		$closure = static function () use ($grid): void {
			$grid['nope']->getName();
		};
		$closure();
		$arrow = static fn () => $grid['nope'];
		$arrow();
	}

	public function closureLocal(NestedReadControl $control): void
	{
		$closure = static function () use ($control): void {
			$grid = $control['grid'];
			$grid['nope']->getName();
		};
		$closure();
	}

	public function items(NestedReadControl $control, HoldingControl $plain): void
	{
		[$first] = [$control['grid']];
		$first['nope']->getName();
		foreach ([$control['grid']] as $second) {
			$second['nope']->getName();
		}

		$list = [$control['grid']];
		$list[0]['nope']->getName();
		$pushed = [];
		$pushed[] = $control['grid'];
		$pushed[0]['nope']->getName();
		$closure = static function () use ($list): void {
			[$third] = $list;
			$third['nope']->getName();
		};
		$closure();
		$plains = [$plain];
		$plains[0]['nope']->getName();
	}

}
