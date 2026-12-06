<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\ClosedProject\Tests;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Unit\ClosedProject\App\FakedControl;

final class FakeFakedControl extends FakedControl
{

	protected function prepare(Form $form, TextInput $input): void
	{
		$form->addComponent($input, 'input');
	}

}
