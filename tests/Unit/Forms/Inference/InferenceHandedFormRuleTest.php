<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * Reads in methods the traced shapes give the form their calls on `$this` hand them (the fixtures are first-party
 * code, so the trace reads them).
 *
 * @extends InferenceRuleTest<FormShapeUnknownAccessRule>
 */
final class InferenceHandedFormRuleTest extends InferenceRuleTest
{

	private const OPEN = 'The form shape is open. Form shape opened by: unfollowed_call,unresolved_origin. Check it with isset() or getComponent($name, false) first.';

	/** A protected method of a final class is called by its own class only. */
	private const OPEN_CALLED_BY_ITS_CLASS = 'The form shape is open. Form shape opened by: unfollowed_call. Check it with isset() or getComponent($name, false) first.';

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

	public function testTheMethodsOwnWritesAndAddsOnAnOpenForm(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/HelperParamOwnAdds.php'],
			[
				["Form component 'unknown' may not exist.", 49, self::OPEN_CALLED_BY_ITS_CLASS],
				["Form component 'late' may not exist.", 82, self::SOME_PATHS],
				["Form component 'half' may not exist.", 92, self::SOME_PATHS],
				["Form component 'gone' may not exist.", 113, self::SOME_PATHS],
				["Form component 'early' may not exist.", 121, self::SOME_PATHS],
				["Form component 'unknown' may not exist.", 148, self::OPEN],
			],
		);
	}

	public function testAPrivateMethodHandedTwoClosedForms(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/HelperParamTwoForms.php'],
			[
				["Form component 'first' may not exist.", 44, self::SOME_PATHS],
				["Form component 'later' may not exist.", 52, self::SOME_PATHS],
				["Form component 'nope' does not exist.", 53],
			],
		);
	}

}
