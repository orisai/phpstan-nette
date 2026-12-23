<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use PHPStan\Testing\TypeInferenceTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function basename;
use function glob;
use function is_string;

final class InferenceTypeInferenceTest extends TypeInferenceTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

	/** @return iterable<string, array{string}> */
	public static function dataFixtures(): iterable
	{
		$files = glob(__DIR__ . '/Fixtures/Type/*.php');
		assert($files !== false);
		if ($files === []) {
			yield 'no fixtures yet (A2)' => [__FILE__];

			return;
		}

		foreach ($files as $file) {
			if (basename($file) === 'KillSwitch.php') {
				continue;
			}

			yield basename($file) => [$file];
		}
	}

	/**
	 * @dataProvider dataFixtures
	 */
	public function testFixture(string $file): void
	{
		if ($file === __FILE__) {
			self::markTestSkipped('Fixtures/Type/ is empty — nothing to assert');
		}

		$versionSkip = [
			'MappedTypeUntrustedDefault31.php' => InstalledVersionsGuard::unmetReason('nette/forms', '<3.2'),
			'MappedTypeUntrustedDefault32.php' => InstalledVersionsGuard::unmetReason('nette/forms', '>=3.2'),
		][basename($file)] ?? null;
		if ($versionSkip !== null) {
			self::markTestSkipped($versionSkip);
		}

		foreach ($this->gatherAssertTypes($file) as $args) {
			$this->assertFileAsserts(...$args);
			if (is_string($args[3])) {
				self::assertStringNotContainsString('*NEVER*', $args[3]);
			}
		}
	}

	/** @return list<string> */
	public static function getAdditionalAnalysedFiles(): array
	{
		return [__DIR__ . '/../Support/markers.php'];
	}

}
