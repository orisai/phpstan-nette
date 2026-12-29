<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

/**
 * @orisai-nette-component-scope anyone any
 */
final class ParityNumericFactory extends Form
{

	protected function createComponent1(): TextInput
	{
		return new TextInput();
	}

}
