<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class WildcardPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->isLinkCurrent('Missing:*');
		$this->isLinkCurrent('Target:*');
		$this->isLinkCurrent('*');
		$this->isLinkCurrent('Widget:*');
	}

}
