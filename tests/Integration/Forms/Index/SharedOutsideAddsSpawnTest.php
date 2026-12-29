<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Index;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\ComputationCountRule;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ComputationLogRule;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_diff_key;
use function array_intersect_key;
use function array_key_exists;
use function array_map;
use function array_values;
use function basename;
use function count;
use function dirname;
use function end;
use function explode;
use function is_array;
use function ksort;
use function max;
use function print_r;
use function range;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use function unserialize;

/**
 * Two actions writing into a form of a component declared by its abstract base add to the form of every subclass: each
 * is traced once per run whoever asks, in one process or in several, also where its trace asks for that form.
 */
final class SharedOutsideAddsSpawnTest extends BaseTestCase
{

	private const CORPUS = __DIR__ . '/../../../Benchmark/Outside';

	private const ACTIONS = 2;

	private const COMPUTED_AFTER = '/computations-after.log';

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

	private const BASE_WITHOUT_FACTORY = <<<'PHP'
<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

abstract class ListControl extends Control
{

	abstract protected function createComponentForm(): Form;

}

PHP;

	private const CONTROL_HANDING = <<<'PHP'
<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Form;
use Nette\Forms\Container;

final class List1Control extends ListControl
{

	public function refill(Form $form): void
	{
		$form['owner']->setItems($form->getValues('array'));
		$this->fillRows($form['rows']);
	}

	protected function fillRows(Container $rows): void
	{
		$rows->addSelect('kind', null, $rows->getValues('array'));
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		$form->addSelect('owner', null, []);
		$form->addSelect('state', null, []);
		$form->addContainer('rows');
		$form->onSuccess[] = [$this, 'refill'];
		$this->refill($form);
		$form['state']->setItems($form->getValues('array'));

		return $form;
	}

}

PHP;

	private const CONSTRUCTOR = <<<'PHP'
	public function __construct()
	{
		$this['form']->addText('made');
		$this['form']['owner']->setItems($this['form']->getValues('array'));
	}


PHP;

	/**
	 * @return array<string, array{array<string, string>, string, int}>
	 */
	public function presenters(): array
	{
		return [
			'writing into the form' => [[], 'open', self::ACTIONS],
			'reading the form it writes into' => [
				['ListPresenter.php' => self::PRESENTER_READING],
				'open',
				self::ACTIONS,
			],
			'the factory handing the form to methods reading it' => [
				[
					'ListPresenter.php' => str_replace('ListControl', 'List1Control', self::PRESENTER_READING),
					'ListControl.php' => self::BASE_WITHOUT_FACTORY,
				]
				+ self::children(),
				'closed',
				// Each traced once more where its trace is the first to meet the cycle of the factory and its handler.
				2 * self::ACTIONS,
			],
			'constructors writing into the form of their own object' => [
				[
					'ListPresenter.php' => str_replace('ListControl', 'List1Control', self::PRESENTER_READING),
					'ListControl.php' => self::BASE_WITHOUT_FACTORY,
				]
				+ array_map(
					static fn (string $code): string => str_replace(
						'	public function refill',
						self::CONSTRUCTOR . '	public function refill',
						$code,
					),
					self::children(),
				),
				'closed',
				2 * (self::ACTIONS + count(self::children())),
			],
		];
	}

	/**
	 * @param array<string, string> $files
	 *
	 * @dataProvider presenters
	 */
	public function testEachActionIsTracedOncePerRun(array $files, string $projectType, int $most): void
	{
		$reports = [];
		$stores = [];
		foreach ([1, 3] as $processes) {
			$scenario = $this->scenario($processes, $projectType);

			try {
				foreach (Finder::findFiles('*.php')->in(self::CORPUS) as $file) {
					$scenario->write(basename((string) $file), FileSystem::read((string) $file));
				}

				foreach ($files as $name => $code) {
					$scenario->write($name, $code);
				}

				// Each reader asks for the form of another subclass, which both actions may write into.
				foreach (range(1, self::READERS) as $i) {
					$scenario->write('Reader' . $i . '.php', self::reader($i));
				}

				$first = $scenario->pristine();
				$workers = ComputationLogRule::read($scenario->getTmpDir() . self::COMPUTED_AFTER);
				$traced = self::traced($workers);
				$dump = $first->getErrorText() . print_r($workers, true);
				if ($processes > 1) {
					self::assertGreaterThan(1, count($workers), $dump);
				}

				self::assertGreaterThan(0, $traced, $dump);
				self::assertLessThanOrEqual($most, $traced, $dump);
				$reports['first run, ' . $processes] = self::findings($dump);
				$stores[$processes] = self::storedShapes($scenario->getTmpDir());
				$reports['cold run, ' . $processes] = self::findings($scenario->cold()->getErrorText());
				if ($processes === 1 && isset($files['ListControl.php'])) {
					self::deleteEverySecondShape($scenario->getTmpDir());
					$reports['cold run over a part of the store'] = self::findings($scenario->cold()->getErrorText());
					$stores['part'] = self::storedShapes($scenario->getTmpDir());
				}
			} finally {
				$scenario->cleanup();
			}
		}

		self::assertGreaterThan(0, max(array_map('count', $reports)));
		// Typed by the abstract base, the child may be of every subclass; typed by a subclass, of that one only.
		$written = $files === [] ? [] : (isset($files['ListControl.php']) ? [1] : range(1, self::READERS));
		foreach ($written as $i) {
			self::assertStringContainsString(
				'copied?: string, edited?: string',
				self::typeAt($reports['first run, 1'], 'Reader' . $i . '.php:13'),
			);
		}

		foreach ($reports as $label => $findings) {
			self::assertSame($reports['first run, 1'], $findings, $label);
			if (isset($files['ListControl.php'])) {
				// The form of the one subclass the actions write into covers every other's, so it is the joined one.
				self::assertSame(
					self::typeAt($findings, 'Reader1.php:13'),
					self::typeAt($findings, 'Reader1.php:18'),
					$label,
				);
			}
		}

		self::assertNotSame([], $stores[1]);
		foreach ($stores as $label => $stored) {
			// Which answers are asked for depends on what is stored already, none of their values does.
			self::assertSame(
				array_intersect_key($stores[1], $stored),
				array_intersect_key($stored, $stores[1]),
				(string) $label,
			);
		}
	}

	public function testATraceInTheLastFileOfAProcessIsCounted(): void
	{
		$code = '';
		foreach (['ListControl', 'List1Control', 'ListPresenter'] as $class) {
			$code .= FileSystem::read(self::CORPUS . '/' . $class . '.php');
		}

		$open = '<?php declare(strict_types = 1);';
		$scenario = $this->scenario(1, 'open');
		try {
			$scenario->write('All.php', $open . str_replace($open, '', $code . self::reader(1)));
			$errors = $scenario->pristine()->getErrorText();
			$before = ComputationLogRule::read($scenario->getTmpDir() . '/computations.log');
			$after = ComputationLogRule::read($scenario->getTmpDir() . self::COMPUTED_AFTER);

			self::assertSame(0, self::traced($before), $errors);
			self::assertSame(self::ACTIONS, self::traced($after), $errors);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @param array<int, list<array<string, int>>> $processes
	 */
	private static function traced(array $processes): int
	{
		$traced = 0;
		foreach ($processes as $lines) {
			$last = end($lines);
			$traced += $last === false ? 0 : $last['forms outside adds'] ?? 0;
		}

		return $traced;
	}

	/**
	 * @param list<string> $findings
	 */
	private static function typeAt(array $findings, string $place): string
	{
		foreach ($findings as $finding) {
			if (strpos($finding, $place . ' :: ') === 0) {
				return substr($finding, strlen($place));
			}
		}

		self::fail('No finding at ' . $place);
	}

	private static function deleteEverySecondShape(string $tmpDir): void
	{
		$files = [];
		foreach (Finder::findFiles('*.ser')->from($tmpDir . '/form-shape-cache') as $file) {
			$files[basename((string) $file)] = (string) $file;
		}

		ksort($files);
		foreach (array_values($files) as $i => $file) {
			if ($i % 2 === 0) {
				FileSystem::delete($file);
			}
		}
	}

	/**
	 * The value of every entry of the form store, its shapes described, without the files it depends on.
	 *
	 * @return array<string, mixed>
	 */
	private static function storedShapes(string $tmpDir): array
	{
		$stored = [];
		foreach (Finder::findFiles('*.ser')->from($tmpDir . '/form-shape-cache') as $file) {
			$entry = unserialize(FileSystem::read((string) $file));
			if (is_array($entry) && array_key_exists('v', $entry)) {
				$stored[basename((string) $file)] = self::shapesOf($entry['v']);
			}
		}

		ksort($stored);

		return $stored;
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function shapesOf($value)
	{
		if ($value instanceof ShapeAnswer) {
			return [self::shapesOf($value->getShape()), self::shapesOf($value->getForms())];
		}

		if ($value instanceof FormShape) {
			return $value->describe(VerbosityLevel::precise(), true);
		}

		return is_array($value)
			? array_map(
				static fn ($item) => self::shapesOf($item),
				array_diff_key($value, ['files' => true, 'recorded' => true, 'dependencies' => true]),
			)
			: $value;
	}

	private function scenario(int $processes, string $projectType): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			'shared-outside-adds',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/registration-index.neon',
				$paths,
				$tmpDir,
				[
					'projectType' => $projectType,
					'orisai.trace.testPaths!' => [],
					'orisai.nette.component.scopes.traceOutside' => true,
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

	/**
	 * @return array<string, string>
	 */
	private static function children(): array
	{
		$children = [];
		foreach (Finder::findFiles('List*Control.php')->in(self::CORPUS) as $file) {
			$class = basename((string) $file, '.php');
			if ($class !== 'ListControl') {
				$children[$class . '.php'] = str_replace('List1Control', $class, self::CONTROL_HANDING);
			}
		}

		return $children;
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
