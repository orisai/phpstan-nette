<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class GotoControl extends Control
{

	public function renderHelper(): void
	{
		$this->fill();
		$this->template->render(__DIR__ . '/t.latte');
	}

	public function renderSkipping(): void
	{
		goto skip;
		$this->template->skipped = 1;
		skip:
		$this->template->render(__DIR__ . '/t.latte');
	}

	private function fill(): void
	{
		goto skip;
		$this->template->skipped = 1;
		skip:
	}

}
