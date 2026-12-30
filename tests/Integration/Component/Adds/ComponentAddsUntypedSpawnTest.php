<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function implode;
use function in_array;
use function ksort;
use function sort;
use function sprintf;
use function str_replace;
use function strpos;
use function strtolower;
use function ucfirst;
use const PHP_VERSION_ID;

/**
 * An untyped parameter is a possible container only where its method shows component evidence; a parameter declared
 * `mixed` is data.
 */
final class ComponentAddsUntypedSpawnTest extends BaseTestCase
{

	private const AUTOLOAD = <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP;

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
	 * overrides, setters and collections.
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
		];
		foreach ([[], [$this->project->path('src/FedPresenter.php')]] as $only) {
			$this->project->write('src/FedCaller.php', $caller($calls));
			self::assertSame($expected, $this->findings($only));
			$this->project->write('src/FedCaller.php', $caller(''));
			self::assertSame($uncalled, $this->findings($only));
		}
	}

	/**
	 * A component given to an untyped parameter that is passed on to another one may get any child, in both tiers; a
	 * parameter that is not passed on, or only where its type is known, opens nothing.
	 */
	public function testAParameterPassedOnOpensTheComponentItIsGiven(): void
	{
		$this->project->writeCalls('src/calls.php', ['PassingCaller' => ['run']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});
require_once __DIR__ . '/functions.php';

PHP);
		$this->project->write('src/functions.php', <<<'PHP'
<?php declare(strict_types = 1);

function pass_on($parent): void
{
	pass_attach($parent);
}

function pass_attach($parent): void
{
	$parent['added'] = null;
}

PHP);
		$this->project->write('src/PassingHelper.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PassingHelper
{

	private Nette\Application\UI\Control $child;

	private $kept;

	public function attach($parent): void
	{
		$parent['added'] = $this->child;
	}

	public function attachEach($parents): void
	{
		foreach ($parents as $parent) {
			$parent['added'] = $this->child;
		}
	}

	public function byMethod($parent): void
	{
		$this->attach($parent);
	}

	public function byConstructor($parent): void
	{
		new PassingTyped($parent);
	}

	public function byArray($parent): void
	{
		$this->attachEach([$parent]);
	}

	public function byLocalArray($parent): void
	{
		$parents = [];
		$parents[] = $parent;
		$this->attachEach($parents);
	}

	public function byCollection($parents): void
	{
		if (is_array($parents)) {
			$this->attachEach($parents);
		}
	}

	public function byElement($parents): void
	{
		foreach ($parents as $parent) {
			$this->attach($parent);
		}
	}

	public function byEvidence($parent): ?Nette\Application\UI\Control
	{
		$this->attach($parent);

		return $this->child;
	}

	public function keep($parent): void
	{
		$this->kept = $parent;
	}

	public function byProperty(): void
	{
		$this->attach($this->kept);
	}

	public function byParameterType(Nette\ComponentModel\IContainer $parent): void
	{
		$this->attach($parent);
	}

	public function byCheckedType($parent): void
	{
		if ($parent instanceof Nette\Application\UI\Presenter) {
			$this->attach($parent);
		}
	}

	public function byString($parent): void
	{
		if (is_string($parent)) {
			$this->attach($parent);
		}
	}

	public function byRecursion($parent): void
	{
		$this->byRecursion($parent);
	}

	public function toData($parent): void
	{
		$this->data($parent);
		$this->text($parent);
		var_dump($parent);
	}

	/**
	 * @param mixed $data
	 */
	private function data($data): void
	{
	}

	private function text(string $text): void
	{
	}

}

PHP);
		$this->project->write('src/PassingTyped.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PassingTyped
{

	public function __construct(Nette\ComponentModel\IContainer $parent)
	{
		$parent['added'] = new Nette\Application\UI\Control();
	}

}

PHP);
		$this->project->write('src/PassingOuter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PassingOuter
{

	public function __construct($parent)
	{
		new PassingInner($parent);
	}

}

PHP);
		$this->project->write('src/PassingInner.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PassingInner
{

	public function __construct($parent)
	{
		$this->attach($parent);
	}

	private function attach($parent): void
	{
		$parent['added'] = new Nette\Application\UI\Control();
	}

}

PHP);
		$this->project->write('src/PassingTrait.php', <<<'PHP'
<?php declare(strict_types = 1);

trait PassingTrait
{

	public function byTrait($parent): void
	{
		$this->attachInTrait($parent);
	}

	private function attachInTrait($parent): void
	{
		$parent['added'] = new Nette\Application\UI\Control();
	}

}

PHP);
		$this->project->write('src/PassingTraitUser.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PassingTraitUser
{

	use PassingTrait;

}

PHP);
		$given = 'an untyped parameter given a component in src/PassingCaller.php';
		$collection = 'an untyped parameter given a collection of components in src/PassingCaller.php';
		$helper = static fn (string $method, string $to, string $how): string => sprintf(
			'PassingHelper::%s() passes it on to %s, which the analysis does not follow (%s)',
			$method,
			$to,
			$how,
		);
		$attach = 'PassingHelper::attach()';
		$attachEach = 'PassingHelper::attachEach()';
		$cases = [
			'Method' => ['$helper->byMethod($presenter);', $helper('byMethod', $attach, $given)],
			'Function' => [
				'pass_on($presenter);',
				"pass_on() in src/functions.php passes it on to pass_attach(), which the analysis does not follow ($given)",
			],
			'Constructor' => [
				'$helper->byConstructor($presenter);',
				$helper('byConstructor', 'PassingTyped::__construct()', $given),
			],
			'Constructors' => [
				'new PassingOuter($presenter);',
				'PassingInner::__construct() passes it on to PassingInner::attach(), which the analysis does not follow',
			],
			'Array' => ['$helper->byArray($presenter);', $helper('byArray', $attachEach, $given)],
			'LocalArray' => ['$helper->byLocalArray($presenter);', $helper('byLocalArray', $attachEach, $given)],
			'Collection' => ['$helper->byCollection([$presenter]);', $helper('byCollection', $attachEach, $collection)],
			'Element' => ['$helper->byElement([$presenter]);', $helper('byElement', $attach, $collection)],
			'Evidence' => ['$helper->byEvidence($presenter);', $helper('byEvidence', $attach, $given)],
			'Property' => ['$helper->keep($presenter); $helper->byProperty();', $helper('byProperty', $attach, $given)],
			'Trait' => [
				'(new PassingTraitUser())->byTrait($presenter);',
				'PassingTrait::byTrait() passes it on to PassingTrait::attachInTrait(), which the analysis does not follow'
					. " ($given)",
			],
			'OneHop' => ['$helper->attach($presenter);', null],
			'ParameterType' => ['$helper->byParameterType($presenter);', null],
			'CheckedType' => ['$helper->byCheckedType($presenter);', null, $helper('byCheckedType', $attach, $given)],
			'String' => ['$helper->byString($presenter);', null, $helper('byString', $attach, $given)],
			'Recursion' => ['$helper->byRecursion($presenter);', null],
			'Data' => ['$helper->toData($presenter);', null],
		];
		$text = static fn (string $class, ?string $reason): string => $reason === null
			? "$class.php:8 Component 'other' does not exist on $class. | No path holds it here, and $class declares no"
				. ' createComponentOther().'
			: "$class.php:8 Component 'other' may not exist on $class. | The container may hold children the analysis"
				. " does not name: $reason. Check isset(\$container['other']) before reading it.";
		$typed = [];
		$syntactic = [];
		$only = [];
		$parameters = [];
		$calls = '';
		foreach ($cases as $case => $row) {
			$class = $case . 'Presenter';
			$this->project->write("src/$class.php", <<<PHP
<?php declare(strict_types = 1);

final class $class extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['other']->getName();
	}

}

PHP);
			$only[] = $this->project->path("src/$class.php");
			$parameter = '$' . strtolower($case);
			$parameters[] = "$class $parameter";
			$calls .= "\t\t" . str_replace('$presenter', $parameter, $row[0]) . "\n";
			$typed[$class] = $text($class, $row[1]);
			// A file that is not analysed has no types: a check of the parameter does not show there.
			$syntactic[$class] = $text($class, $row[2] ?? $row[1]);
		}

		$parameters = implode(', ', $parameters);
		$this->project->write('src/PassingCaller.php', <<<PHP
<?php declare(strict_types = 1);

final class PassingCaller
{

	public function run(PassingHelper \$helper, $parameters): void
	{
$calls	}

}

PHP);

		$processes = static fn (int $count): array => [
			'parallel' => [
				'jobSize' => 1,
				'maximumNumberOfProcesses' => $count,
				'minimumNumberOfJobsPerProcess' => 1,
			],
		];
		$runs = [[$typed, [], $processes(1)], [$typed, [], $processes(3)], [$syntactic, $only, []]];
		foreach ($runs as [$expected, $files, $parameters]) {
			ksort($expected);
			$findings = $this->findings($files, 'closed', $parameters);
			sort($findings);
			self::assertSame(array_values($expected), $findings);
		}

		// Any caller of a library may give a constructor's untyped parameter any container.
		$constructed = 'PassingInner::__construct() passes it on to PassingInner::attach()';
		foreach ($this->findings([], 'open') as $finding) {
			self::assertStringContainsString($constructed, $finding);
		}

		$this->project->write('src/PassingCaller.php', '<?php declare(strict_types = 1);' . "\n");
		foreach ($this->findings([]) as $finding) {
			self::assertStringContainsString("Component 'other' does not exist on", $finding);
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

	/** An item read from a local array, or iterated, is what the body puts into the array. */
	public function testAnItemOfALocalArrayIsWhatTheBodyPutsIntoIt(): void
	{
		$this->project->writeCalls('src/calls.php', ['LocalAttacher' => ['run']]);
		$this->project->write('src/autoload.php', self::AUTOLOAD);
		$this->writeReads(
			'LocalPresenter',
			['iterated', 'literal', 'keyed', 'appended', 'copied', 'either', 'kept', 'moved', 'paired', 'other'],
		);
		$this->project->write('src/LocalAttacher.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class LocalAttacher
{

	public function run(LocalPresenter $presenter, bool $some): void
	{
		$list = [$presenter];
		foreach ($list as $item) {
			$item['iterated'] = new Control();
		}

		foreach ([$presenter] as $item) {
			$item['literal'] = new Control();
		}

		$keyed = ['a' => $presenter];
		$keyed['a']['keyed'] = new Control();
		$appended = [];
		$appended[] = $presenter;
		$appended[0]->addComponent(new Control(), 'appended');
		$copied = $keyed['a'];
		$copied['copied'] = new Control();
		$either = $some ? [$presenter] : [];
		foreach ($either as $item) {
			$item['either'] = new Control();
		}

		foreach (array_filter([$presenter, null]) as $item) {
			$item['kept'] = new Control();
		}

		$moved = ['a' => $presenter];
		$moved['b'] = $moved['a'];
		$moved['c'] = $moved['b'];
		$moved['c']['moved'] = new Control();
		$pair = ['a' => $presenter, 'b' => new Control()];
		$pair['b']['paired'] = new Control();
		$others = [new Control()];
		foreach ($others as $another) {
			$another['other'] = new Control();
		}
	}

}

PHP);
		$expected = [];
		foreach (['iterated', 'literal', 'keyed', 'appended', 'copied', 'either', 'kept', 'moved'] as $index => $name) {
			$expected[] = self::possible('LocalPresenter', 8 + $index, $name, 'LocalAttacher::run() adds it');
		}

		$expected[] = self::certain('LocalPresenter', 16, 'paired');
		$expected[] = self::certain('LocalPresenter', 17, 'other');
		self::assertSame($expected, $this->reads('LocalPresenter', []));
		self::assertSame(
			$expected,
			$this->reads('LocalPresenter', [$this->project->path('src/LocalPresenter.php')]),
		);
	}

	/** A parameter declared an array of unknown items is what the calls give it, a constructor's too. */
	public function testTheItemsOfAnUndocumentedArrayAreWhatTheCallsGive(): void
	{
		$this->project->writeCalls('src/calls.php', ['ArrayCaller' => ['run']]);
		$this->project->write('src/autoload.php', self::AUTOLOAD);
		$names = ['constructor', 'untyped', 'method', 'keyed', 'iterable', 'documented', 'data', 'uncalled'];
		$this->writeReads('ArrayPresenter', $names);
		$this->writeReads('PassedPresenter', ['passed']);
		$this->writeReads('TwicePresenter', ['twice']);
		$classes = [
			'IntoConstructor' => ['__construct(array $items)', 'constructor'],
			'IntoUntyped' => ['__construct($items)', 'untyped'],
			'IntoMethod' => ['give(array $items)', 'method'],
			'IntoIterable' => ['give(?iterable $items)', 'iterable'],
			'IntoData' => ['give(array $items)', 'data'],
			'IntoNothing' => ['give(array $items)', 'uncalled'],
			'IntoLast' => ['__construct(array $items)', 'twice'],
		];
		foreach ($classes as $class => [$signature, $name]) {
			$this->project->write('src/' . $class . '.php', str_replace(
				['Into', 'SIGNATURE', 'NAME'],
				[$class, $signature, $name],
				<<<'PHP'
<?php declare(strict_types = 1);

final class Into
{

	private object $child;

	public function SIGNATURE
	{
		foreach ($items as $item) {
			$item['NAME'] = $this->child;
		}
	}

}

PHP,
			));
		}

		$this->project->write('src/IntoKeyed.php', <<<'PHP'
<?php declare(strict_types = 1);

final class IntoKeyed
{

	private object $child;

	public function give(array $items): void
	{
		$items['a']['keyed'] = $this->child;
	}

	/**
	 * @param array<string> $items
	 */
	public function documented(array $items): void
	{
		foreach ($items as $item) {
			$item['documented'] = $this->child;
		}
	}

}

PHP);
		$this->project->write('src/IntoPassing.php', <<<'PHP'
<?php declare(strict_types = 1);

final class IntoPassing
{

	private object $child;

	public function __construct(array $items)
	{
		$this->give($items);
	}

	private function give(array $items): void
	{
		foreach ($items as $item) {
			$item['passed'] = $this->child;
		}
	}

}

PHP);
		$this->project->write('src/IntoFirst.php', <<<'PHP'
<?php declare(strict_types = 1);

final class IntoFirst
{

	public function __construct(array $items)
	{
		new IntoLast($items);
	}

}

PHP);
		$this->project->write('src/ArrayCaller.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ArrayCaller
{

	public function run(ArrayPresenter $presenter, PassedPresenter $passed, TwicePresenter $twice): void
	{
		new IntoConstructor([$presenter]);
		new IntoUntyped([$presenter]);
		(new IntoMethod())->give([$presenter]);
		(new IntoKeyed())->give(['a' => $presenter]);
		(new IntoKeyed())->documented([$presenter]);
		(new IntoIterable())->give([$presenter]);
		new IntoPassing([$passed]);
		new IntoFirst([$twice]);
		(new IntoData())->give([1, 'two']);
	}

}

PHP);
		$given = ' (an untyped parameter given a collection of components in src/ArrayCaller.php)';
		$unfollowed = ', which the analysis does not follow' . $given;
		foreach ([[], ['src/ArrayPresenter.php', 'src/PassedPresenter.php', 'src/TwicePresenter.php']] as $only) {
			$only = array_map(fn (string $file): string => $this->project->path($file), $only);
			self::assertSame(
				[
					self::possible(
						'ArrayPresenter',
						8,
						'constructor',
						'IntoConstructor::__construct() adds it' . $given,
					),
					self::possible('ArrayPresenter', 9, 'untyped', 'IntoUntyped::__construct() adds it' . $given),
					self::possible('ArrayPresenter', 10, 'method', 'IntoMethod::give() adds it' . $given),
					self::possible('ArrayPresenter', 11, 'keyed', 'IntoKeyed::give() adds it' . $given),
					self::possible('ArrayPresenter', 12, 'iterable', 'IntoIterable::give() adds it' . $given),
					self::certain('ArrayPresenter', 13, 'documented'),
					self::certain('ArrayPresenter', 14, 'data'),
					self::certain('ArrayPresenter', 15, 'uncalled'),
				],
				$this->reads('ArrayPresenter', $only),
			);
			self::assertSame(
				[self::possible(
					'PassedPresenter',
					8,
					'passed',
					'IntoPassing::__construct() passes it on to IntoPassing::give()' . $unfollowed,
				)],
				$this->reads('PassedPresenter', $only),
			);
			self::assertSame(
				[self::possible(
					'TwicePresenter',
					8,
					'twice',
					'IntoFirst::__construct() passes it on to IntoLast::__construct()' . $unfollowed,
				)],
				$this->reads('TwicePresenter', $only),
			);
		}
	}

	/** What an array property of unknown items holds stays uncertain, unless a type or its writes say it is data. */
	public function testTheItemsOfAnUndocumentedArrayPropertyAreUncertain(): void
	{
		$given = 'public function __construct(array $items) { $this->items = $items; }';
		$kept = [
			'untyped' => 'private $items; ' . $given,
			'typed' => 'private array $items; ' . $given,
			'nullable' => 'private ?array $items; ' . $given,
			'promoted' => 'public function __construct(private array $items) {}',
			'pushed' => 'private array $items = []; public function push($item) { $this->items[] = $item; }',
			'pushedByCall' => 'private array $items = []; public function push($item) { array_push($this->items, $item); }',
			'pushedComponent' => 'private array $items = []; '
				. 'public function push(Nette\Application\UI\Control $item) { $this->items[] = $item; }',
			'public' => 'public array $items = [];',
			'scalars' => 'private array $items = []; public function push(string $item) { $this->items[] = $item; }',
			'documented' => '/** @var array<string> */ private array $items; ' . $given,
			'mixed' => '/** @var array<mixed> */ private array $items; ' . $given,
			'documentedParameter' => 'private array $items; /** @param array<string> $items */ ' . $given,
		];
		if (PHP_VERSION_ID < 80_000) {
			unset($kept['promoted']);
		}

		$certain = ['scalars', 'documented', 'mixed', 'documentedParameter'];
		$calls = [];
		$expected = [];
		$line = 8;
		foreach ($kept as $name => $members) {
			$class = 'Kept' . ucfirst($name);
			$calls[$class] = ['attach'];
			$this->project->write('src/' . $class . '.php', "<?php declare(strict_types = 1);\n\nfinal class " . $class
				. "\n{\n\n\tprivate object \$child;\n\n\t" . $members . "\n\n\tpublic function attach(): void\n\t{\n"
				. "\t\tforeach (\$this->items as \$item) {\n\t\t\t\$item['" . $name . "'] = \$this->child;\n\t\t}\n\t}\n\n}\n");
			$expected[] = in_array($name, $certain, true)
				? self::certain('KeptPresenter', $line, $name)
				: self::possible('KeptPresenter', $line, $name, $class . '::attach() adds it');
			$line++;
		}

		$this->project->writeCalls('src/calls.php', $calls);
		$this->project->write('src/autoload.php', self::AUTOLOAD);
		$this->writeReads('KeptPresenter', array_keys($kept));
		foreach ([[], [$this->project->path('src/KeptPresenter.php')]] as $only) {
			self::assertSame($expected, $this->reads('KeptPresenter', $only));
		}
	}

	/**
	 * @param list<string> $only
	 * @return list<string> the findings of the presenter
	 */
	private function reads(string $class, array $only): array
	{
		return array_values(array_filter(
			$this->findings($only),
			static fn (string $finding): bool => strpos($finding, $class . '.php:') === 0,
		));
	}

	/**
	 * A presenter reading the children, the first on line 8.
	 *
	 * @param list<string> $names
	 */
	private function writeReads(string $class, array $names): void
	{
		$reads = '';
		foreach ($names as $name) {
			$reads .= "\t\t\$this['" . $name . "']->getName();\n";
		}

		$this->project->write('src/' . $class . '.php', "<?php declare(strict_types = 1);\n\nfinal class " . $class
			. " extends Nette\\Application\\UI\\Presenter\n{\n\tpublic function actionDefault(): void\n\t{\n\n"
			. $reads . "\t}\n\n}\n");
	}

	private static function possible(string $class, int $line, string $name, string $reason): string
	{
		return sprintf(
			"%s.php:%d Component '%s' may not exist on %s. | The container may hold children the analysis does not name:"
				. " %s. Check isset(\$container['%s']) before reading it.",
			$class,
			$line,
			$name,
			$class,
			$reason,
			$name,
		);
	}

	private static function certain(string $class, int $line, string $name): string
	{
		return sprintf(
			"%s.php:%d Component '%s' does not exist on %s. | No path holds it here, and %s declares no"
				. ' createComponent%s().',
			$class,
			$line,
			$name,
			$class,
			$class,
			ucfirst($name),
		);
	}

	/**
	 * @param list<string> $only
	 * @param 'open'|'closed' $projectType
	 * @param array<string, mixed> $parameters
	 * @return list<string>
	 */
	private function findings(array $only, string $projectType = 'closed', array $parameters = []): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => $projectType,
			] + $parameters,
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
