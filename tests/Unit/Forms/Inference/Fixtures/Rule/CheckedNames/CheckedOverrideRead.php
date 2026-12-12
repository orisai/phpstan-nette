<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form as UiForm;

class CheckedOverrideRead extends Control
{

	public function read(): void
	{
		$this['form']->getName();
		$copy = clone $this;
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
