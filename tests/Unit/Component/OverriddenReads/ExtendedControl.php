<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;
use Throwable;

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

	public function forms(): void
	{
		$this['nope']->getName();
		$this['holding']->getComponent('nope')->getName();
		$this['holding']['held']['nope']->getName();
		$this['holding']['held']->getName();
		$this['holding']['built']->getName();
		$this['grid']['a b']->getName();
		isset($this['grid']['nope']);
		$this['grid']['nope'] ?? null;
	}

	public function caught(): void
	{
		try {
			$this['nope']->getName();
			$this['grid']['nope']->getName();
			$this['grid']['a b']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

	protected function createComponentHolding(): HoldingControl
	{
		return new HoldingControl();
	}

	protected function createComponentWide(): NestedReadControl
	{
		return new NestedReadControl();
	}

}
