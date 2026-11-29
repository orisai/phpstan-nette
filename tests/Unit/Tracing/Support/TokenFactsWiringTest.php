<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Nette\Forms\Cache\FormsValueExtension;
use OriPhpstan\Nette\Latte\Bridge\Discovery\FileClassScanner;
use OriPhpstan\Nette\Latte\Bridge\Discovery\PreAnalysisIndexBuilder;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class TokenFactsWiringTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/token-facts-wiring.neon'];
	}

	public function testTheValueExtensionsAndTheDiscoveryScanShareThePersistedStore(): void
	{
		$container = self::getContainer();
		$store = $container->getService('orisai.trace.tokenFacts');
		self::assertInstanceOf(TokenFactsStore::class, $store);

		$builder = $container->getService('latteDiscoveryPreAnalysisIndexBuilder');
		self::assertInstanceOf(PreAnalysisIndexBuilder::class, $builder);
		$scanner = self::property($builder, 'scanner');
		self::assertInstanceOf(FileClassScanner::class, $scanner);

		$users = [
			self::property($container->getByType(FormsValueExtension::class), 'tokenFacts'),
			self::property($container->getByType(ComponentTreeValueExtension::class), 'tokenFacts'),
			self::property($scanner, 'facts'),
			self::property($container->getService('orisai.trace.phpstanConfigSalt'), 'tokenFacts'),
		];
		foreach ($users as $used) {
			self::assertSame($store, $used);
		}
	}

	/**
	 * @return mixed
	 */
	private static function property(object $object, string $name)
	{
		$property = new ReflectionProperty($object, $name);
		$property->setAccessible(true);

		return $property->getValue($object);
	}

}
