<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class WholeReadingPresenter extends Presenter
{

	public function actionShow(): void
	{
		$parameters = $this->getParameters();
	}

}
