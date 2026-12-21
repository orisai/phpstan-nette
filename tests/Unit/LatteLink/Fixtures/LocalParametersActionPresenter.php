<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class LocalParametersActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$parameters = $this->getParameters();
		if ($parameters['action'] === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
