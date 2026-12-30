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
			self::getContainer()->getService('orisai.nette.forms.scopedBodies'),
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
					'The form shape is open. Form shape opened by: unfollowed_call. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'nope' may not exist.",
					36,
					'The form shape is open. Form shape opened by: dynamic_name,unfollowed_call. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'whatever' does not exist.",
					51,
				],
				[
					"Form component 'nope' does not exist.",
					59,
				],
				[
					"Form component 'nope' does not exist.",
					67,
				],
				["Form component 'nope' does not exist.", 79],
			],
		);
	}

	public function testAReadOfACallsResultIsTheFormItsTracedBodyReturns(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CallResultReads.php', __DIR__ . '/Fixtures/Rule/CallResultReadsFactory.php'],
			[
				["Form component 'nope' does not exist.", 27],
				["Form component 'nope' does not exist.", 29],
				["Form component 'nope' does not exist.", 31],
				["Form component 'nope' does not exist.", 33],
				[
					"Form component 'm' may not exist.",
					35,
					'The form holds it on some paths only. Check it with isset() or getComponent($name, false) first.',
				],
				[
					"Form component 'nope' may not exist.",
					36,
					'The form shape is open. Form shape opened by: unresolved_origin. Check it with isset() or getComponent($name, false) first.',
				],
				["Form component 'nope' does not exist.", 40],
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
					'The component written under this name is of a class the analysis does not know.',
				],
			],
		);
	}

	public function testAControlHandedToAnAttributeKeepsItsValue(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/OpaqueSlotAccess.php'], []);
	}

	/**
	 * An unmodelled external property write is a lost-field reason: the accessed name may have been added, so the read
	 * is no unknown access.
	 */
	public function testPropertyWriteUnmodelledIsNotAnUnknownAccess(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/PropertyWriteUnmodelledAccess.php'], []);
	}

	/** A variable the receiver was assigned from may hold another form by the time the receiver is read. */
	public function testAReceiverIsWhatItsAssignmentGaveIt(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/RenamedSourceReads.php'], [
			["Form component 'two' does not exist.", 49],
		]);
	}

}
