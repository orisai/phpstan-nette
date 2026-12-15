<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;

final class Renamed extends Base
{

	public function addPhone(string $phone): TextInput
	{
		return $this->addText($phone);
	}

	public function addLabelled(string $caption, string $key): TextInput
	{
		return $this->addText($key)->setCaption($caption);
	}

}
