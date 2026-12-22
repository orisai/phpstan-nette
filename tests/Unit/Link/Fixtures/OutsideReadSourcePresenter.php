<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class OutsideReadSourcePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('OutsideRead:show', ['followed' => 1]);
		$this->link('OutsideRead:show', ['byComponent' => 1]);
		$this->link('OutsideRead:show', ['byHandler' => 1]);
		$this->link('OutsideRead:show', ['byOverride' => 1]);
	}

}
