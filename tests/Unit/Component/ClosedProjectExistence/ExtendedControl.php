<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** ExtendingControl extends it, declaring no factory. */
class ExtendedControl extends Control
{

	public function render(): void
	{
		$this['nope']->getName();
	}

}
