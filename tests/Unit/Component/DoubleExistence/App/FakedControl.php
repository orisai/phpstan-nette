<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\App;

use Nette\Application\UI\Control;

/** Doubled by a hand-written double declaring createComponentFaked(). */
class FakedControl extends Control
{

	public function render(): void
	{
		$this['faked']->getName();
		$this['nope']->getName();
	}

}
