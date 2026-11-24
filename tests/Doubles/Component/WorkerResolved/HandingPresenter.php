<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\Application\UI\Presenter;

final class HandingPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['handed']->getName();
	}

	protected function createComponentGrid(): ForwardingGrid
	{
		return new ForwardingGrid($this, 'inner');
	}

}
