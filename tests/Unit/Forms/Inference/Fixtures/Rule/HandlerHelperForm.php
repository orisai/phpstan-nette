<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

// A handler hands the form it was registered on to the helpers it calls: the helpers read that form, a name it does not
// hold does not exist, however public the handler is (the owner's ruling of 2026-11-28).
final class HandlerHelperForm extends Control
{

	protected function createComponentFilter(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addContainer('filter')->addText('userIdsList');
		$form->addSubmit('send');
		$form->onSuccess[] = [$this, 'formSuccess'];

		return $form;
	}

	public function formSuccess(ApplicationForm $form): void
	{
		$this->importByIds($form);
	}

	private function importByIds(ApplicationForm $form): void
	{
		$this->import($form, []);
	}

	/**
	 * @param list<int> $items
	 */
	private function import(ApplicationForm $form, array $items): void
	{
		$form['filter']['userIdsList']->setValue($items);
		$form['send']->caption = 'Import';
		$form['nope']->getValue();
	}

}

// One handler registered on two forms: a name one of them holds is possible, one neither holds does not exist.
final class HandlerHelperTwoForms extends Control
{

	protected function createComponentFirst(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('first');
		$form->addText('shared');
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	protected function createComponentSecond(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('shared');
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	public function saved(ApplicationForm $form): void
	{
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['shared']->getValue();
		$form['first']->getValue();
		$form['neither']->getValue();
	}

}

// A helper a handler calls and a method that is no handler calls with a form the trace does not know: the helper's
// form is open.
final class HandlerHelperAlsoCalledElsewhere extends Control
{

	public ApplicationForm $other;

	public function __construct(ApplicationForm $other)
	{
		$this->other = $other;
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	public function saved(ApplicationForm $form): void
	{
		$this->store($form);
	}

	public function refresh(ApplicationForm $form): void
	{
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['name']->getValue();
		$form['nope']->getValue();
	}

}

// A handler replacing its parameter before the call hands what it assigned: a form the trace does not know.
final class HandlerHelperReassigned extends Control
{

	private ApplicationForm $other;

	public function __construct(ApplicationForm $other)
	{
		$this->other = $other;
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	public function saved(ApplicationForm $form): void
	{
		$form = $this->other;
		$this->store($form);
	}

	private function store(ApplicationForm $form): void
	{
		$form['nope']->getValue();
	}

}

// A container's `onValidate` gives the container, a button's `onClick` the button, whose form is the form holding it.
final class HandlerHelperContainerAndButton extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$box = $form->addContainer('box');
		$box->addText('inner');
		$box->onValidate[] = [$this, 'boxValidated'];
		$form->addSubmit('save')->onClick[] = [$this, 'saveClicked'];

		return $form;
	}

	public function boxValidated(Container $box): void
	{
		$this->checkBox($box);
	}

	private function checkBox(Container $box): void
	{
		$box['inner']->getValue();
		$box['nope']->getValue();
	}

	public function saveClicked(SubmitButton $button): void
	{
		$this->afterSave($button->getForm());
	}

	private function afterSave(Form $form): void
	{
		$form['box']->getComponents();
		$form['missing']->getValue();
	}

}
