<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\ColorPicker;
use Nette\Forms\Controls\DateTimeControl;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\ImageButton;
use Nette\Forms\Controls\MultiChoiceControl;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Controls\UploadControl;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;

final class NetteEffectiveControlValueTypeResolver
{

	private const SET_SPEC_LADDER = [
		[TextArea::class, 'text'],
		[Checkbox::class, 'checkbox'],
		[HiddenField::class, 'hidden'],
		[MultiChoiceControl::class, 'multichoice'],
		[ChoiceControl::class, 'choice'],
		[UploadControl::class, 'upload'],
		[DateTimeControl::class, 'datetime'],
		[ColorPicker::class, 'color'],
		[TextInput::class, 'text'],
		[Button::class, 'button'],
	];

	private ControlAnnotationValueTypeReader $annotationReader;

	public function __construct(ControlAnnotationValueTypeReader $annotationReader)
	{
		$this->annotationReader = $annotationReader;
	}

	public function resolveControlType(Type $controlType): ControlValueResolution
	{
		if (
			(new ObjectType(SubmitButton::class))->isSuperTypeOf($controlType)->yes()
			|| (new ObjectType(ImageButton::class))->isSuperTypeOf($controlType)->yes()
		) {
			return new ControlValueResolution(
				ControlValueResolution::KIND_OMITTED,
				null,
				$this->typeOnlyClass($controlType),
			);
		}

		// Order-sensitive: more specific control bases must precede their parents (TextArea before TextInput; MultiChoiceControl before ChoiceControl).
		foreach (self::SET_SPEC_LADDER as [$base, $setSpec]) {
			if (!(new ObjectType($base))->isSuperTypeOf($controlType)->yes()) {
				continue;
			}

			$concrete = $this->concreteClassName($controlType, $base);
			$valueType = $this->annotationReader->readTypeForClass($concrete);
			if ($valueType === null) {
				break;
			}

			$resolution = new ControlValueResolution(
				ControlValueResolution::KIND_VALUE,
				$valueType,
				$concrete,
				false,
				$setSpec,
			);
			$writeType = $this->annotationReader->writeTypeForClass($concrete);

			return $writeType === null ? $resolution : $resolution->withWriteType($writeType);
		}

		$unknownClass = $this->typeOnlyClass($controlType);
		$custom = $unknownClass !== null ? $this->customControlResolution($unknownClass) : null;
		if ($custom !== null) {
			return $custom;
		}

		return new ControlValueResolution(
			ControlValueResolution::KIND_UNKNOWN_TYPE,
			null,
			$unknownClass,
		);
	}

	private function customControlResolution(string $controlClass): ?ControlValueResolution
	{
		$valueType = $this->annotationReader->readTypeForClass($controlClass);
		if ($valueType === null) {
			return null;
		}

		$resolution = new ControlValueResolution(ControlValueResolution::KIND_VALUE, $valueType, $controlClass);
		$writeType = $this->annotationReader->writeTypeForClass($controlClass);

		return $writeType === null ? $resolution : $resolution->withWriteType($writeType);
	}

	private function typeOnlyClass(Type $type): ?string
	{
		return ComponentClassName::of($type);
	}

	private function concreteClassName(Type $controlType, string $base): string
	{
		$classes = $controlType->getObjectClassNames();

		return count($classes) === 1 ? $classes[0] : $base;
	}

}
