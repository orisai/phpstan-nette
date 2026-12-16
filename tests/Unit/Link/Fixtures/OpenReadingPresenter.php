<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class OpenReadingPresenter extends Presenter
{

	public function actionShow(string $name): void
	{
		$this->getParameter($name);
	}

}
