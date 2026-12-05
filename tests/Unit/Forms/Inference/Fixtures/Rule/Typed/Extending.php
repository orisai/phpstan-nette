<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class Extending extends Open
{

	public function __construct()
	{
		parent::__construct();
	}

	public function copy(): self
	{
		return clone $this;
	}

}
