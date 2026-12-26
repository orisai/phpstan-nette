<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark;

use Closure;
use LogicException;
use PHPStan\Analyser\Analyser;
use PHPStan\Analyser\AnalyserResultFinalizer;
use PHPStan\Analyser\Ignore\IgnoredErrorHelper;
use Tally\Attribute\Before;
use Tally\Attribute\DataProvider;
use Tally\Attribute\ExpectedFor;
use Tally\ScratchDirectory;
use function count;
use function error_reporting;
use function gc_disable;
use const E_ALL;
use const E_DEPRECATED;

/**
 * Analyses a fixture corpus in-process like `phpstan analyse --debug` does, with the config of the same name in
 * tools/tally/analysis: the pre-analysis hooks, every file, the collected-data rules and the ignored errors, and returns
 * the number of errors `phpstan analyse` reports. Only that is counted. Before it,
 * the whole analysis of another project (tools/tally/analysis/warmup.neon) loads and compiles the code every
 * analysis goes through, in a container of its own, so no memo of the corpus is warm. The caches the extension
 * persists are removed before the counted analysis; the compiled container is kept.
 */
final class AnalysisBench
{

	/** @var (Closure(): int)|null */
	private ?Closure $analyse = null;

	private ScratchDirectory $scratch;

	public function __construct(ScratchDirectory $scratch)
	{
		$this->scratch = $scratch;
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function corpora(): iterable
	{
		yield 'L' => ['L'];
		yield 'F1' => ['F1'];
		yield 'F2' => ['F2'];
		yield 'F2-forms-off' => ['F2-forms-off'];
		yield 'LF' => ['LF'];
	}

	#[Before]
	public function boot(string $config): void
	{
		// like bin/phpstan
		error_reporting(E_ALL & ~E_DEPRECATED);
		gc_disable();

		(self::analysis(BenchProject::boot($this->scratch, 'warmup')))();
		$this->analyse = self::analysis(BenchProject::boot($this->scratch, $config));
	}

	#[DataProvider('corpora')]
	#[ExpectedFor(dataSet: 'L', instructions: '28.42B', cycles: '35.55B', memory: '146.3MiB')]
	#[ExpectedFor(dataSet: 'LF', instructions: '11.73B', cycles: '14.34B', memory: '93.64MiB')]
	#[ExpectedFor(dataSet: 'F1', instructions: '41.94B', cycles: '53.45B', memory: '205.8MiB')]
	#[ExpectedFor(dataSet: 'F2', instructions: '30.30B', cycles: '38.44B', memory: '133.6MiB')]
	#[ExpectedFor(dataSet: 'F2-forms-off', instructions: '23.67B', cycles: '29.57B', memory: '97.83MiB')]
	public function benchAnalyse(string $config): int
	{
		if ($this->analyse === null) {
			throw new LogicException('boot() did not run.');
		}

		return ($this->analyse)();
	}

	/**
	 * @return Closure(): int the number of errors
	 */
	private static function analysis(BenchProject $project): Closure
	{
		$container = $project->getContainer();
		$analyser = $container->getByType(Analyser::class);
		$finalizer = $container->getByType(AnalyserResultFinalizer::class);
		$ignoredErrors = $container->getByType(IgnoredErrorHelper::class);
		$files = $project->getFiles();

		return static function () use ($project, $analyser, $finalizer, $ignoredErrors, $files): int {
			$ignored = $ignoredErrors->initialize();
			$project->runPreAnalysis();
			$result = $finalizer->finalize(
				$analyser->analyse($files, null, null, true, $files),
				false,
				true,
			)->getAnalyserResult();

			return count($ignored->process($result->getErrors(), false, $files, false)->getNotIgnoredErrors());
		};
	}

}
