<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use OriPhpstan\Nette\Latte\Bridge\Discovery\PreAnalysisFactsJob;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_count_values;
use function array_map;
use function dirname;
use function explode;
use function is_file;
use function print_r;
use function range;
use function sort;
use function strpos;

// The pre-analysis build computes the facts of its units ahead in workers: forked where the process can fork, spawned
// (SpawnedRunner) where it cannot, whether the configuration or the command line names the analysed paths. Each unit is
// computed once, in a worker, and the main process reads what they stored; a warm run and a project too small to be
// worth a worker compute nothing ahead.
final class PreAnalysisSpawnTest extends BaseTestCase
{

	private const PLAIN_CLASSES = 40;

	private const RENDERERS = 4;

	/**
	 * @return iterable<string, array{bool, bool}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked where PHPStan forks' => [false, false];
		yield 'spawned' => [true, false];
		yield 'forked, the paths on the command line' => [false, true];
		yield 'spawned, the paths on the command line' => [true, true];
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testEachUnitIsComputedOnceInAWorker(bool $spawned, bool $commandLinePaths): void
	{
		$scenario = self::scenario('pre-analysis-workers', 1);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		if ($commandLinePaths) {
			$scenario->pathsOnTheCommandLine();
		}

		try {
			self::writeProject($scenario);
			$jobLog = $scenario->getScratchDir() . '/jobs.log';
			$mainLog = $scenario->getScratchDir() . '/main.log';
			$first = $scenario->pristine();
			$jobs = LoggedPreAnalysisFactsJob::read($jobLog);
			$dump = $first->getErrorText() . print_r($jobs, true);

			$byKind = [];
			foreach ($jobs as [$origin, $job]) {
				[$kind, $unit] = explode("\0", $job, 2);
				$byKind[$kind][] = $unit;
				self::assertSame(
					$spawned ? LoggedPreAnalysisFactsJob::SPAWNED : LoggedPreAnalysisFactsJob::FORKED,
					$origin,
					$dump,
				);
			}

			$classes = self::PLAIN_CLASSES + self::RENDERERS;
			self::assertCount($classes, $byKind[PreAnalysisFactsJob::NON_RENDERING] ?? [], $dump);
			self::assertCount($classes, array_count_values($byKind[PreAnalysisFactsJob::NON_RENDERING]), $dump);
			if ($spawned) {
				self::assertCount(self::RENDERERS, $byKind[PreAnalysisFactsJob::WALK] ?? [], $dump);
				self::assertCount(self::RENDERERS, array_count_values($byKind[PreAnalysisFactsJob::WALK]), $dump);
				self::assertSame(0, self::mainComputations($mainLog)['render facts'] ?? 0, $dump);
			} else {
				// Too few to fork for, the walks run in the main process, which computes nothing else.
				self::assertArrayNotHasKey(PreAnalysisFactsJob::WALK, $byKind, $dump);
				self::assertSame(self::RENDERERS, self::mainComputations($mainLog)['render facts'] ?? 0, $dump);
			}

			self::assertSame(self::expectedFindings(), self::findings($first), $dump);

			FileSystem::delete($jobLog);
			$warm = $scenario->run();
			self::assertSame([], LoggedPreAnalysisFactsJob::read($jobLog), $warm->getErrorText());
			self::assertSame(self::expectedFindings(), self::findings($warm));
		} finally {
			$scenario->cleanup();
		}
	}

	public function testAProjectTooSmallForAWorkerSpawnsNone(): void
	{
		$scenario = self::scenario('pre-analysis-small', null)->spawnWorkers();
		try {
			self::writeProject($scenario);
			$first = $scenario->pristine();
			$jobs = LoggedPreAnalysisFactsJob::read($scenario->getScratchDir() . '/jobs.log');

			self::assertSame([], $jobs, $first->getErrorText() . print_r($jobs, true));
			self::assertSame(
				self::PLAIN_CLASSES + 2 * self::RENDERERS,
				self::mainComputations($scenario->getScratchDir() . '/main.log')['render facts'] ?? 0,
				$first->getErrorText(),
			);
			self::assertSame(self::expectedFindings(), self::findings($first));
		} finally {
			$scenario->cleanup();
		}
	}

	private static function writeProject(InvalidationScenario $scenario): void
	{
		foreach (range(1, self::PLAIN_CLASSES) as $i) {
			$scenario->write("Plain$i.php", "<?php declare(strict_types = 1);\n\nfinal class Plain$i\n{\n\n}\n");
		}

		foreach (range(1, self::RENDERERS) as $i) {
			$scenario->write(
				"Renderer$i.php",
				<<<PHP
<?php declare(strict_types = 1);

final class Renderer$i extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/renderer$i.latte');
	}

}

PHP,
			);
			$scenario->write("renderer$i.latte", "<p>{=$i + 'x'}</p>\n");
		}
	}

	/**
	 * @return list<string>
	 */
	private static function expectedFindings(): array
	{
		return array_map(
			static fn (int $i): string => "renderer$i.latte:1 :: binaryOp.invalid :: Binary operation \"+\" between $i and 'x' results in an error.",
			range(1, self::RENDERERS),
		);
	}

	/**
	 * @return array<string, int> what the main process computed before any file was analysed
	 */
	private static function mainComputations(string $log): array
	{
		self::assertTrue(is_file($log));
		$computations = Json::decode(explode("\n", FileSystem::read($log))[0], Json::FORCE_ARRAY);
		self::assertIsArray($computations);

		/** @var array<string, int> $computations */
		return $computations;
	}

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if ($line !== '' && strpos($line, ' :: ') !== false) {
				$findings[] = $line;
			}
		}

		sort($findings);

		return $findings;
	}

	private static function scenario(string $name, ?int $unitsPerSpawnedWorker): InvalidationScenario
	{
		$root = dirname(__DIR__, 4);

		return InvalidationScenario::create(
			$root,
			$name,
			static function (array $paths, string $tmpDir) use ($root, $unitsPerSpawnedWorker): string {
				FileSystem::createDir($tmpDir);
				$scratch = dirname($tmpDir);
				$builder = ['job' => '@testLoggedPreAnalysisFactsJob'];
				if ($unitsPerSpawnedWorker !== null) {
					$builder['nonRenderingUnitsPerSpawnedWorker'] = $unitsPerSpawnedWorker;
					$builder['walkedUnitsPerSpawnedWorker'] = $unitsPerSpawnedWorker;
				}

				$configPath = $tmpDir . '/wrapper.neon';
				FileSystem::write($configPath, Neon::encode(
					[
						'includes' => [$root . '/tests/extension.neon'],
						'parameters' => [
							'tmpDir' => $tmpDir,
							'paths!' => $paths,
							'level' => 8,
							'customRulesetUsed' => true,
							'fileExtensions' => ['php', 'latte'],
							'bootstrapFiles' => [$root . '/tests/autoload.php'],
							'orisai' => ['nette' => ['latte' => [
								'enabled' => true,
								'discovery' => ['storePath' => $tmpDir . '/discovery'],
							]]],
							'parallel' => [
								'jobSize' => 4,
								'maximumNumberOfProcesses' => 3,
								'minimumNumberOfJobsPerProcess' => 1,
							],
						],
						'services' => [
							'latteDiscoveryPreAnalysisIndexBuilder' => ['arguments' => $builder],
							'testLoggedPreAnalysisFactsJob' => [
								'class' => LoggedPreAnalysisFactsJob::class,
								'arguments' => [
									'job' => '@latteDiscoveryPreAnalysisFactsJob',
									'log' => $scratch . '/jobs.log',
								],
								'autowired' => false,
							],
							'testMainProcessComputations' => [
								'class' => MainProcessComputationsMeta::class,
								'arguments' => [
									'questions' => '@orisai.trace.openQuestions',
									'log' => $scratch . '/main.log',
								],
								'tags' => ['phpstan.resultCacheMetaExtension'],
							],
						],
					],
					true,
				));

				return $configPath;
			},
		);
	}

}
