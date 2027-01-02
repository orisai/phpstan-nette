<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named;

use Nette\Application\UI\Presenter;

final class ClassDestinationPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link(':' . TargetPage::class . ':show');
	}

}
