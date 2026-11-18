<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\ComponentModel\IComponent;

trait AttachesTrait
{

	private function attachViaTrait(IComponent $component): void
	{
		$this->addComponent($component, 'viaTrait');
	}

}
