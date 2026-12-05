<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneUnderChild extends Control
{

	public function underAChild(): void
	{
		$this['holding']['form'];
		$copy = clone $this;
	}

	public function underAChildCallingItsParentsClone(): void
	{
		$this['deep']['form'];
		$copy = clone $this;
	}

	public function childOnly(): void
	{
		$this['holding'];
		$copy = clone $this;
	}

	public function underAChildKeepingItsChildren(): void
	{
		$this['shallow']['form'];
		$copy = clone $this;
	}

	protected function createComponentHolding(): FormCloneHolding
	{
		return new FormCloneHolding();
	}

	protected function createComponentDeep(): FormCloneDeepHolding
	{
		return new FormCloneDeepHolding();
	}

	protected function createComponentShallow(): FormCloneShallowHolding
	{
		return new FormCloneShallowHolding();
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}

final class FormCloneDeepHolding extends Control
{

	public function __clone()
	{
		parent::__clone();
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}

final class FormCloneShallowHolding extends Control
{

	public function __clone()
	{
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
