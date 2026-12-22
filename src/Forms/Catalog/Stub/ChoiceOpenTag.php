<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\ClassReflection;
use function preg_match;

/**
 * The type of the free input an open choice control class reads besides the keys; a subclass reads a type within it, or
 * within its bound where one is declared.
 */
final class ChoiceOpenTag implements ClassTag
{

	public const Name = '@orisai-nette-form-choice-open';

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
		return [new TagPart('the type of the free input, or specialise it within its bound', TagPart::Output)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-choice-open\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue
	{
		return $this->reader->typeTagValue(self::Name, $docComment);
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		return (new ReadTypeTag($this->reader))->incompatibility($override, $overridden, $subclass);
	}

}
