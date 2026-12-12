<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\CheckedNames;

use Nette\Forms\Controls\TextInput;

final class CheckedOutsideAdder
{

	public function add(CheckedOutside $control): void
	{
		$control->addComponent(new TextInput(), 'form');
	}

}
