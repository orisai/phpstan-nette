<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_map;
use function in_array;
use function strtolower;

/**
 * @phpstan-type Described array{string, list<string>, int}
 * @phpstan-type Removal array{self::REMOVE|self::UNSET|self::DETACH|self::DYNAMIC, int, list<Described>|null, list<Described>|null, 4?: string}
 */
// What an operation that may detach a component concerns, by the classes PHPStan's types allow (design-rulings.md,
// the full typed-clone proof): a class described by its name, its ancestors and interfaces (lowercase, itself among
// them) and whether no class can extend it or it is an interface, so the end of the run decides without reflection.
// A list of described classes is what an object may be; null is any object. A removal is its kind, its line, the
// receiver, the child (where removeComponent() names it) and, in a trait, the trait's file.
final class ComponentRemovals
{

	// removeComponent() on the receiver: a child of the receiver, the argument.
	public const REMOVE = 'remove';

	// unset($receiver[…]) or offsetUnset(): a child of the receiver, of any name.
	public const UNSET = 'unset';

	// setParent() with a parent that may be null on the receiver: the receiver itself, from its parent.
	public const DETACH = 'detach';

	// A method of the receiver by a name not known, or any of them on any object (a string naming one).
	public const DYNAMIC = 'dynamic';

	private const FINAL = 1;

	private const INTERFACE = 2;

	/**
	 * @return Described
	 */
	public static function describeClass(ClassReflection $class): array
	{
		$ancestors = [strtolower($class->getName())];
		foreach ($class->getParentClassesNames() as $parent) {
			$ancestors[] = strtolower($parent);
		}

		foreach ($class->getInterfaces() as $interface) {
			$ancestors[] = strtolower($interface->getName());
		}

		$flags = ($class->isFinalByKeyword() || $class->isEnum() || $class->isAnonymous() ? self::FINAL : 0)
			| ($class->isInterface() ? self::INTERFACE : 0);

		return [$class->getName(), $ancestors, $flags];
	}

	// The classes an object of the type may be: an empty list where it is no object, null where the type allows an
	// object of a class it does not name (object, mixed) or of a class not known.

	/**
	 * @return list<Described>|null
	 */
	public static function describe(Type $type, ReflectionProvider $reflectionProvider): ?array
	{
		if ($type->isObject()->no()) {
			return [];
		}

		$classes = $type->getObjectClassNames();
		if ($classes === []) {
			return null;
		}

		$covering = TypeCombinator::union(
			...array_map(static fn (string $class): Type => new ObjectType($class), $classes),
		);
		if (!$covering->isSuperTypeOf(TypeCombinator::intersect($type, new ObjectWithoutClassType()))->yes()) {
			return null;
		}

		$described = [];
		foreach ($classes as $class) {
			if (!$reflectionProvider->hasClass($class)) {
				return null;
			}

			$described[] = self::describeClass($reflectionProvider->getClass($class));
		}

		return $described;
	}

	// Whether the removal may detach the form from an object of the cloned class or a child between: the receiver may be
	// one holding it (removeComponent() of a child that may be the form or a child between, an unset of any name), may
	// be the form or a child between (setParent()), or may be any of them (a name not known).

	/**
	 * @param Removal $removal
	 * @param list<Described> $holders the cloned classes and the children between
	 * @param list<Described> $held the forms and the children between
	 */
	public static function concerns(array $removal, array $holders, array $held): bool
	{
		[$kind, , $receivers, $children] = $removal;
		if ($kind === self::REMOVE) {
			return self::mayBeAny($receivers, $holders) && self::mayBeAny($children, $held);
		}

		if ($kind === self::UNSET) {
			return self::mayBeAny($receivers, $holders);
		}

		if ($kind === self::DETACH) {
			return self::mayBeAny($receivers, $held);
		}

		return self::mayBeAny($receivers, [...$holders, ...$held]);
	}

	/**
	 * @param list<Described>|null $objects
	 * @param list<Described> $classes
	 */
	private static function mayBeAny(?array $objects, array $classes): bool
	{
		if ($objects === null) {
			return true;
		}

		foreach ($objects as $object) {
			foreach ($classes as $class) {
				if (self::overlap($object, $class)) {
					return true;
				}
			}
		}

		return false;
	}

	// Whether an object may be of both classes: one extends or implements the other, or neither is final and one is an
	// interface (a subclass may implement it).

	/**
	 * @param Described $a
	 * @param Described $b
	 */
	private static function overlap(array $a, array $b): bool
	{
		if (in_array(strtolower($b[0]), $a[1], true) || in_array(strtolower($a[0]), $b[1], true)) {
			return true;
		}

		if ((($a[2] | $b[2]) & self::FINAL) !== 0) {
			return false;
		}

		return (($a[2] | $b[2]) & self::INTERFACE) !== 0;
	}

}
