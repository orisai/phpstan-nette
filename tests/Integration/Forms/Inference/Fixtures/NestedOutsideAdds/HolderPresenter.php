<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Presenter;

final class HolderPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['scoped']['form']['in']->addText('scoped');
		$this['tagged']['form']['in']->addText('tagged');
	}

	protected function createComponentScoped(): ScopedControl
	{
		return new ScopedControl();
	}

	protected function createComponentTagged(): TaggedControl
	{
		return new TaggedControl();
	}

	protected function createComponentSub(): SubControl
	{
		return new SubControl();
	}

}
