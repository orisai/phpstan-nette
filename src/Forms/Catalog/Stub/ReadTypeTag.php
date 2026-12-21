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
 * The read-type tag of a control class, a type and an optional bound: the value it reads; a subclass reads a type
 * within it, or within its bound where one is declared.
 */
final class ReadTypeTag implements ClassTag
{

	public const Name = '@orisai-nette-form-read-type';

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
		return [new TagPart('the read type, or specialise it within its bound', TagPart::Output)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-read-type\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue
	{
		return $this->reader->typeTagValue(self::Name, $docComment);
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		assert($override instanceof TypeTagValue && $overridden instanceof TypeTagValue);
		$bound = $overridden->getBound();
		$limit = $bound ?? $overridden->getType();
		$limitText = $limit->describe(VerbosityLevel::precise());
		if (!$limit->isSuperTypeOf($override->getType())->yes()) {
			return 'it reads ' . $override->getType()->describe(VerbosityLevel::precise()) . ($bound === null
				? ', where a caller holding the class reads ' . $limitText
				: ', outside the bound ' . $limitText);
		}

		$ownBound = $override->getBound();
		if ($ownBound !== null && !$limit->isSuperTypeOf($ownBound)->yes()) {
			return 'its bound ' . $ownBound->describe(VerbosityLevel::precise()) . ($bound === null
				? ' would let a subclass read more than ' . $limitText . ', what a caller holding the class reads'
				: ' lies outside the bound ' . $limitText);
		}

		return null;
	}

}
