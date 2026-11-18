<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class FirstClassCallableControl extends Control
{

	/** @var list<callable> */
	public array $onThing = [];

	public function renderEvent(): void
	{
		$this->onThing[] = $this->fill(...);
		$this->onThing();
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderInvoked(): void
	{
		$this->assign(...)();
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderLater(): void
	{
		$callback = $this->late(...);
		$this->template->render(__DIR__ . '/t.latte');
		$callback();
	}

	private function fill(): void
	{
		$this->template->filled = 1;
	}

	private function assign(): void
	{
		$this->template->assigned = 1;
	}

	private function late(): void
	{
		$this->template->late = 1;
	}

}
