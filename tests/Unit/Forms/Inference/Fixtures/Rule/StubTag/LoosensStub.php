<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag;

final class LoosensStub extends VendorInput
{

	/** @orisai-nette-form-modifier nullable */
	public function strict(): self
	{
		return $this;
	}

}
