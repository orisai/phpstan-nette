<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

final class ReadingPresenter extends ReadingBasePresenter
{

	use ReadsTrait;

	public function actionShow(): void
	{
		$this->token();
	}

	private function token(): void
	{
		$this->getParameter('token');
		$this->getParameters()['page'];
		$this->getRequest()->getParameter('sort');
	}

}
