<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormWriteAccessRule;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormWriteAccessRule>
 */
final class InferenceWriteRuleTest extends InferenceRuleTest
{

	private const UNKNOWN_TIP = 'Any change of the values flows into the form unchecked. Write an array whose keys and value types the analysis knows, or check the values first.';

	private const LOCAL_TIP = 'The value reads a local variable, which the form\'s shape does not follow, so the control reads any scalar outside a validated context. Write a literal or a typed property, or a string.';

	private const CHOICE_TIP = 'Nette checks a written choice against the items unless checkDefaultValue(false) is called.';

	private const READ_BACK_TIP = 'Nette keeps a value written into a text control as it is until a submission replaces it, so getValue() returns it instead of a string. Write a string.';

	/** @return FormWriteAccessRule */
	protected function getRule(): Rule
	{
		return new FormWriteAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(TypeStringResolver::class),
			self::getContainer()->getByType(ContainerModel::class),
		);
	}

	public function testWrite(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/Write.php'],
			[
				[
					"Form field 'a' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.",
					25,
					self::READ_BACK_TIP,
				],
				[
					"Form field 'a' (Nette\\Forms\\Controls\\TextInput) accepts scalar|Stringable|null, array{1, 2} given.",
					41,
				],
				[
					"Form field 'a' (Nette\\Forms\\Controls\\Checkbox) accepts scalar|null, array{'x'} given.",
					73,
				],
				[
					"Form field 'a' (Nette\\Forms\\Controls\\SelectBox) accepts string|int|BackedEnum|null, float given.",
					89,
				],
				[
					"Form field 'a' (Nette\\Forms\\Controls\\MultiSelectBox) accepts iterable<scalar|Stringable|BackedEnum>|scalar|null, stdClass given.",
					105,
				],
				[
					"Form field 'a' (Nette\\Forms\\Controls\\DateTimeControl) accepts DateTimeInterface|string|int|null, true given.",
					129,
				],
				[
					"Form field 'a' (Nette\\Forms\\Controls\\ColorPicker) accepts string|null, int given.",
					145,
				],
				[
					"setValue() on upload field 'a' has no effect.",
					153,
				],
				[
					"setValue() on upload field 'a' has no effect.",
					161,
				],
			],
		);
	}

	public function testSetValues(): void
	{
		$unknown = static fn (string $type): string => "setValues() writes values of unknown structure ($type) into the form; controls 'a' may receive a value they do not accept or read back.";
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/SetValues.php'],
			[
				[$unknown('Nette\Utils\ArrayHash'), 61, self::UNKNOWN_TIP],
				[$unknown('Traversable'), 77, self::UNKNOWN_TIP],
				[
					'Form values must be an array or Traversable, string given.',
					85,
				],
				[$unknown('iterable'), 93, self::UNKNOWN_TIP],
			],
		);
	}

	public function testValuesOfAType(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/SetValuesTyped.php'],
			[
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 24, self::READ_BACK_TIP],
				["Form field 'size' (Nette\\Forms\\Controls\\SelectBox) has no item 'xl', setDefaults() may throw.", 24, self::CHOICE_TIP],
				["setDefaults() writes values of unknown structure (array<string, mixed>) into the form; controls 'count', 'size' may receive a value they do not accept or read back.", 25, self::UNKNOWN_TIP],
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 27, self::READ_BACK_TIP],
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 28, self::READ_BACK_TIP],
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads back any scalar the value written here may be, which its read type may not allow.", 29, self::LOCAL_TIP],
				["setDefaults() writes values of unknown structure (array<string, mixed>) into the form; controls 'count', 'size' may receive a value they do not accept or read back.", 39, self::UNKNOWN_TIP],
			],
		);
	}

	public function testAChoiceWriteIsCheckedAgainstItemsTheAnalysisKnowsUnlessTheCheckIsOff(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/WriteChoiceItems.php'],
			[
				["Form field 'checked' (Nette\\Forms\\Controls\\SelectBox) has no item 'zz', setDefaultValue() throws.", 25, self::CHOICE_TIP],
			],
		);
	}

	public function testUploadButtons(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/UploadButtons.php'],
			[
				[
					"setValue() on upload field 'a' has no effect.",
					15,
				],
				[
					"setValue() on upload field 'a' has no effect.",
					23,
				],
			],
		);
	}

	public function testAsymmetry(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/Asymmetry.php'],
			[],
		);
	}

	public function testCustomControlWrite(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/CustomControlWrite.php'],
			[
				[
					"Form field 'x' (Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\WriteRating) accepts 'a'|'b'|'c', string given.",
					21,
				],
			],
		);
	}

	public function testAWriteTheControlRejectsOrReadsBackWiderIsReported(): void
	{
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/WriteReadBack.php'],
			[
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 17, self::READ_BACK_TIP],
				["Form field 'ratio' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 18, self::READ_BACK_TIP],
				["Form field 'label' (Nette\\Forms\\Controls\\TextInput) reads int|string back as written, which its read type may not allow.", 20, self::READ_BACK_TIP],
				["Form field 'note' (Nette\\Forms\\Controls\\TextInput) accepts scalar|Stringable|null, list<string>|string given, which it may not accept.", 21],
				["Form field 'size' (Nette\\Forms\\Controls\\SelectBox) has no item 'xl', setDefaultValue() throws.", 25, self::CHOICE_TIP],
				["Form field 'tags' (Nette\\Forms\\Controls\\MultiSelectBox) has no item 'b', setDefaultValue() throws.", 27, self::CHOICE_TIP],
				["Form field 'size' (Nette\\Forms\\Controls\\SelectBox) has no item 'xl', setDefaults() throws.", 28, self::CHOICE_TIP],
				["Form field 'name' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 28, self::READ_BACK_TIP],
			],
		);
	}

}
