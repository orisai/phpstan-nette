<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tools;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_diff;
use function array_keys;
use function array_merge;
use function array_values;
use function dirname;
use function explode;
use function getenv;
use function implode;
use function ksort;
use function realpath;
use function str_replace;
use function strlen;
use function substr;
use function trim;
use const SORT_STRING;

/**
 * The files the benchmarks' configs in tools/tally/analysis analyse or read as test code are the listed ones.
 */
final class BenchmarkCorporaTest extends BaseTestCase
{

	private const LIST = __DIR__ . '/Fixtures/benchmark-corpora.txt';

	private const CONFIGS = __DIR__ . '/../../../tools/tally/analysis';

	public function testACorpusChangesOnlyWithItsList(): void
	{
		$actual = self::files();
		if (getenv('UPDATE_SNAPSHOTS') === '1') {
			FileSystem::write(self::LIST, implode("\n", $actual) . "\n");
		}

		$listed = explode("\n", trim(FileSystem::read(self::LIST)));

		self::assertSame(
			['added' => [], 'removed' => []],
			[
				'added' => array_values(array_diff($actual, $listed)),
				'removed' => array_values(array_diff($listed, $actual)),
			],
			'A file of a benchmarked corpus moves the counts of its cases. A fixture only its own test needs goes to a '
			. 'directory outside the corpora (docs/internals/performance.md); UPDATE_SNAPSHOTS=1 lists a deliberate change.',
		);
	}

	/**
	 * @return list<string>
	 */
	private static function files(): array
	{
		$root = self::real(dirname(__DIR__, 3));
		$files = [];
		foreach (Finder::findFiles('*.neon')->in(self::CONFIGS) as $config) {
			/** @var array{parameters: array{paths?: list<string>, orisai: array{trace?: array{testPaths: list<string>}}}} $decoded */
			$decoded = Neon::decode(FileSystem::read((string) $config));
			$directories = array_merge(
				$decoded['parameters']['paths'] ?? [],
				$decoded['parameters']['orisai']['trace']['testPaths'] ?? [],
			);
			foreach ($directories as $directory) {
				$path = $directory[0] === '%'
					? str_replace('%currentWorkingDirectory%', $root, $directory)
					: self::CONFIGS . '/' . $directory;
				foreach (Finder::findFiles('*.php', '*.latte')->from(self::real($path)) as $file) {
					$files[substr((string) $file, strlen($root) + 1)] = true;
				}
			}
		}

		ksort($files, SORT_STRING);

		return array_keys($files);
	}

	private static function real(string $path): string
	{
		$real = realpath($path);
		self::assertNotFalse($real, $path);

		return $real;
	}

}
