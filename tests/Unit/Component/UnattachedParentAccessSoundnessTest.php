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

	// A statement's assignments are read at its end (TraceHooks::leaf(), the core asks no domain at an assignment's
	// position): a later call in the statement is answered less precisely than in the separate statements.
	public function testAStatementsAssignmentsAreReadAtItsEnd(): void
	{
		$unread = 'it is handed to or reachable by code the analysis does not read';
		$this->analyse([self::Fixtures . '/StatementOrderAttachment.php'], [
			[self::possibly(), 16, self::possiblyTip($unread)],
			[self::possibly(), 29, self::possiblyTip($unread)],
			[self::possibly(), 34, self::possiblyTip('the receiver may be another component')],
			[self::certain(), 40, self::certainTip()],
			[self::possibly(), 46, self::possiblyTip($unread)],
		]);
	}

	// An exception no catch of the inner try matches leaves by a throw, which the outer catch takes: the component the
	// inner catch would attach is detached there, attached only on the paths the catch widening adds. A closure bound to
	// another object is not run as written, and a string conversion runs __toString().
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

	private static function certain(): string
	{
		return 'getForm() always throws Nette\\InvalidStateException here.';
	}

	private static function certainTip(): string
	{
		return 'The component is not attached to a parent here. Attach the component first — '
			. '$container[\'name\'] = $component — or use getForm(false), which answers null instead of throwing.';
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
