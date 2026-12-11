<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\ComputationCountRule;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ComputationLogRule;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_slice;
use function array_unique;
use function count;
use function dirname;
use function explode;
use function max;
use function preg_match;
use function print_r;
use function range;
use function str_replace;
use function strpos;

// The compiled container is read for the dead-code usages and for the inject sites once per run, by the main process
// before any worker starts: a forked worker inherits what it read, a spawned one reads it from the cache, and a later
// run reads it there too.
final class DicPreAnalysisSpawnTest extends BaseTestCase
{

	private const SERVICES = 12;

	private const KINDS = ['dic usages', 'inject sites'];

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
	public function testTheContainerIsReadOncePerRun(bool $spawned): void
	{
		$scenario = $this->newScenario();
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$this->seed($scenario);
			$log = $scenario->getTmpDir() . '/computations.log';

			$first = $scenario->pristine();
			$workers = ComputationLogRule::read($log);
			$dump = $first->getErrorText() . print_r($workers, true);
			self::assertGreaterThan(1, count($workers), $dump);
			foreach (self::KINDS as $kind) {
				self::assertSame(1, self::mainCount($first, $kind), $dump);
				$filesPerWorker = [];
				foreach ($workers as $lines) {
					$filesPerWorker[] = count($lines);
					$counts = [];
					foreach ($lines as $computations) {
						$counts[] = $computations[$kind] ?? 0;
					}

					// A forked worker inherits the main process's count, a spawned one starts at none, and no worker computes: PHPStan
					// spawns where it cannot fork (PHP 7.4 without the turbo extension).
					self::assertContains(array_unique($counts), $spawned ? [[0]] : [[0], [1]], $kind . $dump);
				}

				self::assertGreaterThan(1, max($filesPerWorker), $dump);
			}

			FileSystem::delete($log);
			$warm = $scenario->run();
			$cold = $scenario->cold();
			foreach (self::KINDS as $kind) {
				self::assertSame(0, self::mainCount($warm, $kind), $warm->getErrorText());
				self::assertSame(0, self::mainCount($cold, $kind), $cold->getErrorText());
				foreach (ComputationLogRule::read($log) as $lines) {
					foreach ($lines as $computations) {
						self::assertArrayNotHasKey($kind, $computations);
					}
				}
			}

			$findings = self::findings($first);
			self::assertSame([
				'Service1.php:14 :: shipmonk.deadMethod :: Unused Service1::unused',
				'Service1.php:7 :: shipmonk.deadProperty.neverWritten :: Property Service1::$peer is never written',
			], array_slice($findings, 0, 2), $dump);
			self::assertCount(2 * self::SERVICES, $findings, $dump);
			self::assertSame($findings, self::findings($warm));
			self::assertSame($findings, self::findings($cold));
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

		return $findings;
	}

	private static function mainCount(AnalysisRun $run, string $kind): int
	{
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match('~' . ComputationCountRule::PREFIX . '\|' . $kind . '\|(\d+)~', $line, $match) === 1) {
				return (int) $match[1];
			}
		}

		return 0;
	}

	private function newScenario(): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 3),
			'dic-pre-analysis',
			static function (array $paths, string $tmpDir): string {
				$scratchDir = dirname($tmpDir);
				FileSystem::createDir($tmpDir);
				$sourceDir = $paths[0];
				FileSystem::write($scratchDir . '/dic/autoload.php', <<<PHP
<?php declare(strict_types = 1);

spl_autoload_register(static function (string \$class): void {
	\$file = '$sourceDir/' . \$class . '.php';
	if (is_file(\$file)) {
		require \$file;
	}
});

PHP);
				$configPath = $tmpDir . '/wrapper.neon';
				FileSystem::write($configPath, Neon::encode(
					[
						'includes' => [
							dirname(__DIR__, 3) . '/tests/extension.neon',
							dirname(__DIR__, 3) . '/config/dic-dead-code.neon',
						],
						'parameters' => [
							'tmpDir' => $tmpDir,
							'paths!' => $paths,
							'level' => 8,
							'customRulesetUsed' => true,
							'bootstrapFiles' => [$scratchDir . '/dic/autoload.php'],
							'orisai' => ['nette' => ['dic' => ['containerLoader' => $scratchDir . '/dic/loader.php']]],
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

	private function seed(InvalidationScenario $scenario): void
	{
		$services = '';
		foreach (range(1, self::SERVICES) as $i) {
			$scenario->write('Service' . $i . '.php', <<<PHP
<?php declare(strict_types = 1);

final class Service$i
{

	/** @inject */
	public Service$i \$peer;

	public function setUp(): void
	{
		echo get_class(\$this->peer);
	}

	public function unused(): void
	{
	}

}

PHP);
			$services .= "\ts$i:\n\t\tfactory: Service$i\n\t\tinject: true\n\t\tsetup:\n\t\t\t- setUp\n";
		}

		$projectRoot = dirname($scenario->getScratchDir(), 3);
		$loader = <<<'PHP'
<?php declare(strict_types = 1);

require_once '{{ROOT}}/tests/autoload.php';

$dir = __DIR__;
$src = dirname(__DIR__) . '/src';
$autoloader = static function (string $class) use ($src): void {
	$file = $src . '/' . $class . '.php';
	if (is_file($file)) {
		require $file;
	}
};
spl_autoload_register($autoloader);
$loader = new Nette\DI\ContainerLoader($dir . '/cache', true);
$className = $loader->load(
	static function (Nette\DI\Compiler $compiler) use ($dir): void {
		$compiler->addExtension('inject', new Nette\DI\Extensions\InjectExtension());
		$compiler->loadConfig($dir . '/config.neon');
	},
	'dic-pre-analysis',
);
spl_autoload_unregister($autoloader);

return ['default' => new $className([])];

PHP;
		FileSystem::write(
			$scenario->getScratchDir() . '/dic/loader.php',
			str_replace('{{ROOT}}', $projectRoot, $loader),
		);
		FileSystem::write($scenario->getScratchDir() . '/dic/config.neon', "services:\n" . $services);
	}

}
