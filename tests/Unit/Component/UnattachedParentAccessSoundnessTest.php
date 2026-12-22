<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\UnattachedParentAccessRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

/**
 * @extends RuleTestCase<UnattachedParentAccessRule>
 */
final class UnattachedParentAccessSoundnessTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../Doubles/Component/Tracing';

	protected function getRule(): Rule
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);

		return new UnattachedParentAccessRule(TestGuard::of(self::getContainer()), $tracer, true);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [
			dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-test.neon',
		];
	}

	public function testEveryConstructTheCoreReads(): void
	{
		$attached = 'it is attached on some paths reaching it';
		$unread = 'it is handed to or reachable by code the analysis does not read';
		$this->analyse(
			[self::Fixtures . '/SoundnessAttachmentFixture.php'],
			[
				// aFirstClassCallableInvokedThroughALocalAttaches(), callUserFuncAttaches(): none
				// aFirstClassCallableCreatedOnlyAttachesNothing()
				[self::certain(), 33, self::certainTip()],
				// aFinallyBlockRunsOnTheReturn()
				[self::certain(), 42, self::certainTip()],
				// aClosureInALocalAttaches(): the component it captures is not known to be the only one
				[self::possibly(), 53, self::possiblyTip($attached . '; ' . $unread)],
				// aClosureWrittenTwiceMayAttach()
				[self::possibly(), 75, self::possiblyTip($attached . '; ' . $unread)],
				// anElseifConditionMayAttach(): the if arm runs before the elseif condition attaches it
				[self::certain(), 82, self::certainTip()],
				[self::possibly(), 87, self::possiblyTip($attached)],
				// aMatchArmConditionMayAttach()
				[self::possibly(), 98, self::possiblyTip($attached)],
				// aGeneratorIteratedInPlaceAttaches(): none
				// aGeneratorNotIteratedMayAttachLater()
				[self::possibly(), 114, self::possiblyTip($unread)],
				// anOutParameterAttached(): none
				// anOutParameterDetached(): what the callee leaves in it is not known to be the only object
				[self::possibly(), 128, self::possiblyTip('the receiver may be another component')],
				// anIncludeMayAttach()
				[self::possibly(), 135, self::possiblyTip($unread . '; the receiver may be another component')],
				// aCloneOfAHolderHoldsTheComponent(): a clone holds the same component, attached through it
				[
					self::possibly(),
					143,
					self::possiblyTip($attached . '; ' . $unread . '; the receiver may be another component'),
				],
				// aGotoSkippingAnAttach(): a body jumping to a label is not read
				[self::possibly(), 150, self::possiblyTip($unread)],
			],
		);
	}

	/**
	 * A statement's assignments are read where they run: a later call in the statement is answered as in separate
	 * statements.
	 */
	public function testAStatementsAssignmentsAreReadWhereTheyRun(): void
	{
		$this->analyse([self::Fixtures . '/StatementOrderAttachment.php'], [
			[self::certain(), 34, self::certainTip()],
			[self::certain(), 40, self::certainTip()],
		]);
	}

	/**
	 * An exception no inner catch matches leaves by a throw to the outer catch; a closure bound to another object is
	 * not run as written, and a string conversion runs __toString().
	 */
	public function testAnUncaughtThrowKeepsItsWayOut(): void
	{
		$this->analyse(
			[self::Fixtures . '/SoundnessCatchFixture.php'],
			[
				[self::possibly(), 20, self::possiblyTip('it is attached on some paths reaching it')],
				// aClosureBoundToAnotherObject(): not run as written, what it captured is out of sight
				[
					self::possibly(),
					30,
					self::possiblyTip('it is handed to or reachable by code the analysis does not read'),
				],
				// aStringConversionRunsToString(): __toString() attaches the component it holds
				[
					self::possibly(),
					38,
					self::possiblyTip(
						'it is attached on some paths reaching it; it is handed to or reachable by code the analysis does not read',
					),
				],
			],
		);
	}

	/**
	 * A callee's calls may throw half-way, so a catch around its call may see what the callee did and undid.
	 */
	public function testACatchSeesTheStatesInsideCalledBodies(): void
	{
		$undone = 'it is attached on some paths reaching it; it is handed to or reachable by code the analysis does not read';
		$this->analyse([self::Fixtures . '/CaughtCalleeAttachment.php'], [
			// anAttachUndoneInTheCallee()
			[self::possibly(), 24, self::possiblyTip($undone)],
			// anAttachUndoneTwoCalleesDeep()
			[self::possibly(), 34, self::possiblyTip($undone)],
			// anAttachUndoneBeforeTheCodeAfterTheCatch()
			[self::possibly(), 48, self::possiblyTip($undone)],
			// anAttachUndoneInAFinally()
			[self::possibly(), 57, self::possiblyTip($undone)],
			// anAttachUndoneInAClosure()
			[self::possibly(), 71, self::possiblyTip($undone)],
			// anAttachUndoneInAConstructor()
			[self::possibly(), 81, self::possiblyTip($undone)],
			// aCalleeAttachingNothing()
			[self::certain(), 92, self::certainTip()],
			// anAttachUndoneWithNoTry()
			[self::certain(), 101, self::certainTip()],
		]);
	}

	/**
	 * A detach runs the detached callbacks monitor() registered on the component and below it, which may put the
	 * component back.
	 */
	public function testADetachRunsTheDetachedCallbacks(): void
	{
		$attached = 'it is attached on some paths reaching it';
		$unread = 'it is handed to or reachable by code the analysis does not read';
		$this->analyse([self::Fixtures . '/MonitoredAttachment.php'], [
			// theDetachedCallbackMovesTheComponent()
			[self::possibly(), 26, self::possiblyTip($attached . '; ' . $unread)],
			// anUnsetRunsTheCallback()
			[self::possibly(), 40, self::possiblyTip($attached . '; ' . $unread)],
			// settingNoParentRunsTheCallback()
			[self::possibly(), 54, self::possiblyTip($attached . '; ' . $unread)],
			// theComponentsOwnMonitor()
			[self::possibly(), 63, self::possiblyTip($attached . '; ' . $unread)],
			// aChildsCallbackMovesItsContainer()
			[self::possibly(), 78, self::possiblyTip($attached)],
			// aCallbackCounting()
			[self::certain(), 91, self::certainTip()],
			// anAttachedCallbackAlone()
			[self::certain(), 103, self::certainTip()],
			// anUnknownCallback()
			[self::possibly(), 114, self::possiblyTip($unread)],
			// aMonitorNeverAttached()
			[self::certain(), 123, self::certainTip()],
			// noMonitor()
			[self::certain(), 132, self::certainTip()],
			// aCallbackReadingTheComponent()
			[self::possibly(), 145, self::possiblyTip($unread)],
			// aMethodAsTheCallback()
			[self::certain(), 155, self::certainTip()],
			// aControlsOwnMonitor()
			[self::certain('getPresenter'), 165, self::certainTip('getPresenterIfExists()')],
			// aRemovalFromAMonitoredContainer()
			[self::certain(), 182, self::certainTip()],
			// aCallbackAttachingAnother()
			[self::possibly(), 197, self::possiblyTip($unread)],
			[self::possibly(), 198, self::possiblyTip($attached . '; ' . $unread)],
			// aCallbackHandingTheComponentOver()
			[self::possibly(), 211, self::possiblyTip($unread)],
			// aCallbackCallingAMethod()
			[self::possibly(), 224, self::possiblyTip($unread)],
			// aUiControlsCallbackCallingAMethod()
			[self::certain('getPresenter'), 236, self::certainTip('getPresenterIfExists()')],
			// anArrowFunctionPutsTheComponentBack()
			[self::possibly('getPresenter'), 248, self::possiblyTip($attached, 'getPresenterIfExists()')],
			// unpackedArguments()
			[self::possibly('getPresenter'), 259, self::possiblyTip($unread, 'getPresenterIfExists()')],
			// anAncestorIsRemoved()
			[self::possibly('getPresenter'), 275, self::possiblyTip($attached, 'getPresenterIfExists()')],
			// theContainerHoldsTheComponentPutBack()
			[self::possibly('getPresenter'), 288, self::possiblyTip($attached, 'getPresenterIfExists()')],
		]);
	}

	/** addComponent() and setParent() return the component they are called on. */
	public function testAChainOfTheComponentModelsCalls(): void
	{
		$this->analyse([self::Fixtures . '/ChainedAttachment.php'], [
			// aParentSetInAChain(): none
			// aParentRemovedInAChain()
			[self::certain('getPresenter'), 25, self::certainTip('getPresenterIfExists()')],
			// aSecondAddInAChain(): none
			// aSecondAddToAFormsContainerInAChain(): none
			// aSecondAddToThisInAChain(): none
			// aSecondAddToAnUnknownContainerInAChain()
			[self::possibly('getPresenter'), 56, self::possiblyTip(
				'it is handed to or reachable by code the analysis does not read',
				'getPresenterIfExists()',
			)],
			// theComponentReturnedIsRead()
			[self::certain('getPresenter'), 62, self::certainTip('getPresenterIfExists()')],
		]);
	}

	/**
	 * @requires PHP >= 8.4
	 */
	public function testPropertyHooks(): void
	{
		$this->analyse(
			[self::Fixtures . '/SoundnessAttachment84Fixture.php'],
			[
				// aPlainPropertyDoesNotAttach()
				[self::certain(), 34, self::certainTip()],
			],
		);
	}

	private static function certain(string $accessor = 'getForm'): string
	{
		return $accessor . '() always throws Nette\\InvalidStateException here.';
	}

	private static function certainTip(string $noThrow = 'getForm(false)'): string
	{
		return 'The component is not attached to a parent here. Attach the component first — '
			. '$container[\'name\'] = $component — or use ' . $noThrow . ', which answers null instead of throwing.';
	}

	private static function possibly(string $accessor = 'getForm'): string
	{
		return $accessor . '() may throw Nette\\InvalidStateException here.';
	}

	private static function possiblyTip(string $reasons, string $noThrow = 'getForm(false)'): string
	{
		return 'The component is not attached to a parent on some path reaching the call: ' . $reasons
			. '. Attach the component first — $container[\'name\'] = $component — or use ' . $noThrow . ', which answers null instead of throwing.';
	}

}
