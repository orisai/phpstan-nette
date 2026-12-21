<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Nette\ComponentModel\Container;
use PHPStan\Testing\TypeInferenceTestCase;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function basename;
use function glob;

final class ComponentTypeInferenceTest extends TypeInferenceTestCase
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
		$filtered = (new ReflectionMethod(Container::class, 'getComponents'))->getNumberOfParameters() > 0;
		$shared = glob(__DIR__ . '/Fixtures/TypeInference/*.php');
		$files = glob(
			__DIR__ . '/Fixtures/TypeInference/' . ($filtered ? 'FilteredGetComponents' : 'PlainGetComponents') . '/*.php',
		);
		$line = InstalledVersionsGuard::unmetReason('nette/component-model', '^3.0') === null
			? 'ComponentModel3'
			: 'ComponentModel4';
		$lineFiles = glob(__DIR__ . '/Fixtures/TypeInference/' . $line . '/*.php');
		assert($shared !== false && $files !== false && $lineFiles !== false);
		foreach ([...$shared, ...$files, ...$lineFiles] as $file) {
			yield basename($file) => [$file];
		}
	}

	/**
	 * @dataProvider dataFixtures
	 */
	public function testFixture(string $file): void
	{
		foreach ($this->gatherAssertTypes($file) as $args) {
			$this->assertFileAsserts(...$args);
		}
	}

	/** @return list<string> */
	public static function getAdditionalAnalysedFiles(): array
	{
		return [__DIR__ . '/../Support/markers.php'];
	}

}
