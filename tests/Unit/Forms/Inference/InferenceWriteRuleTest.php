<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use OriPhpstan\Nette\Forms\Rule\FormWriteAccessRule;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;

/**
 * @extends InferenceRuleTest<FormWriteAccessRule>
 */
final class InferenceWriteRuleTest extends InferenceRuleTest
{

	private const CHOICE_TIP = 'Nette checks a written choice against the items unless checkDefaultValue(false) is called.';

	private const READ_BACK_TIP = 'Nette keeps a value written into a text control as it is until a submission replaces it, so getValue() returns it instead of a string. Write a string.';

	/** @return FormWriteAccessRule */
	protected function getRule(): Rule
	{
		return new FormWriteAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(TypeStringResolver::class),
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
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/SetValues.php'],
			[
				[
					'Form values must be an array or Traversable, string given.',
					85,
				],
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
