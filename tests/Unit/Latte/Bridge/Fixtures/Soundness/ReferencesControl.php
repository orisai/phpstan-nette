<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class ReferencesControl extends Control
{

	/** @var mixed */
	public $kept;

	public function renderAlias(): void
	{
		$template = null;
		$alias = &$template;
		$alias = $this->template;
		$template->aliased = 1;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderOut(): void
	{
		$template = null;
		$this->out($template);
		$template->out = 1;
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderPropertyReference(): void
	{
		$alias = &$this->kept;
		$alias = $this->template;
		$this->template->render(__DIR__ . '/t.latte');
	}

	/**
	 * @param mixed $template
	 */
	private function out(&$template): void
	{
		$template = $this->template;
	}

}
