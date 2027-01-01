<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormExistenceCheckConstantRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormExistenceCheckConstantRule>
 */
final class InferenceConstantExistenceCheckRuleTest extends InferenceRuleTest
{

	private const CREATED_ROW_TIP = 'The replicator creates a row it lacks when the row is read, by the check too. Iterate the'
		. ' rows to know which exist.';

	/** @return FormExistenceCheckConstantRule */
	protected function getRule(): Rule
	{
		return new FormExistenceCheckConstantRule(
			TestGuard::of(self::getContainer()),
			true,
			PHPStanTestCase::createReflectionProvider(),
			self::getContainer()->getByType(ContainerModel::class),
		);
	}

	public function testAnIssetOfACallsResultIsJudgedOnTheFormItsTracedBodyReturns(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CallResultReads.php', __DIR__ . '/Fixtures/Rule/CallResultReadsFactory.php'],
			[
				[
					"Form component 'nope' in isset() never exists.",
					43,
					'The form declares no createComponentNope(), so the check cannot build one either.',
				],
			],
		);
	}

	public function testAClosureRunningInPlaceChecksTheFormAsItIsThere(): void
	{
		$noFactoryTip = 'The form declares no createComponentA(), so the check cannot build one either.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ClosuresInPlace.php'],
			[
				["Form component 'a' in isset() never exists.", 20, $noFactoryTip],
				["Form component 'a' in isset() always exists.", 31],
				["Form component 'a' in isset() never exists.", 39, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 48, $noFactoryTip],
				["Form component 'a' in isset() always exists.", 58],
				["Form component 'a' in isset() always exists.", 68],
				["Form component 'a' in isset() never exists.", 78, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 88, $noFactoryTip],
				["Form component 'a' in isset() always exists.", 99],
				["Form component 'a' in isset() never exists.", 135, $noFactoryTip],
				["Form component 'a' in isset() always exists.", 161],
				["Form component 'a' in isset() never exists.", 172, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 183, $noFactoryTip],
				["Form component 'a' in isset() always exists.", 211],
				["Form component 'a' in isset() always exists.", 221],
				["Form component 'a' in isset() always exists.", 225],
				["Form component 'a' in isset() always exists.", 237],
				["Form component 'a' in isset() never exists.", 248, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 320, $noFactoryTip],
				["Form component 'a' in isset() always exists.", 325],
				["Form component 'a' in isset() never exists.", 334, $noFactoryTip],
				["Form component 'b' in isset() always exists.", 348],
				["Form component 'a' in isset() never exists.", 349, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 360, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 362, $noFactoryTip],
				["Form component 'a' in isset() never exists.", 416, $noFactoryTip],
			],
		);
	}

	public function testConstantExistenceChecks(): void
	{
		$noFactoryTip = 'The form declares no createComponentNope(), so the check cannot build one either.';

		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ConstantExistenceCheck.php'],
			[
				// CE-01 a child the closed shape holds
				["Form component 'a' in isset() always exists.", 22],
				// CE-02 neither held nor buildable
				["Form component 'nope' in isset() never exists.", 30, $noFactoryTip],
				// CE-03 the trap: absent when the check starts, and TRUE because it runs the factory
				["Form component 'sub' in isset() always exists.", 39],
				// CE-04 a capitalised name can have no factory at all
				[
					"Form component 'Sub' in isset() never exists.",
					48,
					'Nette resolves no factory for a name not starting with a lowercase letter, so the check cannot build one either.',
				],
				// CE-08 / CE-09 the spelled-out check answers identically
				["Form component 'nope' in offsetExists() never exists.", 84, $noFactoryTip],
				["Form component 'a' in offsetExists() always exists.", 92],
				// CE-12 empty() checks presence as isset() does
				["Form component 'nope' in empty() never exists.", 117, $noFactoryTip],
				// CE-13 the left side of ??
				["Form component 'nope' on left side of ?? never exists.", 125, $noFactoryTip],
				// CE-14 a nested container's own closed shape
				["Form component 'nope' in isset() never exists.", 133, $noFactoryTip],
				// CE-15 the add chained onto the container is read too
				["Form component 'nope' in isset() never exists.", 141, $noFactoryTip],
				// CE-16 every hop of the chain is definite
				["Form component 'inner' in isset() always exists.", 150],
				// CE-18 the innermost provably absent hop settles the chain and is what is named
				[
					"Form component 'nosuch' in isset() never exists.",
					173,
					'The form declares no createComponentNosuch(), so the check cannot build one either.',
				],
			],
		);
	}

	public function testTheLeftSideOfACoalesceIsJudgedAsAnIsset(): void
	{
		$noFactoryTip = 'The form declares no createComponentNope(), so the check cannot build one either.';

		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CoalesceExistenceCheck.php', __DIR__ . '/Fixtures/Rule/CoalesceExistenceCheckOwner.php'],
			[
				["Form component 'nope' on left side of ?? never exists.", 26, $noFactoryTip],
				["Form component 'nope' on left side of ?? never exists.", 27, $noFactoryTip],
				["Form component 'nope' on left side of ?? never exists.", 30, $noFactoryTip],
				["Form component 'a' on left side of ?? always exists.", 31],
				["Form component 'a' on left side of ?? always exists.", 39],
				["Form component 'a' on left side of ?? always exists.", 40],
				["Form component 'a' on left side of ?? always exists.", 43],
				["Form component 'a' in isset() always exists.", 44],
				["Form component 'a' in isset() always exists.", 45],
				["Form component 'a' in isset() always exists.", 45],
			],
		);
	}

	public function testAnEmptyIsJudgedAsAnIsset(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/EmptyExistenceCheck.php'], [
			["Form component 'a' in empty() always exists.", 30],
			["Form component 'inner' in empty() always exists.", 31],
			[
				"Form component 'nope' in empty() never exists.",
				32,
				'The form declares no createComponentNope(), so the check cannot build one either.',
			],
			["Form component 'a' in empty() always exists.", 35],
		]);
	}

	public function testAReadThroughAnOverrideOfOffsetGetIsNotCertain(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/OverriddenReadExistenceCheck.php'], [
			["Form component 'a' in isset() always exists.", 19],
			[
				"Form component 'nope' on left side of ?? never exists.",
				22,
				'The form declares no createComponentNope(), so the check cannot build one either.',
			],
		]);
	}

	public function testAChildARemovalMayHaveDetachedBeforeTheCheckIsNotCertain(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/RemovedBeforeExistenceCheck.php'],
			[
				["Form component 'statement' on left side of ?? always exists.", 29],
				["Form component 'kept' on left side of ?? always exists.", 32],
				["Form component 'unread' on left side of ?? always exists.", 39],
				["Form component 'bound' in isset() always exists.", 86],
				[
					"Form component 'a' on left side of ?? never exists.",
					97,
					'The form declares no createComponentA(), so the check cannot build one either.',
				],
				["Form component 'a' on left side of ?? always exists.", 99],
			],
		);
	}

	public function testARowAReplicatorCreatesWhenReadAlwaysExists(): void
	{
		$tip = self::CREATED_ROW_TIP;

		$this->analyse([__DIR__ . '/Fixtures/Rule/CreatedRowExistenceCheck.php'], [
			["Form component '0' in isset() always exists.", 17, $tip],
			["Form component '0' in empty() always exists.", 18, $tip],
			["Form component '1' on left side of ?? always exists.", 19, $tip],
			["Form component 'first' in offsetExists() always exists.", 21, $tip],
			["Form component 'name' in isset() always exists.", 22, $tip],
			["Form component 'name' in empty() always exists.", 23, $tip],
			["Form component 'name' on left side of ?? always exists.", 24, $tip],
			[
				"Form component 'nope' in isset() never exists.",
				25,
				'The form declares no createComponentNope(), so the check cannot build one either.',
			],
			["Form component '2' in isset() always exists.", 27, $tip],
			["Form component '3' in isset() always exists.", 28, $tip],
			["Form component '0' in isset() always exists.", 39, $tip],
			["Form component 'name' in isset() always exists.", 40, $tip],
			["Form component '0' in isset() always exists.", 41, $tip],
			["Form component 'title' in isset() always exists.", 97],
			[
				"Form component 'name' in isset() never exists.",
				98,
				'The form declares no createComponentName(), so the check cannot build one either.',
			],
			["Form component '5' in isset() always exists.", 99, $tip],
		]);
	}

	public function testAFieldGivenToOneRowIsNotCertain(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/RowGivenMoreCheck.php'], [
			[
				"Form component 'nope' in isset() never exists.",
				21,
				'The form declares no createComponentNope(), so the check cannot build one either.',
			],
		]);
	}

	public function testARowTheReplicatorMayNotCreateIsNotJudged(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/UncreatedRowExistenceCheck.php'], []);
	}

	public function testASpreadNameIsNotJudgedAndARowReadThroughALocalIs(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ConstantExistenceCheckEdges.php'], [
			["Form component 'nope' in isset() always exists.", 28, self::CREATED_ROW_TIP],
			["Form component '0' in isset() always exists.", 29, self::CREATED_ROW_TIP],
		]);
	}

}
