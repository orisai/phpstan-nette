<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class HelperReadingPresenter extends Presenter
{

	public function actionShow(): void
	{
		$this->helper()->getParameters();
	}

	/**
	 * @return mixed
	 */
	private function helper()
	{
		return $this;
	}

}
