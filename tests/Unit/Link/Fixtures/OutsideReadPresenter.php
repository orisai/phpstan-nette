<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Outside\OverriddenReader;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Outside\PresenterReadingControl;

final class OutsideReadPresenter extends Presenter
{

	private OverriddenReader $reader;

	public function __construct(OverriddenReader $reader)
	{
		parent::__construct();
		$this->reader = $reader;
	}

	public function actionShow(): void
	{
		$this->reader->read($this);
	}

	protected function createComponentReading(): PresenterReadingControl
	{
		return new PresenterReadingControl();
	}

}
