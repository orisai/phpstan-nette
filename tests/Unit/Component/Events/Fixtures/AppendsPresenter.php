<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures;

use Nette\Application\UI\Presenter;
use function array_push;

final class AppendsPresenter extends Presenter
{

	private AppendsGridFactory $gridFactory;

	public function __construct(AppendsGridFactory $gridFactory)
	{
		parent::__construct();
		$this->gridFactory = $gridFactory;
	}

	public function actionDefault(): void
	{
		$this['grid']->onReload[] = [$this, 'refresh'];
	}

	public function refresh(AppendsGrid $grid): void
	{
		$grid->template->refreshed = 'yes';
	}

	public function wireMore(): void
	{
		array_push($this->getComponent('grid')->onReload, [self::class, 'logged']);
	}

	public static function logged(AppendsGrid $grid): void
	{
		$grid->template->logged = 1;
	}

	protected function createComponentGrid(): AppendsGrid
	{
		$grid = $this->gridFactory->create();
		$grid->onReload[] = static function (AppendsGrid $reloaded): void {
			$reloaded->template->reloaded = true;
		};
		$grid->onReload[] = function () use ($grid): void {
			$grid->template->captured = 1;
			$this->template->presenterOnly = true;
		};

		return $grid;
	}

}
