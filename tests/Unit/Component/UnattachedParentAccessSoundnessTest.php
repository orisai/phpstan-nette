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
		$this->analyse(
			[self::Fixtures . '/SoundnessAttachmentFixture.php'],
			[
				// aFirstClassCallableInvokedThroughALocalMayAttach()
				[
					self::possibly(),
					24,
					self::possiblyTip(
						'it is attached on some paths reaching it; it is handed to or reachable by code the analysis does not read',
					),
				],
				// aFirstClassCallableCreatedOnlyAttachesNothing()
				[self::certain(), 31, self::certainTip()],
				// aFinallyBlockRunsOnTheReturn()
				[self::certain(), 40, self::certainTip()],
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
