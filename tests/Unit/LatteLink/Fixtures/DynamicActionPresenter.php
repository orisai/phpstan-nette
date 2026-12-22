<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class DynamicActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$m = 'maybe';
		$this->$m();
	}

	public function maybe(): void
	{
		if ($this->getParameter('action') === 'export') {
			$this->sendJson([]);
		}
	}

}
