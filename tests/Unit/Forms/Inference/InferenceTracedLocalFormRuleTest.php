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
final class InferenceTracedLocalFormRuleTest extends InferenceRuleTest
{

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

	public function testAClosureRunningInPlaceReadsTheFormAsItIsThere(): void
	{
		$somePaths = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ClosuresInPlace.php'],
			[
				["Form component 'a' does not exist.", 21],
				["Form component 'a' does not exist.", 40],
				["Form component 'a' does not exist.", 49],
				["Form component 'a' does not exist.", 79],
				["Form component 'a' does not exist.", 89],
				["Form component 'a' may not exist.", 112, $somePaths],
				["Form component 'a' may not exist.", 124, $somePaths],
				["Form component 'a' does not exist.", 136],
				["Form component 'a' may not exist.", 150, $somePaths],
				["Form component 'a' does not exist.", 173],
				["Form component 'a' does not exist.", 184],
				["Form component 'a' does not exist.", 249],
				["Form component 'a' may not exist.", 260, $somePaths],
				["Form component 'a' may not exist.", 277, $somePaths],
				["Form component 'a' may not exist.", 290, $somePaths],
				["Form component 'a' does not exist.", 361],
				["Form component 'a' does not exist.", 417],
			],
		);
	}

	public function testAClosureRunningInPlaceInAScriptReadsTheFormAsItIsThere(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/closures-in-place-script.php'],
			[["Form component 'a' does not exist.", 7]],
		);
	}

	public function testExistenceChecks(): void
	{
		// EC-21, EC-23 and EC-24 report nothing: the trace follows the button chained onto the replicator. EC-32 and EC-33
		// are certain: the leaf handed to a helper is only disabled, the container pulled into a local is only written
		// defaults. A name the replicator's own children lack is a row, possibly missing (EC-16, EC-19, EC-25, EC-30).
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ExistenceCheck.php'],
			[
				["Form component 'nope' does not exist.", 59],
				["Form component 'nope' does not exist.", 67],
				["Form component 'nope' does not exist.", 75],
				["Form component 'nope' does not exist.", 305],
				["Form component 'nope' does not exist.", 337],
				["Form component 'nope' does not exist.", 347],
				["Form component 'nope' does not exist.", 357],
			],
		);
	}

	public function testALoopRebindingTheLocalReadsEveryFormItMayHold(): void
	{
		$open = 'The form shape is open. Form shape opened by: unresolved_origin. Check it with isset() or'
			. ' getComponent($name, false) first.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/LoopRebindReads.php'], [
			["Form component 'b' may not exist.", 15, $open],
			[
				"Form component 'b' may not exist.",
				27,
				'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.',
			],
			["Form component 'b' may not exist.", 38, $open],
		]);
	}

	public function testAClosureCapturesWhereItIsCreated(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/CaptureAtCreation.php'], []);
	}

	public function testAnArrowFunctionCapturesWhereItIsCreated(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ArrowCaptureAtCreation.php'], []);
	}

	public function testAFunctionReachesTheScriptsLocalsAsGlobals(): void
	{
		require_once __DIR__ . '/Fixtures/Rule/global-forms-functions.php';
		$this->analyse([__DIR__ . '/Fixtures/Rule/global-forms.php'], [
			["Form component 'd' does not exist.", 14],
		]);
	}

	public function testALoopReadsWhatAnEarlierRoundAdded(): void
	{
		$some = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/LoopAddReads.php'], [
			["Form component 'a' may not exist.", 17, $some],
			["Form component 'b' may not exist.", 27, $some],
			["Form component 'c' may not exist.", 42, $some],
			["Form component 'd' does not exist.", 54],
		]);
	}

	public function testPositions(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/TracedLocalFormPositions.php'],
			[
				["Form component 'late' does not exist.", 15],
				["Form component 'maybe' may not exist.", 36, 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'first' does not exist.", 59],
			],
		);
	}

	public function testAliasedForms(): void
	{
		// AO-01, AO-02, AO-05 and AO-06 report nothing: the trace follows the alias adding `b`; the closure stored by AO-08
		// may run, so its add is possibly there.
		$expected = [
			["Form component 'nope' does not exist.", 37],
			["Form component 'nope' does not exist.", 76],
			["Form component 'fromClosure' may not exist.", 88, 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.'],
			["Form component 'nope' does not exist.", 100],
		];
		$traced = self::getContainer()->getService('orisai.nette.forms.tracedShapes');
		$this->analyse([__DIR__ . '/Fixtures/Rule/AliasedFormOpen.php'], $expected);
		// Every read of a local form asks the trace; each body is traced once, so analysing the file again traces none.
		$before = $traced->tracedBodies();
		$this->analyse([__DIR__ . '/Fixtures/Rule/AliasedFormOpen.php'], $expected);
		self::assertSame(0, $traced->tracedBodies() - $before);
	}

	public function testAFormBoundThroughALocalKeepsWhatIsAddedAfterTheBinding(): void
	{
		$someTip = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/PropertyBoundThroughLocal.php'],
			[
				["Form component 'a' may not exist.", 19, $someTip],
				["Form component 'a' may not exist.", 30, $someTip],
			],
		);
	}

	public function testAnArmWithoutAKnownObjectMayBeAnyForm(): void
	{
		$openTip = 'The form shape is open. Form shape opened by: unresolved_origin. Check it with isset() or'
			. ' getComponent($name, false) first.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/UnidentifiedArms.php'],
			[
				["Form component 'q' may not exist.", 15, $openTip],
				["Form component 'q' may not exist.", 23, $openTip],
				["Form component 'q' may not exist.", 34, $openTip],
				["Form component 'q' may not exist.", 46, $openTip],
				["Form component 'q' does not exist.", 54],
			],
		);
	}

	/** A name a callback run later or an event handler adds may be there for a read in another method. */
	public function testANameAddedLaterIsPossibleInAnotherMethod(): void
	{
		$tip = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/LaterAddsReadElsewhere.php'], [
			["Form component 'viaLater' may not exist.", 55, $tip],
			["Form component 'viaHandler' may not exist.", 56, $tip],
		]);
	}

}
