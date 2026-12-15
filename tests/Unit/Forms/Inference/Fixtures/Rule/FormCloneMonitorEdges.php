<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class FormCloneMonitorEdges extends Control
{

	/**
	 * @param list<string> $types
	 */
	public function unpacked(array $types): void
	{
		$this['form']->monitor(...$types, attached: fn (self $control): self => clone $control);
	}

	public function namedArguments(): void
	{
		$this['form']->monitor(type: self::class, attached: fn (self $control): self => clone $control);
	}

	public function detachedOnly(): void
	{
		$this['form']->monitor(self::class, detached: fn (self $control): self => clone $control);
	}

	public function byGetComponent(): void
	{
		$this->getComponent('form')->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function receiverOfACall(): void
	{
		$this->form()->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function receiverShadowed(UiForm $control): void
	{
		$control->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function maybeUnset(): void
	{
		$this['form']->monitor(self::class, function (self $control): void {
			if (rand(0, 1) === 1) {
				unset($control);
			}

			$copy = clone $control;
		});
	}

	public function reassigned(): void
	{
		$this['form']->monitor(self::class, function (self $control): void {
			$control = $this;
			$copy = clone $control;
		});
	}

	/**
	 * @param mixed $any
	 */
	public function untypedReceiver($any): void
	{
		$any->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function receiverWithoutClone(FormCloneMonitorNoClone $monitor): void
	{
		$monitor->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function receiverCloningNoParent(FormCloneMonitorRootClone $monitor): void
	{
		$monitor->monitor(self::class, fn (self $control): self => clone $control);
	}

	public function form(): UiForm
	{
		return $this['form'];
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}

final class FormCloneMonitorNoClone
{

	public function monitor(string $type, callable $attached): void
	{
	}

}

final class FormCloneMonitorRootClone
{

	public function monitor(string $type, callable $attached): void
	{
	}

	public function __clone()
	{
		parent::__clone();
	}

}
