<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

final class DiscoveryLayoutsPresenter extends Presenter
{

	private bool $bare = false;

	public function startup(): void
	{
		parent::startup();
		$this->setLayout('fixtureShared');
		if ($this->bare) {
			$this->setLayout(false);
		}
	}

	public function renderDefault(): void
	{
	}

}
