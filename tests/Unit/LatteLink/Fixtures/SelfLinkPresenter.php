<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class SelfLinkPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->link('missing');
		$this->link('default');
		$this->link('this');
		$this->link(':Pages:Page:shown');
	}

}
