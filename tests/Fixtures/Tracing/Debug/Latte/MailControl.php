<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Latte;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;
use function OriPhpstan\Trace\Testing\dumpTrace;
use function strtoupper;

final class MailControl extends Control
{

	public function render(): void
	{
		$template = $this->template;
		$template->render(__DIR__ . '/show.latte');
		dumpTrace($template);
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate($class);
		$template->addFilter('upper', static fn (string $text): string => strtoupper($text));

		return $template;
	}

}
