<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Type;

use PHPStan\Testing\TypeInferenceTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class DicWithoutLoaderTypeInferenceTest extends TypeInferenceTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/without-loader.neon'];
	}

	public function testVendorAnswersStay(): void
	{
		foreach ($this->gatherAssertTypes(__DIR__ . '/Fixtures/WithoutLoader/WithoutLoaderFixture.php') as $args) {
			$this->assertFileAsserts(...$args);
		}
	}

}
