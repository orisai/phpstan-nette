<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use OriPhpstan\Nette\Component\Adds\ClassProfiles;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\IterableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Traversable;
use function array_diff;
use function array_key_exists;
use function array_map;
use function array_values;
use function get_class;
use function in_array;
use function strtolower;

/**
 * What an operation that may detach a component concerns, by the classes PHPStan's types allow, described so that the
 * end of the run decides without reflection: a class's name, its lowercase ancestors and interfaces, whether final.
 *
 * @phpstan-type Described array{string, list<string>, int}
 * @phpstan-type Fed array{0: string, 1: int, 2: list<string>|null, 3?: true, 4?: true, 5?: bool}
 * @phpstan-type Removal array{self::REMOVE|self::UNSET|self::DETACH|self::DYNAMIC|self::PASSED_ON, int, list<Described>|null, list<Described>|null, string|null, Fed|null, Fed|null}
 * @phpstan-type Argument array{0: string|null, 1: string, 2: int, 3: list<Described>|null, 4: int, 5?: bool, 6?: true}
 * @phpstan-import-type Profile from ClassProfiles
 */
final class ComponentRemovals
{

	public const DETACHING = ['removecomponent', 'offsetunset', 'setparent'];

	/**
	 * removeComponent() on the receiver: a child of the receiver, the argument.
	 */
	public const REMOVE = 'remove';

	/**
	 * unset($receiver[…]) or offsetUnset(): a child of the receiver, of any name.
	 */
	public const UNSET = 'unset';

	/**
	 * setParent() with a parent that may be null on the receiver: the receiver itself, from its parent.
	 */
	public const DETACH = 'detach';

	/**
	 * A method of the receiver by a name not known, or any of them on any object (a string naming one).
	 */
	public const DYNAMIC = 'dynamic';

	/**
	 * An untyped parameter passed on to another one, by which it may be any of them.
	 */
	public const PASSED_ON = 'passed on';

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

	/**
	 * A described class as ClassProfiles profiles it, for the judgement of the adds at the end of the run.
	 *
	 * @param Described $described
	 * @return Profile
	 */
	public static function profileOf(array $described): array
	{
		[$name, $ancestors, $flags] = $described;

		return [
			$name,
			(($flags & self::INTERFACE) !== 0 ? 'i' : '') . (($flags & self::FINAL) !== 0 ? 'f' : ''),
			array_values(array_diff($ancestors, [strtolower($name)])),
		];
	}

	/**
	 * The classes an object of the type may be; an iterable object is a Traversable.
	 *
	 * @return list<Described>|null an empty list where it is no object, null where the type allows an object of a class
	 *   it does not name (object, mixed) or of a class not known
	 */
	public static function describe(Type $type, ReflectionProvider $reflectionProvider): ?array
	{
		if ($type->isObject()->no()) {
			return [];
		}

		if (get_class($type) === ObjectType::class && $reflectionProvider->hasClass($type->getClassName())) {
			$class = $reflectionProvider->getClass($type->getClassName());
			if (!$class->is(Traversable::class)) {
				return [self::describeClass($class)];
			}
		}

		$object = TypeCombinator::intersect($type, new ObjectWithoutClassType());
		if ((new IterableType(new MixedType(), new MixedType()))->isSuperTypeOf($object)->yes()) {
			$object = new ObjectType(Traversable::class);
		}

		$classes = $object->getObjectClassNames();
		if ($classes === []) {
			return null;
		}

		$covering = TypeCombinator::union(
			...array_map(static fn (string $class): Type => new ObjectType($class), $classes),
		);
		if (!$covering->isSuperTypeOf($object)->yes()) {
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

	/**
	 * Whether the removal may detach the form from an object of the cloned class or a child between: its receiver may
	 * hold it, be it, or be any of them.
	 *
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
	 * The removal as each call giving its untyped parameters a component makes it, with the site of that call; the
	 * removal itself where no parameter waits for one, none where no call gives one.
	 *
	 * @param Removal $removal
	 * @param array<string, list<array{Argument, string}>> $arguments by argumentKey()
	 * @return list<array{Removal, string|null}>
	 */
	public static function fed(array $removal, array $arguments): array
	{
		$variants = [[$removal, null]];
		foreach ([5 => 2, 6 => 3] as $fedAt => $objectsAt) {
			$fed = $removal[$fedAt];
			if ($fed === null) {
				continue;
			}

			$next = [];
			foreach ($arguments[self::argumentKey($fed[0], $fed[1])] ?? [] as [$argument, $site]) {
				if (!self::feeds($fed, $argument)) {
					continue;
				}

				foreach ($variants as [$variant, $variantSite]) {
					$variant[$objectsAt] = isset($fed[4]) ? null : $argument[3];
					$variant[$fedAt] = null;
					$next[] = [$variant, $variantSite ?? $site];
				}
			}

			$variants = $next;
		}

		return $variants;
	}

	/**
	 * Whether a call's argument is what an untyped parameter waits for: a call of the method or function declaring it,
	 * by the class the call resolves the method to, giving the component, its children or a collection's elements.
	 *
	 * @param Fed $fed
	 * @param Argument $argument
	 */
	public static function feeds(array $fed, array $argument): bool
	{
		if (
			$fed[2] !== null
			&& ($argument[0] !== null ? !in_array($argument[0], $fed[2], true) : $fed[2] !== [])
		) {
			return false;
		}

		if (isset($fed[4])) {
			return true;
		}

		if (isset($fed[5])) {
			// A value passed on is the component or a collection of them; false leaves the collections.
			return isset($fed[3])
				? array_key_exists(5, $argument)
				: ($argument[5] ?? null) !== false && ($fed[5] || isset($argument[5]));
		}

		return !isset($argument[6]) && isset($fed[3]) === array_key_exists(5, $argument);
	}

	public static function argumentKey(string $callee, int $position): string
	{
		return $callee . '#' . $position;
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

	/**
	 * Whether an object may be of both classes: one extends or implements the other, or neither is final and one is an
	 * interface.
	 *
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
