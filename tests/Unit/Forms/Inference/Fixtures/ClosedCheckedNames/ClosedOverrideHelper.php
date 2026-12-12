<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;
use Nette\ComponentModel\IComponent;

class ClosedOverrideHelper extends Control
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
