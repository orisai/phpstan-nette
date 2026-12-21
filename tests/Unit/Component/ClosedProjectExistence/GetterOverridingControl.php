<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;

final class GetterOverridingControl extends GetterOverriddenControl
{

	public function getComponent(string $name, bool $throw = true): ?IComponent
	{
		if ($name === 'lazy' && parent::getComponent($name, false) === null) {
			$this->addComponent(new Control(), $name);
		}

		return parent::getComponent($name, $throw);
	}

}
