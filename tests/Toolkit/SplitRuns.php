<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use function array_map;
use function array_merge;
use function dirname;
use function filesize;
use function glob;
use function implode;
use function is_array;
use function mt_rand;
use function mt_srand;
use function preg_match;
use function serialize;
use function sort;
use function str_replace;
use function substr;
use function unlink;
use const PHP_BINARY;

/**
 * Runs PHPStan on one set of files, each time split among its processes another way; the runs of one object share the
 * stores the runs before kept, never PHPStan's result cache.
 */
final class SplitRuns
{

	private string $config;

	/** @var list<string> */
	private array $files;

	private string $tmpDir;

	/** @var array<string, bool|int|string|list<string>|array<string, string>|null> */
	private array $parameters;

	/** @var array<int, list<string>> */
	private array $orders = [];

	/**
	 * @param list<string> $files absolute
	 * @param array<string, bool|int|string|list<string>|array<string, string>|null> $parameters by their dotted names
	 */
	public function __construct(string $config, array $files, string $tmpDir, array $parameters = [])
	{
		$this->config = $config;
		$this->files = $files;
		$this->tmpDir = $tmpDir;
		$this->parameters = $parameters;
	}

	/**
	 * @return list<string> the findings of a run in the main process, in the order of the paths
	 */
	public function inOneProcess(): array
	{
		return $this->run(['parallel.maximumNumberOfProcesses' => 1], ['--debug']);
	}

	/**
	 * @param int $seed decides which worker gets a file and in which order
	 * @param int $cachedTrees how many files PHPStan's AST cache keeps
	 * @return list<string> the findings of a run that deals the files one at a time
	 */
	public function dealt(int $workers, int $seed, int $cachedTrees = 1): array
	{
		$this->forget();
		mt_srand($seed);
		$times = [];
		foreach ($this->files as $file) {
			$times[$file] = [mt_rand(1, 100_000), (int) filesize($file), 0];
		}

		mt_srand();
		// PHPStan deals the files it expects to take longest first.
		FileSystem::write($this->tmpDir . '/resultCache-analysisTimes.dat', serialize($times));

		return $this->run([
			'cache.nodesByStringCountMax' => $cachedTrees,
			'parallel.jobSize' => 1,
			'parallel.loadLimit' => null,
			'parallel.maximumNumberOfProcesses' => $workers,
		], []);
	}

	/**
	 * @return array<int, list<string>> the files of each process of the last run in their order
	 */
	public function orders(): array
	{
		return $this->orders;
	}

	private function forget(): void
	{
		$kept = glob($this->tmpDir . '/resultCache*');
		foreach ($kept === false ? [] : $kept as $file) {
			unlink($file);
		}
	}

	/**
	 * @param array<string, int|null> $parallel
	 * @param list<string> $options
	 * @return list<string>
	 */
	private function run(array $parallel, array $options): array
	{
		$root = dirname(__DIR__, 2);
		$isolated = IsolatedPhpstanConfig::create(
			$this->config,
			$this->files,
			$this->tmpDir,
			array_merge($this->parameters, $parallel),
		);
		$log = new AnalysedFileLog($isolated->getConfigPath(), $isolated->getTmpDir());
		$process = new Process(
			[
				PHP_BINARY,
				$root . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'-c',
				$log->getConfigPath(),
				'--error-format=json',
				'--no-progress',
				'--memory-limit=4G',
				...$options,
			],
			$root,
			$log->env(),
		);
		$process->setTimeout(600.0);
		$process->run();
		$this->orders = $log->orders($root);

		return self::findings($process->getOutput(), $root, $process->getErrorOutput());
	}

	/**
	 * @return list<string>
	 */
	private static function findings(string $output, string $root, string $errors): array
	{
		Assert::assertSame(1, preg_match('~^\{"totals".*\}$~m', $output, $match), substr($output . $errors, -2_000));
		$decoded = Json::decode($match[0], Json::FORCE_ARRAY);
		Assert::assertIsArray($decoded);
		Assert::assertSame([], $decoded['errors']);
		Assert::assertIsArray($decoded['files']);

		$findings = [];
		foreach ($decoded['files'] as $file => $result) {
			Assert::assertTrue(is_array($result) && is_array($result['messages']));
			foreach ($result['messages'] as $message) {
				Assert::assertIsArray($message);
				$findings[] = implode(' :: ', array_map(
					static fn (string $part): string => str_replace($root . '/', '', $part),
					[
						$file . ':' . $message['line'],
						$message['identifier'] ?? '',
						$message['message'],
						$message['tip'] ?? '',
					],
				));
			}
		}

		sort($findings);

		return $findings;
	}

}
