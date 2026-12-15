<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

use Nette\Application\UI\Control;

final class Consumer extends Control
{

	private Holding $held;

	public function __construct(Holding $held)
	{
		$this->held = $held;
	}

	public function parameter(Holding $holding): void
	{
		$copy = clone $holding;
	}

	public function property(): void
	{
		$copy = clone $this->held;
	}

	public function insideAnotherExpression(Holding $holding): void
	{
		$this->keep(clone $holding);
	}

	public function parentConstructor(Extending $extending): void
	{
		$copy = clone $extending;
	}

	/**
	 * @param Holding|Extending $either
	 */
	public function unionOfFinal($either): void
	{
		$copy = clone $either;
	}

	public function notFinal(Open $open): void
	{
		$copy = clone $open;
	}

	public function conditional(Conditional $conditional): void
	{
		$copy = clone $conditional;
	}

	public function removing(Removing $removing): void
	{
		$copy = clone $removing;
	}

	public function unsetting(Unsetting $unsetting): void
	{
		$copy = clone $unsetting;
	}

	public function removingInTrait(TraitRemoving $removing): void
	{
		$copy = clone $removing;
	}

	/**
	 * @param Holding|Open $either
	 */
	public function unionWithNotFinal($either): void
	{
		$copy = clone $either;
	}

	public function copiedEarly(Early $early): void
	{
		$copy = clone $early;
	}

	private function keep(Holding $holding): void
	{
	}

	public function underAChildNotCloning(HoldingUnderUncloning $holding): void
	{
		$copy = clone $holding;
	}

}
