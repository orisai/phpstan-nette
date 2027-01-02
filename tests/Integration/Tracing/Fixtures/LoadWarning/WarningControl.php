<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Fixtures\LoadWarning;

use Nette\Application\UI\Control;

/**
 * @property-read WarningTemplate $template
 */
final class WarningControl extends Control
{

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/warning.latte');
		$this->template->render();
	}

}
