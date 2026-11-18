<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use LogicException;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use RuntimeException;

/**
 * @property-read Template $template
 */
final class CatchesControl extends Control
{

	public function render(): void
	{
		try {
			$this->inner();
		} catch (LogicException $e) {
			$this->template->outer = 1;
		}

		$this->template->render(__DIR__ . '/t.latte');
	}

	private function inner(): void
	{
		try {
			throw new LogicException();
		} catch (RuntimeException $e) {
			$this->template->inner = 1;
		}

		$this->template->afterInner = 1;
	}

}
