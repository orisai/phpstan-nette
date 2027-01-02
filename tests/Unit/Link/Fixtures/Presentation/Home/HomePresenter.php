<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Presentation\Home;

use Nette\Application\UI\Presenter;

final class HomePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('Admin:Detail:show', 1);
		$this->link('Admin:Detail:show');
		$this->link('Admin:Missing:show');
		$this->link('Home:default');
	}

}
