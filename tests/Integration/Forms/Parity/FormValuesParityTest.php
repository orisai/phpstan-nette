<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use ArrayIterator;
use Error;
use Nette\Http\FileUpload;
use Nette\InvalidArgumentException;
use Nette\Utils\ArrayHash;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityEnumDto;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityForms;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityKind;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityNumber;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityRow;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityValuesDto;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use TypeError;
use ValueError;
use function array_map;
use function count;
use function get_class;
use function get_debug_type;
use function is_array;
use const PHP_VERSION_ID;

// What the values of a form are on the installed nette/forms, as the Forms analysis types them. The forms are run in
// Fixtures/ParityForms, outside static analysis, which would otherwise judge the very calls asserted here.
final class FormValuesParityTest extends BaseTestCase
{

	public function testTheMappedTypeAppliesToANullReturnTypeAndToGetUntrustedValuesFromForms32(): void
	{
		self::assertSame(
			[
				'getValues' => ParityValuesDto::class,
				'getValuesNull' => ParityValuesDto::class,
				'getUntrustedValues' => InstalledVersionsGuard::satisfies('nette/forms', '>=3.2')
					? ParityValuesDto::class
					: ArrayHash::class,
				'getUntrustedValuesNull' => ParityValuesDto::class,
			],
			array_map(static fn (object $values): string => get_class($values), ParityForms::mappedValues()),
		);
	}

	public function testANestedContainerMapsItselfInTheCrateAndTheArrayView(): void
	{
		$values = ParityForms::nestedMappedContainer();

		self::assertInstanceOf(ArrayHash::class, $values['object']);
		self::assertInstanceOf(ParityValuesDto::class, $values['object']['person']);
		self::assertInstanceOf(ParityValuesDto::class, $values['array']['person']);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testACaseValueIsConvertedToTheBackedEnumFromForms324(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/forms', '>=3.2.4')) {
			$this->expectException(TypeError::class);
		}

		$values = ParityForms::enumCases();
		self::assertInstanceOf(ParityEnumDto::class, $values);
		self::assertSame(ParityKind::A, $values->kind);
		self::assertSame(ParityNumber::Two, $values->number);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testAValueOutsideTheCasesFailsTheWrite(): void
	{
		$this->expectException(
			InstalledVersionsGuard::satisfies('nette/forms', '~3.2.4 <3.2.10') ? ValueError::class : TypeError::class,
		);
		ParityForms::enumOutsideTheCases();
	}

	public function testUploadsReadPerVersion(): void
	{
		$forms32 = InstalledVersionsGuard::satisfies('nette/forms', '>=3.2');

		self::assertSame(
			$forms32
				? ['single' => 'empty FileUpload', 'multi' => 'empty FileUpload']
				: ['single' => 'null', 'multi' => 'null'],
			self::described(ParityForms::uploads(null, false)),
		);
		self::assertSame(
			['single' => 'empty FileUpload', 'multi' => 'list of 0'],
			self::described(ParityForms::uploads(['other' => '1'], false)),
		);

		if (!$forms32) {
			return;
		}

		self::assertSame(
			['single' => 'null', 'multi' => 'null'],
			self::described(ParityForms::uploads(null, true)),
		);
		self::assertSame(
			['single' => 'null', 'multi' => 'list of 0'],
			self::described(ParityForms::uploads(['other' => '1'], true)),
		);
	}

	public function testACastRuleCastsOnlyAValidValue(): void
	{
		self::assertSame(
			['ruled' => '', 'native' => null, 'nativeFloat' => null],
			ParityForms::castValuesAfterValidation(null),
		);
		self::assertSame(
			['ruled' => 5, 'native' => 7, 'nativeFloat' => 1.5],
			ParityForms::castValuesAfterValidation(['ruled' => '5', 'native' => '7', 'nativeFloat' => '1.5']),
		);
		self::assertSame(
			['ruled' => 'x', 'native' => 'y', 'nativeFloat' => 'z'],
			ParityForms::castValuesAfterValidation(['ruled' => 'x', 'native' => 'y', 'nativeFloat' => 'z']),
		);
	}

	/**
	 * @requires PHP >= 8.1
	 */
	public function testTheEnumRuleKeepsAValidValueUnconvertedOnForms33(): void
	{
		if (!InstalledVersionsGuard::satisfies('nette/forms', '^3.3')) {
			self::markTestSkipped('Form::Enum is new in nette/forms 3.3');
		}

		self::assertSame(
			['valid' => true, 'values' => ['kind' => 'a', 'number' => '2', 'select' => 2]],
			ParityForms::enumRule(['kind' => 'a', 'number' => '2', 'select' => '2']),
		);
		self::assertSame(
			['valid' => true, 'values' => ['kind' => '', 'number' => '', 'select' => 1]],
			ParityForms::enumRule(['select' => '1']),
		);
		self::assertFalse(ParityForms::enumRule(['kind' => 'c', 'number' => '1', 'select' => '1'])['valid']);
		self::assertFalse(ParityForms::enumRule(['kind' => 'a', 'number' => '1', 'select' => '3'])['valid']);
	}

	public function testAnUnknownChoicePartKeyThrowsFromForms33(): void
	{
		self::assertSame('1', ParityForms::radioControlPart('1'));
		if (InstalledVersionsGuard::satisfies('nette/forms', '^3.3')) {
			$this->expectException(InvalidArgumentException::class);
		}

		self::assertSame('xl', ParityForms::radioControlPart('xl'));
	}

	public function testTheLastSetFactoryBuildsTheReplicatorRows(): void
	{
		self::assertSame(['second'], ParityForms::replicatorRowAfterSetFactory());
	}

	// The modifiers the forms domain on the tracing core models (Forms\Tracing\FormsTraceHooks): a required rule set
	// unconditionally (setRequired() with anything but false, an addRule(Form::Filled)) and not inside a condition,
	// omission as setOmitted() decides or setDisabled() where it is not set, null for an empty nullable text, and the
	// tracker field only for a form given a name.
	public function testTheModifiersTheFormsDomainModels(): void
	{
		self::assertSame(
			[
				'required' => [true, false, true, true, false],
				'omitted' => [true, false, true],
				'nullable' => null,
				'tracker' => [false, true, true],
			],
			ParityForms::modifiersTheDomainModels(),
		);
	}

	public function testADefaultReadsBackAsWritten(): void
	{
		self::assertSame(['count' => 5, 'id' => 3, 'age' => '7'], ParityForms::defaultsReadBack());
	}

	public function testGetValuesThrowsInARuleCallbackAndWarnsWhereTheFormIsNotValid(): void
	{
		self::assertSame(
			['rule' => 'throws', 'onValidate' => 'values', 'onSuccess' => 'values'],
			ParityForms::getValuesInHandlers(['n' => '5', 'save' => 'x']),
		);
		self::assertSame(
			['onValidate' => 'warning', 'onError' => 'warning'],
			ParityForms::getValuesInHandlers(['n' => 'x', 'save' => 'x']),
		);
	}

	public function testAMappingToANativeIntFailsWhereTheValueIsNotConverted(): void
	{
		self::assertSame(
			['getValues' => 'TypeError', 'untrustedBeforeValidation' => 'TypeError', 'untrustedAfterValidation' => 'TypeError'],
			ParityForms::intMapping(null),
		);
		self::assertSame(
			['getValues' => 'warning, TypeError', 'untrustedBeforeValidation' => 'TypeError', 'untrustedAfterValidation' => 'TypeError'],
			ParityForms::intMapping(['n' => 'x']),
		);
		self::assertSame(
			['getValues' => 'mapped', 'untrustedBeforeValidation' => 'TypeError', 'untrustedAfterValidation' => 'mapped'],
			ParityForms::intMapping(['n' => '5']),
		);
		self::assertSame(
			['getValues' => 'TypeError', 'untrustedBeforeValidation' => 'TypeError', 'untrustedAfterValidation' => 'TypeError'],
			ParityForms::intMapping(['n' => '']),
		);
	}

	public function testAMappingLeavesThePropertiesOfOmittedAndUnscopedControlsUninitialized(): void
	{
		self::assertSame(['omitted', 'disabled', 'outOfScope', 'absent'], ParityForms::uninitializedByMapping());
	}

	public function testAScopedButtonSubmitsOnlyItsScopeAndItsClickHandlerRunsFirst(): void
	{
		$save = ['name' => 'a', 'box' => ['inner' => 'i'], 'save' => 'x'];
		$cancel = ['name' => '', 'box' => ['inner' => 'i'], 'cancel' => 'x'];
		$partial = ['name' => 'a', 'box' => ['inner' => 'i'], 'partial' => 'x'];
		$all = 'array name,box, box inner, ArrayHash name,box, mapped name,box';
		$none = 'array box, box , ArrayHash box, mapped box';
		$scoped = 'array name,box, box , ArrayHash name,box, mapped name,box';
		self::assertSame(
			["onClick save: $all", "onSuccess: $all", "onSubmit: $all"],
			ParityForms::scopedSubmission($save, 'none'),
		);
		self::assertSame(
			["onClick cancel: $none", "onSuccess: $none", "onSubmit: $none"],
			ParityForms::scopedSubmission($cancel, 'none'),
		);
		self::assertSame(
			["onClick partial: $scoped", "onSuccess: $scoped", "onSubmit: $scoped"],
			ParityForms::scopedSubmission($partial, 'none'),
		);
		self::assertSame(["onClick cancel: $none", 'aborted'], ParityForms::scopedSubmission($cancel, 'abort'));
		self::assertSame(
			["onClick cancel: $none", "onSubmit: $none"],
			ParityForms::scopedSubmission($cancel, 'clear'),
		);
	}

	public function testAMissingValueReadsWithAWarningFromAnArrayHashAndThrowsFromAMappedObject(): void
	{
		$level = PHP_VERSION_ID >= 80_000 ? 'warning' : 'notice';
		self::assertSame(
			[$level, 'NULL', $level, 'NULL', 'not isset', 'coalesced'],
			ParityForms::missingArrayHashReads(),
		);
		self::assertSame(Error::class . ', not isset', ParityForms::missingMappedRead());
	}

	public function testTheReplicatorButtonsEmptyOnSuccessAndTheRemoveButtonHasAnEmptyScope(): void
	{
		self::assertSame(
			['remove scope empty', 'remove scope empty', 'add callback', 'onSubmit rows'],
			ParityForms::replicatorButtons(['name' => '', 'rows' => ['add' => 'x', 0 => ['label' => 'l']]]),
		);
		self::assertSame(
			['remove scope empty', 'remove callback', 'onSubmit rows'],
			ParityForms::replicatorButtons(['name' => '', 'rows' => [0 => ['label' => 'l', 'remove' => 'x']]]),
		);
	}

	public function testAWrittenValueIsAcceptedConvertedOrRejectedAsTheControlDecides(): void
	{
		$cases = [
			['text', 5, '5'],
			['text', true, 'true'],
			['text', ['x'], InvalidArgumentException::class],
			['integer', '7', "'7'"],
			['hidden', 3, '3'],
			['checkbox', 'yes', 'true'],
			['select', '1', '1'],
			['select', true, '1'],
			['select', '', InvalidArgumentException::class],
			['select', 9, InvalidArgumentException::class],
			['multiselect', ['1', 3], InvalidArgumentException::class],
			['color', '', InvalidArgumentException::class],
		];
		foreach ($cases as [$control, $value, $expected]) {
			self::assertSame($expected, ParityForms::writtenValue($control, $value), $control);
		}

		self::assertSame(InvalidArgumentException::class, ParityForms::setDefaultsUnknownKey());
		self::assertSame('x', ParityForms::writeKeyNamingNoControl());
	}

	public function testTheValidityOfTheFormDecidesGetValuesInAHandlerButNotInARuleCallback(): void
	{
		self::assertSame(
			[
				'rule, hasErrors() false' => 'throws',
				'onValidate, isValid() true' => 'values',
				'onValidate, hasErrors() false' => 'values',
				'onValidate, isSuccess() true' => 'values',
				'onValidate, control hasErrors() false' => 'values',
			],
			ParityForms::getValuesUnderValidityConditions(['n' => '5', 'save' => 'x']),
		);
		self::assertSame(
			[
				'onValidate, isValid() false' => 'warning',
				'onValidate, hasErrors() true' => 'warning',
				'onValidate, isSuccess() false' => 'warning',
				'onValidate, control hasErrors() true' => 'warning',
				'onError, hasErrors()' => 'true',
			],
			ParityForms::getValuesUnderValidityConditions(['n' => 'x', 'save' => 'x']),
		);
	}

	public function testValuesWrittenFromAnArrayAnObjectOrAnIterableReachTheControlsTheyName(): void
	{
		$written = ['count' => 5, 'hidden' => ''];
		self::assertSame(
			['values' => $written, 'deprecated' => false],
			ParityForms::defaultsFrom(['count' => 5, 'unknown' => 'x']),
		);
		self::assertSame(
			['values' => $written, 'deprecated' => false],
			ParityForms::defaultsFrom((object) ['count' => 5]),
		);
		self::assertSame(
			['values' => $written, 'deprecated' => false],
			ParityForms::defaultsFrom(ArrayHash::from(['count' => 5])),
		);
		self::assertSame(
			['values' => $written, 'deprecated' => false],
			ParityForms::defaultsFrom(new ArrayIterator(['count' => 5])),
		);
		self::assertSame(
			['values' => $written, 'deprecated' => InstalledVersionsGuard::satisfies('nette/forms', '^3.3')],
			ParityForms::defaultsFrom(new ParityRow()),
		);
	}

	public function testAChoiceWriteOutsideTheItemsThrowsUnlessTheCheckIsOff(): void
	{
		self::assertSame([InvalidArgumentException::class, null], ParityForms::uncheckedChoice(true, 'zz'));
		self::assertSame(['written', null], ParityForms::uncheckedChoice(false, 'zz'));
		self::assertSame(['written', 'a'], ParityForms::uncheckedChoice(false, 'a'));
	}

	/**
	 * @param array<string, mixed> $values
	 * @return array<string, string>
	 */
	private static function described(array $values): array
	{
		return array_map(
			static function ($value): string {
				if ($value instanceof FileUpload) {
					return $value->isOk() ? 'FileUpload' : 'empty FileUpload';
				}

				return is_array($value) ? 'list of ' . count($value) : get_debug_type($value);
			},
			$values,
		);
	}

}
