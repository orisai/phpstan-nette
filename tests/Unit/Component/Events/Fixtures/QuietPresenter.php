<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Presenter;

final class QuietPresenter extends Presenter
{

	protected function createComponentQuiet(): QuietGrid
	{
		$grid = new QuietGrid();
		$grid->onQuiet[] = static function () use ($grid): void {
			$grid->template->quieted = 1;
		};

		return $grid;
	}

}
