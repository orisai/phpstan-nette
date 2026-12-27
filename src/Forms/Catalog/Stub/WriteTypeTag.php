<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\BoundedClassTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\VerbosityLevel;
use function assert;
use function preg_match;

/**
 * The write-type tag of a control class, a type and an optional bound: the value `setValue()` accepts; a subclass
 * accepts any type, or one within the nearest bound above it, narrower only with a read type of its own.
 */
final class WriteTypeTag implements BoundedClassTag
{

	public const Name = '@orisai-nette-form-write-type';

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return self::Name;
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [new TagPart('the write type, or specialise it within its bound', TagPart::Input)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-write-type\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue
	{
		return $this->reader->typeTagValue(self::Name, $docComment);
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		assert($override instanceof TypeTagValue && $overridden instanceof TypeTagValue);
		if ($overridden->getBound() === null) {
			return null;
		}

		$outside = $this->outsideBound($override, $overridden);
		if ($outside !== null) {
			return $outside;
		}

		$parentType = $overridden->getType();
		if (
			!$override->getType()->isSuperTypeOf($parentType)->yes()
			&& !$this->reader->declaresOwnReadType($subclass)
		) {
			return 'it accepts less than ' . $parentType->describe(VerbosityLevel::precise())
				. ', so it must declare a ' . ReadTypeTag::Name . ' of its own';
		}

		return null;
	}

	public function hasBound(TagValue $value): bool
	{
		assert($value instanceof TypeTagValue);

		return $value->getBound() !== null;
	}

	public function outsideBound(TagValue $value, TagValue $bounding): ?string
	{
		assert($value instanceof TypeTagValue && $bounding instanceof TypeTagValue);
		$bound = $bounding->getBound();
		assert($bound !== null);
		$type = $value->getType();
		$ownBound = $value->getBound();
		if (!$bound->isSuperTypeOf($type)->yes()) {
			return 'it accepts ' . $type->describe(VerbosityLevel::precise()) . ', outside the bound '
				. $bound->describe(VerbosityLevel::precise());
		}

		if ($ownBound !== null && !$bound->isSuperTypeOf($ownBound)->yes()) {
			return 'its bound ' . $ownBound->describe(VerbosityLevel::precise()) . ' lies outside the bound '
				. $bound->describe(VerbosityLevel::precise());
		}

		return null;
	}

}
