<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

class PlainContainer extends Container
{

	public function freeze(): void
	{
	}

	public function setOmitted(bool $omitted = true): void
	{
	}

	public function setMode(string $mode): void
	{
	}

	public function addPhone(string $name): TextInput
	{
		return $this->addText($name);
	}

	public function addRows(string $name, callable $factory): Container
	{
		return $this->addContainer($name);
	}

	public function addCopies(string $name, callable $factory): RowsContainer
	{
		return new RowsContainer();
	}

}
