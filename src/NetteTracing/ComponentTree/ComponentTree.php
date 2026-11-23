<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use Nette\ComponentModel\ArrayAccess;
use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use ReflectionClass;
use ReflectionMethod;
use function lcfirst;
use function realpath;
use function sort;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;
use function substr_count;
use function trait_exists;

// The component model's operations on a container's children, as nette/component-model runs them
// (ComponentTreeRuntimeParityTest): a lazy read (getComponent(), and the offsetGet() and offsetExists() of
// Nette\Application\UI\Component, the only class using the ArrayAccess trait) holds the child once read, running
// createComponent() for a name it does not hold; addComponent() and offsetSet() add one; removeComponent() removes
// the one it is given; offsetUnset() reads the name lazily, then removes what it finds.
final class ComponentTree
{

	public const READ = 'read';

	public const EXISTS = 'exists';

	public const ADD = 'add';

	public const REMOVE = 'remove';

	public const UNSET = 'unset';

	// What a lazy read does on a path: the child is held (nothing runs), a factory named for it runs, the overriding
	// createComponent() runs, or no factory exists (the read throws or gives null where the child is not held).
	public const HELD = 'held';

	public const FACTORY = 'factory';

	public const OVERRIDDEN = 'overridden';

	public const NO_FACTORY = 'noFactory';

	public const MAX_DEPTH = 8;

	private const CHILD_PREFIX = 'cmp:';

	private const ANY_NAME = '*';

	private function __construct()
	{
	}

	// The operation a modelled method is, with the argument positions of the name and the component, and whether a read
	// throws for a name it cannot find unless its argument at that position says otherwise.

	/**
	 * @return array{self::READ|self::EXISTS|self::ADD|self::REMOVE|self::UNSET, int|null, int|null, int|null}|null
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

		if (!self::isArrayAccess($method)) {
			return null;
		}

		$operations = [
			'offsetget' => [self::READ, 0, null, null],
			'offsetexists' => [self::EXISTS, 0, null, null],
			'offsetset' => [self::ADD, 0, 1, null],
			'offsetunset' => [self::UNSET, 0, null, null],
		];

		return $operations[$name] ?? null;
	}

	// The identity of a child of a container by its name, a child of an unknown name for null; null past MAX_DEPTH.
	public static function childId(string $parent, ?string $name): ?string
	{
		$depth = strncmp($parent, self::CHILD_PREFIX, strlen(self::CHILD_PREFIX)) === 0
			? substr_count($parent, '/')
			: 0;

		return $depth >= self::MAX_DEPTH ? null : self::CHILD_PREFIX . $parent . '/' . ($name ?? self::ANY_NAME);
	}

	public static function isChild(string $id): bool
	{
		return strncmp($id, self::CHILD_PREFIX, strlen(self::CHILD_PREFIX)) === 0;
	}

	// The vendor body of the lazy read (ContainerLazyRead) on one path: a held child skips it, otherwise
	// createComponent() decides.

	/**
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

	// The children a class declares a factory of (`createComponent<Name>()`), by name.

	/**
	 * @param ReflectionClass<covariant object> $class
	 * @return list<string>
	 */
	public static function factoryNames(ReflectionClass $class): array
	{
		$names = [];
		foreach ($class->getMethods() as $method) {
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

	// A name a lazy read resolves hop by hop (`a-b`), which this model does not split.
	public static function isJoined(string $name): bool
	{
		return strpos($name, '-') !== false;
	}

	private static function isArrayAccess(ReflectionMethod $method): bool
	{
		$file = $method->getFileName();
		if ($file === false || !trait_exists(ArrayAccess::class)) {
			return false;
		}

		$trait = (new ReflectionClass(ArrayAccess::class))->getFileName();

		return $trait !== false && realpath($file) === realpath($trait);
	}

}
