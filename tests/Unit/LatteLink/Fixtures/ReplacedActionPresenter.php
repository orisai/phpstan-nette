<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class ReplacedActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->getRequest()->setParameters(['action' => 'print']);
		if ($this->getRequest()->getParameter('action') === 'print') {
			$this->sendJson([]);
		}
	}

}
