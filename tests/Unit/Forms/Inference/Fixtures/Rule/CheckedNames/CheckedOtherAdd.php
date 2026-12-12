<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;

final class CheckedOtherAdd extends Control
{

	public function addsAControl(): void
	{
		$this->addComponent(new TextInput(), 'form');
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
