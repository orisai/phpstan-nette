<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class UnparsedPresenter extends Presenter
{

	public function actionQuery(): void
	{
		$this->forward('Target:show?id=1');
	}

	public function actionFragment(): void
	{
		$this->isLinkCurrent('Target:show#top');
		$this->isLinkCurrent('//Target:show');
		$this->link('Target:show#top', 5);
	}

	public function actionUnion(bool $flag): void
	{
		$this->forward($flag ? 'Target:show#top' : 'Target:show', 'x');
	}

}
