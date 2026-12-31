<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Application\UI\Presenter;

final class SharingPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['sharing']['open']['form']->setDefaults([]);
	}

	protected function createComponentSharing(): SharingControl
	{
		return new SharingControl();
	}

}
