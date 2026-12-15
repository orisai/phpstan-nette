<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type\Fixtures\TypeInference\Nette32;

use Nette\DI\Container;
use function PHPStan\Testing\assertType;

function (Container $container, string $dynamicName, bool $flag): void {
	assertType('int', $container->getParameter('intParam'));
	assertType('int|string', $container->getParameter('mixedTypeParam'));
	assertType('array{shared: string, alphaOnly?: list<string>}', $container->getParameter('nested'));
	assertType('int|string', $container->getParameter($flag ? 'intParam' : 'mixedTypeParam'));
	assertType('string', $container->getParameter('alphaOnlyParam'));
	assertType('mixed', $container->getParameter('dynamicOrUnknown'));
	assertType('mixed', $container->getParameter($dynamicName));
	assertType('mixed', $container->getParameter());
	assertType('mixed', $container->getParameter($flag ? 'intParam' : 'dynamicOrUnknown'));
};
