<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\TagOverride;

use Nette\Forms\Controls\TextInput;

final class Incompatible extends Base
{

	use Conflicting;

	/** @orisai-nette-form-adds $name Nette\Forms\Controls\TextInput */
	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

	/** @orisai-nette-form-adds $label */
	public function addField(string $label, string $name): TextInput
	{
		return $this->addText($label, $name);
	}

	/**
	 * @orisai-nette-form-adds $name
	 * @orisai-nette-form-adds $other
	 */
	public function addExtra(string $name, string $other): TextInput
	{
		$this->addText($other);

		return $this->addText($name);
	}

	public function addConflicting(string $name): TextInput
	{
		return $this[$name] = new PhoneInput();
	}

}
