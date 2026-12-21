<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class DelegatingSourcePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('Delegating:show', ['byHelper' => 1, 'deep' => 1, 'byStatic' => 1, 'held' => 1, 'other' => 1]);
		$this->link('OpaqueDelegating:show', ['other' => 1]);
		$this->link('LeakingDelegating:show', ['other' => 1]);
	}

}
