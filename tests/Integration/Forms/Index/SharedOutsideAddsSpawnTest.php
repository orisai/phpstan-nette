<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Index;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\ComputationCountRule;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ComputationLogRule;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_map;
use function basename;
use function count;
use function dirname;
use function end;
use function explode;
use function max;
use function print_r;
use function range;
use function strpos;

/**
 * Two actions writing into a form of a component declared by its abstract base add to the form of every subclass: each
 * is traced once per run whoever asks, in one process or in several.
 */
final class SharedOutsideAddsSpawnTest extends BaseTestCase
{

	private const CORPUS = __DIR__ . '/../../../Benchmark/Outside';

	private const ACTIONS = 2;

	private const READERS = 8;

	public function testEachActionIsTracedOncePerRun(): void
	{
		$reports = [];
		foreach ([1, 3] as $processes) {
			$scenario = $this->scenario($processes);

			try {
				foreach (Finder::findFiles('*.php')->in(self::CORPUS) as $file) {
					$scenario->write(basename((string) $file), FileSystem::read((string) $file));
				}

				// Each reader asks for the form of another subclass, which both actions may write into.
				foreach (range(1, self::READERS) as $i) {
					$scenario->write('Reader' . $i . '.php', self::reader($i));
				}

				$first = $scenario->pristine();
				$traced = 0;
				$dump = $first->getErrorText();
				$workers = ComputationLogRule::read($scenario->getTmpDir() . '/computations.log');
				foreach ($workers as $lines) {
					$last = end($lines);
					$traced += $last === false ? 0 : $last['forms outside adds'] ?? 0;
				}

				$dump .= print_r($workers, true);
				if ($processes > 1) {
					self::assertGreaterThan(1, count($workers), $dump);
				}

				self::assertGreaterThan(0, $traced, $dump);
				self::assertLessThanOrEqual(self::ACTIONS, $traced, $dump);
				$reports['first run, ' . $processes] = self::findings($dump);
				$reports['cold run, ' . $processes] = self::findings($scenario->cold()->getErrorText());
			} finally {
				$scenario->cleanup();
			}
		}

		self::assertGreaterThan(0, max(array_map('count', $reports)));
		foreach ($reports as $label => $findings) {
			self::assertSame($reports['first run, 1'], $findings, $label);
		}
	}

	private function scenario(int $processes): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			'shared-outside-adds',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/registration-index.neon',
				$paths,
				$tmpDir,
				[
					'parallel.jobSize' => 1,
					'parallel.maximumNumberOfProcesses' => $processes,
					'parallel.minimumNumberOfJobsPerProcess' => 1,
				],
			)->getConfigPath(),
		);
	}

	/**
	 * @return list<string>
	 */
	private static function findings(string $errors): array
	{
		$findings = [];
		foreach (explode("\n", $errors) as $line) {
			if (strpos($line, ' :: ') !== false && strpos($line, ComputationCountRule::PREFIX . '|') === false) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function reader(int $i): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use function PHPStan\dumpType;

final class Reader{$i}
{

	public function read(List{$i}Control \$list): void
	{
		dumpType(\$list['form']['owner']);
	}

}

PHP;
	}

}
