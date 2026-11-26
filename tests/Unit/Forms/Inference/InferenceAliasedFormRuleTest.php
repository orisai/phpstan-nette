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
final class InferenceAliasedFormRuleTest extends InferenceRuleTest
{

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

	public function testAliasedFormStaysOpen(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/AliasedFormOpen.php'],
			[
				["Form component 'b' may not exist.", 17, 'The form shape is open. Form shape opened by: form_aliased. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'b' may not exist.", 27, 'The form shape is open. Form shape opened by: form_aliased. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'nope' does not exist.", 37],
				["Form component 'b' may not exist.", 56, 'The form shape is open. Form shape opened by: form_aliased. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'b' may not exist.", 66, 'The form shape is open. Form shape opened by: form_aliased. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'nope' does not exist.", 76],
				["Form component 'fromClosure' may not exist.", 88, 'The form shape is open. Form shape opened by: form_aliased. Check it with isset() or getComponent($name, false) first.'],
				["Form component 'nope' does not exist.", 100],
			],
		);
	}

}
