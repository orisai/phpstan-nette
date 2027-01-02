<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class CurrentActionPresenter extends Presenter
{

	/** @persistent */
	public string $lang = 'en';

	public function actionDefault(int $id): void
	{
		$this->link('this', ['unknown' => 1]);
		$this->link('this', ['id' => 1, 'page' => 2, 'lang' => 'cs', 'queried' => 3]);
		$this->link('this', 1);
		$this->link('default', ['id' => 1, 'queried' => 2]);
		$this->link('default', ['id' => 1, 'unknown' => 2]);
		$this->getHttpRequest()->getQuery('queried');
		$this->unrelated()->getQuery();
	}

	public function renderList(int $page = 1): void
	{
	}

	private function unrelated(): WholeQuery
	{
		return new WholeQuery();
	}

}
