<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormValueReadRule;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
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

}
