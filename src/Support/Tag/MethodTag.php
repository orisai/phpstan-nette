<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\MethodReflection;

/**
 * A PHPDoc tag of a method that an override without the tag inherits and an override with it must keep compatible.
 */
interface MethodTag extends Tag
{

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
