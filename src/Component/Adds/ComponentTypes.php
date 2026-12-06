<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\ComponentModel\IComponent;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;

// Whether a type proves a component: its object part is a component class, a class not known or an object of no known
// class; `mixed` is judged by the rulings on it, not here. What an array or an iterable may hold is read level by
// level, a type seen before (a recursive type unfolds to itself) ending its branch.
final class ComponentTypes
{

	private const MAX_DEPTH = 16;

	public static function isComponent(Type $type, ReflectionProvider $reflectionProvider): bool
	{
		if ($type instanceof MixedType) {
			return false;
		}

		$object = TypeCombinator::intersect($type, new ObjectWithoutClassType());
		if ($object instanceof NeverType) {
			return false;
		}

		$classes = $object->getObjectClassNames();
		if ($classes === []) {
			return true;
		}

		foreach ($classes as $class) {
			if (
				!$reflectionProvider->hasClass($class)
				|| $reflectionProvider->getClass($class)->is(IComponent::class)
			) {
				return true;
			}
		}

		return false;
	}

	// Whether a value of an array or an iterable of the type, at any depth, may be a component; deeper than MAX_DEPTH
	// levels of different types it may.
	public static function mayContainComponent(Type $type, ReflectionProvider $reflectionProvider): bool
	{
		$seen = [];

		return self::contains($type, $reflectionProvider, $seen, 0);
	}

	/**
	 * @param array<string, true> $seen
	 */
	private static function contains(Type $type, ReflectionProvider $reflectionProvider, array &$seen, int $depth): bool
	{
		if ($type instanceof MixedType || $type->isIterable()->no()) {
			return false;
		}

		$key = $type->describe(VerbosityLevel::cache());
		if (isset($seen[$key])) {
			return false;
		}

		if ($depth >= self::MAX_DEPTH) {
			return true;
		}

		$seen[$key] = true;
		$value = $type->getIterableValueType();

		return self::isComponent($value, $reflectionProvider)
			|| self::contains($value, $reflectionProvider, $seen, $depth + 1);
	}

}
