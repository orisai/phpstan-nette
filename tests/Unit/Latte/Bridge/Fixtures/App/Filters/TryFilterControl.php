<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use RuntimeException;

/**
 * @property-read DefaultTemplate $template
 */
final class TryFilterControl extends Control
{

	public function render(): void
	{
		try {
			$this->template->addFilter('inTry', 'strtoupper');
		} catch (RuntimeException $e) {
			$this->template->addFilter('inCatch', 'strtolower');
		} finally {
			$this->template->addFilter('inFinally', 'trim');
		}

		$this->template->render(__DIR__ . '/try.latte');
	}

}
