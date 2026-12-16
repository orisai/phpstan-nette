<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule;

use Nette\Application\UI\Presenter;

/** A guest is redirected, anyone else gets the page of the action. */
final class GuardedPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getParameter('guest') !== null) {
			$this->redirect('Page:shown');
		}
	}

}
