<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Nette\Forms\Controls\TextInput;

final class RefinesInput extends PlainInput
{

	/** @orisai-nette-form-modifier required */
	public function strict(): self
	{
		return $this;
	}

	/** @orisai-nette-form-modifier nullable */
	public function loose(): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg plain=int; *=string */
	public function setMode(string $mode): self
	{
		return $this;
	}

	/** @orisai-nette-form-read-by-arg short=non-empty-string; *=string */
	public function setKind(string $kind): self
	{
		return $this;
	}

	/** @orisai-nette-form-modifier nullable */
	public function setRequired($value = true): self
	{
		return $this;
	}

	/** @orisai-nette-form-adds $name Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent\PhoneInput */
	public function addPhone(string $name): TextInput
	{
		return new PhoneInput($name);
	}

}
