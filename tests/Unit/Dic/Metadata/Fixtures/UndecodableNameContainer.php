<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Metadata\Fixtures;

use Nette\DI\Container;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService;

/**
 * A container with a service method whose name no service name encodes to.
 */
final class UndecodableNameContainer extends Container
{

	public function createServicefoo(): FooService
	{
		return new FooService();
	}

}
