<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\DeadCode;

use Nette\Application\UI\ComponentReflection;
use OriPhpstan\Nette\DeadCode\FrameworkUsageProvider;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Integration\DeadCode\Fixtures\ParityStatePresenter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function sort;
use const PHP_VERSION_ID;

// FrameworkUsageProvider reads a persistent parameter as the installed nette/application does
// (ComponentReflection::getPersistentParams()), on every supported line.
final class PersistentParametersParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testPersistentParametersAreThoseTheFrameworkLoads(): void
	{
		$reflection = new ComponentReflection(ParityStatePresenter::class); // @phpstan-ignore new.internalClass
		$runtime = array_keys(@$reflection->getPersistentParams()); // @phpstan-ignore method.internalClass
		sort($runtime);

		$static = [];
		$class = self::createReflectionProvider()->getClass(ParityStatePresenter::class);
		foreach ($class->getNativeReflection()->getProperties() as $property) {
			// The test's parser reads an attribute on PHP 7.4, where an analysis does not (FrameworkUsageProviderSpawnTest).
			if (
				$property->getDeclaringClass()->getName() === ParityStatePresenter::class
				&& FrameworkUsageProvider::isPersistent($property)
				&& ($property->getName() !== 'attributed' || PHP_VERSION_ID >= 80_000)
			) {
				$static[] = $property->getName();
			}
		}

		sort($static);

		self::assertSame($runtime, $static);
	}

}
