<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use function random_int;

/**
 * @property-read Template $template
 */
final class StatementOrderControl extends Control
{

	public function renderAssignedEarlier(): void
	{
		$this->seen($this->template->early = 1, $this->template->render(__DIR__ . '/t.latte'));
	}

	public function renderAssignedLater(): void
	{
		$this->seen($this->template->render(__DIR__ . '/t.latte'), $this->template->late = 1);
	}

	public function renderThroughALocal(): void
	{
		$this->seen($template = $this->template, $template->local = 1, $template->render(__DIR__ . '/t.latte'));
	}

	public function renderFileSetEarlier(): void
	{
		$this->seen($this->template->setFile(__DIR__ . '/t.latte'), $this->template->render());
	}

	public function renderFileSetLater(): void
	{
		$this->seen($this->template->render(), $this->template->setFile(__DIR__ . '/t.latte'));
	}

	public function renderFileSetDeeperEarlier(): void
	{
		$this->seen([$this->template->setFile(__DIR__ . '/t.latte')], $this->template->render());
	}

	public function renderFileSetMaybe(): void
	{
		$this->seen($this->maybe() && $this->template->setFile(__DIR__ . '/t.latte'), $this->template->render());
	}

	public function renderFileSetInASplitStatement(): void
	{
		$this->seen($this->template->setFile(__DIR__ . '/t.latte'), $split = 1, $this->template->render(), $split);
	}

	private function maybe(): bool
	{
		return random_int(0, 1) === 1;
	}

	/**
	 * @param mixed ...$arguments
	 */
	private function seen(...$arguments): void
	{
	}

}
