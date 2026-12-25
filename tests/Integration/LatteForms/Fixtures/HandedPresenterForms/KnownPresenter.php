<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedPresenterForms;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class KnownPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		$this->getTemplate()->started = $this['edit'];
	}

	public function actionDefault(): void
	{
		$form = new Form();
		$form->addText('name');
		$this->getTemplate()->form = $form;
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
