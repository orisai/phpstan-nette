<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use Nette\Forms\Container;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Support\HandedValues;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Dependency\DependencyTracker;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;
use function is_string;
use function ltrim;

/**
 * The form a method hands to a template from a local, a call or a property of its own, as the template gets it.
 */
final class HandedFormValues implements HandedValues
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private FormShapeCache $cache;

	private FormShapes $shapes;

	private BodyReads $reads;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		FormShapeCache $cache,
		FormShapes $shapes,
		BodyReads $reads
	)
	{
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->cache = $cache;
		$this->shapes = $shapes;
		$this->reads = $reads;
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	public function typeOf(Expr $value, Scope $scope): ?Type
	{
		while ($value instanceof Assign) {
			$value = $value->expr;
		}

		if (
			!$this->enabled
			|| !(
				$value instanceof Variable
				|| $value instanceof CallLike
				|| $value instanceof PropertyFetch
			)
		) {
			return null;
		}

		$type = $scope->getType($value);
		if (
			$type instanceof FormShapeType && !$type->isPositional()
			|| count($type->getObjectClassNames()) !== 1
			|| !(new ObjectType(Container::class))->isSuperTypeOf($type)->yes()
		) {
			return null;
		}

		$this->guard->validate();
		$shape = $this->cache->trackDependencies($scope, fn (): ?FormShape => $this->shape($value, $scope));
		$class = $shape === null ? null : $shape->getClassName();
		if ($shape === null || ReturnShapeSupport::isClassNameUnresolved($class)) {
			return null;
		}

		$declared = $type->getObjectClassNames()[0];

		return new FormShapeType(
			(new ObjectType(ltrim($class, '\\')))->isSuperTypeOf(new ObjectType($declared))->yes() ? $declared : $class,
			$shape,
		);
	}

	private function shape(Expr $value, Scope $scope): ?FormShape
	{
		if ($value instanceof PropertyFetch) {
			if (
				!$value->var instanceof Variable
				|| $value->var->name !== 'this'
				|| !$value->name instanceof Identifier
				|| !$scope->isInClass()
			) {
				return null;
			}

			$answer = $this->shapes->property($scope->getClassReflection()->getName(), $value->name->toString());
			$this->cache->recorder()->replay($answer->getDependencies());

			return $answer->getShape();
		}

		if (!$value instanceof Variable) {
			return self::handed($this->reads->read(FormShapes::RESULT, $value->getEndFilePos(), $scope));
		}

		return is_string($value->name)
			? self::handed($this->reads->read($value->name, $value->getStartFilePos(), $scope))
			: null;
	}

	private static function handed(?LocalAnswer $answer): ?FormShape
	{
		return $answer === null ? null : $answer->getHanded();
	}

}
