<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

final class CheckedFormAdd extends Control
{

	public function addsAForm(): void
	{
		$this->addComponent(new UiForm(), 'form');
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
