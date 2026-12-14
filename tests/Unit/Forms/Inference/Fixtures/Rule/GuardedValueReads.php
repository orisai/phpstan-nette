<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\InvalidArgumentException;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

/**
 * A guard of a control removes the cause that it may not exist from a read of its value; an open shape, a control
 * disabled on some paths and a guard on another form keep it.
 */
final class GuardedValueReads extends Control
{

	public bool $flag = false;

	/** @var list<string> */
	public array $names = [];

	public function open(): void
	{
		$form = new AppForm();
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
		$form = new AppForm();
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
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$values = $form->getValues();
		$other = new AppForm();
		$other->addText('sometimes');
		if (isset($other['sometimes'])) {
			$values->sometimes;
		}
	}

	public function disabledToo(): void
	{
		$form = new AppForm();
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
		$form = new AppForm();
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
