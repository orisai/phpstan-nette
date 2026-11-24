<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\PhpstanConfigSalt;
use PHPStan\DependencyInjection\Container;
use PHPStan\Php\PhpVersion;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

// A parameter parametersNotInvalidatingCache names, at any depth, is no part of the salt; any other one is.
final class PhpstanConfigSaltTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testParametersNotInvalidatingTheCacheAreLeftOutAtAnyDepth(): void
	{
		$base = $this->salt(['custom' => ['editor' => 'a', 'level' => 1], 'top' => 'x']);

		self::assertSame($base, $this->salt(['custom' => ['editor' => 'b', 'level' => 1], 'top' => 'x']));
		self::assertSame($base, $this->salt(['custom' => ['editor' => 'a', 'level' => 1], 'top' => 'y']));
		self::assertNotSame($base, $this->salt(['custom' => ['editor' => 'a', 'level' => 2], 'top' => 'x']));
	}

	/**
	 * @param array<string, mixed> $parameters
	 */
	private function salt(array $parameters): string
	{
		$parameters['parametersNotInvalidatingCache'] = [['parameters', 'custom', 'editor'], ['parameters', 'top']];
		$container = $this->createStub(Container::class);
		$container->method('getParameters')->willReturn($parameters);
		$container->method('getParameter')->willReturn([]);
		$container->method('getServicesByTag')->willReturn([]);
		$container->method('getByType')->willReturn(self::getContainer()->getByType(PhpVersion::class));

		return (new PhpstanConfigSalt($container))->get();
	}

}
