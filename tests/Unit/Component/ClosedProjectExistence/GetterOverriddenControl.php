<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;

/** GetterOverridingControl and OffsetOverridingControl extend it, overriding how a child is read. */
class GetterOverriddenControl extends Control
{

	public function render(): void
	{
		$this['lazy']->getName();
	}

	public function renderOther(): void
	{
		$this->getComponent('lazy')->getName();
	}

}
