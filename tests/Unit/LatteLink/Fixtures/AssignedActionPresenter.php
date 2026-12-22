<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class AssignedActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$export = $this->getParameter('action') === 'export';
		if ($export) {
			$this->sendJson(['exported' => true]);
		}
	}

}
