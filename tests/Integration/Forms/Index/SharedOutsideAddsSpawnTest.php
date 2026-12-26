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
use function implode;
use function max;
use function print_r;
use function range;
use function strpos;

/**
 * Two actions writing into a form of a component declared by its abstract base add to the form of every subclass: each
 * is traced once per run whoever asks, in one process or in several, also where its trace asks for that form.
 */
final class SharedOutsideAddsSpawnTest extends BaseTestCase
{

	private const CORPUS = __DIR__ . '/../../../Benchmark/Outside';

	private const ACTIONS = 2;

	private const READERS = 8;

	private const PRESENTER_READING = <<<'PHP'
<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Presenter;

interface ListFactory
{

	public function create(): ListControl;

}

final class ListPresenter extends Presenter
{

	/** @var ListFactory */
	private $lists;

	public function __construct(ListFactory $lists)
	{
		parent::__construct();
		$this->lists = $lists;
	}

	public function actionEdit(int $id): void
	{
		$items = $this['list']['form']->getValues('array') + ['edited' => $id];
		$this['list']['form']['owner']->setItems($items);
		$this['list']['form']->addText('edited');
	}

	public function actionCopy(int $id): void
	{
		$items = $this['list']['form']->getValues('array') + ['copied' => $id];
		$this['list']['form']['state']->setItems($items);
		$this['list']['form']->addText('copied');
	}

	protected function createComponentList(): ListControl
	{
		return $this->lists->create();
	}

}

PHP;

	/**
	 * @return array<string, array{string|null}>
	 */
	public function presenters(): array
	{
		return [
			'writing into the form' => [null],
			'reading the form it writes into' => [self::PRESENTER_READING],
		];
	}

	/**
	 * @dataProvider presenters
	 */
	public function testEachActionIsTracedOncePerRun(?string $presenter): void
	{
		$reports = [];
		foreach ([1, 3] as $processes) {
			$scenario = $this->scenario($processes);

			try {
				foreach (Finder::findFiles('*.php')->in(self::CORPUS) as $file) {
					$scenario->write(basename((string) $file), FileSystem::read((string) $file));
				}

				if ($presenter !== null) {
					$scenario->write('ListPresenter.php', $presenter);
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
		if ($presenter !== null) {
			self::assertStringContainsString(
				'copied?: string, edited?: string, ...<string, mixed>}',
				implode("\n", $reports['first run, 1']),
			);
		}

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
		dumpType(\$list['form']->getValues('array'));
	}

	public function readAny(ListControl \$list): void
	{
		dumpType(\$list['form']->getValues('array'));
	}

}

PHP;
	}

}
