<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class SharedVariablesControl extends Control
{

	public function renderTwice(): void
	{
		$fill = $this->filling();
		$fill();
		$fill();
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderPaired(): void
	{
		[$choose, $fill] = $this->choosingAndFilling();
		$choose();
		$fill();
		$this->template->render(__DIR__ . '/t.latte');
	}

	private function filling(): callable
	{
		$template = null;

		return function () use (&$template): void {
			if ($template !== null) {
				$template->twice = 1;
			}

			$template = $this->template;
		};
	}

	/**
	 * @return array{callable, callable}
	 */
	private function choosingAndFilling(): array
	{
		$template = $this->createTemplate();
		$choose = function () use (&$template): void {
			$template = $this->template;
		};
		$fill = static function () use (&$template): void {
			$template->paired = 1;
		};

		return [$choose, $fill];
	}

}
