<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures;

final class ComposerProduct
{

	public function __construct()
	{
		mark('productConstructed');
	}

}
