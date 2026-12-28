<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Support\NativeRead;
use OriPhpstan\Nette\Support\OpenResolutions;
use OriPhpstan\Nette\Support\ResolvingExpressions;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;

final class ComponentAccessTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private FormShapeCache $cache;

	private FormShapes $shapes;

	private ResolvingExpressions $resolving;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		FormShapeCache $cache,
		FormShapes $shapes,
		OpenResolutions $resolutions
	)
	{
		$this->resolving = new ResolvingExpressions(self::class, $resolutions);
		// Validated on first use: PHPStan builds type extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->shapes = $shapes;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled || !$expr instanceof ArrayDimFetch) {
			return null;
		}

		$dim = $expr->dim;
		if ($dim === null) {
			return null;
		}

		if (NativeRead::isAsked($scope)) {
			return NativeRead::type($expr, $scope);
		}

		return $this->cache->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $dim, $scope));
	}

	private function getTypeUntracked(ArrayDimFetch $expr, Expr $dim, Scope $scope): ?Type
	{
		$this->guard->validate();

		$names = ComponentPath::offsetNames($scope->getType($dim));
		if (count($names) !== 1) {
			return null;
		}

		if ($this->resolving->has($expr, $scope)) {
			return null;
		}

		$var = $expr->var;
		$root = $var instanceof ArrayDimFetch ? $var->var : $var;
		$onThis = $root instanceof Variable && $root->name === 'this';
		if (!$onThis && $scope->getType($var)->isObject()->no()) {
			return null;
		}

		$this->resolving->add($expr, $scope);
		try {
			// Overrides only the bare IComponent phpstan-nette and the stub answer: a DynamicMethodReturnTypeExtension would be
			// unioned with phpstan-nette's answer instead.
			$would = $scope->getType($expr);
			$read = $this->offsetGetType($expr, $scope, $would);
			if ($read !== null) {
				return $read;
			}

			$class = $scope->getClassReflection();
			if (
				!$onThis
				|| !$would->equals(new ObjectType(IComponent::class))
				|| $class === null
				|| $class->isAnonymous()
			) {
				return $would;
			}

			if ($var instanceof ArrayDimFetch && $var->dim !== null) {
				$outer = ComponentPath::offsetNames($scope->getType($var->dim));
				if (count($outer) !== 1) {
					return $would;
				}

				$shape = $this->shape($class->getName(), $outer[0]);
				$childClass = $shape === null ? null : self::lookupChild($shape, $names[0]);

				return $childClass === null ? $would : new ObjectType($childClass);
			}

			$shape = $this->shape($class->getName(), $names[0]);
			if ($shape !== null && $shape->getClassName() !== null) {
				return new ObjectType($shape->getClassName());
			}

			$own = $this->shape($class->getName(), '');
			$ownChild = $own === null ? null : self::lookupChild($own, $names[0]);

			return $ownChild === null ? $would : new ObjectType($ownChild);
		} finally {
			$this->resolving->remove($expr, $scope);
		}
	}

	/**
	 * The form an object of the class holds at the component, its own children for the empty name.
	 */
	private function shape(string $ownerClass, string $name): ?FormShape
	{
		if ($name !== '' && !ComponentPath::isValidSegment($name)) {
			return null;
		}

		$answer = $this->shapes->shapeOf($ownerClass, $name);
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer->getShape();
	}

	/**
	 * The class of the child at a component path (`a-b` is `a`, then `b`), read off the shared ShapePath walk.
	 *
	 * @return string|null null where the walk reaches no leaf in either channel
	 */
	private static function lookupChild(FormShape $shape, string $childName): ?string
	{
		$walk = ShapePath::walk($shape, ComponentPath::split($childName));
		if (!$walk->isLeaf()) {
			return null;
		}

		$leafShape = $walk->getShape();
		$leaf = $walk->getSegment();
		$containers = $leafShape->getContainers();
		if (isset($containers[$leaf])) {
			return $containers[$leaf]->getClassName();
		}

		$slots = $leafShape->getSlots();

		return isset($slots[$leaf]) ? $slots[$leaf]->getControlClass() : null;
	}

	/**
	 * The offsetGet() call's answer for a plain read: PHPStan narrows `isset($c['x'])` through getOffsetValueType(),
	 * never asking offsetGet()'s extensions, and later reads keep the declared IComponent.
	 */
	private function offsetGetType(ArrayDimFetch $expr, Scope $scope, Type $would): ?Type
	{
		if ($expr->dim === null || $would->getObjectClassNames() !== [IComponent::class]) {
			return null;
		}

		$read = $scope->getType(new MethodCall($expr->var, new Identifier('offsetGet'), [new Arg($expr->dim)]));
		$component = new ObjectType(IComponent::class);
		if ($read->equals($component) || !$component->isSuperTypeOf($read)->yes()) {
			return null;
		}

		return $read;
	}

}
