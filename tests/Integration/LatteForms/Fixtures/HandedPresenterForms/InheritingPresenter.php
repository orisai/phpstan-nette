<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedPresenterForms;

use Nette\Application\UI\Form;

final class InheritingPresenter extends ExtendingPresenter
{

	public function actionDefault(): void
	{
		$form = new Form();
		$form->addText('name');
		$this->getTemplate()->form = $form;
	}

}
