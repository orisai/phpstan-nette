<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag;

use Nette\Forms\Controls\TextInput;

class VendorInput extends TextInput
{

	public function strict(): self
	{
		return $this;
	}

}
