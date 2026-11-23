<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Presenter;

class SubclassedPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this['own']->getName();
		$this['inherited']->getName();
		$this['traited']->getName();
	}

}
