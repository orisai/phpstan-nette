<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;

final class DeclaringReadControl extends Control
{

	/**
	 * @param mixed $name
	 */
	public function offsetGet($name): HoldingControl
	{
		return new HoldingControl();
	}

	protected function createComponentSame(): HoldingControl
	{
		$control = new HoldingControl();
		$control->addComponent(new Control(), 'more');

		return $control;
	}

	protected function createComponentOther(): InnerControl
	{
		return new InnerControl();
	}

	public function reads(): void
	{
		$this['same']['held']->getName();
		$this['same']['nope']->getName();
		$this['other']['held']->getName();
		$this['other']['nope']->getName();
		$other = $this['other'];
		$other['held']->getName();
		$other['nope']->getName();
		$this['missing']['held']->getName();
	}

}
