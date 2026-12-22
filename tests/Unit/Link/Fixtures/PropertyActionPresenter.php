<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class PropertyActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if (strtolower($this->params['action']) === 'old') {
			$this->terminate();
		}
	}

}
