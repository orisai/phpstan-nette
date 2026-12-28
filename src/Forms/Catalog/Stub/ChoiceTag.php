<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\ClassTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\VerbosityLevel;
use function assert;
use function explode;
use function preg_match;

/**
 * `@orisai-nette-form-choice single|multi <keyType>` on a control class: a choice control; a subclass keeps the arity
 * and takes keys within the class's.
 */
final class ChoiceTag implements ClassTag
{

	public const Name = '@orisai-nette-form-choice';

	public const Pattern = '/@orisai-nette-form-choice[^\S\n]+(single|multi)[^\S\n]+(\S+)/';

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
		return [
			new TagPart('single or multi', TagPart::Invariant),
			new TagPart('the key type', TagPart::Output),
		];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-choice(?![\w-])/', $docComment) === 1;
	}

	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue
	{
		$choice = $this->reader->choiceOf($docComment);

		return $choice === null ? null : new TextValue($choice[0] . ' ' . $choice[1]);
	}

	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string
	{
		assert($override instanceof TextValue && $overridden instanceof TextValue);
		[$arity, $keys] = explode(' ', $override->getText(), 2);
		[$parentArity, $parentKeys] = explode(' ', $overridden->getText(), 2);
		if ($arity !== $parentArity) {
			return 'it must stay ' . $parentArity;
		}

		$type = $this->reader->resolveType($keys);
		$parentType = $this->reader->resolveType($parentKeys);

		return $parentType->isSuperTypeOf($type)->yes()
			? null
			: 'it takes keys ' . $type->describe(VerbosityLevel::precise()) . ', where a caller holding the class'
				. ' reads ' . $parentType->describe(VerbosityLevel::precise());
	}

}
