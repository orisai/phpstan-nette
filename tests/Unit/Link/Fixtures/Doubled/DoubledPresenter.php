<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Doubled;

use Nette\Application\UI\Presenter;

class DoubledPresenter extends Presenter
{

	public function linksOfAMockedClass(): void
	{
		$this->link('nope!');
	}

}
