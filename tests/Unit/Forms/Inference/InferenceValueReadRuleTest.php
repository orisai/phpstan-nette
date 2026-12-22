<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormValueReadRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\GuardedValueReadsDto;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\NameOnlyDto;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\ValueReadsDto;

/**
 * @extends InferenceRuleTest<FormValueReadRule>
 */
final class InferenceValueReadRuleTest extends InferenceRuleTest
{

	/** @return FormValueReadRule */
	protected function getRule(): Rule
	{
		return new FormValueReadRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(ContainerModel::class),
		);
	}

	public function testAMissingValueIsReportedWhereItIsRead(): void
	{
		$guard = ' Read it inside isset() or ??, or after a condition checking it.';
		$quick = "The validation scope of button 'quick' (line 25) leaves it out; \$button->isSubmittedBy() checks which button submitted the form.";
		$cancel = "The validation scope of button 'cancel' (line 26) leaves it out; \$button->isSubmittedBy() checks which button submitted the form.";
		$disabled = ' The control is disabled or omitted on some paths only.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/ValueReads.php'],
			[
				["Form field 'note' may be missing from the values: reading it warns and gives null.", 32, $quick . $disabled . $guard],
				["Form field 'hidden' is missing from the values: reading it warns and gives null.", 38, 'The control is disabled or omitted.'],
				["Form field 'note' may be missing from the values array.", 41, $quick . $disabled . $guard],
				[
					'Property ' . ValueReadsDto::class . "::\$note may be uninitialized: form field 'note' may be missing from the values, and reading it throws.",
					48,
					$quick . $disabled . $guard,
				],
				["Form field 'name' may be missing from the values: reading it warns and gives null.", 53, $cancel . $guard],
				[
					'Property ' . ValueReadsDto::class . "::\$note is uninitialized: form field 'note' is missing from the values, and reading it throws.",
					63,
					$quick . $disabled,
				],
			],
		);
	}

	public function testAReadOfValuesMappedOnSomePathsIsPossible(): void
	{
		$somePaths = 'The control is disabled or omitted. The values are mapped by setMappedType() on some paths only, or to'
			. ' another class. Read it inside isset() or ??, or after a condition checking it.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/MappedTypeOnSomePaths.php'], [
			[
				"Form field 'name' is missing from the values: reading it warns and gives null.",
				55,
				'The control is disabled or omitted. Mapped to ' . NameOnlyDto::class . ', reading it throws.',
			],
			[
				'Property ' . NameOnlyDto::class . "::\$name may be uninitialized: form field 'name' may be missing from the values, and reading it throws.",
				69,
				$somePaths,
			],
			["Form field 'name' may be missing from the values: reading it warns and gives null.", 81, $somePaths],
			[
				'Property ' . NameOnlyDto::class . "::\$name is uninitialized: form field 'name' is missing from the values, and reading it throws.",
				95,
				'The control is disabled or omitted.',
			],
		]);
	}

	public function testAControlIsEstablishedOnlyOnTheFormTheValuesComeFrom(): void
	{
		$message = "Form field 'nope' may be missing from the values: reading it warns and gives null.";
		$rest = 'the form shape is opened by: dynamic_name. Read it inside isset() or ??, or after a condition checking it.';
		$exists = 'The control exists here, but the analysis does not know whether it is disabled, omitted or out of a'
			. ' validation scope: ' . $rest;
		$open = 'The form may have fields the analysis does not know, its shape is opened by: dynamic_name. Read it inside'
			. ' isset() or ??, or after a condition checking it.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/RebindValueReads.php'], [
			[$message, 26, $exists],
			[$message, 35, $open],
			[$message, 49, $open],
			[$message, 58, $open],
			[$message, 69, $exists],
			[$message, 78, $exists],
			[$message, 88, $open],
			[$message, 105, $open],
			[$message, 145, $open],
			[$message, 155, $exists],
			[$message, 173, $open],
		]);
	}

	public function testAValueReadOfANameTheShapeLacksIsAMissingValue(): void
	{
		$guard = ' Read it inside isset() or ??, or after a condition checking it.';
		$open = static fn (string $reasons): string => 'The form may have fields the analysis does not know, its shape is opened by: '
			. $reasons . '.' . $guard;
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/UnknownValueReads.php'],
			[
				["Form field 'nope' may be missing from the values: reading it warns and gives null.", 17, $open('dynamic_name')],
				["Form field 'nope' may be missing from the values: reading it warns and gives null.", 26, $open('unfollowed_call')],
				[
					"Form field 'nope' may be missing from the values: reading it warns and gives null.",
					36,
					$open('dynamic_name,unfollowed_call'),
				],
				["Form field 'whatever' is missing from the values: reading it warns and gives null.", 51, "The form has no field 'whatever'."],
				["Form field 'nope' is missing from the values: reading it warns and gives null.", 60, "The form has no field 'nope'."],
				["Form field 'nope' is missing from the values: reading it warns and gives null.", 61, "The form has no field 'nope'."],
				["Form field 'save' is missing from the values: reading it warns and gives null.", 62, "The form has no field 'save'."],
				["Form field 'nope' may be missing from the values: reading it warns and gives null.", 78, $open('dynamic_name')],
				["Form field 'nope' may be missing from the values array.", 79, $open('dynamic_name')],
				["Form field 'nope' is missing from the values: reading it warns and gives null.", 91, "The form has no field 'nope'."],
				["Form field 'outer-a' is missing from the values: reading it warns and gives null.", 101, "The form has no field 'outer-a'."],
			],
		);
	}

	public function testAGuardOfTheControlRemovesOnlyThatItMayNotExist(): void
	{
		$guard = ' Read it inside isset() or ??, or after a condition checking it.';
		$crate = static fn (string $name): string => "Form field '$name' may be missing from the values: reading it warns and gives null.";
		$flags = 'The control exists here, but the analysis does not know whether it is disabled, omitted or out of a'
			. ' validation scope: the form shape is opened by: dynamic_name.' . $guard;
		$somePaths = 'The control is added on some paths only.' . $guard;
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/GuardedValueReads.php'],
			[
				[$crate('group'), 35, $flags],
				[
					$crate('other'),
					36,
					'The form may have fields the analysis does not know, its shape is opened by: dynamic_name.' . $guard,
				],
				[$crate('sometimes'), 48, $somePaths],
				[$crate('sometimes'), 78, $somePaths],
				[$crate('both'), 95, 'The control is disabled or omitted on some paths only.' . $guard],
				[
					'Property ' . GuardedValueReadsDto::class . "::\$sometimes may be uninitialized: form field 'sometimes' may be missing from the values, and reading it throws.",
					108,
					$somePaths,
				],
				[
					$crate('unguarded'),
					122,
					'The form may have fields the analysis does not know, its shape is opened by: dynamic_name.' . $guard,
				],
				[$crate('group'), 127, $flags],
			],
		);
	}

	public function testAGuardOfANestedControlAndAThrowingReadBeforeIt(): void
	{
		$tip = 'The control is added on some paths only. Read it inside isset() or ??, or after a condition checking it.';
		$this->analyse([__DIR__ . '/Fixtures/Rule/GuardedValueReadEdges.php'], [
			["Form field 'city' may be missing from the values: reading it warns and gives null.", 28, $tip],
			["Form field 'sometimes' may be missing from the values: reading it warns and gives null.", 44, $tip],
			["Form field 'sometimes' may be missing from the values: reading it warns and gives null.", 66, $tip],
			["Form field 'sometimes' may be missing from the values: reading it warns and gives null.", 84, $tip],
			[
				"Form field 'nope' may be missing from the values: reading it warns and gives null.",
				92,
				'The form may have fields the analysis does not know, its shape is opened by: registered_outside_factory.'
					. ' Read it inside isset() or ??, or after a condition checking it.',
			],
			[
				"Form field 'other' may be missing from the values: reading it warns and gives null.",
				94,
				'The control exists here, but the analysis does not know whether it is disabled, omitted or out of a'
					. ' validation scope: the form shape is opened by: registered_outside_factory.'
					. ' Read it inside isset() or ??, or after a condition checking it.',
			],
		]);
	}

}
