<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\ComponentModel\IComponent;

trait AddsByName
{

	public function addNamed(string $name, IComponent $component): void
	{
		$this[$name] = $component;
	}

}
