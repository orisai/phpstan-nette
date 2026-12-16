<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

abstract class OneFileBasePresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getParameter('action') === $this->getParameter('token')) {
			$this->terminate();
		}
	}

}

final class OneFilePresenter extends OneFileBasePresenter
{

}
