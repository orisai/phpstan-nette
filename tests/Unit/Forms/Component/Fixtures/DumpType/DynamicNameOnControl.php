<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use function PHPStan\dumpType;

/** A child of a control read by a computed name is the component model's type, never the factories' union. */
final class DynamicNameOnControl extends Control
{

	protected function createComponentList(): DynamicNameOnControlChild
	{
		return new DynamicNameOnControlChild();
	}

	public function pick(string $name): void
	{
		dumpType($this[$name]); // => Nette\ComponentModel\IComponent
		dumpType($this->getComponent($name)); // => Nette\ComponentModel\IComponent
		dumpType($this->getComponent($name, false)); // => Nette\ComponentModel\IComponent|null
		dumpType($this['list'][$name]); // => Nette\ComponentModel\IComponent
		$child = $this[$name];
		if ($child instanceof DynamicNameOnControlChild) {
			dumpType($child); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\DynamicNameOnControlChild
		}
	}

}

final class DynamicNameOnControlChild extends Control
{

}
