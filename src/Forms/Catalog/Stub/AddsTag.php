<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ObjectType;
use function assert;

/**
 * `@orisai-nette-form-adds`: an override registers under the same parameters, each component of the class the
 * overridden method promises or a subclass.
 */
final class AddsTag implements MethodTag
{

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return ControlAnnotationValueTypeReader::ADDS_TAG_NAME;
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [
			new TagPart('the parameters it registers components under', TagPart::Invariant),
			new TagPart('the class of each component it registers', TagPart::Output),
		];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return $this->reader->declaresAdds($docComment);
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue
	{
		$registrations = [];
		foreach ($this->reader->addsSpecsWrittenOn($docComment, $writtenOn) as $spec) {
			$registrations[$spec->getParameterIndex()] = [$spec->getParameterName(), $spec->getControlClass()];
		}

		return $registrations === [] ? null : new AddsValue($registrations);
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		assert($override instanceof AddsValue && $overridden instanceof AddsValue);
		$own = $override->getRegistrations();
		foreach ($overridden->getRegistrations() as $index => [$name, $class]) {
			if (!isset($own[$index])) {
				return 'it must also register under parameter #' . ($index + 1) . ' $' . $name;
			}

			$ownClass = $own[$index][1];
			if (
				$class !== null
				&& ($ownClass === null || !(new ObjectType($class))->isSuperTypeOf(new ObjectType($ownClass))->yes())
			) {
				return 'the component under parameter #' . ($index + 1) . ' must be ' . $class . ' or its subclass';
			}
		}

		foreach ($own as $index => [$name]) {
			if (!isset($overridden->getRegistrations()[$index])) {
				return 'parameter #' . ($index + 1) . ' $' . $name . ' registers a component the overridden method does not';
			}
		}

		return null;
	}

	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string
	{
		return null; // the override's own return type keeps the overridden one's, and its tag is checked against it
	}

}
