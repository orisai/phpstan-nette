<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\MethodReflection;

/**
 * A PHPDoc tag of a method that an override without the tag inherits and an override with it must keep compatible.
 */
interface MethodTag
{

	/**
	 * @return string the tag as written, e.g. `@orisai-nette-form-adds`
	 */
	public function getName(): string;

	/**
	 * @return string the identifier prefix of the tag's area, e.g. `orisai.nette.forms`
	 */
	public function getIdentifierPrefix(): string;

	/**
	 * What the tag tells a caller, each part read out (an override may narrow it), passed in (an override may widen it)
	 * or both (an override keeps it).
	 *
	 * @return non-empty-list<TagPart>
	 */
	public function getParts(): array;

	public function isWrittenIn(string $docComment): bool;

	/**
	 * @param MethodReflection $writtenOn the method whose docblock it is
	 * @return TagValue|null null where no occurrence is valid there
	 */
	public function valueOf(string $docComment, MethodReflection $writtenOn): ?TagValue;

	/**
	 * Why an override's value breaks a caller holding the overridden method's class.
	 *
	 * @return string|null null where the override's value is compatible
	 */
	public function incompatibility(TagValue $override, TagValue $overridden): ?string;

	/**
	 * Why an override's value breaks a caller holding the class of an overridden method that has no such tag.
	 *
	 * @return string|null null where the override's value keeps what the overridden method promises without the tag
	 */
	public function untaggedIncompatibility(
		TagValue $override,
		MethodReflection $overriding,
		MethodReflection $overridden
	): ?string;

}
