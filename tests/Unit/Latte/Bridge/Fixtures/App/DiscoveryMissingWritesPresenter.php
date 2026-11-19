<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

final class DiscoveryMissingWritesPresenter extends Presenter
{

	public int $mode = 0;

	public function actionDefault(): void
	{
		if ($this->mode === 1) {
			$this->setView('ghost');
		} elseif ($this->mode === 2) {
			$this->setView('present');
		}
	}

	public function actionOther(): void
	{
		if ($this->mode === 1) {
			$this->changeAction('phantom');
		} elseif ($this->mode === 2) {
			$this->changeAction('methodOnly');
		} elseif ($this->mode === 3) {
			$this->changeAction('present');
		} elseif ($this->mode === 4) {
			$this->changeAction('rendered');
		}
	}

	public function actionMethodOnly(): void
	{
		$this->sendPayload();
	}

	public function renderRendered(): void
	{
		$this->sendPayload();
	}

}
