<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Support;

use Throwable;
use function class_exists;
use function interface_exists;
use function is_a;
use function trait_exists;

// The runtime answer for a class an analysed template or a configured service names, where the analysis loads it on
// purpose (its default properties, a factory it builds). Loading runs the class's file, so a class whose parent,
// interface or trait is missing - a library class written for another version of a dependency - throws on the way:
// it answers as a class that does not exist instead of aborting the analysis.
final class RuntimeClasses
{

	/**
	 * @phpstan-assert-if-true class-string $name
	 */
	public static function isClass(string $name): bool
	{
		try {
			return class_exists($name);
		} catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * @phpstan-assert-if-true class-string $name
	 */
	public static function isClassOrInterface(string $name): bool
	{
		try {
			return class_exists($name) || interface_exists($name);
		} catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * @phpstan-assert-if-true class-string $name
	 */
	public static function isClassLike(string $name): bool
	{
		try {
			return class_exists($name) || interface_exists($name) || trait_exists($name);
		} catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * @phpstan-assert-if-true class-string $class
	 */
	public static function isA(string $class, string $parent): bool
	{
		try {
			return is_a($class, $parent, true);
		} catch (Throwable $e) {
			return false;
		}
	}

}
