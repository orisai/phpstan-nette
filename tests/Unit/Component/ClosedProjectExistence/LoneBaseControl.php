<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** Abstract, no class extends it. */
abstract class LoneBaseControl extends Control
{

	public function render(): void
	{
		$this['nope']->getName();
	}

}
