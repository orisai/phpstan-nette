<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class ScopeTypingControl extends Control
{

	public function renderConditionalReturn(): void
	{
		$this->template->address = $this->address(false);
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderReassignedParameter(?ScopeTypingRow $row): void
	{
		$row = $row ?? new ScopeTypingRow();
		$this->template->row = $row;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderInlineVar(ScopeTypingRows $rows): void
	{
		$row = $rows->first();
		$this->template->first = $row;
		/** @var ScopeTypingRow $row */
		$row = $rows->any();
		$this->template->any = $row;
		$this->template->render(__DIR__ . '/t.latte');
	}

	/**
	 * @return ($throw is true ? string : string|false)
	 */
	public function address(bool $throw = true)
	{
		return $throw ? 'a' : false;
	}

}
