<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

abstract class WiringBasePresenter extends Presenter
{

	protected function createComponentBaseForm(): Form
	{
		$form = new Form();
		$this->wireBase($form);

		return $form;
	}

	protected function createComponentReplacedForm(): Form
	{
		$form = new Form();
		$form->onSuccess[] = [$this, 'replacedSaved'];

		return $form;
	}

	protected function createComponentKeptForm(): Form
	{
		$form = new Form();
		$form->onSuccess[] = [$this, 'keptSaved'];

		return $form;
	}

	private function wireBase(Form $form): void
	{
		$form->onSuccess[] = [$this, 'baseSaved'];
	}

}
