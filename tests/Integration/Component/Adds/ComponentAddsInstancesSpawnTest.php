<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;
use function ucfirst;

// Outside adds by instance (rulings R1–R3 of 2026-11-26), in a project: a read of a child of a child created by a
// factory is judged by what may be added to that child; an add the analysis sees made to another instance of the class
// (another presenter's factory, a helper handed another child) is no reason for it, a method nothing calls adds nothing,
// and a hand-over of the child to code the analysis does not read keeps only that child's reads possible. A read on
// `$this` of the class may run on any of its instances and keeps every add. Both tiers: a run of the reading file alone
// judges the other files from their syntax and stays possible.
final class ComponentAddsInstancesSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-instances');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	foreach (glob(__DIR__ . '/*.php') as $file) {
		if (basename($file) !== 'autoload.php') {
			require_once $file;
		}
	}
});

PHP);
		$this->project->write('src/InstanceBuilderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

// Builds its grid with the child the other presenter's grid lacks.
final class InstanceBuilderPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['grid']['built']->getName();
	}

	protected function createComponentGrid(): InstanceGrid
	{
		$grid = new InstanceGrid();
		$grid['built'] = new InstanceGrid();

		return $grid;
	}

}

PHP);
		$this->project->write('src/InstanceGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

final class InstanceGrid extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this['built']->getName();
	}

}

PHP);
		$this->project->write('src/InstanceHelpers.php', <<<'PHP'
<?php declare(strict_types = 1);

interface InstanceDecorator
{

	public function decorate(InstanceGrid $grid): void;

}

final class InstanceAddingDecorator implements InstanceDecorator
{

	public function decorate(InstanceGrid $grid): void
	{
		$grid['decorated'] = new InstanceGrid();
	}

}

final class InstancePlainDecorator implements InstanceDecorator
{

	public function decorate(InstanceGrid $grid): void
	{
	}

}

final class InstanceHelper
{

	public function fill(InstanceGrid $grid): void
	{
		$grid['helped'] = new InstanceGrid();
	}

}

// Nothing calls it.
final class InstanceIsolated
{

	public function decorate(InstanceGrid $grid): void
	{
		$grid['isolated'] = new InstanceGrid();
	}

}

PHP);
		$this->project->write('src/InstanceReaderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

interface InstanceGridFactory
{

	public function create(): InstanceGrid;

}

final class InstanceReaderPresenter extends Nette\Application\UI\Presenter
{

	/** @inject */
	public InstanceGridFactory $gridFactory;

	/** @inject */
	public InstanceHelper $helper;

	/** @inject */
	public InstanceDecorator $decorator;

	/** @var callable(InstanceGrid): void */
	public $callback;

	public function actionDefault(): void
	{
		$this['made']['built']->getName();
		$this['made']['isolated']->getName();
		$this['made']['later']->getName();
		$this['made']['filled']->getName();
		$this['handed']['called']->getName();
		$this['plain']['later']->getName();
		$this['plain']['filled']->getName();
		$this['plain']['called']->getName();
		$this['helped']['helped']->getName();
		$this['plain']['helped']->getName();
		$this['helped']['decorated']->getName();
		$this['plain']['decorated']->getName();
		$this['helped']['registered']->getName();
		$this['plain']['registered']->getName();
	}

	public function handleLater(): void
	{
		$this['made']['later'] = new InstanceGrid();
		$this->fill($this['made']);
		($this->callback)($this['handed']);
	}

	private function fill(InstanceGrid $grid): void
	{
		$grid['filled'] = new InstanceGrid();
	}

	protected function createComponentMade(): InstanceGrid
	{
		return $this->gridFactory->create();
	}

	protected function createComponentHanded(): InstanceGrid
	{
		return $this->gridFactory->create();
	}

	protected function createComponentPlain(): InstanceGrid
	{
		return new InstanceGrid();
	}

	protected function createComponentHelped(): InstanceGrid
	{
		$grid = new InstanceGrid();
		$this->helper->fill($grid);
		$this->decorator->decorate($grid);
		$grid->onAnchor[] = static function () use ($grid): void {
			$grid['registered'] = new InstanceGrid();
		};

		return $grid;
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEachChildIsJudgedByWhatMayReachIt(): void
	{
		$certain = static fn (int $line, string $name): string => "InstanceReaderPresenter.php:$line Component"
				. " '$name' does not exist on InstanceGrid. | No path holds it here, and InstanceGrid declares no createComponent"
				. ucfirst($name) . '().';
		$possibly = static fn (int $line, string $name, string $reasons): string => "InstanceReaderPresenter.php:$line"
				. " Component '$name' may not exist on InstanceGrid. | The container may hold children the analysis does not"
				. " name: $reasons. Check isset(\$container['$name']) before reading it.";
		$escaped = 'the container is handed to code the trace does not read';
		$unread = 'InstanceReaderPresenter::handleLater() hands it to a call the analysis cannot resolve, which the'
			. ' analysis does not read';
		self::assertSame(
			[
				'InstanceGrid.php:8 Component \'built\' may not exist on InstanceGrid. | The container may hold children'
					. ' the analysis does not name: InstanceBuilderPresenter::createComponentGrid() adds it; ' . $unread
					. ". Check isset(\$container['built']) before reading it.",
				$certain(27, 'built'),
				$certain(28, 'isolated'),
				$possibly(29, 'later', 'InstanceReaderPresenter::handleLater() adds it'),
				$possibly(30, 'filled', 'InstanceReaderPresenter::fill() adds it'),
				$possibly(31, 'called', $unread),
				$certain(32, 'later'),
				$certain(33, 'filled'),
				$certain(34, 'called'),
				$certain(36, 'helped'),
				$possibly(37, 'decorated', $escaped),
				$certain(38, 'decorated'),
				$possibly(39, 'registered', $escaped),
				$certain(40, 'registered'),
			],
			$this->findings([]),
		);

		foreach ($this->findings([$this->project->path('src/InstanceReaderPresenter.php')]) as $finding) {
			self::assertStringContainsString(' may not exist ', $finding, 'a run of the reading file alone');
		}
	}

		/**
		 * @param list<string> $only
		 * @return list<string>
		 */
	private function findings(array $only): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => ['trace' => ['packageType' => 'project']],
			],
			['src'],
			[],
			$only,
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'] . ' | '
					. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			}
		}

		return $findings;
	}

}
