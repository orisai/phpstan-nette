<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing\Fixtures\LazyRead;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use function random_int;

/**
 * @property-read DefaultTemplate $template
 */
final class LazyReadPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->getTemplate()->setFile(__DIR__ . '/lazy.latte');
	}

	public function actionRead(): void
	{
		$this['grid']->getName();
	}

	public function actionMaybe(): void
	{
		if (random_int(0, 1) === 1) {
			$this->getComponent('grid');
		}
	}

	public function actionTwice(): void
	{
		$this['grid']->getName();
		$this->getComponent('grid');
	}

	public function actionDirect(): void
	{
		// @phpstan-ignore orisai.nette.component.directFactoryCall
		$this->createComponentGrid();
	}

	public function actionDirectThenRead(): void
	{
		// @phpstan-ignore orisai.nette.component.directFactoryCall
		$this->createComponentGrid()->getName();
		$this['grid']->getName();
	}

	public function actionNone(): void
	{
	}

	protected function createComponentGrid(): LazyReadGrid
	{
		$this->getTemplate()->fromFactory = 'grid';
		$this->template->addFilter('fromFactory', static fn (string $value): string => $value);
		$grid = new LazyReadGrid();
		$grid->onReload[] = function () use ($grid): void {
			$this->getTemplate()->reloaded = $grid->getName();
		};

		return $grid;
	}

}
