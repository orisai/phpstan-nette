<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\BranchOutcomes;

use Nette\Application\UI\Control;

/** The child is held for certain: an arm entered on its absence is entered by no path. */
final class RefusedArmsControl extends Control
{

	public function readInARefusedArm(): void
	{
		$this['held'] = new RefusedArmsChild();
		if (!isset($this['held'])) {
			$this['missing']->getName();
		}
	}

	public function checkInARefusedArm(): void
	{
		$this['held'] = new RefusedArmsChild();
		if (!$this->offsetExists('held')) {
			$exists = isset($this['missing']);
		}
	}

	public function readRefusedOnOnePathOnly(bool $flag): void
	{
		if ($flag) {
			$this['held'] = new RefusedArmsChild();
		}

		if (!isset($this['held'])) {
			$this['missing']->getName();
		}
	}

	public function invalidNameInARefusedArm(): void
	{
		$this['held'] = new RefusedArmsChild();
		if (!isset($this['held'])) {
			$this['in-']->getName();
		}
	}

	public function checkDecidedByTheTrace(): void
	{
		$held = new RefusedArmsChild();
		$this['held'] = $held;
		if ($held === null) {
			$exists = isset($this['missing']);
		}
	}

}

final class RefusedArmsChild extends Control
{

}
