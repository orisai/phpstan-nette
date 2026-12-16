<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\TagPart;
use OriPhpstan\Nette\Support\Tag\TagValue;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\MixedType;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_keys;
use function assert;
use function preg_match;

/**
 * `@orisai-nette-form-read-by-arg <literal>=<type>; *=<type>`: the read type the method leaves by its argument; an
 * override reads, for every argument, a type within the overridden method's.
 */
final class ReadByArgTag implements MethodTag
{

	private const Default = '*';

	private ControlAnnotationValueTypeReader $reader;

	public function __construct(ControlAnnotationValueTypeReader $reader)
	{
		$this->reader = $reader;
	}

	public function getName(): string
	{
		return '@orisai-nette-form-read-by-arg';
	}

	public function getIdentifierPrefix(): string
	{
		return 'orisai.nette.forms';
	}

	public function getParts(): array
	{
		return [
			new TagPart('the arguments it accepts', TagPart::Input),
			new TagPart('the read type it leaves for each', TagPart::Output),
		];
	}

	public function isWrittenIn(string $docComment): bool
	{
		return preg_match('/@orisai-nette-form-read-by-arg\b/', $docComment) === 1;
	}

	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue
	{
		if (preg_match(ControlAnnotationValueTypeReader::READ_BY_ARG_TAG, $docComment, $m) !== 1) {
			return null;
		}

		$types = $this->reader->readByArgTypes($m[1]);

		return $types === [] ? null : new ReadByArgValue($types);
	}

	public function incompatibility(TagValue $override, TagValue $overridden): ?string
	{
		assert($override instanceof ReadByArgValue && $overridden instanceof ReadByArgValue);
		$own = $override->getTypes();
		$parent = $overridden->getTypes();
		foreach (array_keys($own + $parent + [self::Default => null]) as $argument) {
			$ownType = $own[$argument] ?? $own[self::Default] ?? new MixedType();
			$parentType = $parent[$argument] ?? $parent[self::Default] ?? new MixedType();
			if (!$parentType->isSuperTypeOf($ownType)->yes()) {
				return 'for ' . ($argument === self::Default ? 'any other argument' : 'argument ' . $argument)
					. ' it reads ' . $ownType->describe(
						VerbosityLevel::precise(),
					) . ', where a caller of the overridden'
					. ' method reads ' . $parentType->describe(VerbosityLevel::precise());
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
		assert($override instanceof ReadByArgValue);
		$read = $this->reader->readTypeForClass($overriding->getDeclaringClass()->getName());
		if ($read === null || $this->reader->modelsByName($overridden->getName())) {
			return null;
		}

		$read = TypeCombinator::addNull($read);
		foreach ($override->getTypes() as $argument => $type) {
			if (!$read->isSuperTypeOf($type)->yes()) {
				return 'for ' . ($argument === self::Default ? 'any other argument' : 'argument ' . $argument)
					. ' it reads ' . $type->describe(VerbosityLevel::precise())
					. ', where a caller of the overridden method reads '
					. TypeCombinator::removeNull($read)->describe(VerbosityLevel::precise());
			}
		}

		return null;
	}

}
