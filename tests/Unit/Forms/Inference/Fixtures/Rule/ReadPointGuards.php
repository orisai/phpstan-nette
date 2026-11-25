<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

// Reads of a name a form holds on some paths only: a guard through an alias of the container read, a read after the
// add in the same branch, through the variable holding the container, a container variable rebound later, a read in
// a closure created after the add and in the row factory of the add itself are not reported; the read after the
// branch, through an alias written twice and in a closure created before the add are.
final class ReadPointGuards extends Control
{

	public bool $flag = false;

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('q');
		if ($this->flag) {
			$edit = $form->addContainer('inline');
			if ($this->flag) {
				$edit->addSubmit('submit');
				$edit->addSubmit('cancel');
			}

			$form->addCheckbox('top');
			$form['top']->getValue();
			$form['inline']['submit']->getValue();
		}

		$form['top']->getValue();
		$box = $form->addContainer('box');
		$box->addText('kept');
		if ($this->flag) {
			$box->addText('late');
			$form['box']['late']->getValue();
		}

		if ($this->flag) {
			$box = $form->getValues();
		}

		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	protected function createComponentDynamic(): ApplicationForm
	{
		$form = new ApplicationForm();
		$early = function () use ($form): void {
			$form['rows']->getContainers();
		};
		if ($this->flag) {
			$form->addDynamic('rows', function (FormContainer $row) use ($form): void {
				$row->addText('v');
				foreach ($form['rows']->getContainers() as $other) {
				}
			});
			$later = function () use ($form): void {
				$form['rows']->getContainers();
			};
		}

		if ($this->flag) {
			$widget = $form->addContainer('widget');
			$widget->addDynamic('items', function (FormContainer $row) use ($widget): void {
				$row->addText('v');
				foreach ($widget['items']->getContainers() as $other) {
				}
			});
		}

		return $form;
	}

	public function succeeded(Form $form): void
	{
		if (isset($form['inline']['submit']) && isset($form['inline']['cancel'])) {
			$edit = $form['inline'];
			if ($edit['submit']->isSubmittedBy() || $edit['cancel']->isSubmittedBy()) {
				$edit['submit']->isSubmittedBy();
			}
		}

		if (isset($form['inline']['submit'])) {
			$twice = $form['inline'];
			$twice = $form['inline'];
			$twice['submit']->isSubmittedBy();
		}

		$form['box']['kept']->getValue();
		$form['inline']['submit']->isSubmittedBy();
	}

}
