<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

abstract class ReadingBasePresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->getParameter('fromParent');
	}

}
