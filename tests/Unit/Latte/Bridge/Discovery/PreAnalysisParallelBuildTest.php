<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Nette\Utils\Json;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryStoreLinkedControl;
use function array_diff;
use function array_keys;
use function array_values;
use function dirname;
use function function_exists;
use function is_array;
use function ksort;
use function preg_replace;
use function realpath;
use function serialize;
use function sha1;
use function strlen;
use function strpos;
use function substr;
use function time;
use function touch;
use function unserialize;
use const PHP_BINARY;

// The pre-analysis build computed in forked workers stores what the build in one process stores, byte for byte,
// whatever the number of workers and whichever worker dies - but for the values extensions declared: a lookup PHPStan
// answers from what the process looked up before records no value, so an entry a fresh worker computes may record more
// of them than the same entry computed after other units in one process, and a stub file may be named by another path.
final class PreAnalysisParallelBuildTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/discovery-build-parallel.neon';

	private static ?string $tmpDir = null;

	protected function setUp(): void
	{
		parent::setUp();
		if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
			self::markTestSkipped('Forking needs the pcntl and posix extensions.');
		}
	}

	protected function tearDown(): void
	{
		FileSystem::delete(self::tmpDir());
		parent::tearDown();
	}

	public function testTheLatteFixturesStoreTheSameInWorkersAsInOneProcess(): void
	{
		$path = self::fixtures();
		[$serial, $serialCounts] = $this->build(self::CONFIG, $path, 1);
		self::assertSame(0, $serialCounts['forks']);
		self::assertGreaterThan(0, $serialCounts['bodiesEntered']);

		foreach ([2, 5] as $workers) {
			[$parallel, $counts] = $this->build(self::CONFIG, $path, $workers);
			self::assertSame($workers * 2, $counts['forks'], 'the read-ahead and the walks each fork every worker');
			self::assertSame(0, $counts['failures']);
			self::assertSame(0, $counts['bodiesEntered'], 'the main process walks nothing the workers walked');
			self::assertSame($serialCounts['linked'], $counts['linked']);
			self::assertSameStores($serial, $parallel);
		}
	}

	public function testAGeneratedApplicationStoresTheSameInWorkersAsInOneProcess(): void
	{
		$app = TempDirectory::inProject('parallel-build-app');
		try {
			$config = $this->generateApplication($app);

			[$serial, $serialCounts] = $this->build($config, $app . '/app', 1);
			[$parallel, $counts] = $this->build($config, $app . '/app', 4);

			self::assertSame(8, $counts['forks']);
			self::assertSame(0, $counts['failures']);
			self::assertGreaterThan(50, $serialCounts['linked']);
			self::assertSame($serialCounts['linked'], $counts['linked']);
			self::assertSameStores($serial, $parallel);
		} finally {
			FileSystem::delete($app);
		}
	}

	public function testTheUnitsOfAWorkerThatDiesAreComputedInTheMainProcess(): void
	{
		$path = self::fixtures();
		[$serial] = $this->build(self::CONFIG, $path, 1);
		[$parallel, $counts] = $this->build(self::CONFIG, $path, 3, 'kill');

		self::assertSame(
			2,
			$counts['failures'],
			'the worker computing the renderer dies in the read-ahead and in the walks',
		);
		self::assertGreaterThan(0, $counts['redone']);
		self::assertSameStores($serial, $parallel);
	}

	public function testABuildOverKeptStoresForksNothingAndWalksNothing(): void
	{
		$path = self::fixtures();
		[$first, $firstCounts] = $this->build(self::CONFIG, $path, 4);
		[$second, $secondCounts] = $this->build(self::CONFIG, $path, 4, 'none', true);

		self::assertSame(8, $firstCounts['forks']);
		self::assertSame(0, $secondCounts['forks']);
		self::assertSame(0, $secondCounts['bodiesEntered']);
		self::assertSame($first, $second);
	}

	/**
	 * @param array<string, array{string, list<string>}> $serial
	 * @param array<string, array{string, list<string>}> $parallel
	 */
	private static function assertSameStores(array $serial, array $parallel): void
	{
		self::assertSame(array_keys($serial), array_keys($parallel));
		foreach ($serial as $file => [$content, $values]) {
			self::assertSame($content, $parallel[$file][0], $file);
			self::assertSame([], array_values(array_diff($values, $parallel[$file][1])), $file);
		}
	}

	/**
	 * @return array{array<string, array{string, list<string>}>, array{linked: int, forks: int, redone: int, failures: int, bodiesEntered: int}}
	 */
	private function build(
		string $config,
		string $path,
		int $workers,
		string $fault = 'none',
		bool $kept = false
	): array
	{
		// Every build of a test in one directory: the configuration's salt, which keys the entries, holds paths under it.
		$tmpDir = self::tmpDir();
		if (!$kept) {
			FileSystem::delete($tmpDir);
		}

		$isolated = IsolatedPhpstanConfig::create(
			$config,
			[],
			$tmpDir,
			['orisai.trace.buildWorkers' => $workers],
		);
		$process = new Process(
			[
				PHP_BINARY,
				__DIR__ . '/discovery-build.php',
				$isolated->getConfigPath(),
				$tmpDir,
				$path,
				$fault,
				DiscoveryStoreLinkedControl::class,
			],
		);
		$process->setTimeout(600.0);
		$process->run();
		self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
		$result = Json::decode($process->getOutput(), Json::FORCE_ARRAY);
		self::assertIsArray($result);

		/** @var array{linked: int, forks: int, redone: int, failures: int, bodiesEntered: int} $counts */
		$counts = [
			'linked' => $result['linked'],
			'forks' => $result['forks'],
			'redone' => $result['redone'],
			'failures' => $result['failures'],
			'bodiesEntered' => $result['bodiesEntered'],
		];

		return [self::stores($tmpDir), $counts];
	}

	/**
	 * @return array<string, array{string, list<string>}>
	 */
	private static function stores(string $tmpDir): array
	{
		$stores = [];
		foreach (Finder::findFiles('*')->from($tmpDir) as $file => $info) {
			$relative = substr($file, strlen($tmpDir) + 1);
			// The container, and PHPStan's listing of the directories it scanned in the order the process asked.
			if (
				strpos($relative, 'cache/nette.configurator/') === 0
				|| $relative === 'cache/directory-listings.bin'
				|| $relative === 'wrapper.neon'
			) {
				continue;
			}

			$content = FileSystem::read($file);
			$values = [];
			$entry = strpos($relative, 'latte-analysis-cache/') === 0 ? @unserialize($content) : false;
			if (is_array($entry)) {
				foreach (['valueDependencies', 'values'] as $key) {
					if (!isset($entry[$key]) || !is_array($entry[$key])) {
						continue;
					}

					foreach ($entry[$key] as $value) {
						$values[] = serialize($value);
					}

					unset($entry[$key]);
				}

				$content = serialize($entry);
			}

			// PHPStan's own source locator cache keeps the stat of a file or not, depending on what the process read before.
			$content = (string) preg_replace('~i:1;s:\d+:"\d+:\d+:\d+:\d+:\d+";~', 'i:1;N;', $content);

			// A stub file is named by a path with `..` segments where reflection's stubber located it itself.
			$content = (string) preg_replace('~s:\d+:"~', 's:"', $content);
			do {
				$content = (string) preg_replace('~/(?!\.\./)[^/"]+/\.\./~', '/', $content, -1, $replaced);
			} while ($replaced > 0);

			$stores[$relative] = [sha1($content), $values];
		}

		ksort($stores);

		return $stores;
	}

	private static function tmpDir(): string
	{
		return self::$tmpDir ??= TempDirectory::path('parallel-build');
	}

	private static function fixtures(): string
	{
		$path = realpath(__DIR__ . '/../Fixtures');
		self::assertNotFalse($path);

		return $path;
	}

	private function generateApplication(string $app): string
	{
		$root = dirname(__DIR__, 5);
		$process = new Process(
			[PHP_BINARY, $root . '/tools/profiling/generate.php', $app, $root, '24', '40', '6', '12', '100'],
		);
		$process->setTimeout(600.0);
		$process->run();
		self::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

		// PHPStan keeps no stat of a file changed in the last seconds, so the builds see files of one age.
		foreach (Finder::findFiles('*')->from($app) as $file => $info) {
			touch($file, time() - 3600);
		}

		$config = $app . '/discovery-build.neon';
		FileSystem::write($config, Neon::encode([
			'includes' => [$root . '/tests/extension.neon'],
			'parameters' => [
				'phpVersion' => 80400,
				'level' => 8,
				'fileExtensions' => ['php', 'latte'],
				'paths' => [$app . '/app', $app . '/scripts'],
				'scanDirectories' => [$app . '/lib'],
				'reportUnmatchedIgnoredErrors' => false,
				'orisai' => [
					'nette' => [
						'forms' => ['defaultContainerClass' => 'Gen\Forms\AppContainer'],
						'dic' => ['containerLoader' => $app . '/container-loader.php'],
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'formulas' => ['Gen\Control\BaseControl' => 'dirname-templates-lcfirst'],
							],
							'templateFactoryContainerLoader' => $app . '/container-loader.php',
						],
					],
				],
			],
		], true));

		return $config;
	}

}
