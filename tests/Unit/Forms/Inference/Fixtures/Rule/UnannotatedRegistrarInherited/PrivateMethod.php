<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;

/**
 * A private method is not overridden: the parent's tag does not reach a method of the same name.
 */
final class PrivateMethod extends Base
{

	public function addHidden(string $name): TextInput
	{
		return $this->addText($name);
	}

}
