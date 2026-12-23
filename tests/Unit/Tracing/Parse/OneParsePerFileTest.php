<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Parse;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_filter;
use function count;
use function dirname;
use function explode;
use function is_file;
use function preg_match;
use function realpath;
use function strpos;
use function trim;
use const ARRAY_FILTER_USE_KEY;
use const PHP_BINARY;

/**
 * One process analysing a corpus Forms and the Latte tracing both read: every file is parsed once per parser, PHPStan's
 * own analysis included.
 */
final class OneParsePerFileTest extends BaseTestCase
{

	public function testEveryFileIsParsedOncePerParserAcrossFormsAndTracing(): void
	{
		$root = dirname(__DIR__, 4);
		$corpus = realpath(__DIR__ . '/../../LatteForms/Fixtures');
		self::assertNotFalse($corpus);
		// The parses of one process: a worker of the pre-analysis build parses the files of its units again.
		$isolated = IsolatedPhpstanConfig::create(
			__DIR__ . '/parse-count.neon',
			[],
			null,
			['parallel.maximumNumberOfProcesses' => 1],
		);

		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'-c',
					$isolated->getConfigPath(),
					'--debug',
					'--error-format=raw',
					'--no-progress',
					'--memory-limit=2048M',
				],
				$root,
			);
			$process->setTimeout(600.0);
			$process->run();
			$output = $process->getOutput() . $process->getErrorOutput();
			self::assertSame(
				0,
				preg_match('~Internal error|Fatal error|Child process error~', $output),
				$output,
			);

			$log = $isolated->getTmpDir() . '/parse-count.log';
			self::assertTrue(is_file($log), $output);

			$counts = [];
			foreach (explode("\n", trim(FileSystem::read($log))) as $line) {
				[$flavour, $file] = explode("\t", $line, 2);
				$counts[$flavour . ' ' . $file] = ($counts[$flavour . ' ' . $file] ?? 0) + 1;
			}
		} finally {
			$isolated->cleanup();
		}

		self::assertSame([], array_filter($counts, static fn (int $count): bool => $count > 1));

		$corpusRich = array_filter(
			$counts,
			static fn (string $key): bool => strpos($key, 'rich ' . $corpus . '/') === 0,
			ARRAY_FILTER_USE_KEY,
		);
		$foreignRich = array_filter(
			$counts,
			static fn (string $key): bool => strpos($key, 'rich ') === 0 && strpos($key, 'rich ' . $corpus . '/') !== 0,
			ARRAY_FILTER_USE_KEY,
		);
		self::assertGreaterThan(50, count($corpusRich));
		self::assertNotSame([], $foreignRich);
	}

}
