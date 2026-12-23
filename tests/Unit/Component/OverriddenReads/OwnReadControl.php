<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

use Exception;
use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Throwable;

class OwnReadControl extends Control
{

	public bool $flag = false;

	public function __construct()
	{
		$this->addComponent(new Control(), 'built');
	}

	/**
	 * @param mixed $name
	 */
	public function offsetGet($name): IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Control();
	}

	protected function createComponentGrid(): InnerControl
	{
		return new InnerControl();
	}

	public function reads(): void
	{
		$this['nope']->getName();
		$this->offsetGet('nope')->getName();
		$this->getComponent('nope')->getName();
		$this['a b']->getName();
		$this['grid']->getName();
		$this['built']->getName();
	}

	public function guarded(): void
	{
		if (isset($this['nope'])) {
			$this['nope']->getName();
		}

		$this['nope'] ?? null;
	}

	public function traced(): void
	{
		$this->addComponent(new Control(), 'traced');
		$this['traced']->getName();
		if ($this->flag) {
			$this->addComponent(new Control(), 'sometimes');
		}

		$this['sometimes']->getName();
	}

	public function caught(): void
	{
		try {
			$this['sometimes']->getName();
			$this['nope']->getName();
		} catch (Throwable $e) {
			throw new Exception('', 0, $e);
		}
	}

	/** empty() runs the override on a child that exists */
	public function emptied(): void
	{
		empty($this['grid']);
		empty($this['nope']);
	}

}
