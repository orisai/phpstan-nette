<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\BranchOutcomes;

use ArrayAccess;
use Nette\Application\UI\Control;

final class CoalescedReadControl extends Control
{

	/**
	 * @param ArrayAccess<string, Control|null> $foreign
	 */
	public function __construct(bool $flag, ArrayAccess $foreign)
	{
		$this['held'] = new BranchOutcomesChild();
		$this['held'] ?? $this['fallback'] = new BranchOutcomesChild();

		$this['compared'] = new BranchOutcomesChild();
		if ($this['compared'] === null) {
			$this['impossible'] = new BranchOutcomesChild();
		}

		if ($flag) {
			$this['some'] = new BranchOutcomesChild();
		}

		$this['some'] ?? $this['someFallback'] = new BranchOutcomesChild();

		$foreign['x'] ?? $this['foreignFallback'] = new BranchOutcomesChild();

		$values = ['x' => null];
		$values['x'] ?? $this['arrayFallback'] = new BranchOutcomesChild();
	}

	public function render(): void
	{
		$this['fallback']->getName();
		$this['impossible']->getName();
		$this['someFallback']->getName();
		$this['foreignFallback']->getName();
		$this['arrayFallback']->getName();
	}

}
