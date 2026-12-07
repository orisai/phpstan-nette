<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

// A read of a component no first-party code adds is certain; an add appearing in a file the reading file never read (a new
// file or an edit of one the index keeps), or a subclass declaring the factory, makes it possible on a warm run as on a
// cold one, and going away makes it certain again; so does a written class becoming a component. The reading file is not
// analysed again: its pending read is restored from the result cache and judged at the end of the run.
final class ComponentAddsInvalidationTest extends LatteInvalidationMatrixCase
{

	private const CERTAIN = 'ScratchAddPresenter.php:8 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'outside' does not exist on ScratchAddPresenter.";

	private const POSSIBLY = 'ScratchAddPresenter.php:8 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Component 'outside' may not exist on ScratchAddPresenter.";

	// PHPStan's own report of a closed project on the harness's control.
	private const UNUSED_TYPE = 'ScratchControl.php:6 :: return.unusedType :: Method ScratchControl::formatTemplateClass() never'
		. ' returns null so it can be removed from the return type.';

	private const DEAD_WIRE = 'ScratchAddWiring.php:6 :: shipmonk.deadMethod :: Unused ScratchAddWiring::wire';

	private const NOT_ACCEPTED = 'ScratchAddWiring.php:8 :: offsetAssign.valueType :: '
		. 'ScratchAddPresenter does not accept ScratchAddValue.';

	public function testAnAddInAnUnrelatedFileOpensTheReadAndItsRemovalClosesIt(): void
	{
		$this->assertScenario(
			'component-adds-outside',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddWiring.php',
						self::wiringSource(),
					),
					'expect' => [self::POSSIBLY, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddWiring.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('ScratchAddWiring.php'),
					'expect' => [self::CERTAIN],
					'reanalysed' => [],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddChild.php', self::childSource());
			},
			[self::CERTAIN],
		);
	}

	public function testAnAddWrittenIntoAFileTheIndexKeepsOpensTheReadAndItsRemovalClosesIt(): void
	{
		$this->assertScenario(
			'component-adds-edited',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddWiring.php',
						self::wiringSource(),
					),
					'expect' => [self::POSSIBLY, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddWiring.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddWiring.php',
						self::idleWiringSource(),
					),
					'expect' => [self::CERTAIN, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddWiring.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddChild.php', self::childSource());
				$scenario->write('ScratchAddWiring.php', self::idleWiringSource());
			},
			[self::CERTAIN, self::DEAD_WIRE],
		);
	}

	public function testAWrittenClassBecomingAComponentOpensTheReadAndBackClosesIt(): void
	{
		$this->assertScenario(
			'component-adds-value',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddValue.php',
						self::valueSource(' extends Nette\Application\UI\Control'),
					),
					'expect' => [self::POSSIBLY, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddValue.php', 'ScratchAddWiring.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddValue.php',
						self::valueSource(''),
					),
					'expect' => [self::CERTAIN, self::DEAD_WIRE, self::NOT_ACCEPTED],
					'reanalysed' => ['ScratchAddValue.php', 'ScratchAddWiring.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddValue.php', self::valueSource(''));
				$scenario->write('ScratchAddWiring.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddWiring
{

	public function wire(ScratchAddPresenter $presenter): void
	{
		$presenter['outside'] = new ScratchAddValue();
	}

}

PHP);
			},
			[self::CERTAIN, self::DEAD_WIRE, self::NOT_ACCEPTED],
		);
	}

	public function testASubclassDeclaringTheFactoryOpensTheReadOfAProject(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'component-adds-subclass',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddSubclass.php',
						self::subclassSource(),
					),
					'expect' => [self::POSSIBLY, self::UNUSED_TYPE],
					// The presenter's read rests on whether a class extends it (ChildExistence::openness()).
					'reanalysed' => ['ScratchAddPresenter.php', 'ScratchAddSubclass.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'ScratchAddSubclass.php',
					),
					'expect' => [self::CERTAIN, self::UNUSED_TYPE],
					'reanalysed' => ['ScratchAddPresenter.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource(''));
				$scenario->write('ScratchAddChild.php', self::childSource());
			},
			[self::CERTAIN, self::UNUSED_TYPE],
		);
	}

	// In a project a constructor's parameter is what its calls pass: a grid forwarding its `$parent` to a vendor grid
	// adds itself only to the containers the calls name, and the value of a long call chain or of several assignments is
	// typed to the end, so a vendor event array, a string handed to a vendor setter and a flash message are no reasons.
	public function testAConstructorParameterOpensOnlyTheContainersItsCallsPass(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'component-adds-constructor-calls',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddGridUser.php',
						self::gridUserSource('$presenter'),
					),
					'expect' => [self::POSSIBLY, self::UNUSED_TYPE],
					'reanalysed' => ['ScratchAddGridUser.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddGridUser.php',
						self::gridUserSource('null'),
					),
					'expect' => [self::CERTAIN, self::UNUSED_TYPE],
					'reanalysed' => ['ScratchAddGridUser.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddChild.php', self::childSource());
				$scenario->write('ScratchAddGrid.php', self::gridSource());
				$scenario->write('ScratchAddGridUser.php', self::gridUserSource('null'));
			},
			[self::CERTAIN, self::UNUSED_TYPE],
		);
	}

	// In a project a method nothing calls adds nothing (ruling R2 of 2026-11-26): a call of it appearing in another file
	// makes the read possible on a warm run as on a cold one, without the reading file or the method's file analysed
	// again, and its removal makes the read certain again.
	public function testACallOfAMethodNothingCalledOpensTheReadAndItsRemovalClosesIt(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'component-adds-called',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddCaller.php',
						self::callerSource(),
					),
					'expect' => [self::POSSIBLY, self::UNUSED_TYPE],
					'reanalysed' => ['ScratchAddCaller.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('ScratchAddCaller.php'),
					'expect' => [self::CERTAIN, self::DEAD_WIRE, self::UNUSED_TYPE],
					'reanalysed' => [],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddChild.php', self::childSource());
				$scenario->write('ScratchAddWiring.php', self::wiringSource());
			},
			[self::CERTAIN, self::DEAD_WIRE, self::UNUSED_TYPE],
		);
	}

	private static function callerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

function scratchAddCall(ScratchAddWiring $wiring, ScratchAddPresenter $presenter): void
{
	$wiring->wire($presenter);
}

PHP;
	}

	private static function gridSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddGrid extends Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorGrid
{

	public function __construct(?Nette\ComponentModel\IContainer $parent = null, ?string $name = null)
	{
		parent::__construct($parent, $name);
	}

}

PHP;
	}

	private static function gridUserSource(string $parent): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Adds\VendorSheet;

final class ScratchAddGridUser extends Nette\Application\UI\Control
{

	public function render(ScratchAddPresenter \$presenter, ScratchAddChild \$child): void
	{
		\$this->build(\$presenter, \$child);
	}

	private function build(ScratchAddPresenter \$presenter, ScratchAddChild \$child): void
	{
		\$grid = new ScratchAddGrid();
		\$grid->setRemember(false)->setRemember(true)->setRemember(false)->setRemember(true)->onRender[] = static function (): void {
		};
		\$grid->addAction('a')->setIcon('i')->setTitle('t')->setIcon('j')->onClick[] = static function (): void {
		};
		new ScratchAddGrid(\$child, 'grid');
		new ScratchAddGrid($parent, 'grid');
		\$this->getPresenter()->flashMessage('Saved.');
		\$sheet = new VendorSheet();
		\$rows = \$sheet->rows();
		\$first = \$rows[0];
		\$copy = \$first;
		foreach (\$copy as \$value) {
			\$sheet->setValue(\$value);
		}
	}

}

PHP;
	}

	private static function presenterSource(string $modifier): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

{$modifier}class ScratchAddPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['outside']->getName();
	}

}

PHP;
	}

	private static function childSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddChild extends Nette\Application\UI\Control
{

}

PHP;
	}

	private static function wiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddWiring
{

	public function wire(ScratchAddPresenter $presenter): void
	{
		$presenter->addComponent(new ScratchAddChild(), 'outside');
	}

}

PHP;
	}

	private static function idleWiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddWiring
{

	public function wire(ScratchAddPresenter $presenter): void
	{
		$presenter->getName();
	}

}

PHP;
	}

	private static function valueSource(string $extends): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchAddValue{$extends}
{

}

PHP;
	}

	private static function subclassSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddSubclass extends ScratchAddPresenter
{

	protected function createComponentOutside(): ScratchAddChild
	{
		return new ScratchAddChild();
	}

}

PHP;
	}

}
