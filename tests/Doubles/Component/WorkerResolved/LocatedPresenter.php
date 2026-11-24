<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

final class LocatedPresenter extends LocatingPresenter
{

	public function actionDefault(): void
	{
		$this['located']->getName();
	}

}
