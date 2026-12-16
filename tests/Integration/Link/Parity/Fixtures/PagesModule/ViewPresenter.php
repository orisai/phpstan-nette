<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule;

use Nette\Application\UI\Presenter;

/** Every action renders one view. */
final class ViewPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->setView('shown');
	}

}
