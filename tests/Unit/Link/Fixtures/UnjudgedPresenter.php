<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Component;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;

final class UnjudgedPresenter extends Presenter
{

	/**
	 * @param mixed $mixed
	 * @param list<string> $spread
	 */
	public function actionDefault($mixed, array $spread, Control $control, Component $component): void
	{
		$this->link('grid:sort!');
		$this->link('grid-sort!');
		$this->link($mixed);
		$this->link(...$spread);
		$control->link('save!');
		$control->link(':Target:show', 1);
		$component->link('Target:show');
		$this->link('this');
		$this->link('Target:*');
	}

}
