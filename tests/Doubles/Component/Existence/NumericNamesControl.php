<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

final class NumericNamesControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new Control(), '2');
		$this[4] = new Control();
	}

	public function render(): void
	{
		$this['2']->getName();
		$this[2]->getName();
		$this->getComponent('2')->getName();
		$this['4']->getName();
		$this[4]->getName();
		$this['1']->getName();
		$this[1]->getName();
		$this['02']->getName();
		$this['e2']->getName();
	}

	protected function createComponent1(): Control
	{
		return new Control();
	}

	protected function createComponentE2(): Control
	{
		return new Control();
	}

}
