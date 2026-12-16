<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class ParametersActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getParameters()['action'] === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
