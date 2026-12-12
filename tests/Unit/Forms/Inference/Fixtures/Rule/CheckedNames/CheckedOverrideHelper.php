<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;

class CheckedOverrideHelper extends Control
{

	public function checked(): void
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

	protected function createComponentForm(): IComponent
	{
		return $this->build();
	}

	protected function build(): IComponent
	{
		return new UiForm();
	}

}
