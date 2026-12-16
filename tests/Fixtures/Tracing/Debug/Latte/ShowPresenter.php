<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Latte;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use function OriPhpstan\Trace\Testing\dumpTrace;
use function strtoupper;

/** @property-read DefaultTemplate $template */
final class ShowPresenter extends Presenter
{

	public function renderDefault(bool $withFooter, string $name): void
	{
		$template = $this->template;
		$template->setFile(__DIR__ . '/show.latte');
		$template->addFilter('upper', static fn (string $text): string => strtoupper($text));
		if ($withFooter) {
			$template->footer = 'footer';
		}

		$template->addFunction($name, static fn (): string => 'dynamic');
		dumpTrace($template);
	}

	public function renderMail(): void
	{
		$mail = $this->createTemplate();
		$mail->subject = 'subject';
		$mail->render(__DIR__ . '/show.latte', ['footer' => 'footer']);
		dumpTrace($mail);
	}

}
