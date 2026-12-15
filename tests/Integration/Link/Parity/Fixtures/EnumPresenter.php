<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Presenter;

final class EnumPresenter extends Presenter
{

	public function actionShow(Status $status): void
	{
		$this->terminate();
	}

	public function actionTerminate(): void
	{
		$this->terminate();
	}

}
