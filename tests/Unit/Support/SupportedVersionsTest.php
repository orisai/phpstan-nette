<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Composer\Semver\Semver;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\SupportedVersionsTable;
use function array_diff;
use function array_keys;
use function array_map;
use function array_values;
use function explode;
use function in_array;
use function ltrim;
use function sprintf;
use function strpos;
use function trim;
use function usort;
use function version_compare;

/**
 * The supported-versions table matches composer.json; what is installed is checked apart from the suite
 * (NewestReleasesTest).
 */
final class SupportedVersionsTest extends BaseTestCase
{

	private const NOT_MODELLED = ['orisai/phpstan-trace', 'symfony/polyfill-php80'];

	public function testLowestSupportedIsTheDeclaredFloor(): void
	{
		$require = SupportedVersionsTable::composer()['require'];
		$rows = SupportedVersionsTable::rows();

		$missing = array_values(array_diff(array_keys($require), self::NOT_MODELLED, array_keys($rows)));
		self::assertSame(
			[],
			$missing,
			sprintf('Required packages missing from the table in %s.', SupportedVersionsTable::DOC),
		);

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
		foreach (SupportedVersionsTable::rows() as $package => $lines) {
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
					$row['newest'] === SupportedVersionsTable::UNCHECKED || strpos(
						$row['newest'] . '.',
						$row['line'] . '.',
					) === 0,
					sprintf(
						'%s %s: the newest checked release %s is not of the line.',
						$package,
						$row['line'],
						$row['newest'],
					),
				);
				self::assertSame(
					$row['newest'] === SupportedVersionsTable::UNCHECKED,
					$row['date'] === SupportedVersionsTable::UNCHECKED,
					sprintf('%s %s: a checked release has a date, an unchecked line none.', $package, $row['line']),
				);
			}
		}
	}

}
