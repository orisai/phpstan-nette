<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Toolkit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function dirname;
use function in_array;
use function is_array;
use function preg_match;
use function str_replace;
use function strlen;
use function substr;
use function token_get_all;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_ENCAPSED_AND_WHITESPACE;

// A test or tool reaching into the primary vendor directory by a literal path passes locally, where ./vendor exists
// beside the profiles' vendor directories, and fails on CI in a profile, which installs only vendor-<profile>
// (VendorDirectory names the directory of the profile under test).
final class ProfileVendorPathsTest extends BaseTestCase
{

	// Tools that run on the primary vendor only, or that read another project's vendor.
	private const ALLOWED = [
		'tools/tally/compare.php',
		'tools/smoke/dmonitor.php',
		'tools/smoke/dmonitor-bootstrap.php',
		'tools/profiling/instrument.php',
		'tools/profiling/store-detail.php',
		'tools/profiling/tpreport.php',
	];

	public function testNoTestOrToolNamesThePrimaryVendorDirectory(): void
	{
		$root = dirname(__DIR__, 3);
		$found = [];
		foreach (Finder::findFiles('*.php', '*.neon')->from($root . '/tests', $root . '/tools')->exclude(
			'Fixtures',
			'Doubles',
			'vendor',
		) as $file) {
			$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
			if (in_array($path, self::ALLOWED, true)) {
				continue;
			}

			$code = FileSystem::read($file->getPathname());
			foreach ($file->getExtension() === 'php' ? self::strings($code) : [$code] as $string) {
				if (preg_match('~^[\'"]/vendor/|\.\./vendor/~m', $string) === 1) {
					$found[] = $path;

					break;
				}
			}
		}

		self::assertSame([], $found);
	}

	/**
	 * @return list<string>
	 */
	private static function strings(string $code): array
	{
		$strings = [];
		foreach (token_get_all($code) as $token) {
			if (
				is_array($token)
				&& in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)
			) {
				$strings[] = $token[1];
			}
		}

		return $strings;
	}

}
