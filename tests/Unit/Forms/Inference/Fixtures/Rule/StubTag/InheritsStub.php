<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag;

final class InheritsStub extends VendorInput
{

	public function strict(): self
	{
		return $this;
	}

}
