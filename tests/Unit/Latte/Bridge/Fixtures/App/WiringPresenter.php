<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Form;

final class WiringPresenter extends WiringBasePresenter
{

	public function actionDefault(): void
	{
	}

	public function baseSaved(): void
	{
		$this->setView('base');
	}

	public function replacedSaved(): void
	{
		$this->setView('replaced');
	}

	public function keptSaved(): void
	{
		$this->setView('kept');
	}

	protected function createComponentReplacedForm(): Form
	{
		return new Form();
	}

	protected function createComponentKeptForm(): Form
	{
		$form = parent::createComponentKeptForm();
		$form->addText('name');

		return $form;
	}

}
