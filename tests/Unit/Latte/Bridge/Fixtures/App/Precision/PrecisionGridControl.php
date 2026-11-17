<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class PrecisionGridControl extends Control
{

	/** @var list<callable(): void> */
	public array $onRedraw = [];

	public function __construct()
	{
		$this->onRedraw[] = function (): void {
			$this->template->fromHandler = 1;
		};
	}

	public function render(): void
	{
		$this->reload();
		$this->template->afterEvent = 1;
		$this->template->render(__DIR__ . '/precision.latte');
	}

	public function reload(): void
	{
		if ($this->getPresenter()->isAjax()) {
			$this->redrawControl('tbody');
			$this->getPresenter()->payload->name = $this->getUniqueId();
			$this->onRedraw();
		} else {
			$this->getPresenter()->redirect('this');
		}
	}

	public function renderForeign(self $other): void
	{
		$other->onRedraw();
		$this->template->render(__DIR__ . '/precision.latte');
	}

	public function renderStatic(PrecisionStaticHelper $helper): void
	{
		$helper::touch($this);
		$this->template->render(__DIR__ . '/precision.latte');
	}

	public function renderStoredCapture(): void
	{
		$template = $this->template;
		$this->onRedraw[] = static function () use ($template): void {
			$template->late = 1;
		};
		$this->template->render(__DIR__ . '/precision.latte');
	}

}
