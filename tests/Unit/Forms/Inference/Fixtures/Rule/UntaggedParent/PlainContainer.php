<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

use Nette\Forms\Container;

class PlainContainer extends Container
{

	public function freeze(): void
	{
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
