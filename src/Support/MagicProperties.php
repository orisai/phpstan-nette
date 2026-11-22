<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\Reflection\ClassReflection;
use function array_merge;
use function lcfirst;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function strlen;
use function substr;
use function ucfirst;
use const PREG_SET_ORDER;

// nette/utils' SmartObject magic properties: a `@property`, `@property-read` or `@property-deprecated` tag of the class,
// a trait or an ancestor names a property `__get()` reads through its `get…()` or `is…()` method
// (`ObjectHelpers::getMagicProperties()`).
final class MagicProperties
{

	/** @var array<string, array<string, string>> */
	private static array $getters = [];

	private function __construct()
	{
	}

	public static function getter(ClassReflection $class, string $property): ?string
	{
		return self::of($class)[$property] ?? null;
	}

	// `__set()` writes a `@property` or `@property-deprecated` (not `@property-read`) through its `set…()` method.
	public static function setter(ClassReflection $class, string $property): ?string
	{
		for ($current = $class; $current !== null; $current = $current->getParentClass()) {
			foreach (array_merge([$current], $current->getTraits()) as $declaring) {
				if (preg_match(
					'~^  [ \t*]*  @property(|-write|-deprecated)  [ \t]+  [^\s$]+  [ \t]+  \$' . preg_quote(
						$property,
						'~',
					) . '\b~mx',
					(string) $declaring->getNativeReflection()->getDocComment(),
				) !== 1) {
					continue;
				}

				$method = 'set' . ucfirst($property);
				$native = $class->getNativeReflection();
				if (!$native->hasMethod($method)) {
					return null;
				}

				$reflection = $native->getMethod($method);

				return $reflection->getName() === $method && !$reflection->isPrivate() && !$reflection->isStatic()
					? $method
					: null;
			}
		}

		return null;
	}

	/**
	 * The property names whose getter is one of the given methods.
	 *
	 * @param array<string, mixed> $methods
	 * @return array<string, true>
	 */
	public static function readingOneOf(array $methods): array
	{
		$names = [];
		foreach ($methods as $method => $_) {
			foreach (['get', 'is'] as $prefix) {
				if (substr($method, 0, strlen($prefix)) === $prefix) {
					$names[lcfirst(substr($method, strlen($prefix)))] = true;
				}
			}
		}

		return $names;
	}

	/**
	 * @return array<string, string>
	 */
	private static function of(ClassReflection $class): array
	{
		if (isset(self::$getters[$class->getName()])) {
			return self::$getters[$class->getName()];
		}

		$native = $class->getNativeReflection();
		$getters = [];
		preg_match_all(
			'~^  [ \t*]*  @property(|-read|-deprecated)  [ \t]+  [^\s$]+  [ \t]+  \$  (\w+)  ()~mx',
			(string) $native->getDocComment(),
			$matches,
			PREG_SET_ORDER,
		);
		foreach ($matches as [, , $name]) {
			foreach (['get', 'is'] as $prefix) {
				$method = $prefix . ucfirst($name);
				if (!$native->hasMethod($method)) {
					continue;
				}

				$reflection = $native->getMethod($method);
				if ($reflection->getName() === $method && !$reflection->isPrivate() && !$reflection->isStatic()) {
					$getters[$name] = $method;
				}

				break;
			}
		}

		foreach ($class->getTraits() as $trait) {
			$getters += self::of($trait);
		}

		$parent = $class->getParentClass();
		if ($parent !== null) {
			$getters += self::of($parent);
		}

		return self::$getters[$class->getName()] = $getters;
	}

}
