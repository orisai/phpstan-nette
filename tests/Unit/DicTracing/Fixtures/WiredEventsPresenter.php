<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class WiredEventsPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->template->title = 'Wired';
	}

}
