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
final class InferencePrecisionRuleTest extends InferenceRuleTest
{

	private const OPEN = 'The form shape is open. Form shape opened by: unfollowed_call. Check it with isset() or getComponent($name, false) first.';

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
		);
	}

	public function testAnAddThroughAnAncestorOfAChild(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/PrecisionGetFormHop.php'],
			[
				["Form component 'nope' does not exist.", 16],
				["Form component 'nope' does not exist.", 26],
				["Form component 'nope' does not exist.", 34],
				["Form component 'nope' does not exist.", 43],
				["Form component 'nope' does not exist.", 52],
				["Form component 'nope' does not exist.", 61],
				["Form component 'nope' does not exist.", 70],
				["Form component 'late' may not exist.", 81, self::OPEN],
				["Form component 'a' may not exist.", 91, self::SOME_PATHS],
				["Form component 'late' may not exist.", 92, self::OPEN],
				["Form component 'nope' may not exist.", 93, self::OPEN],
				["Form component 'inBox' does not exist.", 105],
			],
		);
	}

}
