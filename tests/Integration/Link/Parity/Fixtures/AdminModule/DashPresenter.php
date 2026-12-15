<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\AdminModule;

use Nette\Application\UI\Presenter;

final class DashPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->terminate();
	}

}
