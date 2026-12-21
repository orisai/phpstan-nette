<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\Assert;
use function count;
use function dirname;
use function preg_match_all;
use function sprintf;
use function usort;
use function version_compare;
use const PREG_SET_ORDER;

/**
 * The supported-versions table of the internal docs, the one source: each row is a package line with its lowest
 * supported and newest checked release.
 */
final class SupportedVersionsTable
{

	public const DOC = 'docs/internals/supported-versions.md';

	public const UNCHECKED = '–';

	public const PHP = 'php';

	/**
	 * @return array<string, non-empty-list<array{line: string, lowest: string, newest: string, date: string}>> the
	 *         lines of each package, lowest first
	 */
	public static function rows(): array
	{
		$source = FileSystem::read(self::root() . '/' . self::DOC);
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

		Assert::assertNotSame(0, count($rows), sprintf('No version rows found in %s.', self::DOC));

		foreach ($rows as $package => $lines) {
			usort($lines, static fn (array $a, array $b): int => version_compare($a['lowest'], $b['lowest']));
			$rows[$package] = $lines;
		}

		return $rows;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function composer(string $file = 'composer.json'): array
	{
		return Json::decode(FileSystem::read(self::root() . '/' . $file), Json::FORCE_ARRAY);
	}

	public static function root(): string
	{
		return dirname(__DIR__, 2);
	}

}
