<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Rules\Rule;
use function array_merge;

/**
 * An add a method makes on the form handed to it proves the name after the call, unless a scanned subclass overrides the
 * method.
 *
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class ReadPointFinalityTest extends InferenceRuleTest
{

	private const SOME_PATHS = 'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.';

	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(FormShapeUnknownAccessRule::class);
	}

	public function testAnAddOfAMethodASubclassOverridesProvesNothing(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Finality/ReadPointFinality.php'], [
			["Form component 'x' may not exist.", 54, self::SOME_PATHS],
			["Form component 'x' may not exist.", 60, self::SOME_PATHS],
		]);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return array_merge(parent::getAdditionalConfigFiles(), [__DIR__ . '/read-point-finality.neon']);
	}

}
