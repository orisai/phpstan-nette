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
final class InferenceUnknownRuleTest extends InferenceRuleTest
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

	public function testUnknownAccess(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/UnknownAccess.php'],
			[
				[
					"Form component 'nope' may not exist.",
					17,
					'The form shape is open. Form shape opened by: dynamic_name. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'nope' may not exist.",
					26,
					'The form shape is open. Form shape opened by: extension_method,dynamic_name. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'nope' may not exist.",
					36,
					'The form shape is open. Form shape opened by: dynamic_name,extension_method. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'nope' does not exist.",
					59,
				],
				[
					"Form component 'nope' does not exist.",
					67,
				],
				["Form component 'nope' may not exist.", 81, 'The form shape is open. Form shape opened by: callback_timing. Check it with isset() or getComponent($name, false) first.'],
			],
		);
	}

	public function testAnOffsetWriteOfAnUnknownValueNamesItsReason(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/OffsetWrittenUnknownValue.php'],
			[
				[
					"Form value 'raw' has an unknown type.",
					15,
					'Form shape opened by: unresolved_origin',
				],
			],
		);
	}

	/**
	 * An opaque slot lost its VALUE type, not its component. FormShapeProjector::offset() now reads
	 * the control class back out of componentTypes for these names instead of answering mixed, and
	 * this report is what still says the value side is unreadable — the two axes are independent and
	 * the type resolution must not silence the report. Both spellings keep it: the component access
	 * (whose type does now resolve) and the value read (which is what the message is about).
	 */
	public function testOpaqueSlotStillReportsAnUnknownValue(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/OpaqueSlotAccess.php'],
			[
				[
					"Form value 'a' has an unknown type.",
					17,
					'Form shape opened by: form_aliased',
				],
				[
					"Form value 'a' has an unknown type.",
					27,
					'Form shape opened by: form_aliased',
				],
			],
		);
	}

	/**
	 * The property channel's openness reason names LOST fields — an unmodelled external write may
	 * have added the accessed name, and may equally have removed a listed one. It therefore belongs
	 * in the rule's lost-field set, exactly as it belongs in LOST_FIELD_UNKNOWN_REASONS; a rule
	 * whose own copy of that set omits it turns every property-held form into a false-positive
	 * factory the moment the consumer channel is wired up.
	 */
	public function testPropertyWriteUnmodelledIsNotAnUnknownAccess(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/PropertyWriteUnmodelledAccess.php'], []);
	}

}
