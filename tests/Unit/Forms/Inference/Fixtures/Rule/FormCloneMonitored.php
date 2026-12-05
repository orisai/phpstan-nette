<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneMonitored extends Control
{

	public function receivedByAClosure(): void
	{
		$this['form']->monitor(self::class, function (self $control): void {
			$copy = clone $control;
		});
	}

	public function receivedByAnArrowFunction(UiForm $form): void
	{
		$form->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function receivedByAClosureCapturingTheForm(UiForm $form): void
	{
		$form->monitor(self::class, function (self $control) use ($form): void {
			$copy = clone $control;
		});
	}

	public function afterACall(): void
	{
		$this['form']->monitor(self::class, function (self $control): void {
			$control->getComponent('form');
			$copy = clone $control;
		});
	}

	public function onDetaching(): void
	{
		$this['form']->monitor(self::class, null, function (self $control): void {
			$copy = clone $control;
		});
	}

	public function notCapturingTheForm(UiForm $form): void
	{
		$form->monitor(self::class, function (self $control): void {
			$copy = clone $control;
		});
	}

	public function theCallbacksOwnObject(): void
	{
		$this['form']->monitor(self::class, function (self $control): void {
			$copy = clone $this;
		});
	}

	public function monitoredByAControl(Control $control): void
	{
		$control->monitor(self::class, fn (self $parent): self => clone $parent);
	}

	public function receivedByAnArrowFunctionOnAChild(): void
	{
		$this['form']->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function monitoredUnderAChild(): void
	{
		$this['holding']['form']->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function monitoringAnotherClass(): void
	{
		$this['form']->monitor(FormCloneHolding::class, fn (FormCloneHolding $holding): FormCloneHolding => clone $holding);
	}

	protected function createComponentHolding(): FormCloneHolding
	{
		return new FormCloneHolding();
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
