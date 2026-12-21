<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class PropertyReadingPresenter extends Presenter
{

	public function actionShow(): void
	{
		$this->getRequest()?->getParameter('nullsafe');
		$this->params['fromProperty'];
	}

}
