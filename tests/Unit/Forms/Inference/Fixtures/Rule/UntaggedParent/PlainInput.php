<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Nette\Forms\Controls\TextInput;

class PlainInput extends TextInput
{

	public function strict(): self
	{
		return $this;
	}

	public function loose(): self
	{
		return $this;
	}

	public function setMode(string $mode): self
	{
		return $this;
	}

	public function setKind(string $kind): self
	{
		return $this;
	}

	public function addPhone(string $name): TextInput
	{
		return new TextInput($name);
	}

}
