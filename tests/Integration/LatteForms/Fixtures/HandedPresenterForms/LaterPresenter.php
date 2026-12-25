<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedPresenterForms;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class LaterPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$form = new Form();
		$form->addText('name');
		$this->getTemplate()->form = $form;
	}

	public function renderDefault(): void
	{
		$this->getTemplate()->form->addText('late');
	}

}
