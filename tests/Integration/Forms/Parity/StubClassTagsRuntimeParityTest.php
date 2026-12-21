<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Parity;

use DateTimeImmutable;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\CheckboxList;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\ImageButton;
use Nette\Forms\Controls\MultiSelectBox;
use Nette\Forms\Controls\RadioList;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Controls\UploadControl;
use Nette\Forms\Form;
use OriPhpstan\Nette\Forms\Catalog\ControlValueResolution;
use OriPhpstan\Nette\Forms\Catalog\NetteEffectiveControlValueTypeResolver;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadTypeTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\TypeTagValue;
use OriPhpstan\Nette\Support\Tag\InheritedTags;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use Tests\OriPhpstan\Nette\Integration\Forms\Parity\Fixtures\ParityStringable;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Throwable;
use function class_exists;
use function dirname;
use function is_array;
use function sprintf;
use function var_export;

/**
 * The read-type tags of the stubs checked against what `getValue()` of the installed nette/forms gives after each value
 * `setValue()` takes, and what each write gives a button.
 */
final class StubClassTagsRuntimeParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/** @return list<string> */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Unit/Forms/Inference/phpstan-test.neon'];
	}

	public function testAFixedControlReadsItsTypeWhateverIsWritten(): void
	{
		$controls = [
			Checkbox::class => static fn () => new Checkbox(),
			UploadControl::class => static fn () => new UploadControl(),
		];
		$dateTime = 'Nette\\Forms\\Controls\\DateTimeControl';
		if (class_exists($dateTime)) {
			$controls[$dateTime] = static fn () => new $dateTime();
		}

		foreach ($controls as $class => $create) {
			$tag = $this->readTypeTag($class);
			self::assertNull($tag->getBound(), $class);
			foreach ($this->reads($create) as $value) {
				$this->assertWithin($tag->getType(), $class, $value);
			}
		}
	}

	public function testAChoiceControlReadsAKeyWithinItsBound(): void
	{
		$items = [1 => 'one', 'b' => 'bee'];
		$controls = [
			SelectBox::class => static fn () => new SelectBox(null, $items),
			RadioList::class => static fn () => new RadioList(null, $items),
			MultiSelectBox::class => static fn () => new MultiSelectBox(null, $items),
			CheckboxList::class => static fn () => new CheckboxList(null, $items),
		];
		foreach ($controls as $class => $create) {
			$tag = $this->readTypeTag($class);
			$bound = $tag->getBound();
			self::assertNotNull($bound, $class);
			foreach ($this->reads($create) as $value) {
				$this->assertWithin($bound, $class, $value);
			}
		}
	}

	public function testATextControlReadsBackWhatItIsWrittenSoASubclassMaySpecialiseIt(): void
	{
		$controls = [
			TextInput::class => static fn () => new TextInput(),
			TextArea::class => static fn () => new TextArea(),
			HiddenField::class => static fn () => new HiddenField(),
		];
		foreach ($controls as $class => $create) {
			$tag = $this->readTypeTag($class);
			$bound = $tag->getBound();
			self::assertNotNull($bound, $class);
			$outside = [];
			foreach ($this->reads($create) as $value) {
				$this->assertWithin($bound, $class, $value);
				if (!$tag->getType()->isSuperTypeOf(self::typeOf($value))->yes()) {
					$outside[] = $value;
				}
			}

			self::assertNotSame([], $outside, $class . ' reads only its type');
		}
	}

	public function testAButtonReadsBackWhatItIsWrittenThoughItsTypeIsFixed(): void
	{
		$tag = $this->readTypeTag(Button::class);
		self::assertNull($tag->getBound());
		$outside = [];
		foreach ($this->reads(static fn () => new Button()) as $value) {
			if (!$tag->getType()->isSuperTypeOf(self::typeOf($value))->yes()) {
				$outside[] = $value;
			}
		}

		self::assertNotSame([], $outside);
	}

	public function testEveryButtonKeepsWhatEachWriteGivesIt(): void
	{
		$buttons = [
			Button::class => static fn (): Button => new Button(),
			SubmitButton::class => static fn (): Button => new SubmitButton(),
			ImageButton::class => static fn (): Button => new ImageButton(),
		];
		foreach ($buttons as $class => $create) {
			foreach (self::writes() as $value) {
				foreach (['setValue', 'setDefaultValue', 'setDefaults'] as $write) {
					self::assertSame($value, self::written($create(), $write, $value), $class . '::' . $write . '()');
				}
			}
		}
	}

	public function testOnlyAPlainButtonHasAReadTypeASubmitOrImageButtonIsOmitted(): void
	{
		$resolver = new NetteEffectiveControlValueTypeResolver(
			self::getContainer()->getByType(ControlAnnotationValueTypeReader::class),
		);
		self::assertSame(
			ControlValueResolution::KIND_VALUE,
			$resolver->resolveControlType(new ObjectType(Button::class))->getKind(),
		);
		foreach ([SubmitButton::class => new SubmitButton(), ImageButton::class => new ImageButton()] as $class => $button) {
			self::assertTrue($button->isOmitted(), $class);
			self::assertSame(
				ControlValueResolution::KIND_OMITTED,
				$resolver->resolveControlType(new ObjectType($class))->getKind(),
				$class,
			);
		}

		self::assertSame(InstalledVersionsGuard::satisfies('nette/forms', '>=3.2'), (new Button())->isOmitted());
		$form = new Form();
		$form->addButton('act');
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/forms', '>=3.2') ? [] : ['act' => null],
			$form->getValues('array'),
		);
	}

	private function readTypeTag(string $class): TypeTagValue
	{
		$reflection = self::getContainer()->getByType(ReflectionProvider::class)->getClass($class);
		$effective = InheritedTags::resolveClass(
			new ReadTypeTag(self::getContainer()->getByType(ControlAnnotationValueTypeReader::class)),
			$reflection,
		)->getEffective();
		$value = $effective === null ? null : $effective->getValue();
		self::assertInstanceOf(TypeTagValue::class, $value, $class);

		return $value;
	}

	/**
	 * @param callable(): BaseControl $create
	 * @return list<mixed> what the control reads fresh and after each value it takes
	 */
	private function reads(callable $create): array
	{
		$reads = [$create()->getValue()];
		foreach (self::writes() as $value) {
			$control = $create();
			try {
				// @phpstan-ignore method.internal
				$control->setValue($value);
			} catch (Throwable $e) {
				continue;
			}

			$reads[] = $control->getValue();
		}

		return $reads;
	}

	/**
	 * @param mixed $value
	 * @return mixed what the button reads after the write
	 */
	private static function written(Button $button, string $write, $value)
	{
		$form = new Form();
		$form['b'] = $button;
		if ($write === 'setDefaults') {
			// @phpstan-ignore orisai.nette.forms.possiblyWriteWiderThanRead
			$form->setDefaults(['b' => $value]);
		} elseif ($write === 'setDefaultValue') {
			$button->setDefaultValue($value);
		} else {
			// @phpstan-ignore method.internal
			$button->setValue($value);
		}

		return $button->getValue();
	}

	/**
	 * @return list<mixed>
	 */
	private static function writes(): array
	{
		return [
			null,
			'',
			'x',
			'1',
			'b',
			5,
			1,
			1.5,
			true,
			false,
			new ParityStringable(),
			[1, 'b'],
			new DateTimeImmutable('2020-01-01'),
		];
	}

	/**
	 * @param mixed $value
	 */
	private function assertWithin(Type $type, string $class, $value): void
	{
		self::assertTrue(
			$type->isSuperTypeOf(self::typeOf($value))->yes(),
			sprintf(
				'%s reads %s, outside %s',
				$class,
				var_export($value, true),
				$type->describe(VerbosityLevel::precise()),
			),
		);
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
