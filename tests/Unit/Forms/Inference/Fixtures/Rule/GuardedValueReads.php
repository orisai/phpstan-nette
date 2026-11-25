<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\InvalidArgumentException;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;

// A guard of a control on the form whose values are read removes the cause "the control may not exist" from a read of
// its value: an isset() of it or of anything inside it, a checked getComponent('x', false), an early return and a
// throwing read that certainly ran before. An open shape keeps the read possible, the tip naming only the unknown
// flags; a control also disabled on some paths keeps that cause; a guard on another form proves nothing.
final class GuardedValueReads extends Control
{

	public bool $flag = false;

	/** @var list<string> */
	public array $names = [];

	public function open(): void
	{
		$form = new ApplicationForm();
		foreach ($this->names as $name) {
			$form->addText($name);
		}

		$values = $form->getValues();
		if (!isset($form['group']['submit'])) {
			return;
		}

		$values->group;
		$values->other;
	}

	public function sometimes(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$values = $form->getValues();
		$values->sometimes;
		if (isset($form['sometimes'])) {
			$values->sometimes;
		}

		if ($form->getComponent('sometimes', false) !== null) {
			$form->getValues()['sometimes'];
		}

		try {
			$form['sometimes'];
		} catch (InvalidArgumentException $e) {
			return;
		}

		$values->sometimes;
	}

	public function anotherForm(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$values = $form->getValues();
		$other = new ApplicationForm();
		$other->addText('sometimes');
		if (isset($other['sometimes'])) {
			$values->sometimes;
		}
	}

	public function disabledToo(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		if ($this->flag) {
			$both = $form->addText('both');
			if ($this->flag) {
				$both->setDisabled();
			}
		}

		$values = $form->getValues();
		if (isset($form['both'])) {
			$values->both;
		}
	}

	public function mapped(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$dto = $form->getValues(GuardedValueReadsDto::class);
		$dto->sometimes;
		if (isset($form['sometimes'])) {
			$dto->sometimes;
		}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		foreach ($this->names as $name) {
			$form->addText($name);
		}

		$form->onSuccess[] = function (Form $form, ArrayHash $values): void {
			$values->unguarded;
			if (!isset($form['group']['submit'])) {
				return;
			}

			$values->group;
		};

		return $form;
	}

}

final class GuardedValueReadsDto
{

	public string $a;

	public string $sometimes;

}
