<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_filter;
use function array_flip;
use function explode;
use function realpath;
use function strpos;
use function trim;
use const ARRAY_FILTER_USE_KEY;
use const PHP_BINARY;

// The discovery build of a corpus whose template value reads a form component, so Forms folds its registration index
// during the walks: each first-party file is parsed once while the kept files hold the corpus, and a file no renderer
// reads is parsed once however few files are kept.
final class DiscoveryBuildParseCountTest extends BaseTestCase
{

	public function testNoFileIsParsedTwiceWhileTheKeptFilesHoldTheCorpus(): void
	{
		[$counts] = $this->build(4096);

		self::assertCount(14, $counts);
		self::assertSame([], array_filter($counts, static fn (int $count): bool => $count > 1));
	}

	public function testAFileNoRendererReadsIsParsedOnceHoweverFewFilesAreKept(): void
	{
		[$counts, $read] = $this->build(1);

		$unread = array_filter(
			$counts,
			static fn (string $file): bool => !isset($read[$file]),
			ARRAY_FILTER_USE_KEY,
		);
		self::assertCount(13, $unread);
		self::assertSame([], array_filter($unread, static fn (int $count): bool => $count > 1));
		self::assertNotSame([], array_filter($counts, static fn (int $count): bool => $count > 1));
	}

	/**
	 * @return array{array<string, int>, array<string, int>}
	 */
	private function build(int $keptFiles): array
	{
		$corpus = realpath(__DIR__ . '/Fixtures/ReadAhead');
		self::assertNotFalse($corpus);
		$isolated = IsolatedPhpstanConfig::create(
			__DIR__ . '/discovery-build-parse-count.neon',
			[],
			null,
			['cache.nodesByStringCountMax' => $keptFiles, 'orisai.nette.tracing.buildWorkers' => 1],
		);

		try {
			$process = new Process(
				[PHP_BINARY, __DIR__ . '/discovery-build.php', $isolated->getConfigPath(), $isolated->getTmpDir(), $corpus],
			);
			$process->setTimeout(600.0);
			$process->run();
			self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
			$result = Json::decode($process->getOutput(), Json::FORCE_ARRAY);
			self::assertIsArray($result);
			self::assertGreaterThan(0, $result['linked']);
			self::assertIsArray($result['read']);

			$counts = [];
			foreach (explode("\n", trim(FileSystem::read($isolated->getTmpDir() . '/parse-count.log'))) as $line) {
				[$flavour, $file] = explode("\t", $line, 2);
				if ($flavour === 'rich' && strpos($file, $corpus . '/') === 0) {
					$counts[$file] = ($counts[$file] ?? 0) + 1;
				}
			}
		} finally {
			$isolated->cleanup();
		}

		/** @var list<string> $read */
		$read = $result['read'];

		return [$counts, array_flip($read)];
	}

}
