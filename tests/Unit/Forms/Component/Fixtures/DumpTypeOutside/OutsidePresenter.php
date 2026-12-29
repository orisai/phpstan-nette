<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutside;

use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class OutsidePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['closed']['form']->addText('outside');
		$this['named']['form']->addText('outside');
		$this['any']['form']->addText('outside');
		$this['generic']['form']->addText('outside');
	}

	public function renderDefault(): void
	{
		dumpType($this['closed']['form']->getValues('array')); // => array{note: string, amount: int|string|null, own?: string}
	}

	protected function createComponentClosed(): ClosedOutsideControl
	{
		return new ClosedOutsideControl();
	}

	protected function createComponentNamed(): NamedOutsideControl
	{
		return new NamedOutsideControl();
	}

	protected function createComponentAny(): AnyOutsideControl
	{
		return new AnyOutsideControl();
	}

	protected function createComponentGeneric(): GenericOutsideControl
	{
		return new GenericOutsideControl();
	}

}
