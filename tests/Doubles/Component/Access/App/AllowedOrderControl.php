<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

final class AllowedOrderControl extends AllowingOrderControl
{

	public function shrink(): void
	{
		$this['form']['note']->setDisabled();
		unset($this['form']['note']);
	}

}
