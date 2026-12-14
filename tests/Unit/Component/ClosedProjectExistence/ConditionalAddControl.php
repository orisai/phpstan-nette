<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** A method no code calls adds a child on one path only. */
final class ConditionalAddControl extends Control
{

	public function add(bool $condition): void
	{
		if ($condition) {
			$this->addComponent(new LoneControl(), 'maybe');
		}

		$this['maybe']->getName();
		$this->addComponent(new LoneControl(), 'always');
		$this['always']->getName();
		$this['nope']->getName();
	}

}
