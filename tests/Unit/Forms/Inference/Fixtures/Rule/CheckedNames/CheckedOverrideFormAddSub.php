<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Application\UI\Form as UiForm;

final class CheckedOverrideFormAddSub extends CheckedOverrideFormAdd
{

	public function swap(): void
	{
		$this->removeComponent($this['form']);
		$this->addComponent(new UiForm(), 'form');
	}

	protected function createComponentForm(): UiForm
	{
		return new UiForm();
	}

}
