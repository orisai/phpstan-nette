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
final class UnattachedParentAccessSoundnessPhp85Test extends RuleTestCase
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
			__DIR__ . '/php85.neon',
		];
	}

	/**
	 * @requires PHP >= 8.4
	 */
	public function testAPipeCallsItsCallableWithTheValue(): void
	{
		$this->analyse(
			[self::Fixtures . '/SoundnessAttachment85Fixture.php'],
			[
				// aPipeAttaches(): none
				// aPipeToAMethodNotAttaching()
				[self::certain(), 23, self::certainTip()],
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

}
