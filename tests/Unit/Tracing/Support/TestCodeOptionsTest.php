<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use OriPhpstan\Trace\Support\TestCode;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function realpath;

final class TestCodeOptionsTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/additional-test-paths.php'];
	}

	public function testEveryAreaTakesTheAdditionalTestPaths(): void
	{
		foreach (['orisai.nette.component.testCode', 'orisai.nette.dic.testCode', 'orisai.trace.testCode'] as $name) {
			$tests = self::getContainer()->getService($name);
			self::assertInstanceOf(TestCode::class, $tests);
			self::assertContains(realpath(__DIR__), $tests->paths(), $name);
		}
	}

}
