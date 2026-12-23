<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;

final class EmptyCheckedControl extends Control
{

	protected function createComponentGrid(): Control
	{
		return new class extends Control {

		};
	}

	public function decided(): void
	{
		$held = [isset($this['grid']), empty($this['grid'])];
		$local = new Control();
		$never = [isset($local['nope']), empty($local['nope'])];
	}

	public function silent(Control $any, string $name): void
	{
		$unknown = empty($any['grid']);
		$computed = empty($this[$name]);
	}

	public function guards(): void
	{
		if (!empty($this['other'])) {
			$this['other']->getName();
		}
	}

}
