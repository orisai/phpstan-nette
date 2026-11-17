<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

use Nette\Application\UI\Presenter;

abstract class PrecisionApplicationBasePresenter extends Presenter
{

	protected bool $showBar = false;

	public bool $signedIn = false;

	protected function startup(): void
	{
		parent::startup();
		if ($this->signedIn && $this->getAction() !== 'logout') {
			$this->redirect('Sign:in');
		}
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->showBar = $this->showBar;
		$this->template->hideMenu = $this->signedIn;
	}

}
