<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject\App;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class OverridingBaseControl extends OverriddenBaseControl
{

	protected function prepare(Form $form, TextInput $input): void
	{
		$form->addComponent($input, 'input');
	}

}
