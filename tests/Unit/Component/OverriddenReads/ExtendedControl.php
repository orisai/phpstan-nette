<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;

class ExtendedControl extends Control
{

	protected function createComponentGrid(): InnerControl
	{
		return new InnerControl();
	}

	public function reads(): void
	{
		$this['grid']['nope']->getName();
		$grid = $this['grid'];
		$grid['nope']->getName();
		$plain = $this->getComponent('grid');
		$plain['nope']->getName();
	}

}
