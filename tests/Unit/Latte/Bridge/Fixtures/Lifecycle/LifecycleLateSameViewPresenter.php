<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle;

use Nette\Application\Response;
use Nette\Application\UI\Presenter;

final class LifecycleLateSameViewPresenter extends Presenter
{

	public function actionContested(): void
	{
	}

	public function actionOther(): void
	{
		$this->switchView();
	}

	protected function shutdown(Response $response): void
	{
		$this->switchView();
	}

	private function switchView(): void
	{
		$this->setView('contested');
	}

}
