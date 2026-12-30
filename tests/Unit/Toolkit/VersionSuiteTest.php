<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Toolkit;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Json;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function basename;
use function dirname;
use function file_exists;
use function preg_match;
use function simplexml_load_string;
use function sort;
use function strlen;
use function strpos;
use function substr;

/**
 * The suite the version profiles run holds every test reading an installed version.
 */
final class VersionSuiteTest extends BaseTestCase
{

	private const SUITE = 'versions';

	private const READS_A_VERSION = '~@group (?:latte|nette|componentModel)\d'
		. '|\b(?:InstalledVersionsGuard|DisabledSandbox|ApplicationVersion|ShapeFamily)::(?!class\b)|\bEngine::VERSION\b~';

	public function testEveryTestReadingAnInstalledVersionIsInTheSuite(): void
	{
		$root = dirname(__DIR__, 3);
		$entries = self::entries($root);

		$missing = [];
		$reading = 0;
		foreach (Finder::findFiles('*Test.php', '*Case.php')->from($root . '/tests')->exclude(
			'Fixtures',
			'Doubles',
			'Releases',
			'Toolkit',
		) as $file) {
			if (preg_match(self::READS_A_VERSION, FileSystem::read((string) $file)) !== 1) {
				continue;
			}

			$reading++;
			$relative = substr((string) $file, strlen($root) + 1);
			if (!self::isListed($relative, $entries)) {
				$missing[] = $relative;
			}
		}

		sort($missing);

		self::assertSame([], $missing, 'List the tests in the suite "' . self::SUITE . '" of tools/phpunit.xml.');
		self::assertGreaterThan(100, $reading);
	}

	public function testTheSuiteListsOnlyExistingPaths(): void
	{
		$root = dirname(__DIR__, 3);
		$entries = self::entries($root);

		self::assertNotSame([], $entries);
		foreach ($entries as $entry) {
			self::assertTrue(file_exists($root . '/' . $entry), $entry);
		}
	}

	public function testOnlyProfilesOfAnOlderLineRunTheSuite(): void
	{
		$profiles = [];
		foreach (Finder::findFiles('*.json')->in(dirname(__DIR__, 3) . '/tools/profiles') as $file) {
			$profile = Json::decode(FileSystem::read((string) $file), Json::FORCE_ARRAY);
			if (isset($profile['testsuite'])) {
				$profiles[basename((string) $file, '.json')] = $profile['testsuite'];
			}
		}

		self::assertEquals(
			[
				'latte2' => self::SUITE,
				'latte2-nette32' => self::SUITE,
				'latte30' => self::SUITE,
				'latte31-lowest' => self::SUITE,
			],
			$profiles,
		);
	}

	/**
	 * @return list<string> paths from the root, a directory without a trailing slash
	 */
	private static function entries(string $root): array
	{
		$config = simplexml_load_string(FileSystem::read($root . '/tools/phpunit.xml'));
		self::assertNotFalse($config);

		$entries = [];
		foreach ((array) $config->xpath('//testsuite[@name="' . self::SUITE . '"]/*') as $entry) {
			$entries[] = substr((string) $entry, strlen('../'));
		}

		return $entries;
	}

	/**
	 * @param list<string> $entries
	 */
	private static function isListed(string $file, array $entries): bool
	{
		foreach ($entries as $entry) {
			if ($file === $entry || strpos($file, $entry . '/') === 0) {
				return true;
			}
		}

		return false;
	}

}
