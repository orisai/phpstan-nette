<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTagCheck;

use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

class VendorContainer extends Container
{

	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

}
