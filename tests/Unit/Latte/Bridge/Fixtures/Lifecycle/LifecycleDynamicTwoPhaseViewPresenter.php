<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle;

use Nette\Application\Response;
use Nette\Application\UI\Presenter;

final class LifecycleDynamicTwoPhaseViewPresenter extends Presenter
{

	protected function beforeRender(): void
	{
		$this->switchView();
	}

	protected function shutdown(Response $response): void
	{
		$this->switchView();
	}

	private function switchView(): void
	{
		$this->setView((string) $this->getParameter('view'));
	}

}
