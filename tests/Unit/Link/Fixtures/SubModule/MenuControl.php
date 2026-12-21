<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SubModule;

use Nette\Application\UI\Control;

final class MenuControl extends Control
{

	public function linksOfThePresenter(): void
	{
		$this->getPresenter()->link('Sign:in');
		$this->getPresenter()->link(':Sub:Sign:in');
	}

}
