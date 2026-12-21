<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\UntaggedParent;

final class InheritsLooseInput extends PlainInput implements LoosensValue
{

	public function loose(): self
	{
		return $this;
	}

}
