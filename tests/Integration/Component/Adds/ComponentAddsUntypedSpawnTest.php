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

/**
 * An untyped parameter is a possible container only where its method shows component evidence; a parameter declared
 * `mixed` is data.
 */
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

	/**
	 * A closure handing its untyped parameter to a captured callable shows no component through the call; a Control
	 * parameter beside it does. Both tiers.
	 */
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

	/**
	 * An add through `$this->data` counts once a write gives the property a component, in both tiers and on the run
	 * after that edit.
	 */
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

	/**
	 * An add through an element of an array of components counts in both tiers; an element write of the array itself
	 * adds nothing.
	 */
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
	 * An untyped parameter without component evidence is what the calls give it, one hop through methods, functions,
	 * overrides, setters and collections; two hops are not followed.
	 */
	public function testAnUntypedParameterIsWhatTheCallsGiveIt(): void
	{
		$this->project->writeCalls('src/calls.php', ['FedHelper' => ['attachNoCall']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});
require_once __DIR__ . '/functions.php';

PHP);
		$this->project->write('src/FedPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['method']->getName();
		$this['function']->getName();
		$this['static']->getName();
		$this['override']->getName();
		$this['interface']->getName();
		$this['setter']->getName();
		$this['element']->getName();
		$this['mixed']->getName();
		$this['noCall']->getName();
		$this['twoHops']->getName();
	}

}

PHP);
		$this->project->write('src/FedHelper.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FedHelper
{

	private static Nette\Application\UI\Control $shared;

	private Nette\Application\UI\Control $child;

	public function attach($parent): void
	{
		$parent['method'] = $this->child;
	}

	public static function attachStatic($parent): void
	{
		$parent['static'] = self::$shared;
	}

	public function attachEach($parents): void
	{
		foreach ($parents as $parent) {
			$parent['element'] = $this->child;
		}
	}

	/**
	 * @param mixed $parent
	 */
	public function attachMixed($parent): void
	{
		$parent['mixed'] = $this->child;
	}

	public function attachNoCall($parent): void
	{
		$parent['noCall'] = $this->child;
	}

	public function forward($parent): void
	{
		$this->attachTwoHops($parent);
	}

	public function attachTwoHops($parent): void
	{
		$parent['twoHops'] = $this->child;
	}

}

PHP);
		$this->project->write('src/functions.php', <<<'PHP'
<?php declare(strict_types = 1);

function fed_attach($parent, $child): void
{
	$parent['function'] = $child;
}

PHP);
		$this->project->write('src/FedBase.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class FedBase
{

	abstract public function attachOver($parent): void;

}

PHP);
		$this->project->write('src/FedOverride.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FedOverride extends FedBase
{

	private Nette\Application\UI\Control $child;

	public function attachOver($parent): void
	{
		$parent['override'] = $this->child;
	}

}

PHP);
		$this->project->write('src/FedAttaching.php', <<<'PHP'
<?php declare(strict_types = 1);

interface FedAttaching
{

	public function attachTo($parent): void;

}

PHP);
		$this->project->write('src/FedImplementation.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FedImplementation implements FedAttaching
{

	private Nette\Application\UI\Control $child;

	public function attachTo($parent): void
	{
		$parent['interface'] = $this->child;
	}

}

PHP);
		$this->project->write('src/FedHolder.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FedHolder
{

	private Nette\Application\UI\Control $child;

	private $parent;

	public function setParent($parent): void
	{
		$this->parent = $parent;
	}

	public function attach(): void
	{
		$this->parent['setter'] = $this->child;
	}

}

PHP);
		$caller = static fn (string $calls): string => <<<PHP
<?php declare(strict_types = 1);

final class FedCaller
{

	public function run(
		FedPresenter \$presenter,
		FedHelper \$helper,
		FedBase \$base,
		FedAttaching \$attaching,
		FedHolder \$holder
	): void
	{
		$calls
		\$holder->attach();
		\$helper->forward(\$presenter);
	}

}

PHP;
		$calls = <<<'PHP'
$helper->attach($presenter);
		fed_attach($presenter, null);
		FedHelper::attachStatic($presenter);
		$base->attachOver($presenter);
		$attaching->attachTo($presenter);
		$holder->setParent($presenter);
		$helper->attachEach([$presenter]);
		$helper->attachMixed($presenter);
PHP;
		$certain = static fn (int $line, string $name, string $factory): string => sprintf(
			"FedPresenter.php:%d Component '%s' does not exist on FedPresenter. | No path holds it here, and"
				. ' FedPresenter declares no createComponent%s().',
			$line,
			$name,
			$factory,
		);
		$counted = static fn (int $line, string $name, string $who, string $given): string => sprintf(
			"FedPresenter.php:%d Component '%s' may not exist on FedPresenter. | The container may hold children the"
				. ' analysis does not name: %s adds it (an untyped parameter given %s in %s). Check'
				. " isset(\$container['%s']) before reading it.",
			$line,
			$name,
			$who,
			$given,
			'src/FedCaller.php',
			$name,
		);
		$expected = [
			$counted(8, 'method', 'FedHelper::attach()', 'a component'),
			$counted(9, 'function', 'fed_attach() in src/functions.php', 'a component'),
			$counted(10, 'static', 'FedHelper::attachStatic()', 'a component'),
			$counted(11, 'override', 'FedOverride::attachOver()', 'a component'),
			$counted(12, 'interface', 'FedImplementation::attachTo()', 'a component'),
			$counted(13, 'setter', 'FedHolder::attach()', 'a component'),
			$counted(14, 'element', 'FedHelper::attachEach()', 'a collection of components'),
			$certain(15, 'mixed', 'Mixed'),
			$certain(16, 'noCall', 'NoCall'),
			$certain(17, 'twoHops', 'TwoHops'),
		];
		$uncalled = [
			$certain(8, 'method', 'Method'),
			$certain(9, 'function', 'Function'),
			$certain(10, 'static', 'Static'),
			$certain(11, 'override', 'Override'),
			$certain(12, 'interface', 'Interface'),
			$certain(13, 'setter', 'Setter'),
			$certain(14, 'element', 'Element'),
			$certain(15, 'mixed', 'Mixed'),
			$certain(16, 'noCall', 'NoCall'),
			$certain(17, 'twoHops', 'TwoHops'),
		];
		foreach ([[], [$this->project->path('src/FedPresenter.php')]] as $only) {
			$this->project->write('src/FedCaller.php', $caller($calls));
			self::assertSame($expected, $this->findings($only));
			$this->project->write('src/FedCaller.php', $caller(''));
			self::assertSame($uncalled, $this->findings($only));
		}
	}

	/**
	 * A constructor's untyped parameter is what its calls pass in a project, passed on to another constructor too; in a
	 * library any caller may pass a container.
	 */
	public function testAConstructorsUntypedParameterIsWhatItsCallsPass(): void
	{
		$this->project->writeCalls('src/calls.php', ['HopCaller' => ['run']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/HopPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class HopPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['one']->getName();
		$this['two']->getName();
		$this['none']->getName();
	}

}

PHP);
		$this->project->write('src/OneHop.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OneHop
{

	public function __construct($parent)
	{
		$parent['one'] = new Nette\Application\UI\Control();
	}

}

PHP);
		$this->project->write('src/FirstHop.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FirstHop
{

	public function __construct($parent)
	{
		new SecondHop($parent);
	}

}

PHP);
		$this->project->write('src/SecondHop.php', <<<'PHP'
<?php declare(strict_types = 1);

final class SecondHop
{

	public function __construct($parent)
	{
		$parent['two'] = new Nette\Application\UI\Control();
	}

}

PHP);
		$this->project->write('src/HopCaller.php', <<<'PHP'
<?php declare(strict_types = 1);

final class HopCaller
{

	public function run(HopPresenter $presenter): void
	{
		new OneHop($presenter);
		new FirstHop($presenter);
	}

}

PHP);

		$possibly = static fn (int $line, string $name, string $adder): string => sprintf(
			"HopPresenter.php:%d Component '%s' may not exist on HopPresenter. | The container may hold children the"
				. " analysis does not name: %s::__construct() adds it. Check isset(\$container['%s']) before reading it.",
			$line,
			$name,
			$adder,
			$name,
		);
		$none = "HopPresenter.php:10 Component 'none' does not exist on HopPresenter. | No path holds it here, and"
			. ' HopPresenter declares no createComponentNone().';
		$expected = [$possibly(8, 'one', 'OneHop'), $possibly(9, 'two', 'SecondHop'), $none];
		self::assertSame($expected, $this->findings([]));
		self::assertSame($expected, $this->findings([], 'open'));
		$this->project->writeCalls('src/calls.php', ['HopCaller' => []]);
		self::assertSame($expected, $this->findings([], 'open'));
	}

	/**
	 * @param list<string> $only
	 * @param 'open'|'closed' $projectType
	 * @return list<string>
	 */
	private function findings(array $only, string $projectType = 'closed'): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => $projectType,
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
