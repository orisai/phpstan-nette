<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Index;

use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\ComputationCountRule;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ComputationLogRule;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_unique;
use function count;
use function dirname;
use function explode;
use function max;
use function preg_match;
use function print_r;
use function range;

// The registration index of Forms is built by the main process once the pre-analysis pass read every file: the fold
// runs there once, a forked worker inherits the index, a spawned one reads the fold the main process kept (hashing the
// universe for its key), and a warm run reads it too.
final class RegistrationIndexSpawnTest extends BaseTestCase
{

	private const CONTROLS = 10;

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
	public function testTheIndexIsFoldedOncePerRun(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'registration-index',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/registration-index.neon',
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'fileExtensions' => ['php', 'latte'],
					'parallel.jobSize' => 1,
					'parallel.maximumNumberOfProcesses' => 3,
					'parallel.minimumNumberOfJobsPerProcess' => 1,
				],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			foreach (range(1, self::CONTROLS) as $i) {
				$scenario->write('a/Pick' . $i . 'Control.php', self::control($i));
				$scenario->write('a/pick' . $i . '.latte', "{form pickForm}\n\t<input n:name=\"name\">\n{/form}\n");
			}

			$first = $scenario->pristine();
			$workers = ComputationLogRule::read($scenario->getTmpDir() . '/computations.log');
			$dump = $first->getErrorText() . print_r($workers, true);
			self::assertSame(1, self::mainCount($first, 'registration fold'), $dump);
			self::assertGreaterThan(1, count($workers), $dump);
			$filesPerWorker = [];
			foreach ($workers as $lines) {
				$filesPerWorker[] = count($lines);
				$folds = [];
				foreach ($lines as $computations) {
					$folds[] = $computations['registration fold'] ?? 0;
				}

				// A forked worker inherits the main process's count, a spawned one starts at none, and no worker computes: PHPStan
				// spawns where it cannot fork (PHP 7.4 without the turbo extension).
				self::assertContains(array_unique($folds), $spawned ? [[0]] : [[0], [1]], $dump);
			}

			self::assertGreaterThan(1, max($filesPerWorker), $dump);

			$warm = $scenario->run();
			self::assertSame(0, self::mainCount($warm, 'registration fold'), $warm->getErrorText());
		} finally {
			$scenario->cleanup();
		}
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

	private static function control(int $i): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class Pick{$i}Control extends Control
{

	protected function createComponentPickForm(): Form
	{
		\$form = new Form();
		\$form->addText('name')->setRequired();
		\$form->onSuccess[] = [\$this, 'saved'];

		return \$form;
	}

	public function saved(Form \$form): void
	{
		\$form->getValues();
	}

	public function render(): void
	{
		\$this->template->render(__DIR__ . '/pick{$i}.latte');
	}

}

PHP;
	}

}
