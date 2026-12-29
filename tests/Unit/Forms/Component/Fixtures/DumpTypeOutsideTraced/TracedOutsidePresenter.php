<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutsideTraced;

use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class TracedOutsidePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['traced']['form']->addText('outside');
	}

	public function renderDefault(): void
	{
		dumpType($this['traced']['form']->getValues('array')); // => array{note: string, amount: int|string|null, own?: string, outside?: string}
	}

	protected function createComponentTraced(): TracedOutsideControl
	{
		return new TracedOutsideControl();
	}

}
