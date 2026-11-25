<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds;

use Nette\ComponentModel\IContainer;
use Nette\Forms\Controls\TextInput;

final class TypedAddsInput extends TextInput
{

	public function getValue(): ?IContainer
	{
		return $this->getParent();
	}

}
