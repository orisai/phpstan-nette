<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class ReceiverReadsSourcePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('ContainerReading:show', ['key' => 'a', 'fromPresenter' => 1, 'debugMode' => 1, 'other' => 1]);
		$this->link('HelperReading:show', ['other' => 1]);
		$this->link('PropertyReading:show', ['nullsafe' => 1, 'fromProperty' => 1, 'other' => 1]);
		$this->link('WholePropertyReading:show', ['other' => 1]);
		$this->link('StateReading:show', ['fromState' => 1]);
	}

}
