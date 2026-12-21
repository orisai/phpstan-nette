<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\VerbosityLevel;
use function assert;
use function preg_match;

/**
 * `@orisai-nette-form-choice-open <extraType>` on a choice control class: the type of the free input it reads besides
 * the keys; a subclass reads a type within it.
 */
final class ChoiceOpenTag implements ClassTag
{

	public const Pattern = '/@orisai-nette-form-choice-open[^\S\n]+(\S+)/';

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return '@orisai-nette-form-choice-open';
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [new TagPart('the type of the free input', TagPart::Output)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-choice-open\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue
	{
		return preg_match(self::Pattern, $docComment, $m) === 1 ? new TextValue($m[1]) : null;
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		assert($override instanceof TextValue && $overridden instanceof TextValue);
		$type = $this->reader->resolveType($override->getText());
		$parentType = $this->reader->resolveType($overridden->getText());

		return $parentType->isSuperTypeOf($type)->yes()
			? null
			: 'it reads ' . $type->describe(VerbosityLevel::precise()) . ', where a caller holding the class reads '
				. $parentType->describe(VerbosityLevel::precise());
	}

}
