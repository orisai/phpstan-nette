<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;

final class FormCloneAttached extends Control
{

	public function added(): void
	{
		$this->addComponent(new UiForm(), 'other');
		$copy = clone $this;
	}

	public function assigned(): void
	{
		$this['other'] = new UiForm();
		$copy = clone $this;
	}

	public function fetched(): self
	{
		$this['form'];

		return clone $this;
	}

	public function fetchedByName(): void
	{
		$this->getComponent('form');
		clone $this;
	}

	public function local(): void
	{
		$holding = new FormCloneHolding();
		$holding->addComponent(new UiForm(), 'form');
		$copy = clone $holding;
	}

	public function notYet(): void
	{
		$copy = clone $this;
	}

	public function onSomePaths(bool $fetch): void
	{
		if ($fetch) {
			$this['form'];
		}

		$copy = clone $this;
	}

	public function removed(): void
	{
		$this['form'];
		$this->removeComponent($this->getComponent('form'));
		$copy = clone $this;
	}

	public function inAnotherExpression(): void
	{
		$this['form'];
		$copies = [clone $this];
	}

	public function inAClosure(): void
	{
		$this['form'];
		$clone = fn (): self => clone $this;
	}

	public function parameter(FormCloneHolding $holding): void
	{
		$holding['form'];
		$copy = clone $holding;
	}

	public function monitored(): void
	{
		$this['form']->monitor(self::class, function (IComponent $parent): void {
			$copy = clone $this;
		});
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
