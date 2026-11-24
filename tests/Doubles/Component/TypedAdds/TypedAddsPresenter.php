<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds;

use Nette\Application\UI\Presenter;

final class TypedAddsPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}
