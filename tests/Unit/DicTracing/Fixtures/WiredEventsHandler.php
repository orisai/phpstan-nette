<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures;

final class WiredEventsHandler
{

	public function started(WiredEventsPresenter $presenter): void
	{
		$presenter->template->started = true;
	}

	public static function rendered(WiredEventsPresenter $presenter): void
	{
		$presenter->template->rendered = 1;
	}

}
