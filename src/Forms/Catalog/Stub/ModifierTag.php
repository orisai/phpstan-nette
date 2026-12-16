<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\MethodReflection;
use function assert;
use function in_array;
use function preg_match;

/**
 * `@orisai-nette-form-modifier nullable|required`: what the method leaves the control's read type; an override may
 * make it required where the overridden method makes it nullable, not the other way.
 */
final class ModifierTag implements MethodTag
{

	private const Pattern = '/@orisai-nette-form-modifier\s+(\S+)/';

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return '@orisai-nette-form-modifier';
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [new TagPart('the read type it leaves the control', TagPart::Output)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-modifier\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue
	{
		if (preg_match(self::Pattern, $docComment, $m) !== 1) {
			return null;
		}

		$effects = [ControlAnnotationValueTypeReader::MODIFIER_NULLABLE, ControlAnnotationValueTypeReader::MODIFIER_REQUIRED];

		return in_array($m[1], $effects, true) ? new TextValue($m[1]) : null;
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		assert($override instanceof TextValue && $overridden instanceof TextValue);

		return $override->getText() === ControlAnnotationValueTypeReader::MODIFIER_NULLABLE
			&& $overridden->getText() === ControlAnnotationValueTypeReader::MODIFIER_REQUIRED
			? 'a caller of the overridden method reads a value, never null'
			: null;
	}

	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string
	{
		assert($override instanceof TextValue);

		return $override->getText() === ControlAnnotationValueTypeReader::MODIFIER_NULLABLE
			&& !$this->reader->modelsByName($overridden->getName())
			? 'a caller of the overridden method reads the value it had, never null'
			: null;
	}

}
