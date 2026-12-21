<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SubModule;

use Nette\Application\UI\Presenter;

abstract class LonePresenter extends Presenter
{

	public function linksOfALoneBase(): void
	{
		$this->link('nope!');
	}

}
