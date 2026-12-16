<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

final class FromInterface extends RawForm implements RegistersPhone
{

	/** @orisai-nette-form-adds $name */
	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

}
