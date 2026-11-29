<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use DateTimeImmutable;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\CheckboxList;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\MultiSelectBox;
use Nette\Forms\Controls\RadioList;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Controls\UploadControl;
use Nette\Forms\Form;
use OriPhpstan\Nette\Forms\Type\ControlClassValues;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityStringable;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParitySubmittedForm;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Throwable;
use function class_exists;
use function get_class;
use function is_array;
use function sprintf;
use function var_export;

// What ControlClassValues says a nette/forms control class may hold, run on the installed line: every value a control
// of the class holds - fresh, written in each scalar type, submitted, filtered, cast by a rule while validating - is of
// the class's type; a control whose isFilled() is true holds none of the class's empty values; and a required control
// is empty in onSuccess where the submitting button's validation scope leaves it out or it is disabled, so isRequired()
// narrows nothing.
final class ControlClassValuesRuntimeParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testEveryValueAControlHoldsIsOfItsClassesType(): void
	{
		$writes = [null, '', 'x', '0', 5, 1.5, true, false, new ParityStringable()];
		$items = [1 => 'one', 'b' => 'bee'];
		$controls = [
			static fn () => new TextInput(),
			static fn () => (new TextInput())->setNullable(),
			static fn () => new TextArea(),
			static fn () => new HiddenField(),
			static fn () => (new HiddenField())->setNullable(),
			static fn () => new Checkbox(),
			static fn () => new SelectBox(null, $items),
			static fn () => (new SelectBox(null, $items))->checkDefaultValue(false),
			static fn () => new RadioList(null, $items),
			static fn () => (new MultiSelectBox(null, $items))->checkDefaultValue(false),
			static fn () => (new CheckboxList(null, $items))->checkDefaultValue(false),
			static fn () => new UploadControl(),
			static fn () => new UploadControl(null, true),
		];
		foreach (['Nette\\Forms\\Controls\\DateTimeControl', 'Nette\\Forms\\Controls\\ColorPicker'] as $class) {
			if (class_exists($class)) {
				$controls[] = static fn () => new $class();
			}
		}

		foreach ($controls as $create) {
			$control = $create();
			$this->assertHolds($control);
			foreach ([...$writes, [1, 'b'], new DateTimeImmutable('2020-01-01'), '#00ff00'] as $value) {
				$control = $create();
				try {
					self::write($control, $value);
				} catch (Throwable $e) {
					continue;
				}

				$this->assertHolds($control);
			}
		}
	}

	public function testASubmittedFilteredOrCastControlHoldsItsClassesType(): void
	{
		$form = new ParitySubmittedForm(
			['text' => '12', 'filtered' => 'x', 'select' => 'b', 'multi' => ['1', 'b'], 'save' => ''],
		);
		$text = $form->addText('text')->addRule(Form::Integer);
		$filtered = $form->addText('filtered')->addFilter(static fn (): int => 7);
		$select = $form->addSelect('select', null, [1 => 'one', 'b' => 'bee']);
		$multi = $form->addMultiSelect('multi', null, [1 => 'one', 'b' => 'bee']);
		$form->addSubmit('save');
		$form->onSuccess[] = static function (): void {
		};
		$form->fireEvents();

		self::assertSame(12, $text->getValue());
		self::assertSame(7, $filtered->getValue()); // @phpstan-ignore staticMethod.impossibleType
		foreach ([$text, $filtered, $select, $multi] as $control) {
			$this->assertHolds($control);
		}
	}

	public function testARequiredControlIsEmptyOutsideTheValidationScopeAndWhenDisabled(): void
	{
		$form = new ParitySubmittedForm(['scoped' => '', 'save' => '']);
		$scoped = $form->addText('scoped')->setRequired();
		$disabled = $form->addText('disabled')->setRequired()->setDisabled();
		$form->addSubmit('save')->setValidationScope([]);
		$seen = [];
		$form->onSuccess[] = static function () use ($scoped, $disabled, &$seen): void {
			$seen = [$scoped->isRequired(), $scoped->getValue(), $disabled->isRequired(), $disabled->getValue()];
		};
		$form->fireEvents();

		self::assertSame([true, '', true, ''], $seen);
	}

	/**
	 * @param mixed $value
	 */
	private static function write(BaseControl $control, $value): void
	{
		// @phpstan-ignore method.internal
		$control->setValue($value);
	}

	private function assertHolds(BaseControl $control): void
	{
		$reflection = self::getContainer()->getByType(ReflectionProvider::class)->getClass(get_class($control));
		$type = ControlClassValues::valueType($reflection);
		self::assertNotNull($type, get_class($control));
		$value = $control->getValue();
		$valueType = self::typeOf($value);
		self::assertTrue(
			$type->isSuperTypeOf($valueType)->yes(),
			sprintf(
				'%s holds %s, not %s',
				get_class($control),
				var_export($value, true),
				$type->describe(VerbosityLevel::precise()),
			),
		);

		$empty = ControlClassValues::emptyType($reflection);
		self::assertNotNull($empty, get_class($control));
		if ($control->isFilled()) {
			self::assertFalse(
				$empty->isSuperTypeOf($valueType)->yes(),
				sprintf('%s is filled holding %s', get_class($control), var_export($value, true)),
			);
		}
	}

	/**
	 * @param mixed $value
	 */
	private static function typeOf($value): Type
	{
		if (is_array($value) && $value === []) {
			return new ConstantArrayType([], []);
		}

		return ConstantTypeHelper::getTypeFromValue($value);
	}

}
