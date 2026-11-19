<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class LifecycleEventsPresenter extends Presenter
{

	public function __construct()
	{
		parent::__construct();
		$this->onStartup[] = function (): void {
			$this->template->started = 1;
		};
		$this->onRender[] = function (): void {
			$this->template->rendered = 'yes';
		};
		$this->onShutdown[] = function (): void {
			$this->template->tooLate = true;
		};
		$this->onRender[] = static function (self $presenter): void {
			$presenter->template->bound = 1;
		};
	}

	public function renderDefault(): void
	{
	}

}
