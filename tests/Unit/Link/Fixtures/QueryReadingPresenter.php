<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class QueryReadingPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('this', ['unknown' => 1]);
		$this->getHttpRequest()->getQuery();
	}

}
