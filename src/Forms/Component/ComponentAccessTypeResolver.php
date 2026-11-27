<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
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
use function spl_object_id;

final class ComponentAccessTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private FormShapeCache $cache;

	private FormShapes $shapes;

	/** @var array<string, true> */
	private array $resolving = [];

	public function __construct(ConfigurationGuard $guard, bool $enabled, FormShapeCache $cache, FormShapes $shapes)
	{
		// PHPStan builds type extensions with the container, before the reflection provider knows the
		// analysed paths (and in the stub validator's container too), so validate on first use.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->shapes = $shapes;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (!$this->enabled || !$expr instanceof ArrayDimFetch || $expr->dim === null) {
			return null;
		}

		return $this->cache->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $scope));
	}

	private function getTypeUntracked(ArrayDimFetch $expr, Scope $scope): ?Type
	{
		if ($expr->dim === null) {
			return null;
		}

		$this->guard->validate();

		$names = $scope->getType($expr->dim)->getConstantStrings();
		if (count($names) !== 1) {
			return null;
		}

		$guardKey = $scope->getFile() . '|' . spl_object_id($expr);
		if (isset($this->resolving[$guardKey])) {
			return null;
		}

		$this->resolving[$guardKey] = true;
		try {
			// phpstan-nette compatibility — load-bearing, do not change to a DynamicMethodReturnTypeExtension:
			// PHPStan 2.1.x UNIONS the non-null results of ALL matching DynamicMethodReturnTypeExtensions, and
			// phpstan-nette's ComponentModelArrayAccessDynamicReturnTypeExtension already types $container['x'].
			// ExpressionTypeResolverExtension runs first and short-circuits on the first non-null. Re-entering
			// $scope->getType($expr) under the guard yields phpstan-nette/native's own answer; we act ONLY when
			// that is exactly bare Nette\ComponentModel\IComponent (phpstan-nette bailed = the real case), so we
			// cleanly OVERRIDE only there and otherwise DEFER (no regression to already-resolved components).
			$would = $scope->getType($expr);
			$read = $this->offsetGetType($expr, $scope, $would);
			if ($read !== null) {
				return $read;
			}

			$class = $scope->getClassReflection();
			if (!$would->equals(new ObjectType(IComponent::class)) || $class === null || $class->isAnonymous()) {
				return null;
			}

			$var = $expr->var;
			$root = $var instanceof ArrayDimFetch ? $var->var : $var;
			if (!$root instanceof Variable || $root->name !== 'this') {
				return null;
			}

			if ($var instanceof ArrayDimFetch && $var->dim !== null) {
				$outer = $scope->getType($var->dim)->getConstantStrings();
				if (count($outer) !== 1) {
					return null;
				}

				$shape = $this->shape($class->getName(), $outer[0]->getValue());
				$childClass = $shape === null ? null : self::lookupChild($shape, $names[0]->getValue());

				return $childClass === null ? null : new ObjectType($childClass);
			}

			$shape = $this->shape($class->getName(), $names[0]->getValue());
			if ($shape !== null && $shape->getClassName() !== null) {
				return new ObjectType($shape->getClassName());
			}

			$own = $this->shape($class->getName(), '');
			$ownChild = $own === null ? null : self::lookupChild($own, $names[0]->getValue());

			return $ownChild === null ? null : new ObjectType($ownChild);
		} finally {
			unset($this->resolving[$guardKey]);
		}
	}

	// The form an object of the class holds at the component, its own children for the empty name.
	private function shape(string $ownerClass, string $name): ?FormShape
	{
		if ($name !== '' && !ComponentPath::isValidSegment($name)) {
			return null;
		}

		$answer = $this->shapes->shapeOf($ownerClass, $name);
		$this->cache->recorder()->replay($answer->getDependencies());

		return $answer->getShape();
	}

	// $childName is a component PATH, not necessarily a single name - $this['form']['a-b'] is the same runtime lookup as
	// $this['form']['a']['b'], so the shared ShapePath walk descends the intermediate segments before the leaf is read
	// off a channel. A walk that cannot reach a leaf (or a leaf in neither channel) is null, which leaves the caller on
	// the native stub's answer.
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

	// PHPStan 2.3 narrows isset($c['x']) through Type::getOffsetValueType(), which never asks the offsetGet()
	// dynamic return type extensions, and later reads of the offset keep that answer: the declared
	// IComponent. The plain read's answer is the offsetGet() call's.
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
