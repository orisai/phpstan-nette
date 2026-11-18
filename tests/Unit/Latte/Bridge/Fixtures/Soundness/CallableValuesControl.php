<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function array_map;
use function call_user_func;
use function call_user_func_array;
use function register_shutdown_function;

/**
 * @property-read Template $template
 */
final class CallableValuesControl extends Control
{

	public bool $flag = false;

	public function renderCallUserFunc(): void
	{
		call_user_func([$this, 'fill']);
		call_user_func_array([$this, 'fillWith'], [$this->template]);
		array_map([$this, 'mapped'], [1]);
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderLocal(): void
	{
		$closure = function (): void {
			$this->template->closure = 1;
		};
		$closure();
		$arrow = static fn (Template $template) => $template->arrow = 1;
		$arrow($this->template);
		(function (): void {
			$this->template->immediately = 1;
		})();
		(new InvokableFiller())($this->template);
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderReplaced(): void
	{
		$closure = function (): void {
			$this->template->first = 1;
		};
		if ($this->flag) {
			$closure = function (): void {
				$this->template->second = 1;
			};
		}

		$closure();
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderKeptForLater(): void
	{
		$template = $this->template;
		register_shutdown_function(static function () use ($template): void {
			$template->atShutdown = 1;
		});
		$template->render(__DIR__ . '/t.latte');
	}

	private function fill(): void
	{
		$this->template->filled = 1;
	}

	private function fillWith(Template $template): void
	{
		$template->filledWith = 1;
	}

	private function mapped(): void
	{
		$this->template->mapped = 1;
	}

}
