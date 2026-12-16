<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class ParameterActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getParameter('action') === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
