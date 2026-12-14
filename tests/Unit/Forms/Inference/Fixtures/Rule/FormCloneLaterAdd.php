<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

/** A method running before may add another component under the name the factory creates: the read gives that one. */
final class FormCloneLaterAdd extends Control
{

	public function addsAnother(): void
	{
		$this->addComponent(new Control(), 'form');
	}

	public function read(): void
	{
		$this['form'];
		$copy = clone $this;
	}

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
