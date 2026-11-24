<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\Application\UI\Presenter;

class RefreshedPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['refreshed']->getName();
	}

}
