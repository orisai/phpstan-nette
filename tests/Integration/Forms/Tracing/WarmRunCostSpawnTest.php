<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_fill_keys;
use function array_keys;
use function dirname;
use function explode;
use function preg_match;
use function print_r;
use function str_replace;

// A warm run computes nothing and a cold run with the stores kept computes no stored answer (design rulings, "Caching"),
// also for a project whose answers are computed with questions cut: two controls reading each other's form (a cycle),
// rendering templates typed by it, with a handler handing the form to a helper; a builder whose onSuccess closure reads
// the form's values (the re-entry guard of the closure's form) and fires an event of the control another closure is
// appended to; a template rendering that form. Each run is counted in its main process: on a warm run every value comes
// from a store, and two warm runs in a row re-analyse no file.
final class WarmRunCostSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/computation-count.neon';

	// What every run computes from the stored answers: the form a `{form}` of each template pairs (LatteFormsRule, a
	// CollectedDataNode rule, runs on every run).
	private const EVERY_RUN = ['memo pairing' => 2];

	/**
	 * @dataProvider provideWorkers
	 */
	public function testAWarmRunComputesNothingAndAColdRunNoStoredAnswer(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'forms-warm-cost',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'fileExtensions' => ['php', 'latte'],
					'checkUninitializedProperties' => true,
				],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('a/FirstControl.php', self::peer('First', 'Second'));
			$scenario->write('a/First.latte', "{\$count}\n");
			$scenario->write('a/SecondControl.php', self::peer('Second', 'First'));
			$scenario->write('a/Second.latte', "{\$count}\n");
			$scenario->write('a/PickControl.php', self::pick());
			$scenario->write(
				'a/pick.latte',
				"{form pickForm}\n\t<input n:name=\"name\">\n\t<input n:name=\"page\">\n{/form}\n",
			);
			$scenario->write('a/AssignControl.php', self::assign());
			$scenario->write('a/assign.latte', "{form form}\n\t<input n:name=\"project\">\n{/form}\n");
			$scenario->write('a/HostPresenter.php', self::host());
			$scenario->write('a/templates/Host/default.latte', "{control assign}\n");

			$runs = [
				'first' => $scenario->pristine(),
				'warm' => $scenario->run(),
				'again' => $scenario->run(),
				'cold' => $scenario->cold(),
			];
			$report = [];
			$findings = [];
			foreach ($runs as $label => $run) {
				[$report[$label], $findings[$label]] = self::counts($run);
				$report[$label]['re-analysed'] = $run->getReanalysedFiles();
			}

			$dump = print_r($report, true);
			self::assertGreaterThan(0, $report['first']['forms answer'] ?? 0, $dump);
			self::assertSame(1, $report['first']['template properties'] ?? 0, $dump);
			self::assertSame(self::EVERY_RUN + ['re-analysed' => 0], $report['warm'], $dump);
			self::assertSame(self::EVERY_RUN + ['re-analysed' => 0], $report['again'], $dump);
			self::assertSame(self::EVERY_RUN + ['re-analysed' => null], $report['cold'], $dump);
			self::assertSame(array_fill_keys(array_keys($runs), $findings['first']), $findings);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked workers' => [false];
		yield 'spawned workers' => [true];
	}

	/**
	 * @return array{array<string, int|null>, list<string>}
	 */
	private static function counts(AnalysisRun $run): array
	{
		$counts = [];
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match(
				'~' . ComputationCountRule::PREFIX . '\|(?<kind>[^|]+)\|(?<count>\d+)~',
				$line,
				$match,
			) === 1) {
				$counts[$match['kind']] = (int) $match['count'];
			} else {
				$findings[] = $line;
			}
		}

		return [$counts, $findings];
	}

	private static function peer(string $own, string $other): string
	{
		return str_replace(['Own', 'Other'], [$own, $other], <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class OwnControl extends Control
{

	protected function createComponentPeer(): OtherControl
	{
		return new OtherControl();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('count')->setRequired();
		$form->addText('copy')->setDefaultValue($this['peer']['form']['count']->getValue());
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	public function render(): void
	{
		$this->template->count = $this['peer']['form']['count']->getValue();
		$this->template->render(__DIR__ . '/Own.latte');
	}

	public function saved(Form $form): void
	{
		$this->store($form);
	}

	private function store(Form $form): void
	{
		$values = $form->getValues();
		$values->count;
	}

}

PHP);
	}

	private static function pick(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class PickControl extends Control
{

	/** @var int */
	private $page = 1;

	public function handleLoad(int $p): void
	{
		$this->page = $p;
		$this['pickForm']->setDefaults(['page' => $p]);
	}

	protected function createComponentPickForm(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		$form->addHidden('page', $this->page);
		$form->onSuccess[] = function (Form $form): void {
			$values = $form->getValues();
			$this->page = (int) $values->page;
		};

		return $form;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/pick.latte');
	}

}

PHP;
	}

	private static function assign(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class AssignControl extends Control
{

	/** @var array<callable(Form): void> */
	public array $onAfterSuccess = [];

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addHidden('id');
		$form->addSelect('project', 'Project', [1 => 'One'])->setRequired();
		$form->addSubmit('send');
		$form->onSuccess[] = function (Form $form): void {
			$values = $form->getValues();
			$values->project;
			$this->onAfterSuccess($form);
		};

		return $form;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/assign.latte');
	}

}

PHP;
	}

	private static function host(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class HostPresenter extends Presenter
{

	public ?string $picked = null;

	protected function createComponentAssign(): AssignControl
	{
		$control = new AssignControl();
		$control->onAfterSuccess[] = function (Form $form): void {
			$this->picked = (string) $form->getValues()->id;
		};
		$control->onAfterSuccess[] = [$this, 'assigned'];

		return $control;
	}

	public function assigned(Form $form): void
	{
		$this->remember($form);
	}

	private function remember(Form $form): void
	{
		$this->picked = (string) $form->getValues()->project;
	}

}

PHP;
	}

}
