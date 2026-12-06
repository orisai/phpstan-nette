<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function sprintf;
use function str_replace;
use function strpos;
use const PHP_VERSION_ID;

// An untyped parameter is a possible container only where its method shows component evidence, and a parameter
// declared `mixed` (by PHPDoc or natively) is data (rulings of 2026-11-25): attachImplicit() creates a component, so its
// add counts; attachSelf() hands `$this` only, which is no evidence; handleRemove() calls nothing of a component type.
// A declared component return is evidence unless every return gives `$this`, a scalar or null (ruling 2026-11-26):
// attachFluent() and attachNone() show none, attachFound() returns a component from elsewhere.
final class ComponentAddsUntypedSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-adds-untyped');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testUntypedParameters(): void
	{
		$this->project->writeCalls(
			'src/calls.php',
			[
				'Attacher' => [
					'attachImplicit',
					'attachSelf',
					'attachDocumented',
					'attachFluent',
					'attachFound',
					'attachNone',
					'handleRemove',
					'attachNative',
				],
			],
		);
		$native = PHP_VERSION_ID >= 80_000;
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$nativeRead = $native ? "\n\t\t\$this['native']->getName();" : '';
		$this->project->write('src/UntypedPresenter.php', <<<PHP
<?php declare(strict_types = 1);

final class UntypedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['implicit']->getName();
		\$this['self']->getName();
		\$this['documented']->getName();
		\$this['fluent']->getName();
		\$this['found']->getName();
		\$this['none']->getName();{$nativeRead}
	}

}

PHP);
		$nativeMethod = $native ? <<<'PHP'

	public function attachNative(mixed $parent): void
	{
		$parent['native'] = new Nette\Application\UI\Control();
	}

PHP : '';
		$this->project->write('src/Attacher.php', <<<PHP
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;

final class Attacher extends Nette\Application\UI\Control
{

	private VendorSheet \$sheet;

	private ?Nette\Application\UI\Control \$child = null;

	public function __construct(VendorSheet \$sheet)
	{
		\$this->sheet = \$sheet;
	}

	public function attachImplicit(\$parent): void
	{
		\$parent['implicit'] = new Nette\Application\UI\Control();
	}

	public function attachSelf(\$parent): void
	{
		\$parent['self'] = \$this;
	}

	/**
	 * @param mixed \$parent
	 */
	public function attachDocumented(\$parent): void
	{
		\$parent['documented'] = new Nette\Application\UI\Control();
	}
{$nativeMethod}
	/**
	 * @return static
	 */
	public function attachFluent(\$parent): self
	{
		\$parent['fluent'] = \$this->child;

		return \$this;
	}

	public function attachFound(\$parent): ?Nette\Application\UI\Control
	{
		\$parent['found'] = \$this->child;
		if (\$this->child === null) {
			return null;
		}

		return \$this->child;
	}

	public function attachNone(\$parent): ?Nette\Application\UI\Control
	{
		\$parent['none'] = \$this->child;

		return null;
	}

	public function handleRemove(\$id): void
	{
		\$this->sheet->setValue(\$id)->setValue('removed');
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
				'projectType' => 'closed',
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

		$certain = static fn (int $line, string $name, string $factory): string => sprintf(
			"UntypedPresenter.php:%d Component '%s' does not exist on UntypedPresenter. | No path holds it here, and"
				. ' UntypedPresenter declares no createComponent%s().',
			$line,
			$name,
			$factory,
		);
		$expected = [
			"UntypedPresenter.php:8 Component 'implicit' may not exist on UntypedPresenter. | The container may hold"
				. ' children the analysis does not name: Attacher::attachImplicit() adds it. Check'
				. " isset(\$container['implicit']) before reading it.",
			$certain(9, 'self', 'Self'),
			$certain(10, 'documented', 'Documented'),
			$certain(11, 'fluent', 'Fluent'),
			"UntypedPresenter.php:12 Component 'found' may not exist on UntypedPresenter. | The container may hold"
				. ' children the analysis does not name: Attacher::attachFound() adds it. Check'
				. " isset(\$container['found']) before reading it.",
			$certain(13, 'none', 'None'),
		];
		if ($native) {
			$expected[] = $certain(14, 'native', 'Native');
		}

		self::assertSame($expected, $findings);
		self::assertSame($expected, $this->findings([$this->project->path('src/UntypedPresenter.php')]));
	}

	// A dynamic call is no evidence (ruling 2026-11-26): a closure handing its untyped parameter to a captured callable
	// shows no component through the call; a Control parameter beside it does. Both tiers: the whole project typed, and
	// a run of the reading file alone judging the other from its syntax.
	public function testADynamicCallIsNoEvidence(): void
	{
		$this->project->writeCalls('src/calls.php', ['Filters' => ['filter']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/FilterPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FilterPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['filtered']->getName();
	}

}

PHP);
		$filter = static fn (string $type, string $call = ''): string => <<<PHP
<?php declare(strict_types = 1);

final class Filters extends Nette\\Application\\UI\\Control
{

	public function filter(callable \$condition, Nette\\Application\\UI\\Control \$control): Closure
	{
		return function (\$item, $type \$el) use (\$condition, \$control): void {
			$call
			\$condition(\$item);
		};
	}

}

PHP;
		$certain = "FilterPresenter.php:8 Component 'filtered' does not exist on FilterPresenter. | No path holds it here, and"
			. ' FilterPresenter declares no createComponentFiltered().';
		$counted = "FilterPresenter.php:8 Component 'filtered' may not exist on FilterPresenter. | The container may hold"
			. ' children the analysis does not name: a closure in Filters::filter() hands it to a call the analysis cannot'
			. " resolve, which the analysis does not read. Check isset(\$container['filtered']) before reading it.";
		foreach ([[], [$this->project->path('src/FilterPresenter.php')]] as $only) {
			$this->project->write('src/Filters.php', $filter('Nette\\Application\\UI\\Control'));
			self::assertSame([$counted], $this->findings($only));
			$this->project->write('src/Filters.php', $filter('Nette\\Utils\\Html'));
			self::assertSame([$certain], $this->findings($only));
			// A variable captured by value is what the creating method's variable is: a call on it shows what it returns.
			$this->project->write('src/Filters.php', $filter('Nette\\Utils\\Html', '$control->getName();'));
			self::assertSame([$certain], $this->findings($only));
			$this->project->write('src/Filters.php', $filter('Nette\\Utils\\Html', '$control->getParent();'));
			self::assertSame([$counted], $this->findings($only));
		}
	}

	// An untyped property is data unless its writes show a component (ruling of 2026-12-06): an add through `$this->data`
	// counts once a write gives the property a component, in both tiers, and the run after that edit sees it.
	public function testAnUntypedPropertyIsDataUnlessItsWritesShowAComponent(): void
	{
		$this->project->writeCalls('src/calls.php', ['PropertyAttacher' => ['attachData', 'attachHolder', 'keep']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/PropertyPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PropertyPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['dataName']->getName();
		$this['holderName']->getName();
	}

}

PHP);
		$attacher = static fn (string $kept): string => <<<PHP
<?php declare(strict_types = 1);

final class PropertyAttacher extends Nette\Application\UI\Control
{

	private \$data = [];

	private \$holder;

	public function keep(Nette\Application\UI\Presenter \$presenter): void
	{
		\$this->holder = \$presenter;
		\$this->data = $kept;
	}

	public function attachData(): void
	{
		\$this->data['dataName'] = new Nette\Application\UI\Control();
	}

	public function attachHolder(): void
	{
		\$this->holder['holderName'] = new Nette\Application\UI\Control();
	}

}

PHP;
		$counted = static fn (int $line, string $name, string $method): string => sprintf(
			"PropertyPresenter.php:%d Component '%s' may not exist on PropertyPresenter. | The container may hold"
				. ' children the analysis does not name: PropertyAttacher::%s() adds it. Check'
				. " isset(\$container['%s']) before reading it.",
			$line,
			$name,
			$method,
			$name,
		);
		$certain = "PropertyPresenter.php:8 Component 'dataName' does not exist on PropertyPresenter. | No path holds it"
			. ' here, and PropertyPresenter declares no createComponentDataName().';
		foreach ([[], [$this->project->path('src/PropertyPresenter.php')]] as $only) {
			$this->project->write('src/PropertyAttacher.php', $attacher("['a' => 'b']"));
			self::assertSame([$certain, $counted(9, 'holderName', 'attachHolder')], $this->findings($only));
			$this->project->write('src/PropertyAttacher.php', $attacher('$presenter'));
			self::assertSame(
				[$counted(8, 'dataName', 'attachData'), $counted(9, 'holderName', 'attachHolder')],
				$this->findings($only),
			);
		}
	}

	// An element of an array of components is a component (2026-12-06): an add through it counts in both tiers, while
	// an element write of the array itself adds nothing.
	public function testAnElementOfACollectionOfComponentsIsAComponent(): void
	{
		$this->project->writeCalls(
			'src/calls.php',
			['CollectionAttacher' => ['attachEach', 'attachFirst', 'attachArray', 'attachTree', 'attachData']],
		);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/CollectionPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class CollectionPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['eachName']->getName();
		$this['firstName']->getName();
		$this['arrayName']->getName();
		$this['treeName']->getName();
		$this['dataName']->getName();
	}

}

PHP);
		$this->project->write('src/CollectionAttacher.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\ComponentModel\IContainer;

final class CollectionAttacher extends Nette\Application\UI\Control
{

	/**
	 * @param array<IContainer> $containers
	 */
	public function attachEach(array $containers): void
	{
		foreach ($containers as $container) {
			$container['eachName'] = new Nette\Application\UI\Control();
		}
	}

	/**
	 * @param array<string, IContainer> $containers
	 */
	public function attachFirst(array $containers): void
	{
		$containers['a']['firstName'] = new Nette\Application\UI\Control();
	}

	/**
	 * @param array<string, IContainer> $containers
	 */
	public function attachArray(array $containers): array
	{
		$containers['arrayName'] = new Nette\Application\UI\Control();

		return $containers;
	}

	/**
	 * @param __recursive<array<string, IContainer|__recursion>> $tree
	 */
	public function attachTree(array $tree): void
	{
		foreach ($tree as $node) {
			$node['treeName'] = new Nette\Application\UI\Control();
		}
	}

	/**
	 * @param __recursive<array<string, string|__recursion>> $data
	 */
	public function attachData(array $data): array
	{
		foreach ($data as $node) {
			$node['dataName'] = new Nette\Application\UI\Control();
		}

		return $data;
	}

}

PHP);
		$counted = static fn (int $line, string $name, string $method): string => sprintf(
			"CollectionPresenter.php:%d Component '%s' may not exist on CollectionPresenter. | The container may hold"
				. ' children the analysis does not name: CollectionAttacher::%s() adds it. Check'
				. " isset(\$container['%s']) before reading it.",
			$line,
			$name,
			$method,
			$name,
		);
		$expected = [
			$counted(8, 'eachName', 'attachEach'),
			$counted(9, 'firstName', 'attachFirst'),
			"CollectionPresenter.php:10 Component 'arrayName' does not exist on CollectionPresenter. | No path holds it"
				. ' here, and CollectionPresenter declares no createComponentArrayName().',
			$counted(11, 'treeName', 'attachTree'),
			"CollectionPresenter.php:12 Component 'dataName' does not exist on CollectionPresenter. | No path holds it"
				. ' here, and CollectionPresenter declares no createComponentDataName().',
		];
		self::assertSame($expected, $this->findings([]));
		self::assertSame($expected, $this->findings([$this->project->path('src/CollectionPresenter.php')]));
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
				'projectType' => 'closed',
			],
			['src'],
			[],
			$only,
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') === 0) {
				$findings[] = str_replace(
					$this->project->path('src') . '/',
					'',
					$message['file'],
				) . ':' . $message['line']
					. ' ' . $message['message'] . ' | '
					. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			}
		}

		return $findings;
	}

}
