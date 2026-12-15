<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UnannotatedRegistrarInherited;

use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

/**
 * A tagged registrar whose overrides inherit its tags where they have none of their own.
 */
class Base extends RawForm
{

	/** @orisai-nette-form-adds $name */
	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

	/** @orisai-nette-form-adds $name */
	public function addLabelled(string $label, string $name): TextInput
	{
		return $this->addText($name)->setCaption($label);
	}

	/** @orisai-nette-form-adds $name */
	private function addHidden(string $name): TextInput
	{
		return $this->addText($name);
	}

}
