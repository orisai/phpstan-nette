<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class ViewReadPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getView() === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
