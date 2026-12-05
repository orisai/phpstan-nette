<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneConstructed extends Control
{

	public function attachedByTheFormsConstructor(): void
	{
		new UiForm($this, 'built');
		$copy = clone $this;
	}

	public function constructedHere(): void
	{
		$constructed = new FormCloneConstructing();
		$copy = clone $constructed;
	}

	public function parameter(FormCloneConstructing $constructed): void
	{
		$copy = clone $constructed;
	}

}

final class FormCloneConstructing extends Control
{

	public function __construct()
	{
		$this->addComponent(new UiForm(), 'form');
	}

	public function copy(): self
	{
		return clone $this;
	}

	protected function createComponentOther(): UiForm
	{
		return new UiForm();
	}

}
