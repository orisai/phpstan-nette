<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
abstract class UnsentStartupBasePresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->template->leaving = 1;
		$this->redirect('Home:');
	}

}
