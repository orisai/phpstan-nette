<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Composer\Semver\Semver;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\SupportedVersionsTable;
use function array_diff;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function basename;
use function count;
use function end;
use function explode;
use function glob;
use function implode;
use function in_array;
use function ksort;
use function preg_match;
use function sprintf;
use function strpos;
use function trim;
use function version_compare;

/**
 * The supported-versions table matches the constraints of composer.json, the profiles and the Latte guard; what is
 * installed is checked apart from the suite (NewestReleasesTest).
 */
final class SupportedVersionsTest extends BaseTestCase
{

	private const NOT_MODELLED = ['orisai/phpstan-trace', 'symfony/polyfill-php80'];

	/** Used at runtime in the copy the PHPStan phar bundles, so a user's vendor copy is not restricted. */
	private const BUNDLED_WITH_PHPSTAN = ['nikic/php-parser'];

	private const TILDE = '~^\~(?<line>\d+\.\d+)\.\d+$~';

	public function testEveryPackageHasRowsAndEveryRowAPackage(): void
	{
		$composer = SupportedVersionsTable::composer();
		$rows = SupportedVersionsTable::rows();

		$missing = array_values(array_diff(array_keys($composer['require']), self::NOT_MODELLED, array_keys($rows)));
		self::assertSame(
			[],
			$missing,
			sprintf('Required packages missing from the table in %s.', SupportedVersionsTable::DOC),
		);

		$stale = array_values(array_diff(
			array_keys($rows),
			[SupportedVersionsTable::PHP],
			array_keys($composer['require']),
			array_keys($composer['require-dev']),
		));
		self::assertSame(
			[],
			$stale,
			sprintf('Rows of %s for packages composer.json does not list.', SupportedVersionsTable::DOC),
		);
	}

	public function testRequiredConstraintsAreTheSupportedLines(): void
	{
		$composer = SupportedVersionsTable::composer();
		foreach (SupportedVersionsTable::rows() as $package => $lines) {
			if ($package === SupportedVersionsTable::PHP) {
				continue;
			}

			foreach ([$lines[0], $lines[count($lines) - 1]] as $row) {
				self::assertNotSame(SupportedVersionsTable::UNCHECKED, $row['newest'], sprintf(
					'%s %s: the lowest and the highest line need a checked release; only a line between them may be'
					. ' unchecked.',
					$package,
					$row['line'],
				));
			}

			if (!isset($composer['require'][$package])) {
				continue;
			}

			self::assertSame(self::linesConstraint($lines), $composer['require'][$package], sprintf(
				'%s: composer.json allows exactly the lines of %s, each from its lowest supported release.',
				$package,
				SupportedVersionsTable::DOC,
			));
		}
	}

	public function testPhpRangeHoldsThePhpLines(): void
	{
		$constraint = SupportedVersionsTable::composer()['require'][SupportedVersionsTable::PHP];
		$lines = SupportedVersionsTable::rows()[SupportedVersionsTable::PHP];

		$floor = explode(' ', trim(explode('||', $constraint)[0]))[0];
		self::assertSame(0, version_compare($floor . '.0', $lines[0]['lowest']), sprintf(
			'php: the lowest supported release %s is the composer.json floor %s.',
			$lines[0]['lowest'],
			$floor,
		));
		foreach ($lines as $row) {
			self::assertTrue(
				Semver::satisfies($row['lowest'], $constraint),
				sprintf('php %s is not allowed by composer.json (%s).', $row['lowest'], $constraint),
			);
		}

		$last = end($lines);
		self::assertFalse(
			Semver::satisfies(self::nextMinor($last['line']), $constraint),
			sprintf('php: composer.json (%s) allows a minor past the last line %s.', $constraint, $last['line']),
		);
	}

	public function testOtherConstraintsStayOnTheLines(): void
	{
		$rows = SupportedVersionsTable::rows();
		$sources = ['composer.json' => SupportedVersionsTable::composer()];
		$profiles = glob(SupportedVersionsTable::root() . '/tools/profiles/*.json');
		self::assertNotFalse($profiles);
		foreach ($profiles as $file) {
			$name = 'tools/profiles/' . basename($file);
			$sources[$name] = SupportedVersionsTable::composer($name);
		}

		$checked = 0;
		foreach ($sources as $source => $composer) {
			$constraints = array_merge($composer['require'] ?? [], $composer['require-dev'] ?? []);
			foreach ($constraints as $package => $constraint) {
				if (!isset($rows[$package]) || $package === SupportedVersionsTable::PHP) {
					continue;
				}

				foreach (explode('||', $constraint) as $alternative) {
					$checked++;
					$alternative = trim($alternative);
					$row = null;
					if (preg_match(self::TILDE, $alternative, $match) === 1) {
						foreach ($rows[$package] as $candidate) {
							if ($candidate['line'] === $match['line']) {
								$row = $candidate;
							}
						}
					}

					self::assertTrue(
						$row !== null && version_compare(trim($alternative, '~'), $row['lowest']) >= 0,
						sprintf(
							'%s, %s: "%s" is no ~<line>.<patch> of a line of %s from its lowest supported release.',
							$source,
							$package,
							$alternative,
							SupportedVersionsTable::DOC,
						),
					);
				}
			}
		}

		self::assertGreaterThan(0, $checked);
	}

	public function testConflictsRefuseTheUncheckedReleasesOfOptionalPackages(): void
	{
		$composer = SupportedVersionsTable::composer();
		$expected = [];
		foreach (SupportedVersionsTable::rows() as $package => $lines) {
			if (
				$package === SupportedVersionsTable::PHP
				|| isset($composer['require'][$package])
				|| in_array($package, self::BUNDLED_WITH_PHPSTAN, true)
			) {
				continue;
			}

			$expected[$package] = self::complementConstraint($lines);
		}

		$actual = $composer['conflict'] ?? [];
		ksort($expected);
		ksort($actual);
		self::assertSame($expected, $actual, sprintf(
			'composer.json conflicts with every release outside the lines of %s of a package it does not require.',
			SupportedVersionsTable::DOC,
		));
	}

	public function testLatteGuardAcceptsWhatComposerAllows(): void
	{
		$constraint = SupportedVersionsTable::composer()['require']['latte/latte'];
		$probes = [];
		foreach (SupportedVersionsTable::rows()['latte/latte'] as $row) {
			$probes[] = $row['lowest'];
			$probes[] = self::previousPatch($row['lowest']);
			$probes[] = self::nextMinor($row['line']);
			$probes[] = ((int) explode('.', $row['line'])[0] + 1) . '.0.0';
		}

		foreach ($probes as $probe) {
			if ($probe === null) {
				continue;
			}

			self::assertSame(
				Semver::satisfies($probe, $constraint),
				ShapeFamily::supports($probe),
				sprintf(
					'latte/latte %s: the configuration guard and composer.json (%s) disagree.',
					$probe,
					$constraint,
				),
			);
		}

		self::assertStringContainsString(
			ShapeFamily::SUPPORTED_LINES,
			FileSystem::read(SupportedVersionsTable::root() . '/docs/README.md'),
		);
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
					$row['newest'] === SupportedVersionsTable::UNCHECKED
					|| strpos($row['newest'] . '.', $row['line'] . '.') === 0,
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

	/**
	 * @param non-empty-list<array{line: string, lowest: string, newest: string, date: string}> $lines
	 */
	private static function linesConstraint(array $lines): string
	{
		return implode(' || ', array_map(static fn (array $row): string => '~' . $row['lowest'], $lines));
	}

	/**
	 * The releases outside the lines: below the first, between two lines, past the last.
	 *
	 * @param non-empty-list<array{line: string, lowest: string, newest: string, date: string}> $lines
	 */
	private static function complementConstraint(array $lines): string
	{
		$parts = [];
		$end = null;
		foreach ($lines as $row) {
			if ($end === null) {
				$parts[] = '<' . $row['lowest'];
			} elseif ($end !== $row['lowest']) {
				$parts[] = '>=' . $end . ' <' . $row['lowest'];
			}

			$end = self::nextMinor($row['line']);
		}

		$parts[] = '>=' . $end;

		return implode(' || ', $parts);
	}

	private static function nextMinor(string $line): string
	{
		[$major, $minor] = explode('.', $line);

		return $major . '.' . ((int) $minor + 1) . '.0';
	}

	private static function previousPatch(string $version): ?string
	{
		[$major, $minor, $patch] = explode('.', $version);

		return $patch === '0' ? null : $major . '.' . $minor . '.' . ((int) $patch - 1);
	}

}
