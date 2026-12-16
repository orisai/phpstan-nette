<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule;

use Nette\Application\UI\Presenter;

/** Every action redirects. */
final class RedirectPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->redirect('Page:shown');
	}

}
