<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;

final class OffsetOverridingControl extends OffsetOverriddenControl
{

	/**
	 * @param mixed $name
	 */
	public function offsetGet($name): IComponent
	{
		return parent::getComponent((string) $name, false) ?? new Control();
	}

}
