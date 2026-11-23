<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

class OverriddenControl extends Control
{

	public function render(): void
	{
		$this['any']->getName();
	}

}
