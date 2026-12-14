<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\ComponentModel\IContainer;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\CallableType;
use PHPStan\Type\CompoundType;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\LateResolvableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use function array_keys;
use function get_class;
use function in_array;
use function strpos;
use function strtolower;

/**
 * @phpstan-type Profile array{string|null, string, list<string>}
 * @phpstan-type Atoms list<string>|true
 */
// What PHPStan's ObjectType::isSuperTypeOf() asks of two classes, read once by the worker that reflects them, so the
// end of the run decides whether a type may be an object of a class without reflecting either: the class's name (null
// where the class is not known), whether it is an interface, final by keyword, a trait, abstract, a container or invokable, and
// its ancestors and interfaces, lowercase. A type is the classes its objects may be (atoms, CALLABLE for a parameter of
// `callable`), true where it may be any object, or null
// where it is none of the shapes below and its relation is left to PHPStan; a type resolved late (a conditional return
// type) is the type it resolves to, as its isSuperTypeOf() and isSubTypeOf() are.
final class ClassProfiles
{

	public const CALLABLE = "\0callable";

	// Of a class a value or a parameter names, only the ancestors that are containers: a judgement asks whether the
	// class is a subclass of a container. Of a container a read is pending on, every ancestor. An anonymous class is
	// known only to the worker analysing its declaration, and so is as unknown as it is to the end of the run.

	/**
	 * @return Profile
	 */
	public static function of(ReflectionProvider $reflectionProvider, string $name, bool $everyAncestor = false): array
	{
		if (!$reflectionProvider->hasClass($name) || $reflectionProvider->getClass($name)->isAnonymous()) {
			return [null, '', []]; // @codeCoverageIgnore nondeterministic: depends on how PHPStan splits the files between workers
		}

		$class = $reflectionProvider->getClass($name);
		$ancestors = [];
		foreach ([...$class->getParentClassesNames(), ...array_keys($class->getInterfaces())] as $ancestor) {
			if (
				$everyAncestor
				|| ($reflectionProvider->hasClass($ancestor)
					&& $reflectionProvider->getClass($ancestor)->is(IContainer::class))
			) {
				$ancestors[] = strtolower($ancestor);
			}
		}

		return [
			$class->getName(),
			($class->isInterface() ? 'i' : '') . ($class->isFinalByKeyword() ? 'f' : '') . ($class->isTrait() ? 't' : '')
				. ($class->isAbstract() && !$class->isInterface() ? 'a' : '')
				. ($class->is(IContainer::class) ? 'c' : '') . ($class->hasNativeMethod('__invoke') ? 'v' : ''),
			$ancestors,
		];
	}

	// Whether no object of the class may be a container: a trait, or a final class that is none.

	/**
	 * @param Profile $profile
	 */
	public static function noContainer(array $profile): bool
	{
		return $profile[0] !== null
			&& (strpos($profile[1], 't') !== false
				|| (strpos($profile[1], 'f') !== false && strpos($profile[1], 'c') === false));
	}

	// The classes a value may be an object of, for `$type->isSuperTypeOf($c)` or `$c->isSuperTypeOf($type)` not
	// being no: a union by its members, an object of a class, `object` and `mixed` any object, a type no object is
	// none.

	/**
	 * @return Atoms|null
	 */
	public static function ofValue(Type $type)
	{
		return self::atoms($type, false);
	}

	// The classes a parameter may accept an object of, for `$type->isSuperTypeOf($c)` not being no.

	/**
	 * @return Atoms|null
	 */
	public static function ofParameter(Type $type)
	{
		return self::atoms($type, true);
	}

	/**
	 * @return Atoms|null
	 */
	private static function atoms(Type $type, bool $parameter)
	{
		if ($type instanceof LateResolvableType) {
			return self::atoms($type->resolve(), $parameter);
		}

		$atoms = [];
		foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $member) {
			if ($member instanceof LateResolvableType) {
				$resolved = self::atoms($member, $parameter);
				if ($resolved === null || $resolved === true) {
					return $resolved;
				}

				foreach ($resolved as $atom) {
					if (!in_array($atom, $atoms, true)) {
						$atoms[] = $atom;
					}
				}

				continue;
			}

			if (
				($member instanceof MixedType || $member instanceof ObjectWithoutClassType)
				&& $member->getSubtractedType() === null
			) {
				return true;
			}

			if ($parameter && $member instanceof TemplateType) {
				$bound = self::atoms($member->getBound(), $parameter);
				if ($bound === null || $bound === true) {
					return $bound;
				}

				foreach ($bound as $atom) {
					if (!in_array($atom, $atoms, true)) {
						$atoms[] = $atom;
					}
				}

				continue;
			}

			if ($parameter && $member instanceof CallableType && $member->equals(new CallableType())) {
				if (!in_array(self::CALLABLE, $atoms, true)) {
					$atoms[] = self::CALLABLE;
				}

				continue;
			}

			if (
				$member instanceof ObjectType
				&& $member->getSubtractedType() === null
				&& (!$parameter || get_class($member) === ObjectType::class)
			) {
				if (!in_array($member->getClassName(), $atoms, true)) {
					$atoms[] = $member->getClassName();
				}

				continue;
			}

			// No object at all (an array, a recursive array alias): no class, whatever compound type spells it.
			if ($member->isObject()->no()) {
				continue;
			}

			$object = new ObjectWithoutClassType();
			if (
				$member instanceof CompoundType
				|| $member->getObjectClassNames() !== []
				|| $member instanceof ObjectWithoutClassType
				|| !$object->isSuperTypeOf($member)->no()
				|| !$member->isSuperTypeOf($object)->no()
			) {
				return null;
			}
		}

		return $atoms;
	}

	// Whether a parameter of `callable` may take an object of the class, as CallableType::isSuperTypeOf() answers.

	/**
	 * @param Profile $profile
	 */
	public static function callable(array $profile): bool
	{
		return $profile[0] === null || strpos($profile[1], 'f') === false || strpos($profile[1], 'v') !== false;
	}

	// Whether an object of one class may be one of the other, as ObjectType::isSuperTypeOf() answers either way.

	/**
	 * @param Profile $profile
	 * @param Profile $of
	 */
	public static function related(string $name, array $profile, string $className, array $of): bool
	{
		if ($name === $className || $profile[0] === null || $of[0] === null) {
			return true;
		}

		if (strpos($profile[1], 't') !== false || strpos($of[1], 't') !== false) {
			return false;
		}

		return $profile[0] === $of[0]
			|| in_array(strtolower($of[0]), $profile[2], true)
			|| in_array(strtolower($profile[0]), $of[2], true)
			|| (strpos($of[1], 'i') !== false && strpos($profile[1], 'f') === false)
			|| (strpos($profile[1], 'i') !== false && strpos($of[1], 'f') === false);
	}

	// Whether every object of the class is one of the other (`(new ObjectType($className))->isSuperTypeOf(new
	// ObjectType($name))->yes()`).

	/**
	 * @param Profile $profile
	 * @param Profile $of
	 */
	public static function isA(string $name, array $profile, string $className, array $of): bool
	{
		if ($name === $className) {
			return true;
		}

		if (
			$profile[0] === null
			|| $of[0] === null
			|| strpos($profile[1], 't') !== false
			|| strpos($of[1], 't') !== false
		) {
			return false;
		}

		return $profile[0] === $of[0] || in_array(strtolower($of[0]), $profile[2], true);
	}

}
