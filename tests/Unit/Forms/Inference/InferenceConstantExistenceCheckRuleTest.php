<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\FormExistenceCheckConstantRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormExistenceCheckConstantRule>
 */
final class InferenceConstantExistenceCheckRuleTest extends InferenceRuleTest
{

	/** @return FormExistenceCheckConstantRule */
	protected function getRule(): Rule
	{
		return new FormExistenceCheckConstantRule(
			TestGuard::of(self::getContainer()),
			true,
			PHPStanTestCase::createReflectionProvider(),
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
				// CE-13 the left side of ?? is reported where it never exists
				["Form component 'nope' on the left side of ?? never exists.", 125, $noFactoryTip],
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

	public function testTheLeftSideOfACoalesceIsJudgedNeverOnly(): void
	{
		$noFactoryTip = 'The form declares no createComponentNope(), so the check cannot build one either.';

		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CoalesceExistenceCheck.php', __DIR__ . '/Fixtures/Rule/CoalesceExistenceCheckOwner.php'],
			[
				["Form component 'nope' on the left side of ?? never exists.", 26, $noFactoryTip],
				["Form component 'nope' on the left side of ?? never exists.", 27, $noFactoryTip],
				["Form component 'nope' on the left side of ?? never exists.", 30, $noFactoryTip],
			],
		);
	}

	public function testASpreadNameAndAReplicatorRowAreNotJudged(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ConstantExistenceCheckEdges.php'], []);
	}

}
