<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\Php85;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class PipeControl extends Control
{

	public function renderMethod(): void
	{
		$this->template |> $this->fill(...);
		$this->template->render(__DIR__ . '/../t.latte');
	}

	public function renderClosure(): void
	{
		$this->template |> (function (Template $template): void {
			$template->fromClosure = 1;
		});
		$this->template->render(__DIR__ . '/../t.latte');
	}

	public function renderUnpiped(): void
	{
		$fill = $this->fill(...);
		$this->template->render(__DIR__ . '/../t.latte');
	}

	private function fill(Template $template): Template
	{
		$template->filled = 1;

		return $template;
	}

}
