<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use PHPStan\Testing\TypeInferenceTestCase;
use function dirname;

abstract class FormShapeTestCase extends TypeInferenceTestCase
{

	use VersionGroupGate;
	use ShapeSnapshotAssertions;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__) . '/Fixtures/Forms/phpstan-test.neon'];
	}

	/** @return list<string> */
	public static function getAdditionalAnalysedFiles(): array
	{
		return [dirname(__DIR__, 2) . '/src/Forms/Testing/assertComponent.php'];
	}

}
