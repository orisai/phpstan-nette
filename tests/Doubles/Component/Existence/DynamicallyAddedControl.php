<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

final class DynamicallyAddedControl extends Control
{

	public function render(): void
	{
		$this['dynamic']->getName();
	}

	public function add(string $name): void
	{
		$this[$name] = new Control();
	}

}
