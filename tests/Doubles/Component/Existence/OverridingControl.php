<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\ComponentModel\IComponent;

final class OverridingControl extends OverriddenControl
{

	protected function createComponent(string $name): ?IComponent
	{
		return parent::createComponent($name);
	}

}
