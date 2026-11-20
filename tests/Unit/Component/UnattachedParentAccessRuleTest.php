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
use function sprintf;

/**
 * @extends RuleTestCase<UnattachedParentAccessRule>
 */
final class UnattachedParentAccessRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FixtureFile = __DIR__ . '/../../Doubles/Component/UnattachedParentAccessRuleFixture.php';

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

	public function testMethodsThrowingThroughAnAccessor(): void
	{
		$tip = static fn (string $accessor): string => 'The component is not attached to a parent here. It calls '
			. $accessor . '(). Attach the component first — $container[\'name\'] = $component — and ask afterwards.';

		$this->analyse(
			[__DIR__ . '/../../Doubles/Component/ThroughAccessorRuleFixture.php'],
			[
				[$this->message('link'), 18, $tip('getPresenter')],
				[$this->message('isLinkCurrent'), 19, $tip('getPresenter')],
				[$this->message('getParameterId'), 20, $tip('getUniqueId')],
				[$this->message('flashMessage'), 21, $tip('getPresenter')],
				[$this->message('getSnippetId'), 22, $tip('getUniqueId')],
				[$this->message('redirect'), 28, $tip('getPresenter')],
				[$this->message('redirectPermanent'), 33, $tip('getPresenter')],
			],
		);
	}

	public function testMagicPropertiesReadingAThrowingAccessor(): void
	{
		$attach = 'The component is not attached to a parent here. It calls %s(). Attach the component first — $container[\'name\'] = $component — ';
		$noThrow = static fn (string $accessor, string $spelling): string => sprintf($attach, $accessor)
			. 'or use ' . $spelling . ', which answers null instead of throwing.';

		$this->analyse(
			[__DIR__ . '/../../Doubles/Component/MagicPropertyRuleFixture.php'],
			[
				['Reading $presenter always throws Nette\InvalidStateException here.', 19, $noThrow('getPresenter', 'getPresenterIfExists()')],
				['Reading $linkCurrent always throws Nette\InvalidStateException here.', 20, sprintf(
					$attach,
					'getPresenter',
				) . 'and ask afterwards.'],
				['Reading $form always throws Nette\InvalidStateException here.', 21, $noThrow('getForm', 'getForm(false)')],
				['Reading $form always throws Nette\InvalidStateException here.', 22, $noThrow('getForm', 'getForm(false)')],
			],
		);
	}

	public function testRule(): void
	{
		$attachTip = 'The component is not attached to a parent here. Attach the component first — $container[\'name\'] = $component — ';
		$formTip = $attachTip . 'or use getForm(false), which answers null instead of throwing.';

		$this->analyse(
			[self::FixtureFile],
			[
				// everyThrowingAccessor()
				[$this->message('getForm'), 27, $formTip],
				[
					$this->message('lookup'),
					28,
					$attachTip . 'or use lookup($type, false), which answers null instead of throwing.',
				],
				[
					$this->message('lookupPath'),
					29,
					$attachTip . 'or use lookupPath($type, false), which answers null instead of throwing.',
				],
				[
					$this->message('getPresenter'),
					32,
					$attachTip . 'or use getPresenterIfExists(), which answers null instead of throwing.',
				],
				// getUniqueId() has no no-throw spelling, so its tip is the bare one.
				[$this->message('getUniqueId'), 33, $attachTip . 'and ask afterwards.'],
				// aRemovedComponentIsDetachedAgain()
				[$this->message('getForm'), 90, $formTip],
				// aStoreWithNothingRunningAfterItStillReports()
				[$this->message('getForm'), 100, $formTip],
				// armsThatDisagreeArePossible()
				[$this->possibly('getForm'), 110, $this->possiblyTip('it is attached on some paths reaching it')],
				// armsThatAgreeStayDetached()
				[$this->message('getForm'), 120, $formTip],
				// aBranchArmIsEnteredAtTheHeaderState()
				[$this->message('getForm'), 127, $formTip],
				// anElseifConditionThatMovesNothingKeepsTheAnswer()
				[$this->message('getForm'), 153, $formTip],
				// aLoopEntryIsWidenedToPossible()
				[$this->possibly('getForm'), 165, $this->possiblyTip('it is attached on some paths reaching it')],
				// aConstructionInsideALoopStillReports()
				[$this->message('getForm'), 177, $formTip],
				// aConstructionInsideAClosureStillReports()
				[$this->message('getForm'), 214, $formTip],
				// aSecondMentionInTheSameStatementStillReports()
				[$this->message('getForm'), 225, $formTip],
				// aConstructionCalledOnDirectly()
				[$this->message('getForm'), 233, $formTip],
				// aConstructorGivenArgumentsIsFollowed()
				[$this->message('getForm'), 243, $formTip],
				// aConstructionCalledOnDirectlyWithArgumentsIsFollowed()
				[$this->message('getForm'), 251, $formTip],
			],
		);
	}

	private function possibly(string $accessor): string
	{
		return "$accessor() may throw Nette\\InvalidStateException here.";
	}

	private function possiblyTip(string $reasons): string
	{
		return 'The component is not attached to a parent on some path reaching the call: ' . $reasons
			. '. Attach the component first — $container[\'name\'] = $component — or use getForm(false), which answers null instead of throwing.';
	}

	private function message(string $accessor): string
	{
		return "$accessor() always throws Nette\\InvalidStateException here.";
	}

}
