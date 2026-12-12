<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\ComputationCountRule;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ComputationLogRule;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function count;
use function dirname;
use function explode;
use function max;
use function print_r;
use function range;
use function sort;
use function strpos;

// A template's dependency edges name its neighbours (includers, include targets, layouts) by classes the reflection
// answers from the neighbour's file without compiling it, so a process compiles only the templates it analyses.
final class TemplateCompiledOncePerProcessSpawnTest extends BaseTestCase
{

	private const PAGES = 6;

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked where PHPStan forks' => [false];
		yield 'spawned' => [true];
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testAProcessCompilesOnlyTheTemplatesItAnalyses(bool $spawned): void
	{
		$scenario = self::scenario();
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			foreach (range(1, self::PAGES) as $i) {
				$scenario->write("page$i.latte", "{include 'part$i.latte', id: $i}\n");
				$scenario->write("part$i.latte", "{varType int \$id}\n<p>{\$id + 'x'}</p>\n");
			}

			$log = $scenario->getTmpDir() . '/computations.log';
			$first = $scenario->pristine();
			$workers = ComputationLogRule::read($log);
			$dump = $first->getErrorText() . print_r($workers, true);
			self::assertGreaterThan(1, count($workers), $dump);
			$filesPerWorker = [];
			foreach ($workers as $lines) {
				$filesPerWorker[] = count($lines);
				$inherited = $lines[0]['template parse'] ?? 0;
				foreach ($lines as $analysedBefore => $computations) {
					self::assertLessThanOrEqual(
						$inherited + $analysedBefore,
						$computations['template parse'] ?? 0,
						$dump,
					);
				}
			}

			self::assertGreaterThan(1, max($filesPerWorker), $dump);
			$findings = self::findings($first);
			self::assertCount(self::PAGES, $findings, $dump);
			self::assertSame(
				'part1.latte:2 :: binaryOp.invalid :: Binary operation "+" between int and \'x\' results in an error.',
				$findings[0],
				$dump,
			);

			$scenario->write('part1.latte', "{varType int \$id}\n<p>{\$id + 1}</p>\n");
			$edited = $scenario->run();
			self::assertCount(self::PAGES - 1, self::findings($edited), $edited->getErrorText());
			self::assertSame(self::findings($edited), self::findings($scenario->cold()));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if ($line !== '' && strpos($line, ComputationCountRule::PREFIX . '|') === false) {
				$findings[] = $line;
			}
		}

		sort($findings);

		return $findings;
	}

	private static function scenario(): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			'template-compiled-once',
			static function (array $paths, string $tmpDir): string {
				FileSystem::createDir($tmpDir);
				$configPath = $tmpDir . '/wrapper.neon';
				FileSystem::write($configPath, Neon::encode(
					[
						'includes' => [dirname(__DIR__, 4) . '/tests/extension.neon'],
						'parameters' => [
							'tmpDir' => $tmpDir,
							'paths!' => $paths,
							'level' => 8,
							'customRulesetUsed' => true,
							'fileExtensions' => ['php', 'latte'],
							'bootstrapFiles' => [dirname(__DIR__, 4) . '/tests/autoload.php'],
							'orisai' => ['nette' => ['latte' => [
								'enabled' => true,
								'discovery' => ['storePath' => $tmpDir . '/discovery'],
							]]],
							'parallel' => [
								'jobSize' => 1,
								'maximumNumberOfProcesses' => 3,
								'minimumNumberOfJobsPerProcess' => 1,
							],
						],
						'services' => [
							[
								'class' => ComputationCountRule::class,
								'arguments' => ['questions' => '@orisai.trace.openQuestions'],
								'tags' => ['phpstan.rules.rule'],
							],
							[
								'class' => ComputationLogRule::class,
								'arguments' => [
									'questions' => '@orisai.trace.openQuestions',
									'log' => $tmpDir . '/computations.log',
								],
								'tags' => ['phpstan.rules.rule'],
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
