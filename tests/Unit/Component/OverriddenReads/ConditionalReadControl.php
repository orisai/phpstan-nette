<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;

final class ConditionalReadControl extends Control
{

	/**
	 * @param mixed $name
	 * @return ($name is 'grid' ? HoldingControl : IComponent)
	 */
	public function offsetGet($name): IComponent
	{
		return parent::getComponent((string) $name);
	}

	protected function createComponentGrid(): InnerControl
	{
		return new InnerControl();
	}

	protected function createComponentOther(): InnerControl
	{
		return new InnerControl();
	}

	public function reads(): void
	{
		$this['grid']['held']->getName();
		$this['grid']['nope']->getName();
		$this['other']['nope']->getName();
	}

}
