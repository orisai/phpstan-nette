<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use PHPStan\Process\CpuCoreCounter;
use RuntimeException;
use Throwable;
use function array_key_exists;
use function array_map;
use function count;
use function explode;
use function fclose;
use function fflush;
use function file_get_contents;
use function file_put_contents;
use function flock;
use function fopen;
use function ftruncate;
use function function_exists;
use function fwrite;
use function get_class;
use function getmypid;
use function implode;
use function in_array;
use function ini_get;
use function ini_set;
use function intdiv;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function max;
use function min;
use function mkdir;
use function pcntl_fork;
use function pcntl_get_last_error;
use function pcntl_waitpid;
use function pcntl_wexitstatus;
use function pcntl_wifexited;
use function pcntl_wifsignaled;
use function pcntl_wtermsig;
use function posix_kill;
use function rename;
use function rewind;
use function serialize;
use function sprintf;
use function stream_get_contents;
use function trim;
use function uniqid;
use function unlink;
use function unserialize;
use const LOCK_EX;
use const LOCK_UN;
use const PCNTL_EINTR;
use const SIGKILL;
use const STDERR;

// Runs jobs in processes forked from this one, each taking the next job of a shared queue; a job of a worker that
// failed is run again in this process. A job's result travels as a serialized scalar or array.
final class ForkedRunner
{

	// PHPStan\Parallel\Scheduler's cap of maximumNumberOfProcesses: auto.
	private const AUTO_PROCESSES_LIMIT = 20;

	private ?int $workers;

	/** @var int|string */
	private $maximumProcesses;

	private CpuCoreCounter $cpuCoreCounter;

	private string $directory;

	private string $label;

	private ?int $resolvedWorkers = null;

	private bool $inWorker = false;

	private int $forks = 0;

	/** @var list<string> */
	private array $workerFailures = [];

	private int $redone = 0;

	/** @var (callable(string): void)|null */
	private $notify = null;

	/** @var (callable(string, int, string): void)|null */
	private $workerFault = null;

	/**
	 * @param int|string $maximumProcesses
	 */
	public function __construct(
		?int $workers,
		$maximumProcesses,
		CpuCoreCounter $cpuCoreCounter,
		string $directory,
		string $label
	)
	{
		$this->workers = $workers;
		$this->maximumProcesses = $maximumProcesses;
		$this->cpuCoreCounter = $cpuCoreCounter;
		$this->directory = $directory;
		$this->label = $label;
	}

	public function getWorkers(): int
	{
		if ($this->inWorker || !self::canFork()) {
			return 1;
		}

		if ($this->resolvedWorkers !== null) {
			return $this->resolvedWorkers;
		}

		if ($this->workers !== null) {
			return $this->resolvedWorkers = max(1, $this->workers);
		}

		// 'auto' (PHPStan's default) is a string: min() of an int and 'auto' is 0 on PHP 7.4.
		return $this->resolvedWorkers = max(1, min(
			$this->cpuCoreCounter->getNumberOfCpuCores(), // @phpstan-ignore phpstanApi.method (the count PHPStan's own workers take)
			is_int($this->maximumProcesses) ? $this->maximumProcesses : self::AUTO_PROCESSES_LIMIT,
		));
	}

	// The workers worth forking for a number of jobs: none below two, so the caller keeps its own serial path.
	public function workersFor(int $jobs, int $jobsPerWorker = 1): int
	{
		$workers = min($this->getWorkers(), intdiv($jobs, max(1, $jobsPerWorker)));

		return $workers < 2 ? 1 : $workers;
	}

	public function getForks(): int
	{
		return $this->forks;
	}

	/**
	 * @return list<string>
	 */
	public function getWorkerFailures(): array
	{
		return $this->workerFailures;
	}

	public function getRedone(): int
	{
		return $this->redone;
	}

	/**
	 * @param callable(string): void $notify
	 */
	public function notifyWith(callable $notify): void
	{
		$this->notify = $notify;
	}

	/**
	 * @param (callable(string $job, int $worker, string $resultFile): void)|null $fault
	 */
	public function injectWorkerFault(?callable $fault): void
	{
		$this->workerFault = $fault;
	}

	/**
	 * Runs the jobs in that many workers, and $meanwhile in this process while they run; the results are in the order
	 * of $jobs. With fewer than two workers everything runs here, $meanwhile first.
	 *
	 * @template T
	 * @param list<string> $jobs
	 * @param callable(string): T $work
	 * @param (callable(): void)|null $meanwhile
	 * @return array<string, T>
	 */
	public function run(array $jobs, callable $work, int $workers, ?callable $meanwhile = null): array
	{
		$workers = min($workers, $this->getWorkers(), count($jobs));
		if ($workers < 2) {
			if ($meanwhile !== null) {
				$meanwhile();
			}

			$results = [];
			foreach ($jobs as $job) {
				$results[$job] = $work($job);
			}

			return $results;
		}

		if (!is_dir($this->directory)) {
			@mkdir($this->directory, 0777, true);
		}

		$prefix = $this->directory . '/' . getmypid() . '-' . uniqid('', true);
		$counter = $prefix . '.next';
		file_put_contents($counter, '0');
		$children = [];
		$byWorker = [];
		$failures = [];
		try {
			for ($index = 1; $index <= $workers; $index++) {
				$pid = pcntl_fork();
				if ($pid === -1) {
					break;
				}

				if ($pid === 0) {
					$this->child($jobs, $work, $counter, $prefix . '-' . $index . '.ser', $index);
				}

				$children[$index] = $pid;
				$this->forks++;
			}

			if ($meanwhile !== null) {
				$meanwhile();
			}
		} finally {
			foreach ($children as $index => $pid) {
				$failure = $this->collect($pid, $prefix . '-' . $index . '.ser', $byWorker, $index);
				if ($failure !== null) {
					$failures[] = $failure;
				}
			}

			@unlink($counter);
		}

		$found = [];
		$missing = [];
		foreach ($jobs as $job) {
			foreach ($byWorker as $workerResults) {
				if (array_key_exists($job, $workerResults)) {
					$found[$job] = $workerResults[$job];

					continue 2;
				}
			}

			$missing[] = $job;
		}

		if ($failures !== []) {
			$this->reportFailures($failures, count($missing));
		}

		foreach ($missing as $job) {
			$found[$job] = $work($job);
			$this->redone++;
		}

		$results = [];
		foreach ($jobs as $job) {
			$results[$job] = $found[$job];
		}

		/** @var array<string, T> $results */
		return $results;
	}

	private static function canFork(): bool
	{
		if (!function_exists('pcntl_fork') || !function_exists('pcntl_waitpid') || !function_exists('posix_kill')) {
			return false;
		}

		$disabled = array_map(
			static fn (string $name): string => trim($name),
			explode(',', (string) ini_get('disable_functions')),
		);

		return !in_array('pcntl_fork', $disabled, true)
			&& !in_array('pcntl_waitpid', $disabled, true)
			&& !in_array('posix_kill', $disabled, true);
	}

	/**
	 * @param list<string> $jobs
	 * @param callable(string): mixed $work
	 * @return array<string, mixed>
	 */
	private static function drain(array $jobs, callable $work, string $counter): array
	{
		$results = [];
		while (($job = $jobs[self::take($counter)] ?? null) !== null) {
			$results[$job] = $work($job);
		}

		return $results;
	}

	private static function take(string $counter): int
	{
		$handle = fopen($counter, 'c+');
		if ($handle === false) {
			throw new RuntimeException(sprintf('Cannot open %s.', $counter));
		}

		try {
			flock($handle, LOCK_EX);
			$next = (int) stream_get_contents($handle);
			rewind($handle);
			ftruncate($handle, 0);
			fwrite($handle, (string) ($next + 1));
			fflush($handle);
			flock($handle, LOCK_UN);
		} finally {
			fclose($handle);
		}

		return $next;
	}

	/**
	 * @param list<string> $jobs
	 * @param callable(string): mixed $work
	 * @return never
	 */
	private function child(array $jobs, callable $work, string $counter, string $resultFile, int $index): void
	{
		$this->inWorker = true;

		// Siblings filling the shared OPcache at once corrupt their heaps (seen on PHP 7.4 under PHPStan's restart,
		// which enables it on CLI); what the main process cached before the fork stays in use.
		ini_set('opcache.enable', '0');

		$fault = $this->workerFault;
		if ($fault !== null) {
			$work = static function (string $job) use ($work, $fault, $index, $resultFile) {
				$fault($job, $index, $resultFile);

				return $work($job);
			};
		}

		try {
			$data = ['results' => self::drain($jobs, $work, $counter)];
		} catch (Throwable $e) {
			$data = ['error' => sprintf(
				'%s: %s in %s:%d',
				get_class($e),
				$e->getMessage(),
				$e->getFile(),
				$e->getLine(),
			)];
		}

		$temporary = $resultFile . '.tmp';
		if (@file_put_contents($temporary, serialize($data)) !== false) {
			@rename($temporary, $resultFile);
		}

		// Ends the copy of the main process without its shutdown functions and destructors.
		posix_kill((int) getmypid(), SIGKILL);

		exit(1);
	}

	/**
	 * @param array<int, array<string, mixed>> $byWorker
	 */
	private function collect(int $pid, string $resultFile, array &$byWorker, int $index): ?string
	{
		do {
			$reaped = pcntl_waitpid($pid, $status);
		} while ($reaped === -1 && pcntl_get_last_error() === PCNTL_EINTR);

		$contents = is_file($resultFile) ? @file_get_contents($resultFile) : false;
		@unlink($resultFile);
		@unlink($resultFile . '.tmp');
		$data = $contents !== false ? @unserialize($contents, ['allowed_classes' => false]) : false;
		if (is_array($data) && isset($data['results']) && is_array($data['results'])) {
			/** @var array<string, mixed> $results */
			$results = $data['results'];
			$byWorker[$index] = $results;

			return null;
		}

		if (is_array($data) && isset($data['error']) && is_string($data['error'])) {
			return sprintf('worker %d: %s', $index, $data['error']);
		}

		$status = is_int($status) ? $status : 0;
		$how = pcntl_wifexited($status)
			? 'exited with status ' . pcntl_wexitstatus($status)
			: (pcntl_wifsignaled($status) ? 'was killed by signal ' . pcntl_wtermsig($status) : 'stopped');

		return sprintf('worker %d %s without a result', $index, $how);
	}

	/**
	 * @param non-empty-list<string> $failures
	 */
	private function reportFailures(array $failures, int $redone): void
	{
		$first = $this->workerFailures === [];
		foreach ($failures as $failure) {
			$this->workerFailures[] = $failure;
		}

		if (!$first) {
			return;
		}

		$message = sprintf(
			"%s: %s (%s); the main process redid the %d job(s) left without a result.\n",
			$this->label,
			count($failures) === 1 ? 'a forked worker failed' : count($failures) . ' forked workers failed',
			implode('; ', $failures),
			$redone,
		);
		if ($this->notify !== null) {
			($this->notify)($message);
		} else {
			fwrite(STDERR, $message);
		}
	}

}
