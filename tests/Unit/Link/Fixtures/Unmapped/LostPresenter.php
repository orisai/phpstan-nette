<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Unmapped;

use Nette\Application\UI\Presenter;

final class LostPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('Target:show', 1);
		$this->link('show');
		$this->link(':Target:show', 1);
	}

}
