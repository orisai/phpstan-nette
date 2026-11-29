<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Trace\Unit\Fixtures;

final class ComposerProduct
{

	public function __construct()
	{
		mark('productConstructed');
	}

}
