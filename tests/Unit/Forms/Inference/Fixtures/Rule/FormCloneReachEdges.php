<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed\UncloningHolder;

class FormCloneDeep1 extends Form
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep2 extends FormCloneDeep1
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep3 extends FormCloneDeep2
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep4 extends FormCloneDeep3
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep5 extends FormCloneDeep4
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep6 extends FormCloneDeep5
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep7 extends FormCloneDeep6
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep8 extends FormCloneDeep7
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep9 extends FormCloneDeep8
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep10 extends FormCloneDeep9
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep11 extends FormCloneDeep10
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep12 extends FormCloneDeep11
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep13 extends FormCloneDeep12
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep14 extends FormCloneDeep13
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep15 extends FormCloneDeep14
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep16 extends FormCloneDeep15
{

	public function __clone()
	{
		parent::__clone();
	}

}

class FormCloneDeep17 extends FormCloneDeep16
{

	public function __clone()
	{
		parent::__clone();
	}

}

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
