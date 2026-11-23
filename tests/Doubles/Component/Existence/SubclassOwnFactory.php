<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

final class SubclassOwnFactory extends SubclassedPresenter
{

	protected function createComponentOwn(): Control
	{
		return new Control();
	}

}
