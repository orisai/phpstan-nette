<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Composer\Semver\Semver;
use Generator;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function array_diff;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function dirname;
use function explode;
use function implode;
use function in_array;
use function ltrim;
use function preg_match_all;
use function sprintf;
use function strpos;
use function trim;
use function usort;
use function version_compare;
use const PHP_VERSION;
use const PREG_SET_ORDER;

/**
 * The supported-versions table of the internal docs is the one source: each row is a package line with its lowest
 * supported and newest checked release.
 */
final class SupportedVersionsTest extends BaseTestCase
{

	private const DOC = 'docs/internals/supported-versions.md';

	private const UNCHECKED = '–';

	private const NOT_MODELLED = ['orisai/phpstan-trace', 'symfony/polyfill-php80'];

	/** PHP is checked per minor version: a patch release is not reviewed. */
	private const PHP = 'php';

	/**
	 * @dataProvider providePackages
	 */
	public function testInstalledReleaseWasChecked(string $package): void
	{
		$installed = $package === self::PHP ? PHP_VERSION : InstalledVersionsGuard::version($package);
		if ($installed === null) {
			self::markTestSkipped(sprintf('%s is not installed.', $package));
		}

		$pretty = $package === self::PHP
			? PHP_VERSION
			: NetteInstalledVersions::get()->getPrettyVersion($package) ?? $installed;
		$lines = self::rows()[$package];
		$row = null;
		foreach ($lines as $candidate) {
			if (strpos($installed . '.', $candidate['line'] . '.') === 0) {
				$row = $candidate;
			}
		}

		self::assertNotNull($row, sprintf(
			'%s %s belongs to no line of the table in %s (lines %s). Review the release as the page describes, then'
			. ' add its line with the lowest supported and the newest checked release.',
			$package,
			$pretty,
			self::DOC,
			implode(', ', array_map(static fn (array $row): string => $row['line'], $lines)),
		));

		self::assertNotSame(self::UNCHECKED, $row['newest'], sprintf(
			'No release of the %s %s line was checked, and %s is installed. Review it as %s describes, then write the'
			. ' newest checked release and the date into its row.',
			$package,
			$row['line'],
			$pretty,
			self::DOC,
		));

		self::assertTrue($package === self::PHP || Semver::satisfies($installed, '<=' . $row['newest']), sprintf(
			'%s %s is newer than %s, the newest release of its %s line the library was checked against. Review the'
			. ' releases in between as %s describes (release notes, docs, a diff of the classes listed for the'
			. ' package), support or record what changed, then raise the newest checked release and the date in its row.',
			$package,
			$pretty,
			$row['newest'],
			$row['line'],
			self::DOC,
		));

		self::assertTrue(Semver::satisfies($installed, '>=' . $row['lowest']), sprintf(
			'%s %s is below %s, the lowest supported release of its %s line in %s.',
			$package,
			$pretty,
			$row['lowest'],
			$row['line'],
			self::DOC,
		));
	}

	/**
	 * @return Generator<string, array{string}>
	 */
	public static function providePackages(): Generator
	{
		foreach (array_keys(self::rows()) as $package) {
			yield $package => [$package];
		}
	}

	public function testLowestSupportedIsTheDeclaredFloor(): void
	{
		$require = self::composer()['require'];
		$rows = self::rows();

		$missing = array_values(array_diff(array_keys($require), self::NOT_MODELLED, array_keys($rows)));
		self::assertSame([], $missing, sprintf('Required packages missing from the table in %s.', self::DOC));

		foreach ($require as $package => $constraint) {
			if (in_array($package, self::NOT_MODELLED, true)) {
				continue;
			}

			$lowest = array_map(static fn (array $row): string => $row['lowest'], $rows[$package]);
			usort($lowest, static fn (string $a, string $b): int => version_compare($a, $b));
			$floor = ltrim(explode(' ', trim(explode('||', $constraint)[0]))[0], '^~>=');

			self::assertSame(
				0,
				version_compare($floor, $lowest[0]) === 0 || $floor . '.0' === $lowest[0] ? 0 : 1,
				sprintf(
					'%s: the lowest supported release %s is the composer.json floor %s.',
					$package,
					$lowest[0],
					$floor,
				),
			);
			foreach ($lowest as $version) {
				self::assertTrue(
					Semver::satisfies($version, $constraint),
					sprintf('%s %s is not allowed by composer.json (%s).', $package, $version, $constraint),
				);
			}
		}
	}

	public function testLinesOfAPackageDoNotOverlap(): void
	{
		foreach (self::rows() as $package => $lines) {
			$names = array_map(static fn (array $row): string => $row['line'], $lines);
			foreach ($names as $i => $a) {
				foreach ($names as $j => $b) {
					self::assertFalse(
						$i !== $j && strpos($a . '.', $b . '.') === 0,
						sprintf('%s: line %s lies inside line %s.', $package, $a, $b),
					);
				}
			}

			foreach ($lines as $row) {
				self::assertSame(0, strpos($row['lowest'] . '.', $row['line'] . '.'), sprintf(
					'%s %s: the lowest supported release %s is not of the line.',
					$package,
					$row['line'],
					$row['lowest'],
				));
				self::assertTrue(
					$row['newest'] === self::UNCHECKED || strpos($row['newest'] . '.', $row['line'] . '.') === 0,
					sprintf(
						'%s %s: the newest checked release %s is not of the line.',
						$package,
						$row['line'],
						$row['newest'],
					),
				);
				self::assertSame(
					$row['newest'] === self::UNCHECKED,
					$row['date'] === self::UNCHECKED,
					sprintf('%s %s: a checked release has a date, an unchecked line none.', $package, $row['line']),
				);
			}
		}
	}

	/**
	 * @return array<string, non-empty-list<array{line: string, lowest: string, newest: string, date: string}>>
	 */
	private static function rows(): array
	{
		$source = FileSystem::read(dirname(__DIR__, 3) . '/' . self::DOC);
		preg_match_all(
			'~^\| `(?<package>php|[a-z0-9_.-]+/[a-z0-9_.-]+)` +\| (?<line>\d+(?:\.\d+)*) +\| (?<lowest>\d+(?:\.\d+)*) +\|'
			. ' (?<newest>\d+(?:\.\d+)*|–) +\| (?<date>\d{4}-\d{2}-\d{2}|–) +\|~mu',
			$source,
			$matches,
			PREG_SET_ORDER,
		);

		$rows = [];
		foreach ($matches as $match) {
			$rows[$match['package']][] = [
				'line' => $match['line'],
				'lowest' => $match['lowest'],
				'newest' => $match['newest'],
				'date' => $match['date'],
			];
		}

		self::assertNotSame(0, count($rows), sprintf('No version rows found in %s.', self::DOC));

		return $rows;
	}

	/**
	 * @return array{require: array<string, string>}
	 */
	private static function composer(): array
	{
		return Json::decode(FileSystem::read(dirname(__DIR__, 3) . '/composer.json'), Json::FORCE_ARRAY);
	}

}
