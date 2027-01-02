<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\ComponentModel\ArrayAccess;
use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Model\NamedMethods;
use OriPhpstan\Nette\Component\Shape\Certainty;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionClass as ClassAdapter;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionEnum as EnumAdapter;
use PHPStan\Type\ObjectType;
use ReflectionClass;
use ReflectionMethod;
use function lcfirst;
use function realpath;
use function sort;
use function strlen;
use function strncmp;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;

/**
 * The component model's operations on a container's children as nette/component-model runs them: a lazy read holds the
 * child once read, addComponent() and offsetSet() add one, removeComponent() and offsetUnset() remove one.
 */
final class ComponentTree
{

	public const READ = 'read';

	public const EXISTS = 'exists';

	public const ADD = 'add';

	public const REMOVE = 'remove';

	public const UNSET = 'unset';

	/**
	 * A lazy read finds the child held: nothing runs.
	 */
	public const HELD = 'held';

	/**
	 * A lazy read runs a factory named for the child.
	 */
	public const FACTORY = 'factory';

	/**
	 * A lazy read runs the overriding createComponent().
	 */
	public const OVERRIDDEN = 'overridden';

	/**
	 * No factory exists: a lazy read throws or gives null where the child is not held.
	 */
	public const NO_FACTORY = 'noFactory';

	public const MAX_DEPTH = 8;

	private const CHILD_PREFIX = 'cmp:';

	private const ANY_NAME = '*';

	private function __construct()
	{
	}

	/**
	 * The operation a modelled method is.
	 *
	 * @return array{self::READ|self::EXISTS|self::ADD|self::REMOVE|self::UNSET, int|null, int|null, int|null}|null the
	 *   operation, the argument positions of the name and the component, and of the argument deciding whether a read
	 *   throws for a name it cannot find
	 */
	public static function operation(ReflectionMethod $method): ?array
	{
		$name = strtolower($method->getName());
		if ($method->getDeclaringClass()->getName() === Container::class) {
			if ($name === 'getcomponent') {
				return [self::READ, 0, null, 1];
			}

			if ($name === 'addcomponent') {
				return [self::ADD, 1, 0, null];
			}

			if ($name === 'removecomponent') {
				return [self::REMOVE, null, 0, null];
			}
		}

		$operations = [
			'offsetget' => [self::READ, 0, null, null],
			'offsetexists' => [self::EXISTS, 0, null, null],
			'offsetset' => [self::ADD, 0, 1, null],
			'offsetunset' => [self::UNSET, 0, null, null],
		];

		return isset($operations[$name]) && self::isArrayAccess($method) ? $operations[$name] : null;
	}

	/**
	 * The identity of a child of a container by its name, a child of an unknown name for null; null past MAX_DEPTH.
	 */
	public static function childId(string $parent, ?string $name): ?string
	{
		// The slashes of an identity are no measure: an allocation names its file.
		$depth = 0;
		while (substr(
			$parent,
			$depth * strlen(self::CHILD_PREFIX),
			strlen(self::CHILD_PREFIX),
		) === self::CHILD_PREFIX) {
			$depth++;
		}

		return $depth >= self::MAX_DEPTH ? null : self::CHILD_PREFIX . $parent . '/' . ($name ?? self::ANY_NAME);
	}

	/**
	 * @return array{string, string|null}|null the parent and the name of a childId(), the name null for an unknown one
	 */
	public static function childOf(string $id): ?array
	{
		$at = self::isChild($id) ? strrpos($id, '/') : false;
		if ($at === false) {
			return null;
		}

		$name = substr($id, $at + 1);

		return [
			substr($id, strlen(self::CHILD_PREFIX), $at - strlen(self::CHILD_PREFIX)),
			$name === self::ANY_NAME ? null : $name,
		];
	}

	public static function isChild(string $id): bool
	{
		return strncmp($id, self::CHILD_PREFIX, strlen(self::CHILD_PREFIX)) === 0;
	}

	/**
	 * The vendor body of the lazy read on one path: a held child skips it, otherwise createComponent() decides.
	 *
	 * @param ReflectionClass<covariant object> $receiver
	 * @return self::HELD|self::FACTORY|self::OVERRIDDEN|self::NO_FACTORY
	 */
	public static function lazyRead(
		ComponentTreeState $tree,
		string $parent,
		string $name,
		ReflectionClass $receiver
	): string
	{
		if ($tree->presence($parent, $name) === Certainty::HAPPENS) {
			return self::HELD;
		}

		$factory = ContainerLazyRead::factoryOf($receiver, $name);

		return $factory === Certainty::HAPPENS
			? self::FACTORY
			: ($factory === Certainty::NEVER ? self::NO_FACTORY : self::OVERRIDDEN);
	}

	/**
	 * The children a class declares a factory of (`createComponent<Name>()`), by name.
	 *
	 * @param ClassAdapter|EnumAdapter $class
	 * @return list<string>
	 */
	public static function factoryNames($class): array
	{
		$names = [];
		foreach (NamedMethods::startingWith($class, 'createComponent') as $method) {
			if ($method->isStatic() || strlen($method->getName()) <= strlen('createComponent')) {
				continue;
			}

			$name = lcfirst(substr($method->getName(), strlen('createComponent')));
			$factory = ContainerLazyRead::factoryMethodFor($name);
			if ($factory !== null && strtolower($factory) === strtolower($method->getName())) {
				$names[] = $name;
			}
		}

		sort($names);

		return $names;
	}

	/**
	 * A name a lazy read resolves hop by hop (`a-b`), which this model does not split.
	 */
	public static function isJoined(string $name): bool
	{
		return strpos($name, '-') !== false;
	}

	private static function isArrayAccess(ReflectionMethod $method): bool
	{
		$file = $method->getFileName();
		$trait = (new ObjectType(ArrayAccess::class))->getClassReflection();
		$traitFile = $trait !== null ? $trait->getFileName() : null;

		return $file !== false && $traitFile !== null && realpath($file) === realpath($traitFile);
	}

}
