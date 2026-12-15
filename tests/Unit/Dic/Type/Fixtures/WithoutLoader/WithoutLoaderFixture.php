<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\WithoutLoader;

use Nette\DI\Container;
use function is_array;
use function PHPStan\Testing\assertType;

function (Container $container): void {
	assertType('true', is_array($container->getParameters()));
	assertType('true', is_array($container->parameters));
	assertType('object', $container->getService('foo'));
};
