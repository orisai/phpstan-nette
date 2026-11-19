<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

final class EventfulWidgetBinder
{

	public static function bind(EventfulWidget $widget, AppendedHandlerPresenter $presenter): void
	{
		$widget->onLoad[] = static function (string $label) use ($presenter): void {
			$presenter->template->label = $label;
		};
	}

}
