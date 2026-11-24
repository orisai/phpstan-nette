<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\Application\UI\Presenter;

final class QuietPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['quiet']->getName();
	}

	protected function createComponentGrid(): ForwardingGrid
	{
		return new ForwardingGrid();
	}

}
