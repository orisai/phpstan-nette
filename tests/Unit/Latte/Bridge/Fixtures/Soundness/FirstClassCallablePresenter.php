<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class FirstClassCallablePresenter extends Presenter
{

	public function actionEdit(int $id): void
	{
		$form = $this->getComponent('form');
		$form->onSuccess[] = $this->editFormSucceeded(...);
	}

	public function renderEdit(int $id): void
	{
		$this->template->item = $id;
	}

	public function editFormSucceeded(Form $form): void
	{
		$this->redirect('this');
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->onSuccess[] = $this->editFormSucceeded(...);

		return $form;
	}

}
