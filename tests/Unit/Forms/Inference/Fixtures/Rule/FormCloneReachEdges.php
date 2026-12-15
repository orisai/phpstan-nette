<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\UncloningHolder;

final class FormCloneReachEdges extends Control
{

	public function deep(FormCloneDeep17 $form): void
	{
		$copy = clone $form;
	}

	public function unknownClass(FormCloneMissing $missing): void
	{
		$copy = clone $missing;
	}

	public function attachedFormNotThrowing(): void
	{
		$this->addComponent(new FormCloneUncloningForm(), 'other');
		$copy = clone $this;
	}

	public function notWholeStatement(): void
	{
		$this->addComponent(new UiForm(), 'other');
		echo get_class(clone $this);
	}

	public function underAHolderNotCloning(): void
	{
		$holder = new UncloningHolder();
		$holder->addComponent(new UiForm(), 'form');
		$this['holder'] = $holder;
		$copy = clone $this;
	}

	protected function createComponentForm(): FormCloneUncloningForm
	{
		return new FormCloneUncloningForm();
	}

}
