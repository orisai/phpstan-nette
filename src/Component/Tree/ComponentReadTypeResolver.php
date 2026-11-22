<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Type\ComponentTypeNarrowing;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_unshift;
use function count;
use function implode;
use function spl_object_id;
use function strtolower;

// The type of a read of a child (`$c['x']`, `$c->getComponent('x')`, `$c->offsetGet('x')`): the type the rest of the
// analysis gives it, narrowed to the classes the component tree proves. An ExpressionTypeResolverExtension, not a
// DynamicMethodReturnTypeExtension: PHPStan unions the answers of every dynamic return type extension of a method, and
// phpstan-nette already types offsetGet().
final class ComponentReadTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ComponentChildren $children;

	/** @var list<ComponentTypeNarrowing> */
	private array $narrowings;

	/** @var array<string, true> */
	private array $resolving = [];

	/**
	 * @param list<ComponentTypeNarrowing> $narrowings
	 */
	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ComponentChildren $children,
		array $narrowings
	)
	{
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->children = $children;
		$this->narrowings = $narrowings;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		$read = self::read($expr);
		if ($read === null) {
			return null;
		}

		$key = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$key])) {
			return null;
		}

		$this->guard->validate();
		$this->resolving[$key] = true;
		try {
			return $this->resolve($expr, $read[0], $read[1], $read[2], $scope);
		} finally {
			unset($this->resolving[$key]);
		}
	}

	private function resolve(Expr $expr, Expr $receiver, Expr $name, ?Expr $throw, Scope $scope): ?Type
	{
		$class = $scope->getClassReflection();
		$prefix = $class !== null && $class->is(IContainer::class) ? self::pathFromThis($receiver, $scope) : null;
		$receiverType = $scope->getType($receiver);
		if ($prefix === null && !(new ObjectType(IContainer::class))->isSuperTypeOf($receiverType)->yes()) {
			return null;
		}

		$names = [];
		foreach ($scope->getType($name)->getConstantStrings() as $constant) {
			$names[] = $constant->getValue();
		}

		if ($names === []) {
			return null;
		}

		$would = $scope->getType($expr);
		$base = $would->isNull()->no() ? $would : TypeCombinator::removeNull($would);

		if ($expr instanceof ArrayDimFetch && $expr->dim !== null) {
			$base = $this->offsetGetType($expr->var, $expr->dim, $base, $scope);
		}

		$tree = $this->treeType(
			$class === null || $prefix === null ? null : [$class->getName(), $prefix],
			$receiverType,
			$names,
			$scope,
		);
		$type = $tree === null
			? $base
			: $this->combined($base, $tree, $this->owned($receiverType), $scope->hasExpressionType($expr)->yes());

		if ($throw === null || $scope->getType($throw)->isTrue()->yes()) {
			return $type;
		}

		return $scope->hasExpressionType($expr)->yes() && $would->isNull()->no()
			? $type
			: TypeCombinator::addNull($type);
	}

	// PHPStan narrows isset($c['x']) through Type::getOffsetValueType(), which never asks the offsetGet() extensions,
	// and later reads of the offset keep that answer: the declared IComponent. The plain read's answer is the
	// offsetGet() call's.
	private function offsetGetType(Expr $receiver, Expr $dim, Type $base, Scope $scope): Type
	{
		$component = new ObjectType(IComponent::class);
		if ($base->getObjectClassNames() !== [IComponent::class]) {
			return $base;
		}

		$read = TypeCombinator::removeNull(
			$scope->getType(new MethodCall($receiver, new Identifier('offsetGet'), [new Arg($dim)])),
		);

		return $read->equals($component) || !$component->isSuperTypeOf($read)->yes() ? $base : $read;
	}

	/**
	 * @param array{string, string}|null $fromThis
	 * @param non-empty-list<string> $names
	 */
	private function treeType(?array $fromThis, Type $receiverType, array $names, Scope $scope): ?Type
	{
		$asks = [];
		if ($fromThis !== null) {
			[$owner, $prefix] = $fromThis;
			foreach ($names as $name) {
				$asks[] = [$owner, $prefix === '' ? $name : $prefix . '-' . $name];
			}
		} else {
			foreach ($receiverType->getObjectClassNames() as $class) {
				foreach ($names as $name) {
					$asks[] = [$class, $name];
				}
			}
		}

		if ($asks === []) {
			return null;
		}

		$types = [];
		$known = true;
		foreach ($asks as [$class, $path]) {
			$answer = $this->children->childOf($class, $path);
			if ($answer === null) {
				$known = false;

				continue;
			}

			foreach ($answer->getReadFiles() as $file) {
				if ($file !== $scope->getFile() && $scope instanceof DependencyTracker) {
					$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
				}
			}

			if ($answer->getClasses() === []) {
				$known = false;
			}

			foreach ($answer->getClasses() as $childClass) {
				$types[] = new ObjectType($childClass);
			}
		}

		return $known ? TypeCombinator::union(...$types) : null;
	}

	// A child of a container an area answers for (a form's field) keeps the area's narrower answer; the class of any other
	// child is the tree's, the area's carrier narrowed to it. A read the scope narrowed keeps the narrowing.
	private function combined(Type $base, Type $tree, bool $owned, bool $narrowedRead): Type
	{
		if ($base instanceof ErrorType || $base instanceof NeverType) {
			return $base;
		}

		// Compared by class: a form shape's description leaves its class out, and PHPStan caches isSuperTypeOf() by it.
		$classes = $base->isObject()->yes() ? $base->getObjectClassNames() : [];
		$plain = $base;
		if ($classes !== []) {
			$plain = [];
			foreach ($classes as $class) {
				$plain[] = new ObjectType($class);
			}

			$plain = TypeCombinator::union(...$plain);
		}

		if (($owned || $narrowedRead) && $tree->isSuperTypeOf($plain)->yes()) {
			return $base;
		}

		if (!$owned && !$narrowedRead) {
			if (TypeCombinator::intersect($plain, $tree) instanceof NeverType) {
				return $base;
			}

			$types = [];
			foreach ($tree->getObjectClassNames() as $class) {
				$child = new ObjectType($class);
				$types[] = $plain->isSuperTypeOf($child)->yes() ? $this->narrowed($base, $class) ?? $child : $child;
			}

			return TypeCombinator::union(...$types);
		}

		if ($plain->isSuperTypeOf($tree)->yes()) {
			$types = [];
			foreach ($tree->getObjectClassNames() as $class) {
				$types[] = $this->narrowed($base, $class) ?? new ObjectType($class);
			}

			return TypeCombinator::union(...$types);
		}

		$common = TypeCombinator::intersect($base, $tree);

		return $common instanceof NeverType ? $base : $common;
	}

	private function owned(Type $receiverType): bool
	{
		foreach ($this->narrowings as $narrowing) {
			if ($narrowing->answersChildrenOf($receiverType)) {
				return true;
			}
		}

		return false;
	}

	private function narrowed(Type $base, string $class): ?Type
	{
		foreach ($this->narrowings as $narrowing) {
			$narrowed = $narrowing->narrowedTo($base, $class);
			if ($narrowed !== null) {
				return $narrowed;
			}
		}

		return null;
	}

	/**
	 * @return array{Expr, Expr, Expr|null}|null
	 */
	private static function read(Expr $expr): ?array
	{
		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim === null ? null : [$expr->var, $expr->dim, null];
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
		) {
			return null;
		}

		$method = strtolower($expr->name->toString());
		if ($method !== 'getcomponent' && $method !== 'offsetget') {
			return null;
		}

		$args = $expr->getArgs();
		if ($args === [] || $args[0]->unpack || $args[0]->name !== null) {
			return null;
		}

		if ($method === 'getcomponent' && isset($args[1])) {
			return [$expr->var, $args[0]->value, $args[1]->value];
		}

		return [$expr->var, $args[0]->value, null];
	}

	// The path of literal names a receiver reads from `$this` ('' for `$this` itself), or null.
	private static function pathFromThis(Expr $receiver, Scope $scope): ?string
	{
		$segments = [];
		while (true) {
			if ($receiver instanceof Variable && $receiver->name === 'this') {
				return implode('-', $segments);
			}

			$read = self::read($receiver);
			if ($read === null || $read[2] !== null) {
				return null;
			}

			$names = $scope->getType($read[1])->getConstantStrings();
			if (count($names) !== 1) {
				return null;
			}

			array_unshift($segments, $names[0]->getValue());
			$receiver = $read[0];
		}
	}

}
