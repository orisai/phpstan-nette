<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class InferenceReadPointRuleTest extends InferenceRuleTest
{

	private const SOME_PATHS = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';

	/** @return FormShapeUnknownAccessRule */
	protected function getRule(): Rule
	{
		return new FormShapeUnknownAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
			self::getContainer()->getByType(ReflectionProvider::class),
			self::getContainer()->getService('orisai.nette.component.childExistence'),
			self::getContainer()->getService('orisai.nette.forms.tracedShapes'),
			self::getContainer()->getService('orisai.nette.forms.scopedBodies'),
		);
	}

	public function testTheReadPoint(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ReadPointGuards.php'],
			[
				["Form component 'submit' may not exist.", 32, self::SOME_PATHS],
				["Form component 'top' may not exist.", 35, self::SOME_PATHS],
				["Form component 'rows' may not exist.", 56, self::SOME_PATHS],
				["Form component 'submit' may not exist.", 93, self::SOME_PATHS],
				["Form component 'inline' may not exist.", 97, self::SOME_PATHS],
				["Form component 'submit' may not exist.", 97, self::SOME_PATHS],
			],
		);
	}

	public function testAnAddProvesTheNameOnlyWhileTheVariableHoldsTheSameForm(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ReadPointEffects.php'],
			[
				["Form component 'a' does not exist.", 34],
				["Form component 'list' does not exist.", 54],
				["Form component 'reference' does not exist.", 67],
				["Form component 'c' does not exist.", 79],
			],
		);
	}

	public function testARemovalInAClosureOnlyCreatedBetweenTheAddAndTheReadEndsTheProof(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ReadPointClosureCreatedRemoval.php'],
			[
				["Form component 'removed' may not exist.", 40, self::SOME_PATHS],
			],
		);
	}

	public function testFirstClassCallablesOfAddsBeforeTheRead(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ReadPointFirstClassCallables.php'],
			[
				["Form component 'maybe' may not exist.", 29, self::SOME_PATHS],
			],
		);
	}

	public function testAReadInsideATryCatchingWhatAMissingComponentThrows(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CaughtReads.php'],
			[
				["Form component 'sometimes' may not exist.", 37, self::SOME_PATHS],
				["Form component 'sometimes' may not exist.", 39, self::SOME_PATHS],
				["Form component 'nope' does not exist.", 43, null],
				["Form component 'sometimes' may not exist.", 48, self::SOME_PATHS],
				[
					"Form component 'any' may not exist.",
					67,
					'The form shape is open. Form shape opened by: dynamic_name. Check it with isset() or getComponent($name, false) first.',
				],
			],
		);
	}

	public function testOutsideANamespaceAndInAScript(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/read-point-global.php'],
			[
				["Form component 'cancel' may not exist.", 18, self::SOME_PATHS],
				["Form component 'group' may not exist.", 35, self::SOME_PATHS],
			],
		);
	}

	public function testAddsBeforeAReadThroughArmsHelpersAndClosures(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ReadPointEdges.php'], [
			["Form component 'late' may not exist.", 29, self::SOME_PATHS],
			["Form component 'late' may not exist.", 63, self::SOME_PATHS],
			["Form component 'late' may not exist.", 65, self::SOME_PATHS],
		]);
	}

	public function testReadJudgeEdges(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ReadJudgeEdges.php'], [
			["Form component 'box-nope' does not exist.", 27],
			["Form component 'box-nope' does not exist.", 28],
			[
				"Form component 'nope' may not exist.",
				36,
				'The form shape is open. Form shape opened by: deferred_read. Check it with isset() or getComponent($name, false) first.',
			],
		]);
	}

}
