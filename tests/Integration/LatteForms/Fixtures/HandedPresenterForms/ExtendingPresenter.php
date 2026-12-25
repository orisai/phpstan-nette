<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedPresenterForms;

use Nette\Application\UI\Presenter;

abstract class ExtendingPresenter extends Presenter
{

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->getTemplate()->form->addText('late');
	}

}
