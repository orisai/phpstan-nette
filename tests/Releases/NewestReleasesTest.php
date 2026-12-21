<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Releases;

use Composer\Semver\Semver;
use Generator;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\SupportedVersionsTable;
use function array_keys;
use function array_map;
use function end;
use function implode;
use function sprintf;
use function strpos;
use const PHP_VERSION;

/**
 * No installed release is newer than the newest checked one of its line, an unchecked line between checked ones aside;
 * fails when a new release is installed, so it runs apart from the suite (make tests-releases).
 */
final class NewestReleasesTest extends BaseTestCase
{

	/**
	 * @dataProvider providePackages
	 */
	public function testInstalledReleaseWasChecked(string $package): void
	{
		$php = $package === SupportedVersionsTable::PHP;
		$installed = $php ? PHP_VERSION : InstalledVersionsGuard::version($package);
		if ($installed === null) {
			self::markTestSkipped(sprintf('%s is not installed.', $package));
		}

		$pretty = $php ? PHP_VERSION : NetteInstalledVersions::get()->getPrettyVersion($package) ?? $installed;
		$lines = SupportedVersionsTable::rows()[$package];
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
			SupportedVersionsTable::DOC,
			implode(', ', array_map(static fn (array $row): string => $row['line'], $lines)),
		));

		if ($row['newest'] === SupportedVersionsTable::UNCHECKED) {
			self::assertNotSame(end($lines), $row, sprintf(
				'No release of the %s %s line, the highest one, was checked, and %s is installed. Review it as %s'
				. ' describes, then write the newest checked release and the date into its row.',
				$package,
				$row['line'],
				$pretty,
				SupportedVersionsTable::DOC,
			));

			return;
		}

		self::assertTrue($php || Semver::satisfies($installed, '<=' . $row['newest']), sprintf(
			'%s %s is newer than %s, the newest release of its %s line the library was checked against. Review the'
			. ' releases in between as %s describes (release notes, docs, a diff of the classes listed for the'
			. ' package), support or record what changed, then raise the newest checked release and the date in its row.',
			$package,
			$pretty,
			$row['newest'],
			$row['line'],
			SupportedVersionsTable::DOC,
		));

		self::assertTrue(Semver::satisfies($installed, '>=' . $row['lowest']), sprintf(
			'%s %s is below %s, the lowest supported release of its %s line in %s.',
			$package,
			$pretty,
			$row['lowest'],
			$row['line'],
			SupportedVersionsTable::DOC,
		));
	}

	/**
	 * @return Generator<string, array{string}>
	 */
	public static function providePackages(): Generator
	{
		foreach (array_keys(SupportedVersionsTable::rows()) as $package) {
			yield $package => [$package];
		}
	}

}
