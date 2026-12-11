<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\BranchOutcomes;

use Nette\Application\UI\Control;

final class BranchOutcomesControl extends Control
{

	public function __construct(bool $flag)
	{
		if ($flag) {
			$this['sometimes'] = new BranchOutcomesChild();
		}

		if (!isset($this['ensured'])) {
			$this['ensured'] = new BranchOutcomesChild();
		}

		if ($this->getComponent('fetched', false) === null) {
			$this->addComponent(new BranchOutcomesChild(), 'fetched');
		}
	}

	public function render(): void
	{
		$this['ensured']->getName();
		$this['fetched']->getName();
		$this['sometimes']->getName();
	}

	public function guardedAcrossACall(): void
	{
		if (isset($this['sometimes'])) {
			$this->prepare();
			$this['sometimes']->getName();
		}
	}

	public function readUnderTheFalseArm(): void
	{
		if (!isset($this['sometimes'])) {
			$this['sometimes']->getName();
		}
	}

	public function readAfterAnEarlyReturn(): void
	{
		if ($this->getComponent('sometimes', false) === null) {
			return;
		}

		$this->prepare();
		$this['sometimes']->getName();
	}

	public function removedAfterTheGuard(): void
	{
		if (isset($this['sometimes'])) {
			$this->removeComponent($this['sometimes']);
			$this['sometimes']->getName();
		}
	}

	private function prepare(): void
	{
		$this->getName();
	}

}

final class BranchOutcomesChild extends Control
{

}
