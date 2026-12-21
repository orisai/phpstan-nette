<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** OffsetOverridingControl extends it, overriding how an element read reads a child. */
class OffsetOverriddenControl extends Control
{

	public function render(): void
	{
		$this['lazy']->getName();
	}

}
