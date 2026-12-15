<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\TypeInference;

use Nette\DI\Container;
use stdClass;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\CustomContainer;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService;
use function PHPStan\Testing\assertType;

function (Container $container, CustomContainer $custom, stdClass $holder, string $dynamicName): void {
	assertType('object', $container->getService());
	assertType('bool', $container->hasService());
	assertType('object', $container->getByType());
	assertType('list<string>', $container->findByType());
	assertType('array<string, mixed>', $container->findByTag());
	assertType('class-string', $container->getServiceType());

	assertType('list<string>', $custom->findByType(FooService::class));
	assertType('list<string>', $container->findByType($dynamicName));
	assertType('class-string', $container->getServiceType('nonexistent'));
	assertType('Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService', $custom->getByType(FooService::class));
	assertType('array<mixed>', $custom->parameters);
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
