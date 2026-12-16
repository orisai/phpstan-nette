<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

abstract class AbstractPresenter extends Presenter
{

	public function linksOfTheBase(): void
	{
		$this->link('nope!');
		$this->link('Target:show');
		$this->link(':Target:show');
	}

}
