<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use function dirname;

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
			self::getContainer()->getService('orisai.nette.forms.scopedBodies'),
		);
	}

	public function testAnAddThroughAnAncestorOfAChild(): void
	{
		$this->analyse(
			[dirname(__DIR__, 3) . '/Fixtures/FormsPrecision/GetFormHop.php'],
			[
				["Form component 'nope' does not exist.", 15],
				["Form component 'nope' does not exist.", 25],
				["Form component 'nope' does not exist.", 33],
				["Form component 'nope' does not exist.", 42],
				["Form component 'nope' does not exist.", 51],
				["Form component 'nope' does not exist.", 60],
				["Form component 'nope' does not exist.", 69],
				["Form component 'late' may not exist.", 80, self::OPEN],
				["Form component 'a' may not exist.", 90, self::SOME_PATHS],
				["Form component 'late' may not exist.", 91, self::OPEN],
				["Form component 'nope' may not exist.", 92, self::OPEN],
				["Form component 'inBox' does not exist.", 104],
			],
		);
	}

}
