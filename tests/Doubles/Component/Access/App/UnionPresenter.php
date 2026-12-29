<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;

final class UnionPresenter extends Presenter
{

	public function actionDefault(bool $first): void
	{
		$control = $first ? $this['order'] : $this['open'];
		$control['form']->setDefaults([]);
	}

	protected function createComponentOrder(): OrderControl
	{
		return new OrderControl();
	}

	protected function createComponentOpen(): OpenControl
	{
		return new OpenControl();
	}

}
