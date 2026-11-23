<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

trait FactoryTrait
{

	protected function createComponentTraited(): Control
	{
		return new Control();
	}

}
