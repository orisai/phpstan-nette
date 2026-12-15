<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\WithoutLoader;

use Nette\DI\Container;
use function PHPStan\Testing\assertType;

function (Container $container): void {
	assertType('array<mixed>', $container->getParameters());
	assertType('array<mixed>', $container->parameters);
	assertType('object', $container->getService('foo'));
};
