<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;

/**
 * A PHPDoc tag of a class that a subclass without the tag inherits and a subclass with it must keep compatible.
 */
interface ClassTag extends Tag
{

	/**
	 * @param ClassReflection $writtenOn the class whose docblock it is
	 * @return TagValue|null null where no occurrence is valid there
	 */
	public function valueOf(string $docComment, ClassReflection $writtenOn): ?TagValue;

	/**
	 * Why a subclass's value breaks a caller holding the class it extends or implements.
	 *
	 * @param ClassReflection $subclass the class declaring the value
	 * @return string|null null where the subclass's value is compatible
	 */
	public function incompatibility(TagValue $override, TagValue $overridden, ClassReflection $subclass): ?string;

}
