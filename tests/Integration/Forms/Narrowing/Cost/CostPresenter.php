<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Cost;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class CostPresenter extends Presenter
{

	public bool $flag = false;

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		$box = $form->addContainer('address');
		$box->addText('city');
		if ($this->flag) {
			$form->addCheckbox('extra');
		}

		$form->addSubmit('save');
		$form->onSuccess[] = [$this, 'editSucceeded'];

		return $form;
	}

	protected function createComponentSearch(): Form
	{
		$form = new Form();
		$form->addText('term');
		$form->onSuccess[] = [$this, 'searchSucceeded'];

		return $form;
	}

	protected function createComponentMade(): Form
	{
		return CostFormMaker::make();
	}

	public function editSucceeded(Form $form): void
	{
		$form['name']->getValue();
		$form['address']['city']->getValue();
		if (isset($form['extra'])) {
			$form['extra']->getValue();
		}
	}

	public function searchSucceeded(Form $form): void
	{
		$form['term']->getValue();
	}

	public function renderDefault(): void
	{
		$this['edit']['name']->getValue();
		$this['edit']['address']['city']->getValue();
		$this['search']['term']->getValue();
		$this['made']['made']->getValue();
		$this['owned']['form']['one']->getValue();
	}

	protected function createComponentOwned(): CostOwner
	{
		return new CostOwnerOne('owned');
	}

}
