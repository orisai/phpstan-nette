<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\OverriddenReads;

final class ExtendingControl extends ExtendedControl
{

	/**
	 * @param mixed $name
	 */
	public function offsetGet($name): InnerControl
	{
		return new InnerControl();
	}

}
