<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Support\PackageType;
use PhpParser\Node\Name;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Throwable;
use function array_key_exists;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_int;
use function is_string;
use function realpath;
use function rtrim;
use function serialize;
use function sha1;
use function spl_object_id;
use function sprintf;
use function str_replace;
use function strlen;
use function strncmp;
use function strrpos;
use function strtolower;
use function substr;
use const DIRECTORY_SEPARATOR;

// Whether first-party code can add a child of a name to an object that may be of a class after its constructor: an add
// of that name or of a name that is not a literal on a receiver that may be of the class (one of its ancestors or
// subtypes), the object handed to code the index does not read whose parameter accepts it, a first-party subclass
// declaring the factory of the name or overriding createComponent(), and an ancestor or trait outside first-party code
// and nette/*. Each answer is the reasons, none when nothing can, and a value of everything it matched.
final class ComponentAdds
{

	private const NETTE_FORM = 'Nette\Application\UI\Form';

	private const MAX_REASONS = 3;

	private ComponentAddIndex $index;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	/** @var list<string> */
	private array $paths = [];

	private string $root;

	private bool $project;

	/** @var array<int, array{list<Type>, list<string>}> */
	private array $types = [];

	/** @var array<string, Type|null> */
	private array $originTypes = [];

	/** @var array<string, list<array{string, list<ParameterReflection>|null}>> */
	private array $callees = [];

	/** @var array<string, array{list<string>, string}> */
	private array $answers = [];

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		ComponentAddIndex $index,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider,
		PackageType $packageType,
		array $firstPartyPaths,
		string $projectRoot
	)
	{
		$this->project = $packageType->get() === PackageType::PROJECT;
		$this->index = $index;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
		foreach ($firstPartyPaths as $path) {
			$real = realpath($path);
			if ($real !== false) {
				$this->paths[] = $real;
			}
		}

		$this->root = rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR;
	}

	/**
	 * @return list<string>
	 */
	public function reasons(string $className, string $name): array
	{
		return $this->answer($className, $name)[0];
	}

	public function value(string $className, string $name): string
	{
		return $this->answer($className, $name)[1];
	}

	public static function key(string $className, string $name): string
	{
		return $className . '::' . $name;
	}

	/**
	 * @return array{list<string>, string}
	 */
	private function answer(string $className, string $name): array
	{
		$key = self::key($className, $name);
		if (isset($this->answers[$key])) {
			return $this->answers[$key];
		}

		if (!$this->reflectionProvider->hasClass($className)) {
			return $this->answers[$key] = [['the class is not known'], 'missing'];
		}

		$class = $this->reflectionProvider->getClass($className);
		$object = new ObjectType($className);
		$reasons = [];
		foreach (array_merge($class->getParents(), array_values($class->getTraits(true))) as $ancestor) {
			$file = $ancestor->getFileName();
			if (($file === null || !$this->isFirstParty($file)) && strncmp($ancestor->getName(), 'Nette\\', 6) !== 0) {
				$reasons[] = sprintf('it extends %s, which the analysis does not read', $ancestor->getName());
			}
		}

		foreach ($this->subclassReasons($class, $name) as $reason) {
			$reasons[] = $reason;
		}

		foreach ($this->index->adds() as $add) {
			if (count($reasons) > self::MAX_REASONS) {
				break;
			}

			$reason = $add->getKind() === ComponentAdd::ADD
				? $this->addReason($add, $class, $object, $name)
				: $this->handReason($add, $object, $name);
			if ($reason !== null && !in_array($reason, $reasons, true)) {
				$reasons[] = $reason;
			}
		}

		$shown = count($reasons) > self::MAX_REASONS
			? [...array_slice($reasons, 0, self::MAX_REASONS), 'others']
			: $reasons;

		return $this->answers[$key] = [$shown, sha1(serialize($shown))];
	}

	/**
	 * @return list<string>
	 */
	private function subclassReasons(ClassReflection $class, string $name): array
	{
		$factory = ContainerLazyRead::factoryMethodFor($name);
		$reasons = [];
		foreach ($this->index->classes() as $subclassName) {
			if (
				$subclassName === $class->getName()
				|| !$this->reflectionProvider->hasClass($subclassName)
				|| !$this->reflectionProvider->getClass($subclassName)->isSubclassOfClass($class)
			) {
				continue;
			}

			$native = $this->reflectionProvider->getClass($subclassName)->getNativeReflection();
			if (
				$factory !== null
				&& $native->hasMethod($factory)
				&& $native->getMethod($factory)->getName() === $factory
			) {
				$reasons[] = sprintf('the subclass %s declares %s()', $subclassName, $factory);
			}

			if (
				$native->hasMethod('createComponent')
				&& strncmp($native->getMethod('createComponent')->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0
			) {
				$reasons[] = sprintf('the subclass %s overrides createComponent()', $subclassName);
			}
		}

		return $reasons;
	}

	private function addReason(ComponentAdd $add, ClassReflection $class, ObjectType $object, string $name): ?string
	{
		$added = $this->nameOf($add->getName(), $add->getClass());
		if (
			($added !== null && $added !== $name)
			|| $this->constructs($add, $class)
			|| !$this->mayBe($this->typeOf($add), $object)
		) {
			return null;
		}

		return $added === null
			? sprintf('%s adds a child under a name that is not a literal', $this->who($add))
			: sprintf('%s adds it', $this->who($add));
	}

	private function handReason(ComponentAdd $add, ObjectType $object, string $name): ?string
	{
		if (!$this->mayBe($this->typeOf($add), $object)) {
			return null;
		}

		foreach ($this->callees($add) as [$target, $parameters]) {
			if ($target === self::NETTE_FORM) {
				if ($add->getPosition() !== 0 && $add->getArgumentName() !== 'parent') {
					continue;
				}

				$added = $this->nameOf($add->argumentNameAt(1, 'name'), $add->getClass());
				if ($added === null || $added === $name) {
					return sprintf('%s creates a form adding itself to it', $this->who($add));
				}

				continue;
			}

			if ($parameters !== null && !$this->accepts($parameters, $add, $object)) {
				continue;
			}

			return sprintf('%s hands it to %s, which the analysis does not read', $this->who($add), $target);
		}

		return null;
	}

	/**
	 * @param list<ParameterReflection> $parameters
	 */
	private function accepts(array $parameters, ComponentAdd $add, ObjectType $object): bool
	{
		$parameter = null;
		if ($add->getPosition() >= 0) {
			$parameter = $parameters[$add->getPosition()] ?? null;
			if ($parameter === null && $parameters !== [] && $parameters[count($parameters) - 1]->isVariadic()) {
				$parameter = $parameters[count($parameters) - 1];
			}
		} elseif ($add->getPosition() === ComponentAdd::NAMED) {
			foreach ($parameters as $candidate) {
				if ($candidate->getName() === $add->getArgumentName()) {
					$parameter = $candidate;
				}
			}
		}

		return $parameter === null || !$parameter->getType()->isSuperTypeOf($object)->no();
	}

	// The code a call may run that the index does not read, with its parameters where they are known: a vendor body
	// outside nette/*, a call the index cannot resolve, and nette/application's form constructor, which adds the form
	// to its first argument.

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function callees(ComponentAdd $add): array
	{
		$key = $add->getClass() . "\0" . implode("\1", $add->getCallee());
		if (isset($this->callees[$key])) {
			return $this->callees[$key];
		}

		$callee = $add->getCallee();
		$targets = [];
		try {
			switch ($callee[0] ?? '') {
				case 'new':
					$targets = $this->constructorOf($this->className($callee[1], $add->getClass()));

					break;
				case 'static':
					$class = $this->className($callee[1], $add->getClass());
					$targets = strtolower($callee[2]) === '__construct'
						? $this->constructorOf($class)
						: $this->methodOf($class, $callee[2]);

					break;
				case 'method':
					$receiver = $this->typeOfOrigin(array_slice($callee, 2), $add->getClass(), 0);
					$classes = $receiver === null ? [] : $receiver->getObjectClassNames();
					if ($receiver !== null && $classes === []) {
						$targets = [['an object the analysis cannot type', null]];
					}

					foreach ($classes as $class) {
						foreach ($this->methodOf($class, $callee[1]) as $target) {
							$targets[] = $target;
						}
					}

					break;
				case 'func':
					$targets = $this->functionOf($callee[1]);

					break;
				default:
					$targets = [['a call the analysis cannot resolve', null]];
			}
		} catch (Throwable $e) {
			$targets = [['a call the analysis cannot resolve', null]];
		}

		return $this->callees[$key] = $targets;
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function constructorOf(?string $className): array
	{
		if ($className === null || !$this->reflectionProvider->hasClass($className)) {
			return [[$className ?? 'a class the analysis does not know', null]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor === null) {
			return [];
		}

		$declaring = $constructor->getDeclaringClass()->getName();
		if ($declaring === self::NETTE_FORM) {
			return [[self::NETTE_FORM, null]];
		}

		$file = $constructor->getFileName();
		if (
			($file !== false && $this->isFirstParty($file))
			|| strncmp($declaring, 'Nette\\', 6) === 0
			|| ($constructor->isInternal() && !self::runsCode($declaring))
		) {
			return [];
		}

		return [[
			$declaring . '::__construct()',
			$class->getConstructor()->getVariants()[0]->getParameters(),
		]];
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function methodOf(?string $className, string $method): array
	{
		if ($className === null || !$this->reflectionProvider->hasClass($className)) {
			return [[$className ?? 'a class the analysis does not know', null]];
		}

		$class = $this->reflectionProvider->getClass($className);
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($method)) {
			return [[sprintf('%s::%s()', $className, $method), null]];
		}

		$reflection = $native->getMethod($method);
		$declaring = $reflection->getDeclaringClass()->getName();
		$file = $reflection->getFileName();
		if (
			($file !== false && $this->isFirstParty($file))
			|| strncmp($declaring, 'Nette\\', 6) === 0
			|| ($reflection->isInternal() && !self::runsCode($declaring))
		) {
			return [];
		}

		return [[
			sprintf('%s::%s()', $declaring, $reflection->getName()),
			$class->getNativeMethod($method)->getVariants()[0]->getParameters(),
		]];
	}

	/**
	 * @return list<array{string, list<ParameterReflection>|null}>
	 */
	private function functionOf(string $name): array
	{
		foreach ([$name, substr($name, (int) strrpos('\\' . $name, '\\'))] as $candidate) {
			$node = new Name($candidate);
			if (!$this->reflectionProvider->hasFunction($node, null)) {
				continue;
			}

			$function = $this->reflectionProvider->getFunction($node, null);
			$file = $function->getFileName();
			if ($function->isBuiltin() || ($file !== null && $this->isFirstParty($file))) {
				return [];
			}

			return [[$function->getName() . '()', $function->getVariants()[0]->getParameters()]];
		}

		return [[$name . '()', null]];
	}

	// What the value of a site may be: the declared types it may have, and the classes a `new` creates exactly.

	/**
	 * @return array{list<Type>, list<string>}
	 */
	private function typeOf(ComponentAdd $add): array
	{
		$key = spl_object_id($add);
		if (!isset($this->types[$key])) {
			$types = [];
			$exact = [];
			foreach ($add->getOrigins() as $origin) {
				if (($origin[0] ?? '') === 'new') {
					$class = $this->className($origin[1], $add->getClass());
					if ($class !== null && $this->reflectionProvider->hasClass($class)) {
						$exact[] = $class;

						continue;
					}
				}

				$type = $this->typeOfOrigin($origin, $add->getClass(), 0);
				if ($type !== null) {
					$types[] = $type;
				}
			}

			$this->types[$key] = [$types, $exact];
		}

		return $this->types[$key];
	}

	/**
	 * @param list<string> $origin
	 */
	private function typeOfOrigin(array $origin, ?string $owner, int $depth): ?Type
	{
		$key = $owner . "\0" . implode("\1", $origin);
		if (array_key_exists($key, $this->originTypes)) {
			return $this->originTypes[$key];
		}

		try {
			$type = $this->resolve($origin, $owner, $depth);
		} catch (Throwable $e) {
			$type = new MixedType();
		}

		return $this->originTypes[$key] = $type;
	}

	/**
	 * @param list<string> $origin
	 */
	private function resolve(array $origin, ?string $owner, int $depth): ?Type
	{
		if ($depth > 8) {
			return new MixedType();
		}

		switch ($origin[0] ?? '') {
			case 'none':
				return null;
			case 'this':
				return $owner === null ? new MixedType() : new ObjectType($owner);
			case 'trait':
				return $this->traitUsers($origin[1]);
			case 'new':
			case 'type':
				$class = $this->className($origin[1], $owner);

				return $class === null || !$this->reflectionProvider->hasClass($class)
					? new MixedType()
					: new ObjectType($class);
			case 'property':
				if ($owner === null || !$this->reflectionProvider->hasClass($owner)) {
					return new MixedType();
				}

				return $this->propertyType($this->reflectionProvider->getClass($owner), $origin[1]);
			case 'prop':
				return $this->onClasses(
					$this->typeOfOrigin(array_slice($origin, 2), $owner, $depth + 1),
					fn (ClassReflection $class): Type => $this->propertyType($class, $origin[1]),
				);
			case 'call':
				return $this->onClasses(
					$this->typeOfOrigin(array_slice($origin, 2), $owner, $depth + 1),
					fn (ClassReflection $class): Type => $this->returnType($class, $origin[1]),
				);
			case 'static':
				$class = $this->className($origin[1], $owner);

				return $class === null || !$this->reflectionProvider->hasClass($class)
					? new MixedType()
					: $this->returnType($this->reflectionProvider->getClass($class), $origin[2]);
			case 'func':
				foreach ([$origin[1], substr($origin[1], (int) strrpos('\\' . $origin[1], '\\'))] as $candidate) {
					$node = new Name($candidate);
					if ($this->reflectionProvider->hasFunction($node, null)) {
						return $this->reflectionProvider->getFunction($node, null)->getVariants()[0]->getReturnType();
					}
				}

				return new MixedType();
			case 'child':
				$answer = $owner === null ? null : $this->children->childOf($owner, $origin[1]);
				if ($answer === null || $answer->getClasses() === []) {
					return new ObjectType(IComponent::class);
				}

				$types = [];
				foreach ($answer->getClasses() as $class) {
					$types[] = new ObjectType($class);
				}

				return TypeCombinator::union(...$types);
			case 'dim':
				$inner = $this->typeOfOrigin(array_slice($origin, 1), $owner, $depth + 1);

				return $inner === null ? null : $inner->getOffsetValueType(new MixedType());
			case 'iter':
				$inner = $this->typeOfOrigin(array_slice($origin, 1), $owner, $depth + 1);

				return $inner === null ? null : $inner->getIterableValueType();
			default:
				return new MixedType();
		}
	}

	// `$this` of a trait is an object of a class using it, which in a project is one of the first-party classes.
	private function traitUsers(string $trait): ?Type
	{
		if (!$this->project) {
			return new MixedType();
		}

		$users = [];
		foreach ($this->index->classes() as $className) {
			if (!$this->reflectionProvider->hasClass($className)) {
				continue;
			}

			$class = $this->reflectionProvider->getClass($className);
			foreach ([$class, ...$class->getParents()] as $level) {
				if (isset($level->getTraits(true)[$trait])) {
					$users[] = new ObjectType($className);

					break;
				}
			}
		}

		return $users === [] ? null : TypeCombinator::union(...$users);
	}

	/**
	 * @param callable(ClassReflection): Type $map
	 */
	private function onClasses(?Type $receiver, callable $map): ?Type
	{
		if ($receiver === null) {
			return null;
		}

		$classes = $receiver->getObjectClassNames();
		if ($classes === []) {
			return new MixedType();
		}

		$types = [];
		foreach ($classes as $class) {
			$types[] = $this->reflectionProvider->hasClass($class)
				? $map($this->reflectionProvider->getClass($class))
				: new MixedType();
		}

		return TypeCombinator::union(...$types);
	}

	private function propertyType(ClassReflection $class, string $property): Type
	{
		return $class->hasInstanceProperty($property)
			? $class->getInstanceProperty($property, new OutOfClassScope())->getReadableType()
			: new MixedType();
	}

	private function returnType(ClassReflection $class, string $method): Type
	{
		if (!$class->hasMethod($method)) {
			return new MixedType();
		}

		$type = $class->getMethod($method, new OutOfClassScope())->getVariants()[0]->getReturnType();

		return $type instanceof StaticType ? new ObjectType($class->getName()) : $type;
	}

	private function className(string $name, ?string $owner): ?string
	{
		$lower = strtolower($name);
		if ($lower === 'self' || $lower === 'static') {
			return $owner;
		}

		if ($lower === 'parent') {
			if ($owner === null || !$this->reflectionProvider->hasClass($owner)) {
				return null;
			}

			$parent = $this->reflectionProvider->getClass($owner)->getParentClass();

			return $parent === null ? null : $parent->getName();
		}

		return $name;
	}

	/**
	 * @param list<string> $name
	 */
	private function nameOf(array $name, ?string $owner): ?string
	{
		if (($name[0] ?? '') === 'lit') {
			return $name[1];
		}

		if (($name[0] ?? '') !== 'const') {
			return null;
		}

		$class = $this->className($name[1], $owner);
		if ($class === null || !$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if (!$reflection->hasConstant($name[2])) {
			return null;
		}

		$values = $reflection->getConstant($name[2])->getValueType()->getConstantScalarValues();

		return count($values) === 1 && (is_string($values[0]) || is_int($values[0])) ? (string) $values[0] : null;
	}

	// An add to `$this` in the constructor of the class or of an ancestor is part of the construction the tree traced.
	private function constructs(ComponentAdd $add, ClassReflection $class): bool
	{
		$owner = $add->getClass();

		return $add->getMember() === '__construct'
			&& $add->getOrigins() === [['this']]
			&& $owner !== null
			&& (
				$owner === $class->getName()
				|| (
					$this->reflectionProvider->hasClass($owner)
					&& $class->isSubclassOfClass($this->reflectionProvider->getClass($owner))
				)
			);
	}

	// PHP's own classes add no child, but a closure bound to an object runs as it, and reflection calls any method.
	private static function runsCode(string $class): bool
	{
		return $class === 'Closure' || strncmp($class, 'Reflection', 10) === 0;
	}

	/**
	 * @param array{list<Type>, list<string>} $value
	 */
	private function mayBe(array $value, ObjectType $object): bool
	{
		foreach ($value[0] as $type) {
			if (!$type->isSuperTypeOf($object)->no() || !$object->isSuperTypeOf($type)->no()) {
				return true;
			}
		}

		foreach ($value[1] as $class) {
			if ($object->isSuperTypeOf(new ObjectType($class))->yes()) {
				return true;
			}
		}

		return false;
	}

	private function who(ComponentAdd $add): string
	{
		$member = $add->getMember();
		$closure = substr($member, -strlen(ComponentAdd::CLOSURE)) === ComponentAdd::CLOSURE;
		if ($closure) {
			$member = substr($member, 0, -strlen(ComponentAdd::CLOSURE));
		}

		if ($add->getClass() !== null) {
			return sprintf($closure ? 'a closure in %s::%s()' : '%s::%s()', $add->getClass(), $member);
		}

		$file = $add->getFile();
		$relative = strncmp($file, $this->root, strlen($this->root)) === 0 ? substr($file, strlen($this->root)) : $file;

		$where = $member === '{main}'
			? sprintf('the script %s', str_replace('\\', '/', $relative))
			: sprintf('%s() in %s', $member, str_replace('\\', '/', $relative));

		return $closure ? 'a closure in ' . $where : $where;
	}

	private function isFirstParty(string $file): bool
	{
		$real = realpath($file);
		if ($real === false) {
			return false;
		}

		foreach ($this->paths as $path) {
			if ($real === $path || strncmp($real, $path . DIRECTORY_SEPARATOR, strlen($path) + 1) === 0) {
				return true;
			}
		}

		return false;
	}

}
