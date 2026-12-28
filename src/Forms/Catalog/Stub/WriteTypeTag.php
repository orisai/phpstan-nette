<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\VerbosityLevel;
use function assert;
use function preg_match;

/**
 * The write-type tag of a control class, a type and an optional bound: the value `setValue()` accepts; a subclass
 * accepts the type or more, or one within the bound where one is declared, narrower only with a read type of its own.
 */
final class WriteTypeTag implements ClassTag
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
		$bound = $overridden->getBound();
		$type = $override->getType();
		$parentType = $overridden->getType();
		$ownBound = $override->getBound();
		if ($bound === null) {
			$written = $parentType->describe(VerbosityLevel::precise());
			if (!$type->isSuperTypeOf($parentType)->yes()) {
				return 'it accepts ' . $type->describe(VerbosityLevel::precise())
					. ', where a caller holding the class writes ' . $written;
			}

			return $ownBound === null
				? null
				: 'its bound ' . $ownBound->describe(VerbosityLevel::precise())
					. ' would let a subclass accept less than ' . $written . ', what a caller holding the class writes';
		}

		if (!$bound->isSuperTypeOf($type)->yes()) {
			return 'it accepts ' . $type->describe(VerbosityLevel::precise()) . ', outside the bound '
				. $bound->describe(VerbosityLevel::precise());
		}

		if ($ownBound !== null && !$bound->isSuperTypeOf($ownBound)->yes()) {
			return 'its bound ' . $ownBound->describe(VerbosityLevel::precise()) . ' lies outside the bound '
				. $bound->describe(VerbosityLevel::precise());
		}

		if (!$type->isSuperTypeOf($parentType)->yes() && !$this->reader->declaresOwnReadType($subclass)) {
			return 'it accepts less than ' . $parentType->describe(VerbosityLevel::precise())
				. ', so it must declare a ' . ReadTypeTag::Name . ' of its own';
		}

		return null;
	}

}
