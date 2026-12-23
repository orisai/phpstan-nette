<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_map;
use function array_merge;
use function array_values;
use function basename;
use function dirname;
use function explode;
use function ksort;
use function preg_match;
use function preg_match_all;
use function sprintf;
use function strpos;
use function trim;
use function usort;
use const PHP_BINARY;
use const PREG_SET_ORDER;

/**
 * Runs every dumpType fixture in one PHPStan analysis and asserts its `// => Type` comments, its errors by `// !! message`
 * ones, and that no type is `*NEVER*` without a `// never: reason`.
 */
abstract class BatchedDumpTypeTestCase extends BaseTestCase
{

	/** @var array<class-string, array<string, list<string>>> */
	private static array $dumpedByClass = [];

	/** @var array<class-string, array<string, list<string>>> */
	private static array $reportedByClass = [];

	/** @return list<string> */
	abstract protected static function fixtureFiles(): array;

	abstract protected static function configFile(): string;

	protected static function skipReason(string $fixture): ?string
	{
		return null;
	}

	/** @return iterable<string, array{string}> */
	public static function dataFixtures(): iterable
	{
		foreach (static::fixtureFiles() as $file) {
			yield basename($file) => [$file];
		}
	}

	/**
	 * @dataProvider dataFixtures
	 */
	public function testFixture(string $file): void
	{
		$skipReason = static::skipReason(basename($file));
		if ($skipReason !== null) {
			self::markTestSkipped($skipReason);
		}

		$source = FileSystem::read($file);
		preg_match_all('~//\s*=>\s*(.+)$~m', $source, $m);
		$expected = array_map('trim', $m[1]);
		self::assertNotSame([], $expected, sprintf('Fixture %s has no `// => ` expectations', $file));

		self::assertSame(
			$expected,
			self::dumpedTypes()[basename($file)] ?? [],
			sprintf('dumpType mismatch in %s', basename($file)),
		);

		foreach (strpos($source, '// never:') === false ? $expected : [] as $type) {
			self::assertStringNotContainsString(
				'*NEVER*',
				$type,
				sprintf('A type of %s holds no value: mark it `// never:` where that is so', basename($file)),
			);
		}

		$expectedReported = [];
		foreach (explode("\n", $source) as $index => $line) {
			if (preg_match('~//\s*!!\s*(.+)$~', $line, $match) === 1) {
				$expectedReported[] = ($index + 1) . ': ' . trim($match[1]);
			}
		}

		if ($expectedReported !== []) {
			self::dumpedTypes();
			self::assertSame(
				$expectedReported,
				self::$reportedByClass[static::class][basename($file)] ?? [],
				sprintf('reported errors mismatch in %s', basename($file)),
			);
		}
	}

	/**
	 * @return array<string, list<string>>
	 */
	private static function dumpedTypes(): array
	{
		if (isset(self::$dumpedByClass[static::class])) {
			return self::$dumpedByClass[static::class];
		}

		$root = dirname(__DIR__, 4);
		$isolated = IsolatedPhpstanConfig::create(static::configFile());

		try {
			$args = [PHP_BINARY, $root . '/' . VendorDirectory::name() . '/bin/phpstan', 'analyse'];
			foreach (static::fixtureFiles() as $file) {
				$args[] = $file;
			}

			$args[] = '-c';
			$args[] = $isolated->getConfigPath();
			$args[] = '--error-format=raw';
			$args[] = '--no-progress';
			$args[] = '--memory-limit=2048M';

			$process = new Process($args, $root);
			$process->setTimeout(600.0);
			$process->run();
			$out = $process->getOutput() . $process->getErrorOutput();

			preg_match_all(
				'~^(?<file>.+?\.php):(?<line>\d+):Dumped type:\s*(?<type>.+)$~m',
				$out,
				$matches,
				PREG_SET_ORDER,
			);

			$byFixture = [];
			foreach ($matches as $match) {
				$byFixture[basename($match['file'])][] = ['line' => (int) $match['line'], 'type' => trim(
					$match['type'],
				)];
			}

			$result = [];
			foreach ($byFixture as $name => $entries) {
				usort($entries, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
				$result[$name] = array_map(static fn (array $e): string => $e['type'], $entries);
			}

			preg_match_all('~^(?<file>.+?\.php):(?<line>\d+):(?<message>.+)$~m', $out, $lines, PREG_SET_ORDER);
			$reported = [];
			foreach ($lines as $line) {
				$message = trim($line['message']);
				if (strpos($message, 'Dumped type:') !== 0) {
					$reported[basename($line['file'])][(int) $line['line']][] = $line['line'] . ': ' . $message;
				}
			}

			foreach ($reported as $fixture => $byLine) {
				ksort($byLine);
				self::$reportedByClass[static::class][$fixture] = array_merge(...array_values($byLine));
			}

			return self::$dumpedByClass[static::class] = $result;
		} finally {
			$isolated->cleanup();
		}
	}

}
