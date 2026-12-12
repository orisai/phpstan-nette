<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\ClosedCheckedNames;

use Nette\Application\UI\Form as UiForm;
use Nette\Forms\Controls\TextInput;

final class ClosedOverrideAddedSub extends ClosedOverrideAdded
{

	protected function createComponentForm(): UiForm
	{
		$form = new UiForm();
		$form->addText('name');

		return $form;
	}

	public function swap(): void
	{
		$this->removeComponent($this['form']);
		$this->addComponent(new TextInput(), 'form');
	}

}
