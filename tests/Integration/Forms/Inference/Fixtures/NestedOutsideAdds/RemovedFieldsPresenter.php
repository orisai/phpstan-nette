<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Presenter;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

abstract class RemovedFieldsPresenter extends Presenter
{

	protected function createComponentKept(): AppForm
	{
		return $this->form();
	}

	protected function createComponentLiteral(): AppForm
	{
		$form = $this->form();
		unset($form['rep'][0]['first']);

		return $form;
	}

	protected function createComponentComponent(): AppForm
	{
		$form = $this->form();
		$row = $form['rep'][0];
		$row->removeComponent($row['first']);

		return $form;
	}

	protected function createComponentIterated(): AppForm
	{
		$form = $this->form();
		foreach ($form['rep']->getContainers() as $row) {
			unset($row['first']);
		}

		return $form;
	}

	protected function createComponentConditional(): AppForm
	{
		$form = $this->form();
		if ($this->isAjax()) {
			unset($form['rep'][0]['first']);
		}

		return $form;
	}

	protected function createComponentComputed(): AppForm
	{
		$form = $this->form();
		unset($form['rep'][0][(string) $this->getParameter('name')]);

		return $form;
	}

	protected function createComponentHanded(): AppForm
	{
		$form = $this->form();
		$this->strip($form['rep'][0]);

		return $form;
	}

	protected function createComponentBelow(): AppForm
	{
		$form = $this->form();
		unset($form['rep'][0]['in']['third']);

		return $form;
	}

	protected function createComponentBelowEach(): AppForm
	{
		$form = $this->form();
		foreach ($form['rep']->getContainers() as $row) {
			$in = $row['in'];
			$in->removeComponent($in['third']);
		}

		return $form;
	}

	protected function createComponentNested(): AppForm
	{
		$form = $this->form();
		unset($form['rep'][0]['inner'][1]['fifth']);

		return $form;
	}

	protected function createComponentComputedBelow(): AppForm
	{
		$form = $this->form();
		unset($form['rep'][0][(string) $this->getParameter('name')]['third']);

		return $form;
	}

	protected function createComponentContainer(): AppForm
	{
		$form = $this->form();
		unset($form['rep'][0]['in']);

		return $form;
	}

	protected function createComponentEach(): AppForm
	{
		$form = $this->form();
		$row = $form['rep'][0];
		foreach ($row->getComponents() as $component) {
			$row->removeComponent($component);
		}

		return $form;
	}

	private function strip(Container $row): void
	{
		unset($row['stripped']);
	}

	private function form(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('first');
			$row->addText('second');
			$row->addText('stripped');
			$in = $row->addContainer('in');
			$in->addText('third');
			$in->addText('fourth');
			$row->addDynamic('inner', static function (FormContainer $inner): void {
				$inner->addText('fifth');
				$inner->addText('sixth');
			});
		});

		return $form;
	}

}
