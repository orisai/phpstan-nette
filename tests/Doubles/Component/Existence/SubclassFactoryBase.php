<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

abstract class SubclassFactoryBase extends SubclassedPresenter
{

	protected function createComponentInherited(): Control
	{
		return new Control();
	}

}
