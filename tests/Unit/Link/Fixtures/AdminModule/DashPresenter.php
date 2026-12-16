<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\AdminModule;

use Nette\Application\UI\Presenter;

final class DashPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('Users:');
		$this->link('Target:show', 1);
		$this->link(':Target:show', 1);
		$this->link('Dash:');
	}

}
