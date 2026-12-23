<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Throwable;

class NestedReadControl extends Control
{

	/**
	 * @param mixed $name
	 */
	public function offsetGet($name): IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Control();
	}

	protected function createComponentGrid(): HoldingControl
	{
		return new HoldingControl();
	}

	public function nested(): void
	{
		$this['grid']['nope']->getName();
		$this['grid']->getComponent('nope')->getName();
		$this['grid']['held']['nope']->getName();
		$this->getComponent('grid')['nope']->getName();
		$this['grid']['held']->getName();
		$this['grid']['built']->getName();
	}

	public function local(): void
	{
		$grid = $this['grid'];
		$grid['nope']->getName();
		$grid['held']->getName();
		$grid->addComponent(new Control(), 'added');
		$grid['added']->getName();
		$grid = $this->getComponent('grid');
		$grid['nope']->getName();
	}

	public function checked(): void
	{
		isset($this['grid']['nope']);
		$this['grid']['nope'] ?? null;
		isset($this->getComponent('grid')['nope']);
	}

	public function caught(): void
	{
		try {
			$this['grid']['nope']->getName();
		} catch (Throwable $e) {
			return;
		}
	}

	protected function createComponentExtended(): ExtendedControl
	{
		return new ExtendedControl();
	}

}
