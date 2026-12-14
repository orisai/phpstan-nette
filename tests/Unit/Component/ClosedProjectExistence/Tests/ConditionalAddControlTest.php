<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence\Tests;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence\LoneControl;

/** Test code adding a child on one path only, in a method no code calls. */
final class ConditionalAddControlTest extends Control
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
