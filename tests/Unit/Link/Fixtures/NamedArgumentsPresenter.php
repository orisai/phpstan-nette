<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class NamedArgumentsPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link(destination: 'Target:show', args: ['id' => 'abc']);
		$this->link(args: ['id' => 'abc'], destination: 'Target:show');
	}

}
