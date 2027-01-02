<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use function array_push;
use function count;
use function explode;
use function in_array;
use function is_array;
use function rtrim;
use function sort;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use function trim;
use const PHP_BINARY;

/**
 * The cold-vs-warm invalidation harness: a scratch corpus, a tmpDir and a spawned analysis per run, comparing the
 * settled warm error set with a cold one at the same tree.
 */
final class InvalidationScenario
{

	private const NOT_FILE_SPECIFIC = '(not file-specific)';

	/**
	 * Far above a project's cold analysis, which Symfony's 60 s default would abort; still finite, so a hung child
	 * fails.
	 */
	private const SPAWN_TIMEOUT_SECONDS = 900;

	/** @var list<string> */
	private array $explained = [];

	/** @var callable(list<string>, string): string */
	private $configFactory;

	private string $projectRoot;

	private string $scratchDir;

	private string $sourceDir;

	private string $tmpDir;

	/** @var list<string> */
	private array $phpArguments = [];

	/** @var list<string> */
	private array $analyseArguments = [];

	private ?string $commandLinePath = null;

	private bool $configuresPaths = true;

	/**
	 * @param callable(list<string>, string): string $configFactory receives the analysed paths and
	 * the PHPStan tmpDir, returns the path of a ready-to-use isolated config file
	 */
	private function __construct(callable $configFactory, string $projectRoot, string $scratchDir)
	{
		$this->configFactory = $configFactory;
		$this->projectRoot = $projectRoot;
		$this->scratchDir = $scratchDir;
		$this->sourceDir = $scratchDir . '/src';
		$this->tmpDir = $scratchDir . '/pstmp';
	}

	/**
	 * @param callable(list<string>, string): string $configFactory
	 */
	public static function create(string $projectRoot, string $name, callable $configFactory): self
	{
		// Under the project root rather than sys_get_temp_dir(): an analysed path outside it makes
		// every reported file an absolute stranger to the project-relative paths the assertions
		// (and the extensions' own universes) speak in.
		return new self(
			$configFactory,
			$projectRoot,
			TempDirectory::inProject($name),
		);
	}

	/**
	 * Spawned workers, PHPStan's only kind without pcntl, compute everything afresh; forked ones inherit what the
	 * coordinator memoised.
	 */
	public function spawnWorkers(): self
	{
		// Scripts the run's shared OPcache file cache holds were compiled with pcntl_fork defined; a process
		// without it crashes on them.
		$this->phpArguments = ['-d', 'disable_functions=pcntl_fork', '-d', 'opcache.enable_cli=0'];

		return $this;
	}

	/** Code every process of the runs loads first, a class of it in place of the one autoloaded. */
	public function prepend(string $file): self
	{
		array_push($this->phpArguments, '-d', 'auto_prepend_file=' . $file);

		return $this;
	}

	/**
	 * The analysed paths on the command line, relative to the working directory, besides the config's.
	 *
	 * @param string $part a directory of the sources, every one by default
	 */
	public function pathsOnTheCommandLine(string $part = ''): self
	{
		$this->commandLinePath = $part;

		return $this;
	}

	/** The analysed paths on the command line alone, or back in the configuration alone. */
	public function configurePaths(bool $configure): self
	{
		$this->configuresPaths = $configure;
		$this->commandLinePath = $configure ? null : '';

		return $this;
	}

	/**
	 * PHPStan analyses in its main process only in debug mode, which also lists every analysed file on stdout ahead of
	 * the report.
	 */
	public function singleProcess(): self
	{
		$this->analyseArguments = ['--debug'];

		return $this;
	}

	/**
	 * Takes the tips of the findings of the identifier for a part of them.
	 */
	public function withTipsOf(string $identifier): self
	{
		$this->explained[] = $identifier;

		return $this;
	}

	public function getProjectRoot(): string
	{
		return $this->projectRoot;
	}

	public function getScratchDir(): string
	{
		return $this->scratchDir;
	}

	public function getSourceDir(): string
	{
		return $this->sourceDir;
	}

	/**
	 * The path a project-root-relative consumer has to speak in, which the per-run uniqid otherwise makes unguessable.
	 */
	public function projectRelative(string $relPath): string
	{
		return str_replace($this->projectRoot . '/', '', $this->sourceDir . '/' . $relPath);
	}

	public function write(string $relPath, string $contents): self
	{
		FileSystem::write($this->sourceDir . '/' . $relPath, $contents);

		return $this;
	}

	public function delete(string $relPath): self
	{
		FileSystem::delete($this->sourceDir . '/' . $relPath);

		return $this;
	}

	public function rename(string $fromRelPath, string $toRelPath): self
	{
		FileSystem::rename($this->sourceDir . '/' . $fromRelPath, $this->sourceDir . '/' . $toRelPath);

		return $this;
	}

	public function run(): AnalysisRun
	{
		return $this->spawn();
	}

	/**
	 * Runs until nothing is left to re-analyse: a store-writing extension links on one run and its consumers read the
	 * links on the next.
	 */
	public function settle(int $maxRuns = 6): AnalysisRun
	{
		$run = null;
		for ($attempt = 0; $attempt < $maxRuns; $attempt++) {
			$run = $this->spawn();
			if ($run->isSettled()) {
				return $run;
			}
		}

		throw new RuntimeException(
			"The analysis never settled within $maxRuns runs; last errors:\n"
			. ($run === null ? '(never ran)' : $run->getErrorText()),
		);
	}

	/**
	 * Deletes the result cache alone, the corpus untouched, so the run recomputes from the tree the warm run judged.
	 */
	public function cold(): AnalysisRun
	{
		FileSystem::delete($this->tmpDir . '/resultCache.php');

		return $this->spawn();
	}

	/** Every cache goes, the result cache and the extensions' stores in the tmpDir alike. */
	public function pristine(): AnalysisRun
	{
		FileSystem::delete($this->tmpDir);

		return $this->spawn();
	}

	/**
	 * PHPStan's editor mode: the file analysed with the contents its editor holds, the saved one left as it is.
	 *
	 * @param string $copy the temporary copy, relative to the scratch directory
	 */
	public function edited(string $relPath, string $contents, string $copy): AnalysisRun
	{
		$copyPath = $this->scratchDir . '/' . $copy;
		FileSystem::write($copyPath, $contents);
		$arguments = $this->analyseArguments;
		$this->analyseArguments = [
			...$arguments,
			'--tmp-file',
			$copyPath,
			'--instead-of',
			$this->sourceDir . '/' . $relPath,
		];
		try {
			return $this->spawn();
		} finally {
			$this->analyseArguments = $arguments;
		}
	}

	public function getTmpDir(): string
	{
		return $this->tmpDir;
	}

	public function cleanup(): void
	{
		try {
			FileSystem::delete($this->scratchDir);
		} catch (Throwable $exception) {
			// process-private scratch; a stray handle in the just-exited child must not fail a test
		}
	}

	private function spawn(): AnalysisRun
	{
		$configFactory = $this->configFactory;
		// The analysed path is the source directory: PHPStan disables the result cache when given only files.
		$projectConfig = $configFactory([$this->sourceDir], $this->tmpDir);
		if (!$this->configuresPaths) {
			FileSystem::write(
				$this->tmpDir . '/without-paths.neon',
				"includes:\n\t- " . $projectConfig . "\n\nparameters:\n\tpaths!: []\n",
			);
			$projectConfig = $this->tmpDir . '/without-paths.neon';
		}

		$log = new AnalysedFileLog($projectConfig, $this->tmpDir);
		$configPath = $log->getConfigPath();

		$process = new Process(
			[
				PHP_BINARY,
				...$this->phpArguments,
				$this->projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=json',
				'-vv',
				...$this->analyseArguments,
				'-c',
				$configPath,
				...$this->commandLinePath === null ? [] : [
					rtrim(substr($this->sourceDir, strlen($this->projectRoot) + 1) . '/' . $this->commandLinePath, '/'),
				],
			],
			$this->projectRoot,
			$log->env(),
			null,
			self::SPAWN_TIMEOUT_SECONDS,
		);
		$process->run();

		return new AnalysisRun($this->decodeErrors($process), $process->getErrorOutput(), $log->read($this->sourceDir));
	}

	/**
	 * @return list<string>
	 */
	private function decodeErrors(Process $process): array
	{
		$exitCode = $process->getExitCode();
		$output = $process->getOutput();
		if (in_array('--debug', $this->analyseArguments, true)) {
			$lines = explode("\n", trim($output));
			$output = $lines[count($lines) - 1];
		}

		// 0 (clean) and 1 (errors reported) are the only codes under which a report exists at all;
		// a bootstrap fatal or a killed worker has no error set and must not be compared as one.
		if ($exitCode !== 0 && $exitCode !== 1) {
			$reported = $exitCode === null ? '(none)' : (string) $exitCode;

			throw new RuntimeException(
				"The analysis exited with code $reported:\n" . $output . "\n" . $process->getErrorOutput(),
			);
		}

		try {
			$decoded = Json::decode($output, Json::FORCE_ARRAY);
		} catch (JsonException $exception) {
			// A config error or a bootstrap fatal writes its reason to stderr and leaves stdout empty,
			// so the decode failure alone says nothing about what actually went wrong.
			$decoded = null;
		}

		if (
			!is_array($decoded)
			|| !is_array($decoded['files'] ?? null)
			|| !is_array($decoded['errors'] ?? null)
		) {
			throw new RuntimeException(
				"The analysis produced no decodable report (exit code $exitCode):\n"
				. $output . "\n" . $process->getErrorOutput(),
			);
		}

		/**
		 * @var array<string, array{messages: list<array{message: string, line: int|null, identifier: string|null, tip?: string}>}> $files
		 */
		$files = $decoded['files'];
		/** @var list<string> $notFileSpecific */
		$notFileSpecific = $decoded['errors'];

		$lines = [];
		foreach ($files as $file => $fileMessages) {
			foreach ($fileMessages['messages'] as $message) {
				$lines[] = $this->relativize($file) . ':' . ($message['line'] ?? 0)
					. ' :: ' . ($message['identifier'] ?? '(none)')
					. ' :: ' . $this->relativize(OwnTip::appended($message, $this->explained));
			}
		}

		foreach ($notFileSpecific as $error) {
			$lines[] = self::NOT_FILE_SPECIFIC . ' :: ' . $this->relativize($error);
		}

		if ($lines === [] && $exitCode !== 0) {
			throw new RuntimeException(
				"The analysis signalled failure (exit code $exitCode) but reported no errors:\n" . $output,
			);
		}

		sort($lines);

		return $lines;
	}

	/** Scratch paths carry a per-run uniqid, so messages compare equal across scenarios only with it removed. */
	private function relativize(string $value): string
	{
		$relative = str_replace($this->sourceDir . '/', '', $value);

		return strpos($relative, $this->projectRoot) === false
			? $relative
			: str_replace($this->projectRoot . '/', '', $relative);
	}

}
