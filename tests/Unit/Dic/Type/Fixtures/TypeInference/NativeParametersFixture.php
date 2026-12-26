<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\TypeInference;

use Nette\DI\Container;
use function PHPStan\Testing\assertNativeType;
use function PHPStan\Testing\assertType;

function (Container $container): void {
	assertType('int', $container->parameters['intParam']);
	assertNativeType('mixed', $container->parameters);
};
