<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

/** The form is attached to $this for certain: an arm entered on its parent being another is entered by no path. */
final class FormCloneRefusedArms extends Control
{

	public bool $flag = false;

	public function elseArm(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		if ($form->getParent() === $this) {
			$this->flag = true;
		} else {
			$copy = clone $this;
		}
	}

	public function elseifArm(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		if ($this->flag) {
			$this->flag = false;
		} elseif ($form->getParent() === null) {
			$copy = clone $this;
		}
	}

	public function afterAnEarlyReturn(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		if ($form->getParent() === $this) {
			return;
		}

		$copy = clone $this;
	}

	public function afterAnAssert(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		assert($form->getParent() === null);
		$copy = clone $this;
	}

	public function ternaryArm(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		$copy = $form->getParent() !== $this ? clone $this : null;
	}

	public function rightOfAnd(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		$form->getParent() === null && $this->keep(clone $this);
	}

	public function rightOfOr(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		$form->getParent() === $this || $this->keep(clone $this);
	}

	public function matchArm(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		$copy = match (true) {
			$form->getParent() === null => clone $this,
			default => null,
		};
	}

	public function matchDefaultArm(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		$copy = match (true) {
			$form->getParent() === $this => null,
			default => clone $this,
		};
	}

	public function refusedOnOnePathOnly(bool $attach): void
	{
		$form = new UiForm();
		if ($attach) {
			$this['form'] = $form;
		}

		if ($form->getParent() === null) {
			$copy = clone $this;
		}
	}

	public function decidedByTheTrace(): void
	{
		$form = new UiForm();
		if ($form === null) {
			$copy = clone $this;
		}
	}

	public function anotherFindingInTheArm(): void
	{
		$form = new UiForm();
		$this['form'] = $form;
		if ($form->getParent() === null) {
			$copy = clone $form;
		}
	}

	private function keep(self $copy): bool
	{
		return $copy->flag;
	}

	protected function createComponentOther(): ?UiForm
	{
		return null;
	}

}
