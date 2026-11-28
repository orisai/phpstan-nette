<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

// The argument an event's firing code passes `$this` at is the object the handler was registered on: nette/forms'
// `onRender` and an application form's `onAnchor`, and an event of a first-party form fired as `$this->onSelect($this,
// …)` give the form.
final class HandlerSenderEvents extends Control
{

	protected function createComponentForm(): SelectingForm
	{
		$form = new SelectingForm();
		$form->addText('name');
		$form->onRender[] = [$this, 'rendering'];
		$form->onAnchor[] = [$this, 'anchored'];
		$form->onSelect[] = [$this, 'selected'];
		$form->onPick[] = [$this, 'picked'];
		$form->onMixed[] = [$this, 'mixed'];

		return $form;
	}

	public function rendering(SelectingForm $form): void
	{
		$form['name']->getValue();
		$form['nope']->getValue();
	}

	public function anchored(SelectingForm $form): void
	{
		$form['nope']->getValue();
	}

	public function selected(SelectingForm $form, int $value): void
	{
		$form['nope']->getValue();
	}

	public function picked(int $value, SelectingForm $form): void
	{
		$form['nope']->getValue();
	}

	public function mixed(SelectingForm $form): void
	{
		$form['nope']->getValue();
	}

}

// A handler registered on two forms of different classes reads the join of both.
final class HandlerSenderTwoClasses extends Control
{

	protected function createComponentFirst(): SelectingForm
	{
		$form = new SelectingForm();
		$form->addText('first');
		$form->onSelect[] = [$this, 'selected'];

		return $form;
	}

	protected function createComponentSecond(): OtherSelectingForm
	{
		$form = new OtherSelectingForm();
		$form->addText('second');
		$form->onSelect[] = [$this, 'selected'];

		return $form;
	}

	public function selected(Form $form): void
	{
		$form['first']->getValue();
		$form['neither']->getValue();
	}

}

class SelectingForm extends Form
{

	/** @var list<callable(self, int): void> */
	public array $onSelect = [];

	/** @var list<callable(int, self): void> */
	public array $onPick = [];

	/** @var list<callable> */
	public array $onMixed = [];

	public function select(int $value): void
	{
		$this->onSelect($this, $value);
		$this->onPick($value, $this);
		$this->onMixed($this);
		$this->onMixed($value);
	}

}

final class OtherSelectingForm extends Form
{

	/** @var list<callable(self): void> */
	public array $onSelect = [];

	public function select(): void
	{
		$this->onSelect($this);
	}

}
