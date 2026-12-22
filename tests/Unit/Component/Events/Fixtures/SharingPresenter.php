<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Presenter;

final class SharingPresenter extends Presenter
{

	protected function createComponentSharing(): SharingGrid
	{
		$grid = new SharingGrid();
		$same = $grid;
		$grid->onShare[] = static function () use ($same): void {
			$same->template->assigned = 1;
		};
		$bound = null;
		$alias = &$bound;
		$alias = $grid;
		$grid->onShare[] = static function () use ($bound): void {
			$bound->template->bound = 1;
		};
		foreach ([$grid] as $item) {
			$grid->onShare[] = static function () use ($item): void {
				$item->template->iterated = 1;
			};
		}

		return $grid;
	}

}
