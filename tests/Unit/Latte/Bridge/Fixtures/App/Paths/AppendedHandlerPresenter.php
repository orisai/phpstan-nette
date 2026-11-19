<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class AppendedHandlerPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$widget = new EventfulWidget();
		EventfulWidgetBinder::bind($widget, $this);
		$other = new EventfulWidget();
		EventfulWidgetBinder::bind($other, $this);
		$widget->load();
	}

}
