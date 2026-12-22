<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Model;

use Nette\ComponentModel\ArrayAccess;
use Nette\ComponentModel\Component;
use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use Nette\Forms\Container as FormsContainer;
use PHPStan\Reflection\ClassReflection;
use ReflectionClass;
use ReflectionMethod;
use function in_array;
use function realpath;
use function strncmp;
use function strtolower;
use function trait_exists;

/**
 * The calls of nette/component-model, and nette/forms' override of addComponent(), that move a component's parent, each
 * definite as the vendor method either succeeds completely or throws.
 */
final class AttachmentTransitions
{

	public const ADD_COMPONENT = 'addComponent';

	public const GET_COMPONENT = 'getComponent';

	public const REMOVE_COMPONENT = 'removeComponent';

	public const SET_PARENT = 'setParent';

	public const ATTACHES_ARGUMENT = 'attaches';

	public const DETACHES_ARGUMENT = 'detaches';

	public const SETS_PARENT = 'setsParent';

	public const CREATES_CHILD = 'createsChild';

	private const MONITOR = 'monitor';

	private const TRANSITIONS = [
		self::ADD_COMPONENT => [[Container::class, IContainer::class, FormsContainer::class], self::ATTACHES_ARGUMENT, [0, 'component']],
		self::REMOVE_COMPONENT => [[Container::class, IContainer::class], self::DETACHES_ARGUMENT, [0, 'component']],
		self::SET_PARENT => [[Component::class, IComponent::class], self::SETS_PARENT, null],
		self::GET_COMPONENT => [[Container::class, IContainer::class], self::CREATES_CHILD, null],
	];

	private function __construct()
	{
	}

	/**
	 * @return array{self::ATTACHES_ARGUMENT|self::DETACHES_ARGUMENT|self::SETS_PARENT|self::CREATES_CHILD, array{int, string}|null}|null
	 */
	public static function of(ReflectionMethod $method): ?array
	{
		foreach (self::TRANSITIONS as $name => [$classes, $kind, $subject]) {
			if (
				strtolower($method->getName()) === strtolower($name)
				&& in_array($method->getDeclaringClass()->getName(), $classes, true)
			) {
				return [$kind, $subject];
			}
		}

		return null;
	}

	/**
	 * Whether a method is the component model's monitor(), whose third argument runs before the component is detached
	 * from the monitored ancestor.
	 */
	public static function monitors(ReflectionMethod $method): bool
	{
		return strtolower($method->getName()) === self::MONITOR
			&& $method->getDeclaringClass()->getName() === Component::class;
	}

	/**
	 * Whether a method is the component model's own (offsetSet(), getComponent(), offsetGet()): declared by its
	 * container, or by the ArrayAccess trait a component class uses.
	 */
	public static function isComponentModelMethod(ReflectionMethod $method): bool
	{
		if ($method->getDeclaringClass()->getName() === Container::class) {
			return true;
		}

		$file = $method->getFileName();
		if ($file === false || !trait_exists(ArrayAccess::class)) {
			return false;
		}

		$trait = (new ReflectionClass(ArrayAccess::class))->getFileName();

		return $trait !== false && realpath($file) === realpath($trait);
	}

	/**
	 * The component model's own method reading a child, where the class or an ancestor overrides it.
	 */
	public static function overriddenRead(ClassReflection $class, string $method): ?ReflectionMethod
	{
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($method) || self::isComponentModelMethod($native->getMethod($method))) {
			return null;
		}

		foreach ($class->getParents() as $parent) {
			$inherited = $parent->getNativeReflection();
			if ($inherited->hasMethod($method) && self::isComponentModelMethod($inherited->getMethod($method))) {
				return $inherited->getMethod($method);
			}
		}

		return null;
	}

	/**
	 * Whether a container's lazy read may run a factory of its own: one named for the child, or an override of
	 * createComponent().
	 */
	public static function declaresFactory(ClassReflection $class): bool
	{
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			if (
				strncmp(strtolower($method->getName()), 'createcomponent', 15) === 0
				&& $method->getDeclaringClass()->getName() !== Container::class
			) {
				return true;
			}
		}

		return false;
	}

}
