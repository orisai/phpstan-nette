<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference;

use Nette\Forms\Controls\Button;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\FormWriteAccessRule;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\Rule;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\WriteEdgesDto;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\WriteEdgesOtherDto;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\WriteSubclassIntInput;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\WriteSubclassIntSelect;
use function sprintf;

/**
 * @extends InferenceRuleTest<FormWriteAccessRule>
 */
final class InferenceWriteRuleTest extends InferenceRuleTest
{

	private const UNKNOWN_KEY_TIP = 'Nette ignores a key no control of the form has. Remove it, or add the control.';

	private const LOCAL_TIP = 'The value reads a local variable, which the form\'s shape does not follow, so the control reads any scalar outside a validated context. Write a literal or a typed property, or a string.';

	private const CHOICE_TIP = 'Nette checks a written choice against the items unless checkDefaultValue(false) is called.';

	private const KEYS_TIP = 'The keys are those of @orisai-nette-form-choice. ' . self::CHOICE_TIP;

	private const BUTTON_TIP = 'Nette keeps a value written into a button as it is until a submission replaces it, so getValue() returns it instead of a string or null.';

	private const READ_BACK_TIP = 'Nette keeps a value written into a text control as it is until a submission replaces it, so getValue() returns it instead of a string. Write a string.';

	/** @return FormWriteAccessRule */
	protected function getRule(): Rule
	{
		return new FormWriteAccessRule(
			TestGuard::of(self::getContainer()),
			true,
			self::getContainer()->getByType(TypeStringResolver::class),
			self::createReflectionProvider(),
			self::getContainer()->getByType(ContainerModel::class),
			self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
		);
	}

	public function testAValueNoKeyOfTheChoiceTagIsReportedWhateverTheItems(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/Rule/ChoiceKeys/ChoiceWrites.php'], [
			[self::choice(
				'int',
				'IntSelect',
				"takes keys int, 'zz' is none of them, setDefaultValue() throws.",
			), 29, self::KEYS_TIP],
			[self::choice(
				'int',
				'IntSelect',
				'takes keys int, string may be none of them, setDefaultValue() may throw.',
			), 30, self::KEYS_TIP],
			[self::choice(
				'country',
				'CountrySelect',
				"takes keys 'cz'|'pl'|'sk', int is none of them, setValue() throws.",
			), 35, self::KEYS_TIP],
			[self::choice('country', 'CountrySelect', "has no item 'de', setValue() may throw."), 36, self::CHOICE_TIP],
			[self::choice('country', 'CountrySelect', "has no item 'de', setValue() throws."), 37, self::CHOICE_TIP],
			[self::choice(
				'multi',
				'IntMultiSelect',
				"takes keys int, 'zz' is none of them, setValue() throws.",
			), 44, self::KEYS_TIP],
			[self::choice(
				'multi',
				'IntMultiSelect',
				'takes keys int, int|string may be none of them, setValue() may throw.',
			), 45, self::KEYS_TIP],
			[self::choice(
				'int',
				'IntSelect',
				"takes keys int, 'zz' is none of them, setDefaults() throws.",
			), 48, self::KEYS_TIP],
		]);
	}

	private static function choice(string $field, string $class, string $message): string
	{
		return "Form field '" . $field . "' (Tests\\OriPhpstan\\Nette\\Unit\\Forms\\Inference\\Fixtures\\Rule\\ChoiceKeys\\"
			. $class . ') ' . $message;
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
				...(InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2') ? [] : [[
					"Form field 'a' (Nette\\Forms\\Controls\\SelectBox) accepts string|int|BackedEnum|null, float given.",
					89,
				]]),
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

	public function testAFixedValueIsWrittenAsSetValue(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')) {
			self::markTestSkipped('setFixedValue() is new in nette/forms 3.3.2');
		}

		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/WriteFixedValue.php'],
			[
				["Form field 'a' (Nette\\Forms\\Controls\\TextInput) accepts scalar|Stringable|null, array{1, 2} given.", 21],
				["Form field 'b' (Nette\\Forms\\Controls\\SelectBox) has no item '1.5', setFixedValue() throws.", 23, self::CHOICE_TIP],
				["setFixedValue() on upload field 'c' has no effect.", 25],
				[
					"Form field 'd' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.",
					26,
					self::READ_BACK_TIP,
				],
			],
		);
	}

	public function testAChoiceTakesAScalarFrom332(): void
	{
		$field = "Form field 'a' (Nette\\Forms\\Controls\\SelectBox)";
		if (InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')) {
			$this->analyse(
				[__DIR__ . '/Fixtures/Rule/WriteChoiceScalar.php'],
				[
					[$field . " has no item '1.5', setValue() throws.", 17, self::CHOICE_TIP],
					[$field . " has no item '', setValue() throws.", 18, self::CHOICE_TIP],
					[$field . ' accepts scalar|Stringable|BackedEnum|null, array{1} given.', 20],
				],
			);

			return;
		}

		$accepts = $field . ' accepts string|int|BackedEnum|null, ';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/WriteChoiceScalar.php'],
			[
				[$accepts . 'float given.', 15],
				[$accepts . 'true given.', 16],
				[$accepts . 'float given.', 17],
				[$accepts . 'false given.', 18],
				[$accepts . 'Tests\\OriPhpstan\\Nette\\Unit\\Forms\\Inference\\Fixtures\\Rule\\WriteChoiceKey given.', 19],
				[$accepts . 'array{1} given.', 20],
				["Form field 'r' (Nette\\Forms\\Controls\\RadioList) accepts string|int|BackedEnum|null, float given.", 22],
			],
		);
	}

	public function testSetValues(): void
	{
		$unknown = static fn (string $type): string => "setValues() writes values of unknown structure ($type) into the form.";
		$tip = 'The form takes array{a?: bool|float|int|string|Stringable|null}, each key given explicitly. Write an array whose keys and value types the analysis knows.';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/SetValues.php'],
			[
				["setValues() writes key 'extra', which names no control of the form.", 28, self::UNKNOWN_KEY_TIP],
				[$unknown('Nette\Utils\ArrayHash'), 61, $tip],
				["setValues() writes key 'age', which names no control of the form.", 69, self::UNKNOWN_KEY_TIP],
				[$unknown('Traversable'), 77, $tip],
				[
					'Form values must be an array or Traversable, string given.',
					85,
				],
				[$unknown('iterable'), 93, $tip],
			],
		);
	}

	public function testValuesOfAType(): void
	{
		$tip = sprintf(
			'The form takes array{count?: bool|float|int|string|Stringable|null, size?: %s}, each key given explicitly. Write an array whose keys and value types the analysis knows.',
			InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')
				? 'BackedEnum|bool|float|int|string|Stringable|null'
				: 'BackedEnum|int|string|null',
		);
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/SetValuesTyped.php'],
			[
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 24, self::READ_BACK_TIP],
				["Form field 'size' (Nette\\Forms\\Controls\\SelectBox) has no item 'xl', setDefaults() may throw.", 24, self::CHOICE_TIP],
				['setDefaults() writes values of unknown structure (array<string, mixed>) into the form.', 25, $tip],
				["setDefaults() writes key 'n', which names no control of the form.", 26, self::UNKNOWN_KEY_TIP],
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 27, self::READ_BACK_TIP],
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type does not allow.", 28, self::READ_BACK_TIP],
				["Form field 'count' (Nette\\Forms\\Controls\\TextInput) reads back any scalar the value written here may be, which its read type may not allow.", 29, self::LOCAL_TIP],
				['setDefaults() writes values of unknown structure (array<string, mixed>) into the form.', 39, $tip],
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

	public function testABuiltInControlSubclassIsWrittenByItsOwnWriteType(): void
	{
		$input = "Form field 'n' (" . WriteSubclassIntInput::class . ')';
		$select = "Form field 's' (" . WriteSubclassIntSelect::class . ')';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/WriteSubclassType.php'],
			[
				[$input . ' accepts int|null, string given.', 15],
				[$input . ' accepts int|null, string given.', 18],
				[$select . ' accepts int|null, string given.', 27],
				[$select . ' has no item 5, setDefaultValue() throws.', 28, self::CHOICE_TIP],
				[$select . ' accepts int|null, string given.', 29],
			],
		);
	}

	public function testAButtonReadsBackWhatItIsWrittenBeyondItsReadType(): void
	{
		$button = static fn (string $name): string => "Form field '" . $name . "' (" . Button::class . ')';
		$this->analyse(
			[__DIR__ . '/Fixtures/Rule/WriteButtons.php'],
			[
				[$button('b') . ' reads int back as written, which its read type does not allow.', 20, self::BUTTON_TIP],
				[$button('b') . ' reads true back as written, which its read type does not allow.', 21, self::BUTTON_TIP],
				[$button('b') . ' reads int|string back as written, which its read type may not allow.', 22, self::BUTTON_TIP],
				[$button('own') . ' reads float back as written, which its read type does not allow.', 23, self::BUTTON_TIP],
				[$button('b') . ' reads int back as written, which its read type does not allow.', 26, self::BUTTON_TIP],
				[
					'setDefaults() writes values of unknown structure (array<string, mixed>) into the form.',
					38,
					'The form takes array{name?: bool|float|int|string|Stringable|null}, each key given explicitly. Write an array whose keys and value types the analysis knows.',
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

	public function testWritesTheAnalysisCannotCheckKeyByKey(): void
	{
		$unknown = static fn (string $given): string => sprintf(
			'setValues() writes values of unknown structure (%s) into the form.',
			$given,
		);
		$tip = static fn (string $expected): string => sprintf(
			'The form takes %s, each key given explicitly. Write an array whose keys and value types the analysis knows.',
			$expected,
		);
		$text = 'array{%s?: bool|float|int|string|Stringable|null}';
		$this->analyse([__DIR__ . '/Fixtures/Rule/WriteEdges.php'], [
			[$unknown('array<string, string>'), 34, $tip(sprintf($text, 'city'))],
			[$unknown('array<string, string>'), 42, $tip(sprintf($text, 'a'))],
			[
				$unknown(WriteEdgesDto::class . '|' . WriteEdgesOtherDto::class),
				52,
				$tip(sprintf($text, 'a')),
			],
			[
				"Form field 'a' (Nette\\Forms\\Controls\\TextInput) reads int back as written, which its read type may not allow.",
				67,
				self::READ_BACK_TIP,
			],
			[
				"Form field 'b' (Nette\\Forms\\Controls\\TextInput) accepts scalar|Stringable|null, stdClass given, which it may not accept.",
				67,
			],
		]);
	}

}
