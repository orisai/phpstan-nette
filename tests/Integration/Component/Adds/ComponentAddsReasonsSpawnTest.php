<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function str_replace;
use function strpos;
use const PHP_VERSION_ID;

/**
 * What may add a child to an object of a class in a project: an add or a hand-over counts only where the receiver or
 * the handed value may be of the class by its type.
 */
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
		$this->project->writeCalls(
			'src/calls.php',
			['ReasonUser' => ['chained', 'assigned', 'flashed', 'child', 'handed', 'passed', 'untyped']],
		);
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

	public function testAFluentCallOnAChildKeepsTheMarkOnlyWhereItReturnsThis(): void
	{
		$this->project->writeCalls('src/calls.php', ['FluentHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/FluentPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FluentPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$this->project->write('src/FluentWidget.php', <<<'PHP'
<?php declare(strict_types = 1);

class FluentWidget extends Nette\Application\UI\Control
{

	public function tagged(): Nette\Application\UI\Control
	{
		if ($this->getName() === null) {
			return $this;
		}

		return $this;
	}

	public function copied(): Nette\Application\UI\Control
	{
		return clone $this;
	}

}

PHP);
		$holder = static fn (string $hand): string => <<<PHP
<?php declare(strict_types = 1);

final class FluentHolder extends Nette\Application\UI\Control
{

	protected function createComponentWidget(): FluentWidget
	{
		return new FluentWidget();
	}

	protected function createComponentForm(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addText('x');

		return \$form;
	}

	public function hand(): void
	{
		(new Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet())->setValue($hand);
	}

}

PHP;
		$certain = "FluentPresenter.php:8 Component 'outside' does not exist on FluentPresenter. | No path holds it here,"
			. ' and FluentPresenter declares no createComponentOutside().';
		$possibly = "FluentPresenter.php:8 Component 'outside' may not exist on FluentPresenter. | The container may"
			. ' hold children the analysis does not name: FluentHolder::hand() hands it to'
			. ' Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue(), which the analysis does not read.'
			. " Check isset(\$container['outside']) before reading it.";
		$hands = [
			['$this[\'widget\']->tagged()', $certain],
			['$this[\'widget\']->tagged()->tagged()', $certain],
			['$this[\'widget\']->copied()', $possibly],
			['$this->getComponent(\'widget\', false) ?? null', $certain],
		];
		$hands[] = ['$this[\'form\'][\'x\']->setOption(\'a\', 1)', $certain];
		if (PHP_VERSION_ID >= 80_000) {
			$hands[] = ['$this->getComponent(\'widget\', false)?->tagged()', $certain];
			$hands[] = ['$this[\'form\'][\'x\']?->setOption(\'a\', 1)', $certain];
			$hands[] = ['$this->getComponent(\'form\')->getComponent(\'x\', false)?->setOption(\'a\', 1)', $certain];
		}

		foreach ($hands as [$hand, $expected]) {
			$this->project->write('src/FluentHolder.php', $holder($hand));
			foreach ([[], [$this->project->path('src/FluentPresenter.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $hand);
			}
		}
	}

	/**
	 * A known subclass overriding the fluent method not to return `$this` breaks the mark for a call on the base type;
	 * one returning `$this` keeps it. Both tiers.
	 */
	public function testAKnownOverrideNotReturningThisBreaksTheFluentMark(): void
	{
		$this->project->writeCalls('src/calls.php', ['FluentHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/FluentPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FluentPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$this->project->write('src/FluentWidget.php', <<<'PHP'
<?php declare(strict_types = 1);

class FluentWidget extends Nette\Application\UI\Control
{

	public function tagged(): Nette\Application\UI\Control
	{
		return $this;
	}

}

PHP);
		$this->project->write('src/FluentHolder.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FluentHolder extends Nette\Application\UI\Control
{

	protected function createComponentWidget(): FluentWidget
	{
		return new FluentWidget();
	}

	public function hand(): void
	{
		(new Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet())->setValue($this['widget']->tagged());
	}

}

PHP);
		$override = static fn (string $returned): string => <<<PHP
<?php declare(strict_types = 1);

final class CopyingWidget extends FluentWidget
{

	public function tagged(): Nette\\Application\\UI\\Control
	{
		return {$returned};
	}

}

PHP;
		$certain = "FluentPresenter.php:8 Component 'outside' does not exist on FluentPresenter. | No path holds it here,"
			. ' and FluentPresenter declares no createComponentOutside().';
		$possibly = "FluentPresenter.php:8 Component 'outside' may not exist on FluentPresenter. | The container may"
			. ' hold children the analysis does not name: FluentHolder::hand() hands it to'
			. ' Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue(), which the analysis does not read.'
			. " Check isset(\$container['outside']) before reading it.";
		foreach ([['clone $this', $possibly], ['$this', $certain]] as [$returned, $expected]) {
			$this->project->write('src/CopyingWidget.php', $override($returned));
			foreach ([[], [$this->project->path('src/FluentPresenter.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $returned);
			}
		}
	}

	/**
	 * A call of a value hands only its arguments, each judged by its own type whatever the callable's declared
	 * signature. Both tiers.
	 */
	public function testACallOfACallableHandsItsArgumentsByTheirTypes(): void
	{
		$this->project->writeCalls('src/calls.php', ['CallbackHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/CallbackPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class CallbackPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$holder = static fn (string $arguments): string => <<<PHP
<?php declare(strict_types = 1);

final class CallbackHolder
{

	/**
	 * @param callable(Nette\\Forms\\Container, Nette\\ComponentModel\\IContainer): void \$callback
	 */
	public function hand(callable \$callback, Nette\\Forms\\Controls\\SubmitButton \$button, Nette\\Forms\\Container \$container): void
	{
		\$parent = \$button->getParent();
		assert(\$parent !== null);
		\$callback({$arguments});
	}

}

PHP;
		$certain = "CallbackPresenter.php:8 Component 'outside' does not exist on CallbackPresenter. | No path holds it"
			. ' here, and CallbackPresenter declares no createComponentOutside().';
		$possibly = "CallbackPresenter.php:8 Component 'outside' may not exist on CallbackPresenter. | The container may"
			. ' hold children the analysis does not name: CallbackHolder::hand() hands it to a call the analysis cannot'
			. " resolve, which the analysis does not read. Check isset(\$container['outside']) before reading it.";
		$cases = [
			['$container, $button', $certain],
			['$container, $parent', $certain],
			['$container, $button->getForm()->getParent()', $possibly],
		];
		foreach ($cases as [$arguments, $expected]) {
			$this->project->write('src/CallbackHolder.php', $holder($arguments));
			foreach ([[], [$this->project->path('src/CallbackPresenter.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $arguments);
			}
		}
	}

	/**
	 * The parent of a form control, of a child of a form container and of a container that cannot be a form is a form
	 * container; the parent of a form may be a presenter. Both tiers.
	 */
	public function testTheParentOfAFormPartIsAFormPart(): void
	{
		$this->project->writeCalls('src/calls.php', ['ParentHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/ParentPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ParentPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$this->project->write('src/RowContainer.php', <<<'PHP'
<?php declare(strict_types = 1);

class RowContainer extends Nette\Forms\Container
{

}

PHP);
		$this->project->write('src/ControlPart.php', <<<'PHP'
<?php declare(strict_types = 1);

interface ControlPart extends Nette\Forms\Control, Nette\ComponentModel\IComponent
{

}

PHP);
		$holder = static fn (string $hand, string $given = '$parent'): string => <<<PHP
<?php declare(strict_types = 1);

final class ParentHolder extends Nette\\Application\\UI\\Control
{

	protected function createComponentForm(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addText('x');

		return \$form;
	}

	public function hand(
		Nette\\Forms\\Controls\\SubmitButton \$button,
		ControlPart \$control,
		Nette\\Application\\UI\\Form \$form,
		Nette\\Forms\\Container \$container,
		RowContainer \$row
	): void
	{
		\$parent = $hand;
		assert(\$parent !== null);
		(new Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet())->setValue($given);
	}

}

PHP;
		$certain = "ParentPresenter.php:8 Component 'outside' does not exist on ParentPresenter. | No path holds it here,"
			. ' and ParentPresenter declares no createComponentOutside().';
		$possibly = "ParentPresenter.php:8 Component 'outside' may not exist on ParentPresenter. | The container may hold"
			. ' children the analysis does not name: ParentHolder::hand() hands it to'
			. ' Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue(), which the analysis does not read.'
			. " Check isset(\$container['outside']) before reading it.";
		$hands = [
			['$button->getParent()', $certain],
			['$button->parent', $certain],
			['$button->getParent()->getParent()', $possibly],
			['$button->parent->parent', $possibly],
			['$this[\'form\'][\'x\']->getParent()', $certain],
			['$row->getParent()', $certain],
			['$button->lookup(RowContainer::class)', $certain],
			['$button->lookup(Nette\\Forms\\Container::class)', $certain],
			['$control->getParent()', $possibly],
			['$form->getParent()', $possibly],
			['$container->getParent()', $possibly],
			['$button->getForm()->getParent()', $possibly],
			['$button->lookup(Nette\\Application\\UI\\Presenter::class)', $possibly],
		];
		foreach ($hands as [$hand, $expected]) {
			$this->project->write('src/ParentHolder.php', $holder($hand));
			foreach ([[], [$this->project->path('src/ParentPresenter.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $hand . ' ' . ($only === [] ? 'all' : 'one'));
			}
		}

		// PHPStan types the private property and what is read from it as an error.
		$this->project->write('src/ParentHolder.php', $holder('$button->parent', '$button->parent->parent'));
		foreach ([[], [$this->project->path('src/ParentPresenter.php')]] as $only) {
			self::assertSame([$possibly], $this->findings($only), $only === [] ? 'all' : 'one');
		}
	}

	/**
	 * Handing a child of a form container to unread code is no reason for a control, while a child of a control is.
	 * Both tiers.
	 */
	public function testAChildOfAFormIsAFormPart(): void
	{
		$this->project->writeCalls('src/calls.php', ['PartHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/PartControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PartControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$holder = static fn (string $hand): string => <<<PHP
<?php declare(strict_types = 1);

final class PartHolder extends Nette\\Application\\UI\\Control
{

	protected function createComponentForm(): Nette\\Application\\UI\\Form
	{
		return new Nette\\Application\\UI\\Form();
	}

	public function hand(string \$name): void
	{
		(new Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet())->setValue($hand);
	}

}

PHP;
		$certain = "PartControl.php:8 Component 'outside' does not exist on PartControl. | No path holds it here, and"
			. ' PartControl declares no createComponentOutside().';
		$possibly = "PartControl.php:8 Component 'outside' may not exist on PartControl. | The container may hold"
			. ' children the analysis does not name: PartHolder::hand() hands it to'
			. ' Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue(), which the analysis does not read.'
			. " Check isset(\$container['outside']) before reading it.";
		$hands = [
			['$this[\'form\']->getComponent($name)', $certain],
			['$this->getComponent(\'form\')[$name]', $certain],
			['$this->getComponent($name)', $possibly],
		];
		foreach ($hands as [$hand, $expected]) {
			$this->project->write('src/PartHolder.php', $holder($hand));
			foreach ([[], [$this->project->path('src/PartControl.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $hand);
			}
		}
	}

	/**
	 * A static call on an expression naming a class runs the method of the classes PHPStan types it as; the syntactic
	 * tier keeps the call as one it cannot type.
	 */
	public function testAStaticCallOnAVariableClassRunsThatClassesMethod(): void
	{
		$this->project->writeCalls('src/calls.php', ['StaticHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/StaticPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class StaticPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$this->project->write('src/StaticMaker.php', <<<'PHP'
<?php declare(strict_types = 1);

final class StaticMaker
{

	public static function make(Nette\Application\UI\Presenter $presenter): void
	{
		$presenter->getName();
	}

}

PHP);
		$holder = static fn (string $parameter): string => <<<PHP
<?php declare(strict_types = 1);

final class StaticHolder
{

	{$parameter}
	public function hand(\$maker, StaticPresenter \$presenter): void
	{
		\$maker::make(\$presenter);
	}

}

PHP;
		$certain = "StaticPresenter.php:8 Component 'outside' does not exist on StaticPresenter. | No path holds it here,"
			. ' and StaticPresenter declares no createComponentOutside().';
		$possibly = "StaticPresenter.php:8 Component 'outside' may not exist on StaticPresenter. | The container may"
			. ' hold children the analysis does not name: StaticHolder::hand() hands it to a static call on a class the'
			. " analysis cannot type, which the analysis does not read. Check isset(\$container['outside']) before reading it.";
		$cases = [
			['/** @param StaticMaker $maker */', $certain],
			['/** @param class-string<StaticMaker> $maker */', $certain],
			['/** @param string $maker */', $possibly],
		];
		foreach ($cases as [$parameter, $typed]) {
			$this->project->write('src/StaticHolder.php', $holder($parameter));
			self::assertSame([$typed], $this->findings([]), $parameter);
			self::assertSame(
				[$possibly],
				$this->findings([$this->project->path('src/StaticPresenter.php')]),
				$parameter,
			);
		}
	}

	/**
	 * A call of a method the receiver's type does not declare runs the methods of that name the classes outside
	 * first-party code may give the receiver. Both tiers.
	 */
	public function testACallOfAMethodTheReceiversTypeDoesNotDeclareRunsItsImplementations(): void
	{
		$this->project->writeCalls('src/calls.php', ['SelectPresenter' => ['handleCity']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/FirstPartyPicker.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FirstPartyPicker extends Nette\Forms\Controls\BaseControl
{

	/**
	 * @param object|array<mixed> $items
	 */
	public function firstItems($items): self
	{
		return $this;
	}

}

PHP);
		$presenter = static fn (string $method): string => <<<PHP
<?php declare(strict_types = 1);

final class SelectPresenter extends Nette\\Application\\UI\\Presenter
{

	public function actionDefault(): void
	{
		\$this['signup']->getName();
	}

	public function handleCity(): void
	{
		\$this->invalidateAddressSelect(['street' => static fn (\$value): array => [\$value => \$value]]);
	}

	protected function createComponentProfileForm(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addSelect('street', 'Street');

		return \$form;
	}

	/**
	 * @param array<mixed>|null \$forwardEl
	 */
	private function invalidateAddressSelect(\$forwardEl = null): void
	{
		foreach (\$forwardEl ?? [] as \$key => \$element) {
			if (\$element instanceof Closure) {
				\$tmpArr = \$element(1);
				\$this['profileForm'][\$key]->{$method}(\$tmpArr);
			}
		}
	}

}

PHP;
		$certain = "SelectPresenter.php:8 Component 'signup' does not exist on SelectPresenter. | No path holds it here,"
			. ' and SelectPresenter declares no createComponentSignup().';
		$possibly = "SelectPresenter.php:8 Component 'signup' may not exist on SelectPresenter. | The container may"
			. ' hold children the analysis does not name: SelectPresenter::invalidateAddressSelect() hands it to'
			. ' Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorPicker::pickItems(), which the analysis does not'
			. " read. Check isset(\$container['signup']) before reading it.";
		$cases = [
			['setItems', $certain],
			['firstItems', $certain],
			['pickList', $certain],
			['nothingDeclaresIt', $certain],
			['pickItems', $possibly],
		];
		foreach ($cases as [$method, $expected]) {
			$this->project->write('src/SelectPresenter.php', $presenter($method));
			foreach ([[], [$this->project->path('src/SelectPresenter.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $method);
			}
		}
	}

	/**
	 * func_get_args() counts as untyped parameters, evidence only where the body shows a component: forwarding them to
	 * a callable unpacked is no reason. Both tiers.
	 */
	public function testTheArgumentsOfAFunctionLikeAreItsUntypedParameters(): void
	{
		$this->project->writeCalls('src/calls.php', ['ForwardingGridControl' => ['prepare']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/ForwardedPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ForwardedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['signup']->getName();
	}

}

PHP);
		$grid = static fn (string $forward): string => <<<PHP
<?php declare(strict_types = 1);

use Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet;

abstract class ForwardingGridControl extends Nette\\Application\\UI\\Control
{

	public function prepare(VendorSheet \$sheet): void
	{
		\$sheet->each(static function (array \$filters) use (\$sheet): void {
			foreach (\$filters as \$cb) {
				\$sheet->each(function () use (\$cb): void {
					\$args = func_get_args();
					if (is_numeric(\$args[1] ?? null)) {
						\$args[1] = (int) \$args[1];
					}

					{$forward}
				});
			}
		});
	}

	/**
	 * @return list<mixed>
	 */
	abstract protected function others(): array;

}

PHP;
		$certain = "ForwardedPresenter.php:8 Component 'signup' does not exist on ForwardedPresenter. | No path holds it"
			. ' here, and ForwardedPresenter declares no createComponentSignup().';
		$possibly = "ForwardedPresenter.php:8 Component 'signup' may not exist on ForwardedPresenter. | The container may"
			. ' hold children the analysis does not name: a closure in ForwardingGridControl::prepare{closure}() hands it'
			. ' to a call the analysis cannot resolve, which the analysis does not read. Check'
			. " isset(\$container['signup']) before reading it.";
		$cases = [
			['$cb(...$args);', $certain],
			['$cb(func_get_arg(0));', $certain],
			['$cb(...func_get_args());', $certain],
			['$args[] = new Nette\\Application\\UI\\Form(); $cb(...$args);', $possibly],
			['$cb(...$this->others());', $possibly],
		];
		foreach ($cases as [$forward, $expected]) {
			$this->project->write('src/ForwardingGridControl.php', $grid($forward));
			foreach ([[], [$this->project->path('src/ForwardedPresenter.php')]] as $only) {
				self::assertSame([$expected], $this->findings($only), $forward);
			}
		}
	}

	/**
	 * A variable depending on itself through element reads stays data however deep; through a call it stays unknown, a
	 * reason in a component class. Both tiers.
	 */
	public function testASelfDependentValueTakesItsOtherOrigins(): void
	{
		$this->project->writeCalls('src/calls.php', ['LoopHolder' => ['hand']]);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/LoopControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class LoopControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this['outside']->getName();
	}

}

PHP);
		$holder = static fn (string $body): string => <<<PHP
<?php declare(strict_types = 1);

final class LoopHolder extends Nette\\Application\\UI\\Control
{

	public function hand(Nette\\Forms\\Form \$form, Nette\\Forms\\Container \$x): void
	{
		$body
	}

}

PHP;
		$certain = "LoopControl.php:8 Component 'outside' does not exist on LoopControl. | No path holds it here, and"
			. ' LoopControl declares no createComponentOutside().';
		$sheet = '(new Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet())';
		$cases = [
			[
				'$values = $form->getValues(); $values = $values[\'filter\'];'
					. ' foreach ($values as $value) { foreach ($value as $inner) { ' . $sheet . '->setValue($inner); } }',
				$certain,
			],
			[
				'foreach ([1, 2] as $i) { $x = $x->getParent(); } ' . $sheet . '->setValue($x);',
				"LoopControl.php:8 Component 'outside' may not exist on LoopControl.",
			],
		];
		foreach ($cases as [$body, $expected]) {
			$this->project->write('src/LoopHolder.php', $holder($body));
			foreach ([[], [$this->project->path('src/LoopControl.php')]] as $only) {
				$findings = $this->findings($only);
				self::assertCount(1, $findings, $body);
				self::assertStringStartsWith($expected, $findings[0], $body);
			}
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
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'] . ' | '
					. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			}
		}

		return $findings;
	}

}
