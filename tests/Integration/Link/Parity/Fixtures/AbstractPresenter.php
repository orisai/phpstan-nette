<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Presenter;

abstract class AbstractPresenter extends Presenter
{

	public function actionShow(int $id): void
	{
	}

}
