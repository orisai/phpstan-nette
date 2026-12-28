<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Reflection\MethodReflection;

/**
 * `@orisai-nette-form-disabler`: the method disables every control below the container; an override keeps it.
 */
final class DisablerTag implements MethodTag
{

	public const Name = '@orisai-nette-form-disabler';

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
		return [new TagPart('that it disables every control below the container', TagPart::Output)];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return TagOperands::first(self::Name, $docComment) !== null;
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): TagValue
	{
		return new TextValue('');
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		return null; // @codeCoverageIgnore one value only, always equal
	}

	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string
	{
		return $this->reader->modelsByName($overridden->getName())
			? null
			: 'a caller of the overridden method reads every control in getValues()';
	}

}
