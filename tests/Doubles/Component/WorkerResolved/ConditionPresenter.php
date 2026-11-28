<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

use Nette\Application\UI\Presenter;

final class ConditionPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['conditioned']->getName();
	}

}
