<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Tracing\Support\ForkedRunner;
use PHPStan\Process\CpuCoreCounter;
use PHPStan\Testing\PHPStanTestCase;
use RuntimeException;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function array_unique;
use function array_values;
use function file_put_contents;
use function function_exists;
use function getmypid;
use function ini_get;
use function min;
use function posix_kill;
use function preg_quote;
use function range;
use function sys_get_temp_dir;
use function uniqid;
use const SIGKILL;

final class ForkedRunnerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private string $directory;

	/** @var list<string> */
	private array $notices = [];

	protected function setUp(): void
	{
		parent::setUp();
		if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
			self::markTestSkipped('Forking needs the pcntl and posix extensions.');
		}

		$this->directory = sys_get_temp_dir() . '/forked-runner-' . getmypid() . '-' . uniqid();
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->directory);
		parent::tearDown();
	}

	public function testResultsComeInTheOrderOfTheJobsFromEveryWorker(): void
	{
		$runner = $this->runner(3);
		$jobs = self::jobs(20);

		$results = $runner->run($jobs, static fn (string $job): array => [$job, (int) getmypid()], 3);

		self::assertSame($jobs, array_keys($results));
		$pids = [];
		foreach ($results as $job => [$echoed, $pid]) {
			self::assertSame($job, $echoed);
			$pids[$pid] = true;
		}

		self::assertNotContains(getmypid(), array_keys($pids));
		self::assertSame(3, $runner->getForks());
		self::assertSame(0, $runner->getRedone());
		self::assertSame([], $runner->getWorkerFailures());
	}

	public function testWorkersLeaveTheSharedOpcacheAlone(): void
	{
		$results = $this->runner(2)->run(
			self::jobs(4),
			static fn (string $job): string => (string) ini_get('opcache.enable'),
			2,
		);

		self::assertSame(['0'], array_values(array_unique($results)));
	}

	public function testAWorkerForksNoWorkersOfItsOwn(): void
	{
		$runner = $this->runner(2);

		$results = $runner->run(self::jobs(4), static fn (string $job): int => $runner->getWorkers(), 2);

		self::assertSame([1, 1, 1, 1], array_values($results));
	}

	public function testTheMainProcessWorksMeanwhileAndAloneBelowTwoWorkers(): void
	{
		$runner = $this->runner(4);
		$meanwhile = 0;

		$runner->run(
			self::jobs(4),
			static fn (string $job): string => $job,
			2,
			static function () use (&$meanwhile): void {
				$meanwhile++;
			},
		);
		$results = $runner->run(
			self::jobs(4),
			static fn (string $job): int => (int) getmypid(),
			1,
			static function () use (&$meanwhile): void {
				$meanwhile++;
			},
		);

		self::assertSame(2, $meanwhile);
		self::assertSame(2, $runner->getForks());
		self::assertSame([getmypid()], array_values(array_unique($results)));
	}

	public function testWorkersAreWorthForkingForEnoughJobsOnly(): void
	{
		$runner = $this->runner(8);

		self::assertSame(1, $runner->workersFor(31, 16));
		self::assertSame(2, $runner->workersFor(32, 16));
		self::assertSame(8, $runner->workersFor(500, 16));
		self::assertSame(1, $this->runner(1)->workersFor(500, 16));
	}

	public function testWorkersDefaultToPhpStansAutomaticProcessCount(): void
	{
		$cores = self::cores()->getNumberOfCpuCores(); // @phpstan-ignore phpstanApi.method

		self::assertSame(
			min($cores, 20),
			(new ForkedRunner(null, 'auto', self::cores(), $this->directory, 'test'))->getWorkers(),
		);
		self::assertSame(
			min($cores, 3),
			(new ForkedRunner(null, 3, self::cores(), $this->directory, 'test'))->getWorkers(),
		);
		self::assertSame(5, (new ForkedRunner(5, 3, self::cores(), $this->directory, 'test'))->getWorkers());
	}

	/**
	 * @return iterable<string, array{callable(string, int, string): void, string}>
	 */
	public function provideWorkerFaults(): iterable
	{
		yield 'killed by a signal' => [
			static function (string $job, int $worker): void {
				if ($job === 'job1') {
					posix_kill((int) getmypid(), SIGKILL);
				}
			},
			'~^worker \\d+ was killed by signal 9 without a result$~',
		];

		yield 'exited' => [
			static function (string $job, int $worker): void {
				if ($job === 'job1') {
					exit(3);
				}
			},
			'~^worker \\d+ exited with status 3 without a result$~',
		];

		yield 'thrown' => [
			static function (string $job, int $worker): void {
				if ($job === 'job1') {
					throw new RuntimeException('broken');
				}
			},
			'~^worker \\d+: RuntimeException: broken in ' . preg_quote(__FILE__, '~') . '~',
		];

		yield 'truncated result' => [
			static function (string $job, int $worker, string $resultFile): void {
				if ($job === 'job1') {
					file_put_contents($resultFile, 'a:1:{s:7:"results";a:9');
					posix_kill((int) getmypid(), SIGKILL);
				}
			},
			'~^worker \\d+ was killed by signal 9 without a result$~',
		];
	}

	/**
	 * @param callable(string, int, string): void $fault
	 *
	 * @dataProvider provideWorkerFaults
	 */
	public function testTheJobsOfAFailedWorkerAreRunAgainInTheMainProcess(callable $fault, string $failure): void
	{
		$runner = $this->runner(3);
		$runner->injectWorkerFault($fault);
		$jobs = self::jobs(12);

		$results = $runner->run($jobs, static fn (string $job): string => $job . '!', 3);

		self::assertSame($jobs, array_keys($results));
		foreach ($results as $job => $result) {
			self::assertSame($job . '!', $result);
		}

		self::assertGreaterThan(0, $runner->getRedone());
		self::assertCount(1, $runner->getWorkerFailures());
		self::assertMatchesRegularExpression($failure, $runner->getWorkerFailures()[0]);
		self::assertCount(1, $this->notices);
	}

	public function testTheMainProcessRunsEverythingWhenAllWorkersDie(): void
	{
		$runner = $this->runner(2);
		$runner->injectWorkerFault(static function (): void {
			posix_kill((int) getmypid(), SIGKILL);
		});

		$results = $runner->run(self::jobs(6), static fn (string $job): int => (int) getmypid(), 2);
		$runner->run(self::jobs(6), static fn (string $job): int => (int) getmypid(), 2);

		self::assertSame([getmypid()], array_values(array_unique($results)));
		self::assertSame(12, $runner->getRedone());
		self::assertCount(4, $runner->getWorkerFailures());
		self::assertCount(1, $this->notices, 'a failure is reported once per runner');
	}

	private function runner(int $workers): ForkedRunner
	{
		$runner = new ForkedRunner($workers, 'auto', self::cores(), $this->directory, 'test');
		$runner->notifyWith(function (string $message): void {
			$this->notices[] = $message;
		});

		return $runner;
	}

	private static function cores(): CpuCoreCounter
	{
		return self::getContainer()->getByType(CpuCoreCounter::class); // @phpstan-ignore phpstanApi.classConstant
	}

	/**
	 * @return list<string>
	 */
	private static function jobs(int $count): array
	{
		$jobs = [];
		foreach (range(1, $count) as $index) {
			$jobs[] = 'job' . $index;
		}

		self::assertCount($count, $jobs);

		return $jobs;
	}

}
