<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
abstract class AbstractActionlessHooksPresenter extends Presenter
{

	public bool $away = false;

	protected function startup(): void
	{
		parent::startup();
		$this->template->started = 1;
		if ($this->away) {
			$this->redirect('this');
		}
	}

	protected function beforeRender(): void
	{
		$this->template->shared = 1;
	}

}
