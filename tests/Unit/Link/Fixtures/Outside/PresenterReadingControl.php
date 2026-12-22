<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Outside;

use Nette\Application\UI\Control;

final class PresenterReadingControl extends Control
{

	public function render(): void
	{
		echo $this->getPresenter()->getParameter('byComponent');
	}

}
