<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\ComponentModel\IComponent;
use function lcfirst;

final class GetterOverridingControl extends GetterOverriddenControl
{

	public function getComponent(string $name, bool $throw = true): ?IComponent
	{
		return parent::getComponent(lcfirst($name), $throw);
	}

}
