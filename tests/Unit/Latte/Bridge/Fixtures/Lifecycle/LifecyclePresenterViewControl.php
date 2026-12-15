<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle;

use Nette\Application\UI\Control;

final class LifecyclePresenterViewControl extends Control
{

	public function render(): void
	{
		$presenter = $this->getPresenter();
		$presenter->setView('other');
		$this->template->render(__DIR__ . '/lifecycle.latte');
	}

}
