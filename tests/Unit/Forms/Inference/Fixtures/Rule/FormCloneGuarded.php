<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneGuarded extends Control
{

	public bool $enabled = true;

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

	public function fetchedOrNull(): void
	{
		if ($this->getComponent('form', false) !== null) {
			$copy = clone $this;
		}
	}

	public function checkedOutsideTheGuard(): void
	{
		$exists = isset($this['form']);
		$copy = clone $this;
	}

	public function addedOnSomePaths(bool $add): void
	{
		if ($add) {
			$this['added'] = new UiForm();
		}

		if (isset($this['added'])) {
			$copy = clone $this;
		}
	}

	public function parentOfAForm(UiForm $form): void
	{
		if ($form->getParent() === $this) {
			$copy = clone $this;
		}
	}

	public function ancestorOfAForm(UiForm $form): void
	{
		if ($form->lookup(self::class, false) === $this) {
			$copy = clone $this;
		}
	}

	protected function createComponentForm(): ?UiForm
	{
		return $this->enabled ? new UiForm() : null;
	}

}
