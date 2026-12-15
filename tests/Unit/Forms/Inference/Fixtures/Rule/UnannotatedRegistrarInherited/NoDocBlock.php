<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;

class NoDocBlock extends Base
{

	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

}
