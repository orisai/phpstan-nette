<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;
use function ltrim;

/**
 * What PHPStan's reflection knows of a class named by a string, no file of the analysed project being loaded for it.
 */
final class ReflectedClasses
{

	private function __construct()
	{
	}

	public static function find(string $name): ?ClassReflection
	{
		return (new ObjectType(ltrim($name, '\\')))->getClassReflection();
	}

	/**
	 * Whether the name is a class or an enum, as class_exists() tells.
	 */
	public static function isClass(string $name): bool
	{
		$class = self::find($name);

		return $class !== null && ($class->isClass() || $class->isEnum());
	}

	public static function isClassOrInterface(string $name): bool
	{
		$class = self::find($name);

		return $class !== null && !$class->isTrait();
	}

	public static function isA(string $name, string $ancestor): bool
	{
		$class = self::find($name);
		$parent = self::find($ancestor);

		return $class !== null
			&& $parent !== null
			&& ($class->getName() === $parent->getName() || $class->isSubclassOfClass($parent));
	}

}
