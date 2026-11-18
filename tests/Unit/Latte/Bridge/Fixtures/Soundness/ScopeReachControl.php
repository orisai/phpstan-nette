<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function compact;
use function extract;
use function func_get_args;

/**
 * @property-read Template $template
 */
final class ScopeReachControl extends Control
{

	public function renderInclude(): void
	{
		include __DIR__ . '/included.php';
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderEval(): void
	{
		eval('');
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderExtract(): void
	{
		extract(['template' => $this->template]);
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderCompact(): void
	{
		$template = $this->template;
		$all = compact('template');
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderVariableVariable(string $name): void
	{
		$template = $this->template;
		$$name->dynamic = 1;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderClone(): void
	{
		$holder = new TemplateHolder($this->template);
		$clone = clone $holder;
		$clone->template->cloned = 1;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderDestructured(): void
	{
		foreach ([[$this->template]] as [$template]) {
			$template->destructured = 1;
		}

		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderExtraArgument(): void
	{
		$this->untyped($this->template);
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderPlain(): void
	{
		$this->template->render(__DIR__ . '/t.latte');
	}

	private function untyped(): void
	{
		$template = func_get_args()[0];
		$template->extra = 1;
	}

}
