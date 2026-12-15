<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\InvalidArgumentException;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

/**
 * A guard of a nested control, a throwing getComponent() before the read, and a try before it that may not leave.
 */
final class GuardedValueReadEdges extends Control
{

	public bool $flag = false;

	public function nested(): void
	{
		$form = new AppForm();
		$address = $form->addContainer('address');
		$address->addText('street');
		if ($this->flag) {
			$address->addText('city');
		}

		$values = $form->getValues();
		$values->address->city;
		if (isset($form['address']['city'])) {
			$values->address->city;
		}
	}

	public function throwingRead(): void
	{
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$values = $form->getValues();
		$form->getComponent('sometimes', false);
		$values->sometimes;
		$form->getComponent('sometimes');
		$values->sometimes;
	}

	public function tryWithFinally(): void
	{
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$values = $form->getValues();
		try {
			$form['sometimes'];
		} catch (InvalidArgumentException $e) {
			return;
		} finally {
			$this->flag = true;
		}

		$values->sometimes;
	}

	public function catchNotLeaving(): void
	{
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$values = $form->getValues();
		try {
			$form['sometimes'];
		} catch (InvalidArgumentException $e) {
			$this->flag = true;
		}

		$values->sometimes;
	}

	public function handlerOutsideAFactory(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->onSuccess[] = function (AppForm $form, ArrayHash $values): void {
			$values->nope;
			if (isset($form['other'])) {
				$values->other;
			}
		};
	}

	public function mappedThroughAConstructor(): void
	{
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('sometimes');
		}

		$dto = $form->getValues(GuardedValueReadEdgesDto::class);
		$dto->sometimes;
	}

}

final class GuardedValueReadEdgesDto
{

	public string $a;

	public string $sometimes;

	public function __construct(string $a, string $sometimes)
	{
		$this->a = $a;
		$this->sometimes = $sometimes;
	}

}
