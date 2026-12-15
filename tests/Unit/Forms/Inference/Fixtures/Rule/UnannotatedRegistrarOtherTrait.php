<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Controls\TextInput;

trait UnannotatedRegistrarOtherTrait
{

	public function addShared(string $name): TextInput
	{
		return $this->addText($name)->setRequired();
	}

}
