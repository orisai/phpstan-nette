<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;

final class CallingFunctionPresenter extends Presenter
{

	public function actionDefault(): void
	{
		fillWithNote($this['order']['form']);
	}

	protected function createComponentOrder(): OrderControl
	{
		return new OrderControl();
	}

}
