<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;

final class DocBlockWithoutTag extends Base
{

	/**
	 * A phone number.
	 */
	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

}
