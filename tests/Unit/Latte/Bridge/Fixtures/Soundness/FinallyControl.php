<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class FinallyControl extends Control
{

	public bool $flag = false;

	public function render(): void
	{
		$this->fill();
		$this->template->render(__DIR__ . '/t.latte');
	}

	private function fill(): void
	{
		try {
			if ($this->flag) {
				return;
			}
		} finally {
			$this->template->finally = 1;
		}

		$this->template->afterTry = 1;
	}

}
