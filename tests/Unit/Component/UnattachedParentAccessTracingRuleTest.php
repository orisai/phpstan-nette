<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\UnattachedParentAccessRule;
use OriPhpstan\Trace\Support\OpenQuestions;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

/**
 * @extends RuleTestCase<UnattachedParentAccessRule>
 */
final class UnattachedParentAccessTracingRuleTest extends RuleTestCase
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

	/**
	 * nette/forms is read from its tested model (FormFactories): a factory's control is attached, addComponent()
	 * attaches.
	 */
	public function testTheFormsModelAttachesWhatItAdds(): void
	{
		$this->analyse(
			[self::Fixtures . '/FormsFactoryAttachment.php'],
			[
				[self::certain('getForm'), 29, self::certainTip('getForm(false)')],
			],
		);
	}

	public function testACallThatNeverThrowsTracesNoBody(): void
	{
		$questions = self::getContainer()->getService('orisai.trace.openQuestions');
		assert($questions instanceof OpenQuestions);
		$before = $questions->computations()['attachment trace'] ?? 0;
		$this->analyse([self::Fixtures . '/AccessorsThatNeverThrow.php'], []);

		self::assertSame($before, $questions->computations()['attachment trace'] ?? 0);
	}

	/** A direct call of a factory attaches nothing, and the child a later read creates is another object. */
	public function testADirectFactoryCallAttachesNothing(): void
	{
		$tip = self::certainTip('lookup($type, false)');
		$this->analyse(
			[__DIR__ . '/../../Doubles/Component/DirectFactory/DeleteGroupControl.php'],
			[
				[self::certain('lookup'), 28, $tip],
				[self::certain('lookup'), 34, $tip],
				[self::certain('lookup'), 58, $tip],
			],
		);
	}

	public function testTheTraceFollowsCallsAcrossMethodsClassesAndFiles(): void
	{
		$attached = 'it is attached on some paths reaching it';
		$unread = 'it is handed to or reachable by code the analysis does not read';
		$this->analyse(
			[
				self::Fixtures . '/UnattachedParentAccessTracingFixture.php',
				self::Fixtures . '/AttachingControl.php',
				self::Fixtures . '/AttachmentHelper.php',
				self::Fixtures . '/AttachesTrait.php',
				self::Fixtures . '/FormsContainerHolder.php',
			],
			[
				// aMethodOfTheComponentThatDoesNotAttach()
				[self::certain('getPresenter'), 34, self::certainTip('getPresenterIfExists()')],
				// aConditionThatAttachesIsJoined()
				[self::possibly(), 45, self::possiblyTip($attached)],
				// aStaticHelperThatOnlyReads()
				[self::certain('getForm'), 59, self::certainTip('getForm(false)')],
				// aDynamicCallMayAttach()
				[self::possibly(), 92, self::possiblyTip($unread)],
				// aFirstClassCallableIsNotACall()
				[self::certain('getForm'), 99, self::certainTip('getForm(false)')],
				// aNullsafeDetachMayNotRun()
				[self::possibly(), 108, self::possiblyTip($attached)],
				// aClosureCapturingByReferenceMayReplaceIt(): the closure runs and replaces it with an attached child
				// aReferenceMayReplaceIt(): the reference is certain, the store replaces it with an attached child
				// aDetachedAliasIsReported()
				[self::certain('getForm'), 141, self::certainTip('getForm(false)')],
				// aFactoryWithOneReturnIsFollowed()
				[self::certain('getForm'), 147, self::certainTip('getForm(false)')],
				// aFactoryWithTwoConstructionsMayReturnEither()
				[self::possibly(), 153, self::possiblyTip('the receiver may be another component')],
				// aRecursiveHelperIsFollowedOnce()
				[self::possibly(), 160, self::possiblyTip($attached)],
				// anAttachLaterInALoopMakesItPossible()
				[self::possibly(), 168, self::possiblyTip($attached)],
				// aCatchMayFollowAnAttach()
				[self::possibly(), 182, self::possiblyTip($attached . '; ' . $unread)],
				// aMatchArmMayAttach()
				[self::possibly(), 193, self::possiblyTip($attached)],
				// aStoredComponentIsOutOfSightAfterACall()
				[self::possibly(), 201, self::possiblyTip($unread)],
			],
		);
	}

	public function testAnOpenProjectFollowsAHelperAsWrittenAndAnAbstractHookAsUnread(): void
	{
		$unread = 'it is handed to or reachable by code the analysis does not read';
		$this->analyse(
			[self::Fixtures . '/AttachmentBase.php'],
			[
				[self::certain('getForm'), 17, self::certainTip('getForm(false)')],
				[self::possibly(), 25, self::possiblyTip($unread)],
			],
		);
	}

	public function testALazyReadRunsTheFactory(): void
	{
		$this->analyse(
			[
				self::Fixtures . '/LazyReadFixture.php',
				self::Fixtures . '/LazyReadChildren.php',
			],
			[
				// aLazyReadOfADetachedControlLeavesItDetached(): possibly before, the read weakened the control
				[self::certain('getPresenter'), 15, self::certainTip('getPresenterIfExists()')],
				// aFactoryAttachingItsContainerAttachesIt(): possibly, from the factory's condition, not the weakening
				[
					'getPresenter() may throw Nette\\InvalidStateException here.',
					24,
					'The component is not attached to a parent on some path reaching the call: it is attached on some paths '
						. 'reaching it. Attach the component first — $container[\'name\'] = $component — or use '
						. 'getPresenterIfExists(), which answers null instead of throwing.',
				],
			],
		);
	}

	public function testNamedChildrenAreDetachedWhenRemoved(): void
	{
		$certain = self::certainTip('getPresenterIfExists()');
		$advice = '. Attach the component first — $container[\'name\'] = $component — or use getPresenterIfExists(), '
			. 'which answers null instead of throwing.';
		$possibly = 'getPresenter() may throw Nette\\InvalidStateException here.';
		$prefix = 'The component is not attached to a parent on some path reaching the call: ';
		$this->analyse(
			[self::Fixtures . '/NamedChildrenFixture.php'],
			[
				// anUnsetChildIsDetached(): silent before, offsetUnset() detached nothing the trace named
				[self::certain('getPresenter'), 20, $certain],
				// aRemovedChildReadByNameIsDetached(): possibly before, the read was not the one object
				[self::certain('getPresenter'), 29, $certain],
				// aChildItsFactoryCreatedIsDetachedByTheUnset(): a method running before may have added another child under
				// the name, which the read gives instead
				[$possibly, 37, $prefix . 'it is attached on some paths reaching it; the receiver may be another component' . $advice],
				[$possibly, 49, $prefix . 'it is attached on some paths reaching it' . $advice],
				// iteratedChildrenAreTheHeldOnes(): silent before, the loop variable held nothing; each run may yield a
				// child an earlier run removed
				[
					$possibly,
					70,
					$prefix . 'it is attached on some paths reaching it; the receiver may be another component; not every '
						. 'path reaching the call has it detached' . $advice,
				],
				[
					$possibly,
					72,
					$prefix . 'it is attached on some paths reaching it; the receiver may be another component' . $advice,
				],
			],
		);
	}

	/** A clone of a control the trace proves holding a form throws: nothing after it runs. */
	public function testAProvenCloneOfAControlEndsThePath(): void
	{
		$this->analyse(
			[self::Fixtures . '/CloneEndsPathFixture.php'],
			[
				[self::certain('getPresenter'), 29, self::certainTip('getPresenterIfExists()')],
			],
		);
	}

	/** The form a call of the chain gives is not traced: the call asking for it is judged alone. */
	public function testEachCallOfAChainIsJudgedOnItsOwnReceiver(): void
	{
		$this->analyse(
			[self::Fixtures . '/ChainedAccessorAttachment.php'],
			[
				[self::certain('getForm'), 13, self::certainTip('getForm(false)')],
			],
		);
	}

	private static function certain(string $accessor): string
	{
		return "$accessor() always throws Nette\\InvalidStateException here.";
	}

	private static function certainTip(string $noThrow): string
	{
		return 'The component is not attached to a parent here. Attach the component first — $container[\'name\'] = $component — or use '
			. $noThrow . ', which answers null instead of throwing.';
	}

	private static function possibly(): string
	{
		return 'getForm() may throw Nette\\InvalidStateException here.';
	}

	private static function possiblyTip(string $reasons): string
	{
		return 'The component is not attached to a parent on some path reaching the call: ' . $reasons
			. '. Attach the component first — $container[\'name\'] = $component — or use getForm(false), which answers null instead of throwing.';
	}

}
