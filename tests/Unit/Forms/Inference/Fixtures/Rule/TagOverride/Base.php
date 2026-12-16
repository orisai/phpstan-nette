<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;

class Base extends RawForm
{

	/** @orisai-nette-form-adds $name Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride\PhoneInput */
	public function addPhone(string $name): TextInput
	{
		return $this[$name] = new PhoneInput();
	}

	/** @orisai-nette-form-adds $name */
	public function addField(string $label, string $name): TextInput
	{
		return $this->addText($name, $label);
	}

	/** @orisai-nette-form-adds $name */
	public function addExtra(string $name, string $other): TextInput
	{
		return $this->addText($name, $other);
	}

	/** @orisai-nette-form-adds $name */
	public function addConflicting(string $name): TextInput
	{
		return $this->addText($name);
	}

}
