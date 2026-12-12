<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use OriPhpstan\Trace\Support\SpawnedJob;
use OriPhpstan\Trace\Support\SpawnedRunner;
use function explode;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function getmypid;
use function is_file;
use function str_replace;
use const FILE_APPEND;
use const LOCK_EX;

// Logs which process computed each unit of the pre-analysis build: the main process, a worker forked from it, or a
// subprocess spawned by SpawnedRunner.
final class LoggedPreAnalysisFactsJob implements SpawnedJob
{

	public const MAIN = 'main';

	public const FORKED = 'forked';

	public const SPAWNED = 'spawned';

	private SpawnedJob $job;

	private string $log;

	/** @var int|false */
	private $createdIn;

	public function __construct(SpawnedJob $job, string $log)
	{
		$this->job = $job;
		$this->log = $log;
		$this->createdIn = getmypid();
	}

	/**
	 * @return list<array{string, string}> the process and the job, in the order they were computed
	 */
	public static function read(string $log): array
	{
		if (!is_file($log)) {
			return [];
		}

		$lines = [];
		foreach (explode("\n", (string) @file_get_contents($log)) as $line) {
			if ($line !== '') {
				[$origin, $job] = explode("\t", $line, 2);
				$lines[] = [$origin, str_replace('\0', "\0", $job)];
			}
		}

		return $lines;
	}

	/**
	 * @return mixed
	 */
	public function run(string $job)
	{
		if (getenv(SpawnedRunner::ENVIRONMENT) !== false) {
			$origin = self::SPAWNED;
		} elseif (getmypid() !== $this->createdIn) {
			$origin = self::FORKED;
		} else {
			$origin = self::MAIN;
		}

		file_put_contents($this->log, $origin . "\t" . str_replace("\0", '\0', $job) . "\n", FILE_APPEND | LOCK_EX);

		return $this->job->run($job);
	}

}
