<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;

// What may add a child to an object of a class, in a project: an add or a hand-over counts only where the receiver or
// the handed value may be of the class by its type, typed to the end of a call chain and through several assignments
// (Chained, Assigned, a static property and a list of numbers included); a nette/* method adds nothing (Flashed); a constructor's parameter is what its calls pass (Passed,
// not Unpassed); a value of a declared type that may be the class (Handed) counts, an untyped one of a class that is no
// component handed to unread code does not (ReasonUser::untyped(), ruling of 2026-11-24); a child read is no presenter
// (ReasonUser::child(), ruling of 2026-11-25).
final class ComponentAddsReasonsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-reasons');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testOnlyCodeThatMayReachTheClassIsAReason(): void
	{
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		foreach (['Chained', 'Assigned', 'Child', 'Flashed', 'Handed', 'Passed', 'Unpassed', 'Untyped'] as $name) {
			$this->project->write('src/' . $name . 'Presenter.php', <<<PHP
<?php declare(strict_types = 1);

final class {$name}Presenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['outside']->getName();
	}

}

PHP);
		}

		$this->project->write('src/ReasonGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ReasonGrid extends Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorGrid
{

	public function __construct(?Nette\ComponentModel\IContainer $parent = null, ?string $name = null)
	{
		parent::__construct($parent, $name);
	}

}

PHP);
		$this->project->write('src/ReasonUser.php', <<<'PHP'
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;

final class ReasonUser
{

	/** @var array<string, int> */
	private static array $cache = [];

	public function chained(ChainedPresenter $presenter): void
	{
		$grid = new ReasonGrid();
		$grid->setRemember(false)->setRemember(true)->setRemember(false)->setRemember(true)->onRender[] = static function (): void {
		};
		$grid->addAction('a')->setIcon('i')->setTitle('t')->setIcon('j')->onClick[] = static function (): void {
		};
		$presenter->getName();
	}

	public function assigned(AssignedPresenter $presenter): void
	{
		$sheet = new VendorSheet();
		$rows = $sheet->rows();
		$first = $rows[0];
		$copy = $first;
		$column = 1;
		foreach ($copy as $value) {
			$sheet->setValue($value);
			$sheet->setValue([$column++, 1]);
			self::$cache[$value] = $column;
		}

		$presenter->getName();
	}

	public function flashed(Nette\Application\UI\Control $control, FlashedPresenter $presenter): void
	{
		$control->getPresenter()->flashMessage('Saved.');
		$presenter->flashMessage('Saved.');
	}

	public function child(Nette\Application\UI\Control $control, string $name): void
	{
		(new VendorSheet())->setValue($control->getComponent($name));
		foreach ($control->getComponents() as $child) {
			(new VendorSheet())->setValue($child);
		}
	}

	public function handed(HandedPresenter $presenter): void
	{
		(new VendorSheet())->setValue($presenter);
	}

	public function passed(PassedPresenter $presenter, UnpassedPresenter $other, Nette\Application\UI\Control $control): void
	{
		new ReasonGrid($presenter, 'grid');
		new ReasonGrid(null, 'grid');
		new ReasonGrid();
		new ReasonGrid($control->getParent() instanceof UnpassedPresenter ? null : new Nette\ComponentModel\Container());
		$other->getName();
	}

	/**
	 * @param mixed $value
	 */
	public function untyped($value): void
	{
		(new VendorSheet())->setValue($value);
	}

}

PHP);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => ['nette' => ['packageType' => 'project']],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') !== 0) {
				continue;
			}

			$file = str_replace($this->project->path('src') . '/', '', $message['file']);
			$findings[] = $file . ':' . $message['line'] . ' ' . $message['message'] . ' | '
				. $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		$sheet = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue()';
		$open = 'The container may hold children the analysis does not name: ';
		$check = " Check isset(\$container['outside']) before reading it.";
		$possibly = static fn (string $presenter, string $reasons): string => "{$presenter}Presenter.php:8 Component"
			. " 'outside' may not exist on {$presenter}Presenter. | $open$reasons.$check";
		$certain = static fn (string $presenter): string => "{$presenter}Presenter.php:8 Component 'outside' does not"
			. " exist on {$presenter}Presenter. | No path holds it here, and {$presenter}Presenter declares no"
			. ' createComponentOutside().';
		self::assertSame(
			[
				$certain('Assigned'),
				$certain('Chained'),
				$certain('Child'),
				$certain('Flashed'),
				$possibly('Handed', "ReasonUser::handed() hands it to $sheet, which the analysis does not read"),
				$possibly(
					'Passed',
					'ReasonGrid::__construct() hands it to Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorGrid'
						. '::__construct(), which the analysis does not read',
				),
				$certain('Unpassed'),
				$certain('Untyped'),
			],
			$findings,
		);
	}

}
