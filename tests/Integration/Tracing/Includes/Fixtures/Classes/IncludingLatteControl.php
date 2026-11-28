<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing\Includes\Fixtures\Classes;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class IncludingLatteControl extends Control
{

	public function render(): void
	{
		$this->template->shown = 1;
		include __DIR__ . '/../parts/banner.html'; // include-targets: ../parts/banner.html
		$this->template->render(__DIR__ . '/templates/included.latte');
	}

	public function renderThis(): void
	{
		$this->template->shown = 1;
		include __DIR__ . '/../parts/this-reader.php'; // include-targets: ../parts/this-reader.php
		$this->template->render(__DIR__ . '/templates/includedThis.latte');
	}

}
