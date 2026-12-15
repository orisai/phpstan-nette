<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\TypeInference;

use Nette\DI\Container;
use stdClass;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\CustomContainer;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService;
use function is_array;
use function is_string;
use function PHPStan\Testing\assertType;

function (Container $container, CustomContainer $custom, stdClass $holder, string $dynamicName): void {
	assertType('object', $container->getService());
	assertType('bool', $container->hasService());
	assertType('object', $container->getByType() ?? $holder);
	assertType('true', is_array($container->findByType()));
	assertType('true', is_array($container->findByTag()));
	assertType('true', is_string($container->getServiceType()));
	assertType('true', is_array($custom->findByType(FooService::class)));
	assertType('true', is_array($container->findByType($dynamicName)));
	assertType('true', is_string($container->getServiceType('nonexistent')));
	assertType('true', is_array($custom->parameters));
	assertType('Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService', $custom->getByType(FooService::class));
	assertType('object', $container->getService(''));
	assertType('bool', $container->hasService(''));
	assertType('mixed', $holder->parameters);
};

function (Container $container, string $dynamicName): void {
	if ($container->hasService($dynamicName)) {
		assertType('Nette\DI\Container', $container);
	}
};

function (Container $container): void {
	if ($container->hasService('nonexistent')) {
		assertType('Nette\DI\Container&hasMethod(createServiceNonexistent)', $container);
	}
};

function (Container $container, bool $flag): void {
	if ($container->hasService($flag ? 'foo' : 'sharedName')) {
		assertType('Nette\DI\Container', $container);
	}
};

function (Container $container): void {
	if ($container->hasService('')) {
		assertType('Nette\\DI\\Container', $container);
	}
};
