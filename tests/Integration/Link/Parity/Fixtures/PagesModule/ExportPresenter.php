<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule;

use Nette\Application\UI\Presenter;

/** An action answered in startup(), without a method or a template. */
final class ExportPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getAction() === 'export') {
			$this->sendJson(['exported' => true]);
		}
	}

}
