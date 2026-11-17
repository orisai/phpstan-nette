<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms;

use Nette\Utils\Finder;
use OriPhpstan\Nette\LatteForms\LatteFormsCodeVersion;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function dirname;
use function sha1;
use function sha1_file;
use function strlen;
use function substr;

final class LatteFormsCodeVersionTest extends BaseTestCase
{

	public function testEverySourceOfTheBridgeSaltsItsCacheEntries(): void
	{
		$digest = LatteFormsCodeVersion::filesDigest();
		$root = dirname(__DIR__, 3) . '/src/LatteForms';

		$files = 0;
		foreach (Finder::findFiles('*.php')->from($root) as $file) {
			$files++;
			$key = 'LatteForms/' . substr((string) $file, strlen($root) + 1);
			self::assertStringContainsString(
				$key . ':' . sha1_file((string) $file) . '|',
				$digest,
				$key . ' must contribute to the bridge cache salt',
			);
		}

		self::assertGreaterThan(0, $files);
		self::assertSame(sha1($digest), LatteFormsCodeVersion::get());
	}

}
