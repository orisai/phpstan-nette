<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class ActionKeyPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getParameter(self::ActionKey) === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
