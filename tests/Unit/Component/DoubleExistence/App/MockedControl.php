<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\DoubleExistence\App;

use Nette\Application\UI\Control;

/** Doubled by a generated double only, which replaces its methods and declares no factory of its own. */
class MockedControl extends Control
{

	public function render(): void
	{
		$this['name']->getName();
		$this['mocked']->getName();
	}

	protected function createComponentName(): DoubleLeaf
	{
		return new DoubleLeaf();
	}

}
