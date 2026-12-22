<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Events;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A handler a presenter appends to an event of a grid runs where the grid fires it; an edit of the handler settles a
 * warm run on what a cold one reports.
 */
final class CrossClassEventHandlersInvalidationTest extends LatteInvalidationMatrixCase
{

	private const DEAD = 'ScratchEventGrid.php:7 :: shipmonk.deadProperty.neverRead :: Property ScratchEventGrid::$onReload is never read';

	private const FACTORY_WIRING_DEAD_WIRE = 'ScratchEventFactoryWiring.php:13 :: shipmonk.deadMethod :: Unused ScratchEventFactoryWiring::wire';

	private const FACTORY_WIRING_DEAD_CONSTRUCTOR = 'ScratchEventFactoryWiring.php:8 :: shipmonk.deadMethod :: '
		. 'Unused ScratchEventFactoryWiring::__construct';

	private const SPECIAL_DEAD = 'ScratchEventSpecialGrid.php:7 :: shipmonk.deadProperty.neverRead :: '
		. 'Property ScratchEventSpecialGrid::$onReload is never read';

	private const SPECIAL_WIRING_DEAD = 'ScratchEventSpecialWiring.php:6 :: shipmonk.deadMethod :: Unused ScratchEventSpecialWiring::wire';

	private const OTHER_DEAD = 'ScratchEventOtherGrid.php:7 :: shipmonk.deadProperty.neverRead :: '
		. 'Property ScratchEventOtherGrid::$onReload is never read';

	private const UNDEFINED = 'grid.latte:1 :: variable.undefined :: Undefined variable: $loaded';

	private const POSSIBLY = 'grid.latte:1 :: variable.undefined :: Variable $loaded might not be defined. | '
		. 'ScratchEventGrid::render() assigns it only in a handler of ScratchEventGrid::handleReload(), '
		. 'which the event may not run.';

	public function testAnEditOfTheAppendingFileReanalysesTheTemplateOfTheFiringClass(): void
	{
		$this->assertScenario(
			'cross-class-event-handler',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventPresenter.php',
						self::presenterSource('other'),
					),
					'expect' => [
						self::DEAD,
						self::UNDEFINED,
					],
					'reanalysed' => ['ScratchEventGrid.php', 'ScratchEventPresenter.php', 'grid.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventWiring.php',
						self::wiringSource(),
					),
					'expect' => [
						self::DEAD,
						'ScratchEventWiring.php:6 :: shipmonk.deadMethod :: Unused ScratchEventWiring::wire',
						self::POSSIBLY,
					],
					'reanalysed' => ['ScratchEventGrid.php', 'ScratchEventWiring.php', 'grid.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'ScratchEventWiring.php',
					),
					'expect' => [
						self::DEAD,
						self::UNDEFINED,
					],
					'reanalysed' => ['ScratchEventGrid.php', 'grid.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchEventGrid.php', self::gridSource());
				$scenario->write('ScratchEventPresenter.php', self::presenterSource());
				$scenario->write('grid.latte', "{\$loaded}\n");
			},
			[
				self::DEAD,
				self::POSSIBLY,
			],
		);
	}

	public function testAnAppendWhoseObjectAnotherFileTypesFollowsThatType(): void
	{
		$this->assertScenario(
			'cross-class-event-handler-type',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventGridFactory.php',
						self::factorySource('ScratchEventGrid'),
					),
					'expect' => [
						self::FACTORY_WIRING_DEAD_WIRE,
						self::FACTORY_WIRING_DEAD_CONSTRUCTOR,
						self::DEAD,
						self::POSSIBLY,
					],
					'reanalysed' => ['ScratchEventFactoryWiring.php', 'ScratchEventGrid.php', 'ScratchEventGridFactory.php', 'grid.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventGridFactory.php',
						self::factorySource('stdClass'),
					),
					'expect' => [
						self::FACTORY_WIRING_DEAD_WIRE,
						self::FACTORY_WIRING_DEAD_CONSTRUCTOR,
						self::DEAD,
						self::UNDEFINED,
					],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchEventGrid.php', self::gridSource());
				$scenario->write('ScratchEventPresenter.php', self::presenterSource('other'));
				$scenario->write('grid.latte', "{\$loaded}\n");
				$scenario->write('ScratchEventGridFactory.php', self::factorySource('stdClass'));
				$scenario->write('ScratchEventFactoryWiring.php', self::factoryWiringSource());
			},
			[
				self::FACTORY_WIRING_DEAD_WIRE,
				self::FACTORY_WIRING_DEAD_CONSTRUCTOR,
				self::DEAD,
				self::UNDEFINED,
			],
		);
	}

	/**
	 * The append's object is of a class declared in a file the grid's facts do not otherwise read: the kept classes of
	 * the append depend on that file.
	 */
	public function testAHierarchyEditOfTheAppendedClassReachesTheFiringClass(): void
	{
		$this->assertScenario(
			'cross-class-event-handler-hierarchy',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventSpecialGrid.php',
						self::specialGridSource('ScratchEventGrid'),
					),
					'expect' => [self::DEAD, self::SPECIAL_DEAD, self::SPECIAL_WIRING_DEAD, self::POSSIBLY],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventSpecialGrid.php',
						self::specialGridSource('Nette\Application\UI\Control'),
					),
					'expect' => [self::DEAD, self::SPECIAL_DEAD, self::SPECIAL_WIRING_DEAD, self::UNDEFINED],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchEventGrid.php', self::gridSource(''));
				$scenario->write('ScratchEventPresenter.php', self::presenterSource('other'));
				$scenario->write('grid.latte', "{\$loaded}\n");
				$scenario->write(
					'ScratchEventSpecialGrid.php',
					self::specialGridSource('Nette\Application\UI\Control'),
				);
				$scenario->write('ScratchEventSpecialWiring.php', self::specialWiringSource());
			},
			[self::DEAD, self::SPECIAL_DEAD, self::SPECIAL_WIRING_DEAD, self::UNDEFINED],
		);
	}

	/**
	 * The append's object is a child of a class a generated factory in another file declares: the kept classes of the
	 * append depend on that file.
	 */
	public function testATreeReadFileEditChangesTheClassOfTheChildAppendedTo(): void
	{
		$written = static fn (InvalidationScenario $scenario): array => [
			self::DEAD,
			self::OTHER_DEAD,
			'grid.latte:1 :: variable.undefined :: Variable $loaded might not be defined. | It is assigned on a template'
				. ' of Nette\ComponentModel\IComponent in ' . $scenario->projectRelative('ScratchEventPresenter.php')
				. ':18, outside the render paths the analysis follows.',
		];
		$this->assertScenario(
			'cross-class-event-handler-tree',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventGridFactory.php',
						self::factorySource('ScratchEventGrid'),
					),
					'expect' => [self::DEAD, self::OTHER_DEAD, self::POSSIBLY],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventGridFactory.php',
						self::factorySource('ScratchEventOtherGrid'),
					),
					'expect' => $written,
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchEventGrid.php', self::gridSource());
				$scenario->write('ScratchEventOtherGrid.php', self::otherGridSource());
				$scenario->write('grid.latte', "{\$loaded}\n");
				$scenario->write('ScratchEventGridFactory.php', self::factorySource('ScratchEventOtherGrid'));
				$scenario->write('ScratchEventPresenter.php', self::childPresenterSource());
			},
			$written,
		);
	}

	private static function specialGridSource(string $parent): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

class ScratchEventSpecialGrid extends $parent
{

	/** @var list<callable(): void> */
	public array \$onReload = [];

}

PHP;
	}

	private static function specialWiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventSpecialWiring
{

	public function wire(ScratchEventSpecialGrid $grid): void
	{
		$grid->onReload[] = function () use ($grid): void {
			$grid->template->loaded = true;
		};
	}

}

PHP;
	}

	private static function otherGridSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventOtherGrid extends Nette\Application\UI\Control
{

	/** @var list<callable(): void> */
	public array $onReload = [];

}

PHP;
	}

	private static function childPresenterSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventPresenter extends Nette\Application\UI\Presenter
{

	private ScratchEventGridFactory $factory;

	public function __construct(ScratchEventGridFactory $factory)
	{
		parent::__construct();
		$this->factory = $factory;
	}

	public function actionDefault(): void
	{
		$grid = $this['grid'];
		$grid->onReload[] = function () use ($grid): void {
			$grid->template->loaded = true;
		};
	}

	protected function createComponentGrid(): Nette\ComponentModel\IComponent
	{
		return $this->factory->create();
	}

}

PHP;
	}

	private static function gridSource(string $final = 'final '): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

{$final}class ScratchEventGrid extends Nette\Application\UI\Control
{

	/** @var list<callable(): void> */
	public array \$onReload = [];

	public function handleReload(): void
	{
		\$this->onReload();
	}

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/grid.latte');
		\$template->render();
	}

}

PHP;
	}

	private static function presenterSource(string $variable = 'loaded'): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchEventPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): ScratchEventGrid
	{
		\$grid = new ScratchEventGrid();
		\$grid->onReload[] = function () use (\$grid): void {
			\$grid->template->$variable = true;
		};

		return \$grid;
	}

}

PHP;
	}

	private static function wiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventWiring
{

	public function wire(ScratchEventGrid $grid): void
	{
		$grid->onReload[] = function () use ($grid): void {
			$grid->template->loaded = true;
		};
	}

}

PHP;
	}

	private static function factorySource(string $created): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

interface ScratchEventGridFactory
{

	public function create(): $created;

}

PHP;
	}

	private static function factoryWiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventFactoryWiring
{

	private ScratchEventGridFactory $factory;

	public function __construct(ScratchEventGridFactory $factory)
	{
		$this->factory = $factory;
	}

	public function wire(): void
	{
		$grid = $this->factory->create();
		$grid->onReload[] = function () use ($grid): void {
			$grid->template->loaded = true;
		};
	}

}

PHP;
	}

}
