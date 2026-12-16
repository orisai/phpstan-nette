<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\StubTag;

interface VendorLoose
{

	/**
	 * @return static
	 */
	public function strict();

}
