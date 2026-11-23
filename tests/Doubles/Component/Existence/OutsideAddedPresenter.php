<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Presenter;

final class OutsideAddedPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
		$this['formed']->getName();
		$this['never']->getName();
	}

}
