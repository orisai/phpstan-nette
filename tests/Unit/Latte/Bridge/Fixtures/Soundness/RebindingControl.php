<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Closure;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class RebindingControl extends Control
{

	public function renderBoundToAnother(): void
	{
		$holder = new TemplateHolder($this->createTemplate());
		Closure::bind(function (): void {
			$this->template->rebound = 1;
		}, $holder, TemplateHolder::class);
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderScoped(): void
	{
		$this->withScope(function (): void {
			$this->template->scoped = 1;
		});
		$this->template->render(__DIR__ . '/t.latte');
	}

	/**
	 * @param-closure-this TemplateHolder $callback
	 */
	private function withScope(Closure $callback): void
	{
	}

}
