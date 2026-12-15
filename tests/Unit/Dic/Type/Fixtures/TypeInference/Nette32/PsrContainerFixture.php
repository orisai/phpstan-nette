<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\TypeInference\Nette32;

use Nette\Bridges\DIPsr\PsrContainer;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\AlphaOnlyService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\DuplicateService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\SetupService;
use function PHPStan\Testing\assertType;

// nette/di 3.2.7+: PsrContainer::get() takes the id as a type with exactly one preferred service first, then as a name.
function (PsrContainer $container, string $dynamicName): void {
	assertType('Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\SetupService', $container->get(SetupService::class));
	assertType('Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\AlphaOnlyService', $container->get(AlphaOnlyService::class));
	assertType(
		'Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService|Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooServiceBeta',
		$container->get('foo'),
	);
	assertType('object', $container->get('nonexistent'));
	assertType('object', $container->get($dynamicName));
	assertType('object', $container->get(DuplicateService::class));
	assertType('object', $container->get());
};
