<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use OriPhpstan\Nette\Component\ComponentExistenceRule;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

/**
 * @extends RuleTestCase<JudgedRule>
 */
class ComponentExistenceRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../Doubles/Component/Existence';

	private const RUNS_FACTORY = 'The check runs the factory itself, so it holds the component afterwards on every path.';

	protected function getRule(): Rule
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);
		$children = self::getContainer()->getService('orisai.nette.component.children');
		assert($children instanceof ComponentChildren);
		$existence = self::getContainer()->getService('orisai.nette.component.childExistence');
		assert($existence instanceof ChildExistence);

		return new JudgedRule(
			new ComponentExistenceRule(
				TestGuard::of(self::getContainer()),
				$tracer,
				$children,
				self::getContainer()->getByType(ReflectionProvider::class),
				$existence,
				true,
			),
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

	public function testAnEmptyIsJudgedAsAnIsset(): void
	{
		$owner = 'Tests\OriPhpstan\Nette\Doubles\Component\Existence\EmptyCheckedControl';
		$never = 'No path holds it here, and no factory creates it.';
		$this->analyse([self::Fixtures . '/EmptyCheckedControl.php'], [
			["Component 'grid' in isset() always exists on $owner.", 19, self::RUNS_FACTORY],
			["Component 'grid' in empty() always exists on $owner.", 19, self::RUNS_FACTORY],
			["Component 'nope' in isset() never exists on Nette\\Application\\UI\\Control.", 21, $never],
			["Component 'nope' in empty() never exists on Nette\\Application\\UI\\Control.", 21, $never],
		]);
	}

	/** A child its detached callback puts back into the container may be there after the removal. */
	public function testAChildPutBackByItsDetachedCallback(): void
	{
		$possibly = 'Component \'child\' may not exist on Nette\Application\UI\Control.';
		$somePaths = 'It is added on some paths only. Check isset($container[\'child\']) before reading it.';
		$this->analyse([self::Fixtures . '/PutBackChildControl.php'], [
			[$possibly, 22, $somePaths],
			[$possibly, 35, $somePaths],
			// aRemovedChildIsCounted(): the callback changes no component
			[
				'Component \'child\' does not exist on Nette\Application\UI\Control.',
				47,
				'No path holds it here, and Nette\Application\UI\Control declares no createComponentChild().',
			],
		]);
	}

	public function testReadsOfChildrenTheTreeDoesNotHold(): void
	{
		$namespace = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\';
		$presenter = $namespace . 'ExistencePresenter';
		$outside = $namespace . 'OutsideAddedPresenter';
		$dynamic = $namespace . 'DynamicallyAddedControl';
		$open = 'The container may hold children the analysis does not name: ';
		$control = 'Nette\\Application\\UI\\Control';
		$never = 'No path holds it here, and no factory creates it.';
		$subclassed = $namespace . 'SubclassedPresenter';
		$this->analyse(
			[
				self::Fixtures . '/ExistencePresenter.php',
				self::Fixtures . '/ExistenceControl.php',
				self::Fixtures . '/OutsideAddedPresenter.php',
				self::Fixtures . '/OutsideAdder.php',
				self::Fixtures . '/DynamicallyAddedControl.php',
				self::Fixtures . '/SubclassedPresenter.php',
				self::Fixtures . '/OverriddenControl.php',
			],
			[
				[
					// An open project reads a concrete class strictly: what only a subclass declares is not its child.
					"Component 'any' does not exist on {$namespace}OverriddenControl.",
					12,
					"No path holds it here, and {$namespace}OverriddenControl declares no createComponentAny().",
				],
				[
					"Component 'dynamic' may not exist on $dynamic.",
					12,
					$open . $dynamic . '::add() adds a child under a name that is not a literal' . self::check(
						'dynamic',
					),
				],
				[
					"Component 'outside' may not exist on $outside.",
					12,
					$open . $namespace . 'OutsideAdder::wire() adds it' . self::check('outside'),
				],
				[
					"Component 'own' does not exist on $subclassed.",
					12,
					"No path holds it here, and $subclassed declares no createComponentOwn().",
				],
				[
					"Component 'formed' may not exist on $outside.",
					13,
					$open . $namespace . 'OutsideAdder::wire() creates a form adding itself to it' . self::check(
						'formed',
					),
				],
				[
					"Component 'inherited' does not exist on $subclassed.",
					13,
					"No path holds it here, and $subclassed declares no createComponentInherited().",
				],
				[
					"Component 'nope' does not exist on {$namespace}ExistenceControl.",
					13,
					"No path holds it here, and {$namespace}ExistenceControl declares no createComponentNope().",
				],
				[
					"Component 'traited' does not exist on $subclassed.",
					14,
					"No path holds it here, and $subclassed declares no createComponentTraited().",
				],
				[
					"Component 'never' does not exist on $outside.",
					14,
					"No path holds it here, and $outside declares no createComponentNever().",
				],
				[
					"Component 'nope' does not exist on $presenter.",
					25,
					"No path holds it here, and $presenter declares no createComponentNope().",
				],
				[
					"Component 'nope' does not exist on $presenter.",
					26,
					"No path holds it here, and $presenter declares no createComponentNope().",
				],
				[
					"Component 'conditional' may not exist on $presenter.",
					28,
					'It is added on some paths only' . self::check('conditional'),
				],
				[
					"Component 'Grid' does not exist on $presenter.",
					29,
					'Nette resolves no factory for a name not starting with a lowercase letter, and no path holds it here.',
				],
				["Component 'nope' in isset() never exists on $presenter.", 34, $never],
				["Component 'other' in isset() never exists on $presenter.", 38, $never],
				["Component 'third' in offsetExists() never exists on $presenter.", 58, $never],
				[
					"Component 'missing' does not exist on $control.",
					67,
					"No path holds it here, and $control declares no createComponentMissing().",
				],
				[
					"Component 'sometimes' may not exist on $control.",
					77,
					'It is added on some paths only' . self::check('sometimes'),
				],
				[
					"Component 'held' does not exist on $control.",
					86,
					"No path holds it here, and $control declares no createComponentHeld().",
				],
				[
					// Later adds decide the child a factory created; a run of some files judges them per class.
					"Component 'inner' may not exist on $control.",
					91,
					$open . "the subclass {$namespace}OverridingControl overrides createComponent(); {$dynamic}::add()"
						. " adds a child under a name that is not a literal; {$namespace}LocalNamePresenter::__construct() adds a"
						. ' child under a name that is not a literal; others' . self::check('inner'),
				],
				["Component 'grid' in isset() always exists on $presenter.", 102, self::RUNS_FACTORY],
				["Component 'none' in isset() never exists on $control.", 107, $never],
				["Component 'grid' in offsetExists() always exists on $presenter.", 111, self::RUNS_FACTORY],
				["Component 'nope' in isset() never exists on $presenter.", 115, $never],
			],
		);
	}

	public function testAGuardOfAChildHoldsItInTheBranchEnteredOnItsOutcome(): void
	{
		$control = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\BranchOutcomes\\BranchOutcomesControl';
		$never = "No path holds it here, and $control declares no createComponentSometimes().";
		// The constructor's `if (!isset(...))` adds leave both names held; a guard holds across a call PHPStan forgets
		// it at; the false arm and a removal after the guard leave the name absent.
		$this->analyse([__DIR__ . '/../../Doubles/Component/BranchOutcomes/BranchOutcomesControl.php'], [
			[
				"Component 'sometimes' may not exist on $control.",
				29,
				'It is added on some paths only' . self::check('sometimes'),
			],
			["Component 'sometimes' does not exist on $control.", 43, $never],
			["Component 'sometimes' does not exist on $control.", 61, $never],
		]);
	}

	/**
	 * An arm the trace proves no path enters reports no read or check of a value the trace holds; arms refused on some
	 * paths only and findings resting on the name alone stay.
	 */
	public function testAnArmEveryPathIsRefusedReportsNoRead(): void
	{
		$control = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\BranchOutcomes\\RefusedArmsControl';
		$this->analyse([__DIR__ . '/../../Doubles/Component/BranchOutcomes/RefusedArmsControl.php'], [
			["Component 'held' in isset() always exists on $control.", 14, self::RUNS_FACTORY],
			["Component 'held' in offsetExists() always exists on $control.", 22, self::RUNS_FACTORY],
			[
				"Component 'missing' does not exist on $control.",
				34,
				"No path holds it here, and $control declares no createComponentMissing().",
			],
			["Component 'held' in isset() always exists on $control.", 41, self::RUNS_FACTORY],
			[
				"Component path 'in-' has an invalid segment ''.",
				42,
				'A component name must be a non-empty alphanumeric string.',
			],
			[
				"Component 'missing' in isset() never exists on $control.",
				51,
				'No path holds it here, and no factory creates it.',
			],
		]);
	}

	/**
	 * The right operand of `$this['x'] ?? …` and a `=== null` arm do not run where the child is held; with a foreign
	 * ArrayAccess, an array or a child held on some paths they may.
	 */
	public function testAReadOfAHeldChildNeverGivesNull(): void
	{
		$control = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\BranchOutcomes\\CoalescedReadControl';
		$never = static fn (string $factory): string => "No path holds it here, and $control declares no $factory().";
		$this->analyse([__DIR__ . '/../../Doubles/Component/BranchOutcomes/CoalescedReadControl.php'], [
			["Component 'fallback' does not exist on $control.", 38, $never('createComponentFallback')],
			["Component 'impossible' does not exist on $control.", 39, $never('createComponentImpossible')],
			[
				"Component 'someFallback' may not exist on $control.",
				40,
				'It is added on some paths only' . self::check('someFallback'),
			],
			[
				"Component 'foreignFallback' may not exist on $control.",
				41,
				'It is added on some paths only' . self::check('foreignFallback'),
			],
			[
				"Component 'arrayFallback' may not exist on $control.",
				42,
				'It is added on some paths only' . self::check('arrayFallback'),
			],
		]);
	}

	public function testAReadInsideATryCatchingWhatAMissingChildThrows(): void
	{
		$presenter = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\CaughtReadPresenter';
		$somePaths = 'It is added on some paths only' . self::check('conditional');
		$this->analyse(
			[self::Fixtures . '/CaughtReadPresenter.php'],
			[
				["Component 'conditional' may not exist on $presenter.", 72, $somePaths],
				["Component 'conditional' may not exist on $presenter.", 80, $somePaths],
				["Component 'conditional' may not exist on $presenter.", 88, $somePaths],
				["Component 'conditional' may not exist on $presenter.", 99, $somePaths],
				["Component 'conditional' may not exist on $presenter.", 104, $somePaths],
				[
					"Component 'nope' does not exist on $presenter.",
					111,
					"No path holds it here, and $presenter declares no createComponentNope().",
				],
				[
					"Component 'later' may not exist on $presenter.",
					115,
					'The container may hold children the analysis does not name: '
						. 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\CaughtReadAdder::wire() adds it'
						. self::check('later'),
				],
			],
		);
	}

	public function testNamesHeldInLocals(): void
	{
		$presenter = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\LocalNamePresenter';
		$written = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\LocalNameWrittenPresenter';
		$open = 'The container may hold children the analysis does not name: a child is added under a name that is not a '
			. 'literal; a method running after the constructor may add a child';
		$this->analyse([self::Fixtures . '/LocalNamePresenter.php'], [
			["Component 'first' may not exist on $presenter.", 39, 'It is added on some paths only' . self::check(
				'first',
			)],
			["Component 'second' may not exist on $presenter.", 40, 'It is added on some paths only' . self::check(
				'second',
			)],
			["Component 'typed' may not exist on $written.", 63, $open . self::check('typed')],
			["Component 'nope' may not exist on $written.", 64, $open . self::check('nope')],
		]);
	}

	public function testBailOuts(): void
	{
		$this->analyse([self::Fixtures . '/BailOutControl.php'], []);
	}

	public function testNumericNames(): void
	{
		$control = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\NumericNamesControl';
		$noFactory = 'Nette resolves no factory for a name not starting with a lowercase letter, and no path holds it here.';
		$this->analyse([self::Fixtures . '/NumericNamesControl.php'], [
			["Component '1' does not exist on $control.", 23, $noFactory],
			["Component '1' does not exist on $control.", 24, $noFactory],
			["Component '02' does not exist on $control.", 25, $noFactory],
		]);
	}

	public function testACertainReadNamesWhatPHPStanReportsNextOnIt(): void
	{
		$container = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\FollowUpContainer';
		$never = "No path holds it here, and $container declares no createComponentNope().";
		$this->analyse([self::Fixtures . '/FollowUpContainer.php'], [
			[
				"Component 'nope' does not exist on $container.",
				27,
				$never . ' PHPStan\'s own error on this line, the call of the undefined method'
					. ' Nette\\ComponentModel\\IComponent::foo(), follows from this one: a read of a child no path holds is typed'
					. ' IComponent.',
			],
			[
				"Component 'nope' does not exist on $container.",
				28,
				$never . ' PHPStan\'s own error on this line, the access to the undefined property'
					. ' Nette\\ComponentModel\\IComponent::$name, follows from this one: a read of a child no path holds is typed'
					. ' IComponent.',
			],
			["Component 'nope' does not exist on $container.", 29, $never],
		]);
	}

	private static function check(string $name): string
	{
		return ". Check isset(\$container['$name']) before reading it.";
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [
			dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-existence.neon',
		];
	}

}
