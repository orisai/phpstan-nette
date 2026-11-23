<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class OutsideAdder
{

	public function wire(OutsideAddedPresenter $presenter): void
	{
		$presenter->addComponent(new Control(), 'outside');
		new Form($presenter, 'formed');
	}

}
