<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tree;

use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Type\ComponentTypeNarrowing;
use OriPhpstan\Nette\Component\Type\DynamicChildRead;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ErrorType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_unshift;
use function count;
use function implode;
use function in_array;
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

	/** @var array<string, true> */
	private array $fromMixed = [];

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
			return $this->resolve($expr, $read[0], $read[1], $scope);
		} finally {
			unset($this->resolving[$key]);
		}
	}

	private function resolve(Expr $expr, Expr $receiver, Expr $name, Scope $scope): ?Type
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
			return $this->dynamicRead($expr, $receiverType, $name, $scope);
		}

		$tree = $this->treeType(
			$class === null || $prefix === null ? null : [$class->getName(), $prefix],
			$receiverType,
			$names,
			$scope,
		);
		if ($tree === null) {
			return $this->readOnNarrowedMixed($expr, $receiver, $scope);
		}

		$would = $scope->getType($expr);
		$nullable = !$would instanceof MixedType && !$would->isNull()->no();
		$narrowed = $this->narrowed($nullable ? TypeCombinator::removeNull($would) : $would, $tree);
		if ($narrowed === null) {
			// Answered rather than declined: an extension after this one re-entering the scope would otherwise get this
			// one's answer and stand aside, leaving a narrowing of the scope in place of the type.
			return $would;
		}

		if ($would instanceof MixedType) {
			$this->fromMixed[self::nodeKey($scope, $expr)] = true;
		}

		return $nullable ? TypeCombinator::addNull($narrowed) : $narrowed;
	}

	// A narrowing of the read itself (instanceof, isset()) is the scope's.
	private function dynamicRead(Expr $expr, Type $receiverType, Expr $name, Scope $scope): ?Type
	{
		if ($scope->hasExpressionType($expr)->yes()) {
			return null;
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toLowerString() !== 'getcomponent'
		) {
			return DynamicChildRead::type($receiverType, $scope->getType($name), 'offsetGet', true, $scope);
		}

		$throw = $expr->getArgs()[1] ?? null;

		return DynamicChildRead::type(
			$receiverType,
			$scope->getType($name),
			'getComponent',
			$throw === null || $scope->getType($throw->value)->isTrue()->yes(),
			$scope,
		);
	}

	// A read on a receiver this resolver narrowed from mixed is what a read on mixed is, unless the rest of the analysis
	// knows better than the component model's own IComponent: narrowing the receiver must not make the read wider.
	private function readOnNarrowedMixed(Expr $expr, Expr $receiver, Scope $scope): ?Type
	{
		if (!isset($this->fromMixed[self::nodeKey($scope, $receiver)])) {
			return null;
		}

		$would = $scope->getType($expr);

		return TypeCombinator::removeNull($would)->equals(new ObjectType(IComponent::class)) ? new MixedType() : $would;
	}

	private static function nodeKey(Scope $scope, Expr $expr): string
	{
		return $scope->getFile() . '|' . $expr->getStartFilePos() . '|' . $expr->getEndFilePos();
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

			// The component model's own declared type is no class the tree traced: it does not narrow what was given.
			if ($answer->getClasses() === [] || in_array(IComponent::class, $answer->getClasses(), true)) {
				$known = false;
			}

			foreach ($answer->getClasses() as $childClass) {
				$types[] = new ObjectType($childClass);
			}
		}

		return $known ? TypeCombinator::union(...$types) : null;
	}

	// The type the rest of the analysis gives narrowed to the tree's classes, an area's carrier keeping its shape; null
	// when that narrows nothing.
	private function narrowed(Type $base, Type $tree): ?Type
	{
		if ($base instanceof ErrorType || $base instanceof NeverType) {
			return null;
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

		if ($tree->isSuperTypeOf($plain)->yes()) {
			return null;
		}

		if ($plain->isSuperTypeOf($tree)->yes()) {
			$types = [];
			foreach ($tree->getObjectClassNames() as $class) {
				$types[] = $this->carrier($base, $class) ?? new ObjectType($class);
			}

			return TypeCombinator::union(...$types);
		}

		$common = TypeCombinator::intersect($base, $tree);

		return $common instanceof NeverType ? null : $common;
	}

	private function carrier(Type $base, string $class): ?Type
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
	 * @return array{Expr, Expr, bool}|null
	 */
	private static function read(Expr $expr): ?array
	{
		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim === null ? null : [$expr->var, $expr->dim, false];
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

		return [$expr->var, $args[0]->value, isset($args[1])];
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
			if ($read === null || $read[2]) {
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
