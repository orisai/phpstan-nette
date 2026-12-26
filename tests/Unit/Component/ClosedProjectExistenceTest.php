<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use Nette\Utils\FileSystem;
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
use function implode;

/**
 * A read of a child a non-final class does not hold, in a closed project: with no class extending it, the finding says
 * no subclass may declare the factory.
 *
 * @extends RuleTestCase<JudgedRule>
 */
final class ClosedProjectExistenceTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\\OriPhpstan\\Nette\\Unit\\Component\\ClosedProjectExistence\\';

	public function testAReadOfAChildNoClassDeclaresNeverSucceeds(): void
	{
		$this->analyse(
			[
				__DIR__ . '/ClosedProjectExistence/LoneBaseControl.php',
				__DIR__ . '/ClosedProjectExistence/LoneControl.php',
				__DIR__ . '/ClosedProjectExistence/ExtendedControl.php',
				__DIR__ . '/ClosedProjectExistence/ExtendingControl.php',
			],
			[
				[
					"Component 'nope' does not exist on " . self::NS . 'ExtendedControl.',
					13,
					'No path holds it here, and ' . self::NS . 'ExtendedControl declares no createComponentNope(). Closed'
						. ' project: no subclass of ' . self::NS . 'ExtendedControl declares createComponentNope().',
				],
				[
					"Component 'nope' does not exist on " . self::NS . 'LoneBaseControl.',
					13,
					'No path holds it here, and ' . self::NS . 'LoneBaseControl declares no createComponentNope(). Closed'
						. ' project: no class extends ' . self::NS . 'LoneBaseControl.',
				],
				[
					"Component 'nope' does not exist on " . self::NS . 'LoneControl.',
					13,
					'No path holds it here, and ' . self::NS . 'LoneControl declares no createComponentNope(). Closed project: no'
						. ' class extends ' . self::NS . 'LoneControl.',
				],
			],
		);
	}

	/**
	 * A subclass overriding how an element read reads a child may give any name.
	 */
	public function testASubclassOverridingTheReadOfAChildMayGiveIt(): void
	{
		$overridden = self::NS . 'OffsetOverriddenControl';
		$tip = 'The container may hold children the analysis does not name: the subclass ' . self::NS
			. "OffsetOverridingControl overrides offsetGet(). Check isset(\$container['lazy']) before reading it.";
		$this->analyse(
			[
				__DIR__ . '/ClosedProjectExistence/OffsetOverriddenControl.php',
				__DIR__ . '/ClosedProjectExistence/OffsetOverridingControl.php',
			],
			[
				[
					"Component 'lazy' may not exist on $overridden.",
					13,
					$tip,
				],
			],
		);
	}

	public function testASubclassOverridingTheReadOfAChildMayGiveItToTheOwnerOfItsParent(): void
	{
		$overridden = self::NS . 'OffsetOverriddenControl';
		$tip = static fn (string $path): string => 'The container may hold children the analysis does not name: the'
			. ' subclass ' . self::NS . "OffsetOverridingControl overrides offsetGet(). Check isset(\$container['$path'])"
			. ' before reading it.';
		$this->analyse(
			[
				__DIR__ . '/ClosedProjectExistence/OffsetOverriddenControl.php',
				__DIR__ . '/ClosedProjectExistence/OffsetOverriddenFactory.php',
				__DIR__ . '/ClosedProjectExistence/OffsetOverriddenOwner.php',
				__DIR__ . '/ClosedProjectExistence/OffsetOverridingControl.php',
			],
			[
				["Component 'lazy' may not exist on $overridden.", 13, $tip('lazy')],
				["Component 'lazy' may not exist on $overridden.", 20, $tip('lazy')],
				["Component 'child-lazy' may not exist on " . self::NS . 'OffsetOverriddenOwner.', 21, $tip('child-lazy')],
			],
		);
	}

	/**
	 * @group componentModel3
	 */
	public function testASubclassOverridingGetComponentMayGiveAnyChild(): void
	{
		$overridden = self::NS . 'GetterOverriddenControl';
		$tip = 'The container may hold children the analysis does not name: the subclass ' . self::NS
			. "GetterOverridingControl overrides getComponent(). Check isset(\$container['lazy']) before reading it.";
		$this->analyse(
			[
				__DIR__ . '/ClosedProjectExistence/GetterOverriddenControl.php',
				__DIR__ . '/ClosedProjectExistence/GetterOverridingControl.php',
			],
			[
				[
					"Component 'lazy' may not exist on $overridden.",
					13,
					$tip,
				],
				[
					"Component 'lazy' may not exist on $overridden.",
					18,
					$tip,
				],
			],
		);
	}

	/**
	 * A tip names the first-party helper build() the answer rests on, never the framework's offsetSet() it rests on
	 * too.
	 */
	public function testTheTipsOfTheTracesBehindTheTreesAnswerAreStated(): void
	{
		$helper = self::NS . 'HelperControl';
		$this->analyse([__DIR__ . '/ClosedProjectExistence/HelperControl.php'], [
			[
				"Component 'built' may not exist on $helper.",
				18,
				"The container may hold children the analysis does not name: {$helper}::build() adds it. Check"
					. " isset(\$container['built']) before reading it.",
			],
			[
				"Component 'nope' does not exist on $helper.",
				19,
				"No path holds it here, and $helper declares no createComponentNope(). Closed project: no class extends"
					. " $helper. Closed project: no subclass of $helper overrides build().",
			],
		]);
	}

	/**
	 * A child a method running after the constructor adds on one path is possibly there after the join, in test code
	 * too.
	 */
	public function testAChildAddedOnOnePathOfAMethodMayExist(): void
	{
		$source = self::NS . 'ConditionalAddControl';
		$test = self::NS . 'Tests\\ConditionalAddControlTest';
		$this->analyse([
			__DIR__ . '/ClosedProjectExistence/ConditionalAddControl.php',
			__DIR__ . '/ClosedProjectExistence/Tests/ConditionalAddControlTest.php',
		], [
			[
				"Component 'maybe' may not exist on $source.",
				17,
				'The container may hold children the analysis does not name: a method running after the constructor may add'
					. " a child. Check isset(\$container['maybe']) before reading it.",
			],
			[
				"Component 'maybe' may not exist on $test.",
				18,
				'The container may hold children the analysis does not name: a method running after the constructor may add'
					. " a child. Check isset(\$container['maybe']) before reading it.",
			],
			[
				"Component 'nope' does not exist on $source.",
				20,
				"No path holds it here, and $source declares no createComponentNope().",
			],
			[
				"Component 'nope' does not exist on $test.",
				21,
				"No path holds it here, and $test declares no createComponentNope().",
			],
		]);
	}

	public function testALazyReadAfterAJoinKeepsTheChildReadBefore(): void
	{
		$control = self::NS . 'LazyReadJoinControl';
		$this->analyse([__DIR__ . '/ClosedProjectExistence/LazyReadJoinControl.php'], [
			[
				"Component 'other' may not exist on $control.",
				23,
				'The container may hold children the analysis does not name: a method running after the constructor may add'
					. " a child. Check isset(\$container['other']) before reading it.",
			],
			[
				"Component 'nope' does not exist on $control.",
				24,
				"No path holds it here, and $control declares no createComponentNope().",
			],
		]);
	}

	public function testAContainerStoredInAnArrayOrAStaticPropertyMayGetChildren(): void
	{
		$lone = self::NS . 'LoneControl';
		$this->analyse([__DIR__ . '/ClosedProjectExistence/StoredContainerControl.php'], [
			[
				"Component 'set' may not exist on $lone.",
				26,
				'The container may hold children the analysis does not name: the container is handed to code the trace does'
					. " not read. Check isset(\$container['set']) before reading it.",
			],
			[
				"Component 'added' may not exist on $lone.",
				34,
				'The container may hold children the analysis does not name: the container is handed to code the trace does'
					. " not read. Check isset(\$container['added']) before reading it.",
			],
			[
				"Component 'nope' does not exist on $lone.",
				42,
				"No path holds it here, and $lone declares no createComponentNope().",
			],
		]);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		$file = dirname(__DIR__, 3) . '/var/tests/closed-project-existence.neon';
		FileSystem::write($file, implode("\n", [
			'parameters:',
			"\tcustomRulesetUsed: true",
			"\tprojectType: closed",
			"\torisai:",
			"\t\ttrace:",
			"\t\t\ttestPaths:",
			"\t\t\t\t- '" . __DIR__ . "/ClosedProjectExistence/Tests'",
			"\tbootstrapFiles:",
			"\t\t- '" . dirname(__DIR__, 2) . "/autoload.php'",
			"\tpaths:",
			"\t\t- '" . __DIR__ . "/ClosedProjectExistence'",
			'includes:',
			"\t- '" . dirname(__DIR__, 2) . "/extension.neon'",
			'',
		]));

		return [$file];
	}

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

}
