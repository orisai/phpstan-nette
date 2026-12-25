<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use Nette\Forms\Container;
use Nette\Forms\Form;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Support\HandedUnion;
use OriPhpstan\Nette\Support\HandedValues;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function count;
use function in_array;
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
		if (!$this->enabled) {
			return null;
		}

		$held = $scope->getType($value);
		$type = TypeCombinator::removeNull($held);
		$form = $this->formOf($value, $type, $scope);

		return $form === null || $held->isNull()->no() ? $form : TypeCombinator::addNull($form);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function formOf(Expr $value, Type $type, Scope $scope): ?Type
	{
		if (
			$value instanceof Variable
			&& is_string($value->name)
			&& FormShapeType::joinedShape($type) !== null
			&& !FormShapeType::isPositionalIn($type)
		) {
			return $this->besideUnknown($value->name, $value, $type, $scope);
		}

		if (
			$type instanceof FormShapeType && !$type->isPositional()
			|| count($type->getObjectClassNames()) !== 1
			|| !(new ObjectType(Container::class))->isSuperTypeOf($type)->yes()
		) {
			return null;
		}

		$this->guard->validate();
		$declared = $type->getObjectClassNames()[0];
		$forms = [];
		foreach ($this->cache->trackDependencies($scope, fn (): array => $this->shapes($value, $scope)) as $shape) {
			$class = $shape->getClassName();
			if (ReturnShapeSupport::isClassNameUnresolved($class)) {
				return self::untraced($type, $declared);
			}

			$forms[] = new FormShapeType(
				(new ObjectType(ltrim($class, '\\')))->isSuperTypeOf(new ObjectType($declared))->yes()
					? $declared
					: $class,
				$shape,
			);
		}

		return $forms === [] ? self::untraced($type, $declared) : TypeCombinator::union(...$forms);
	}

	/**
	 * A form neither the trace nor PHPStan's type knows: a name read from it may not exist.
	 */
	private static function untraced(Type $type, string $class): ?Type
	{
		return FormShapeType::joinedShape($type) === null && (new ObjectType(Form::class))->isSuperTypeOf(
			new ObjectType($class),
		)->yes()
			? new FormShapeType($class, FormShape::empty($class)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN))
			: null;
	}

	/**
	 * The components a local may hold, beside a form the trace does not know where it may hold one: PHPStan takes a form
	 * known by its class alone for the component it is joined with.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	private function besideUnknown(string $name, Variable $value, Type $type, Scope $scope): ?Type
	{
		$answer = $this->cache->trackDependencies(
			$scope,
			fn (): ?LocalAnswer => $this->reads->read($name, $value->getStartFilePos(), $scope),
		);
		$shape = $answer === null ? null : $answer->getShape();
		$joined = FormShapeType::joinedShape($type);
		if (
			$shape === null
			|| $joined === null
			|| !in_array(UnknownReason::UNRESOLVED_ORIGIN, $shape->getUnknown()->getReasons(), true)
			|| in_array(UnknownReason::UNRESOLVED_ORIGIN, $joined->getUnknown()->getReasons(), true)
		) {
			return null;
		}

		return HandedUnion::of([$type, new ObjectType($type->getObjectClassNames()[0])]);
	}

	/**
	 * @return list<FormShape>
	 */
	private function shapes(Expr $value, Scope $scope): array
	{
		if ($value instanceof PropertyFetch) {
			if (
				!$value->var instanceof Variable
				|| $value->var->name !== 'this'
				|| !$value->name instanceof Identifier
				|| !$scope->isInClass()
			) {
				return [];
			}

			$answer = $this->shapes->property($scope->getClassReflection()->getName(), $value->name->toString());
			$this->cache->recorder()->replay($answer->getDependencies());

			$shape = $answer->getShape();
			if ($shape === null) {
				return [];
			}

			return $answer->getForms() === [] ? [$shape] : $answer->getForms();
		}

		if (!$value instanceof Variable && !$value instanceof CallLike) {
			return [];
		}

		if (!$value instanceof Variable) {
			return self::handed($this->reads->read(FormShapes::RESULT, $value->getEndFilePos(), $scope));
		}

		return is_string($value->name)
			? self::handed($this->reads->read($value->name, $value->getStartFilePos(), $scope))
			: [];
	}

	/**
	 * @return list<FormShape>
	 */
	private static function handed(?LocalAnswer $answer): array
	{
		return $answer === null ? [] : $answer->getHanded();
	}

}
