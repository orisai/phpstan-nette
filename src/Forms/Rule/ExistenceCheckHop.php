<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Kdyby\Replicator\Container as KdybyReplicatorContainer;
use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Component\Model\AttachmentTransitions;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;

/**
 * One hop of an existence check (`isset($form['a']['b'])`, `offsetExists()`): whether the receiver holds the name once
 * the check has run, one answer for FormExistenceCheckConstantRule and for the type of the hop.
 */
final class ExistenceCheckHop
{

	private ReflectionProvider $reflectionProvider;

	private ?OverriddenReads $overridden;

	private ?ChildExistence $existence;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		?OverriddenReads $overridden = null,
		?ChildExistence $existence = null
	)
	{
		$this->existence = $existence;
		$this->overridden = $overridden;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	public function neverHeld(ArrayDimFetch $hop, Scope $scope): bool
	{
		if ($hop->dim === null || $hop->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) !== true) {
			return false;
		}

		$judged = $this->presence($hop->var, $hop->dim, $scope);

		return $judged !== null && $judged[1] === Certainty::NEVER;
	}

	/**
	 * Whether the hop names a row the own children of the replicator hold, which is typed as any row.
	 */
	public function isOwnRow(Expr $receiver, Expr $offset, Scope $scope): bool
	{
		$receiverType = $scope->getType($receiver);
		$names = ComponentPath::offsetNames($scope->getType($offset));

		return $receiverType instanceof FormReplicatorType
			&& count($names) === 1
			&& ShapePath::isRowSegment($receiverType->getOwnFormShape(), $names[0])
			&& ShapePath::hasChild($receiverType->getOwnFormShape(), $names[0]);
	}

	/**
	 * Whether the receiver is a form, a container of one or a replicator; the children of any other container are the
	 * component tree's.
	 */
	public function isOfForm(Expr $receiver, Scope $scope): bool
	{
		return $this->shapeOf($scope->getType($receiver)) !== null;
	}

	/**
	 * Whether an override of offsetGet() may give null or another component than the receiver holds.
	 */
	public function isReadOverridden(Expr $receiver, Scope $scope): bool
	{
		foreach ($scope->getType($receiver)->getObjectClassReflections() as $class) {
			if (AttachmentTransitions::overriddenRead($class, 'offsetGet') !== null) {
				return true;
			}
		}

		return false;
	}

	/**
	 * One hop: the name it looks for and the Certainty that the receiver holds it once the check has run.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @param bool $last whether the check reads nothing below the hop
	 * @return array{string, string, bool, bool}|null the name, the Certainty, whether a removal after the form was built
	 *   may have made it wrong, and whether it is a row the check creates; null where the hop cannot be judged at all
	 */
	public function presence(Expr $receiver, Expr $offset, Scope $scope, bool $last = false): ?array
	{
		$receiverType = $scope->getType($receiver);
		$shape = $this->shapeOf($receiverType);
		if ($shape === null && !$this->isComponentHolder($receiverType)) {
			return null;
		}

		$names = ComponentPath::offsetNames($scope->getType($offset));
		if (count($names) !== 1) {
			return null;
		}

		$name = $names[0];

		// The override may give another form than the one the shape describes.
		if ($this->overridden !== null && $this->overridden->given($receiver, $receiver, $scope) !== null) {
			return null;
		}

		// A name ComponentPath will not walk as one segment has no presence, so it is refused rather than guessed at.
		if (!ComponentPath::isValidSegment($name)) {
			return null;
		}

		if ($shape === null) {
			// The check runs the factory, so what else holds or removes the child does not matter.
			return $this->declaresComponentFactory($receiverType, $name, $scope) === Certainty::HAPPENS
				|| ($this->existence !== null && $this->existence->isCreatedByReading($receiver, $name, $scope))
				? [$name, Certainty::HAPPENS, false, false]
				: null;
		}

		if ($receiverType instanceof FormReplicatorType && ShapePath::isRowSegment($shape, $name)) {
			$isOwn = ShapePath::hasChild($shape, $name);
			if ($isOwn && !$last) {
				return null;
			}

			if ($this->createsRows($receiverType, $scope)) {
				return [$name, Certainty::HAPPENS, false, true];
			}

			if (!$isOwn) {
				return null;
			}
		}

		$declaresFactory = $this->declaresComponentFactory($receiverType, $name, $scope);
		if ($declaresFactory === null) {
			return null; // @codeCoverageIgnore declaresComponentFactory() answers every shape and replicator
		}

		return [
			$name,
			ContainerLazyRead::holdsChildAfterRead(
				$name,
				ShapePath::childPresence($shape, $name),
				$declaresFactory,
			),
			$declaresFactory !== Certainty::HAPPENS
				&& ($receiverType instanceof FormReplicatorType || $receiverType instanceof FormShapeType)
				&& !$receiverType->isPositional(),
			false,
		];
	}

	/**
	 * A container that is no form, of one class: only its factories answer here.
	 */
	private function isComponentHolder(Type $receiverType): bool
	{
		return $receiverType->isObject()->yes()
			&& count($receiverType->getObjectClassNames()) === 1
			&& (new ObjectType(Container::class))->isSuperTypeOf($receiverType)->yes();
	}

	private function shapeOf(Type $receiverType): ?FormShape
	{
		if ($receiverType instanceof FormReplicatorType) {
			return $receiverType->getOwnFormShape();
		}

		return $receiverType instanceof FormShapeType ? $receiverType->getFormShape() : null;
	}

	/**
	 * Whether the receiver declares Nette's factory for the name; an unreadable class is not answered TRUE, as TRUE here
	 * claims a constant check.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return Certainty::HAPPENS|Certainty::NEVER|Certainty::UNKNOWN|null null where the class cannot be resolved
	 */
	private function declaresComponentFactory(Type $receiverType, string $childName, Scope $scope): ?string
	{
		$class = $this->classOf($receiverType, $scope);

		return $class === null
			? null // @codeCoverageIgnore a shape is built for a class PHPStan knows
			: ContainerLazyRead::factoryOf($class->getNativeReflection(), $childName);
	}

	/**
	 * Whether the check itself creates a row the replicator lacks: offsetExists() is Nette's, createComponent() Kdyby's or
	 * an override that never returns null.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	private function createsRows(FormReplicatorType $replicator, Scope $scope): bool
	{
		$class = $this->classOf($replicator, $scope);

		if (
			$class === null
			|| !ContainerLazyRead::isCreationOverridden($class->getNativeReflection())
			|| AttachmentTransitions::overriddenRead($class, 'offsetExists') !== null
		) {
			return false;
		}

		$create = $class->getNativeMethod('createComponent');

		return $create->getDeclaringClass()->getName() === KdybyReplicatorContainer::class
			|| $create->getVariants()[0]->getReturnType()->isNull()->no();
	}

	/**
	 * The one class of the receiver, tracked as a dependency of the analysed file.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	private function classOf(Type $receiverType, Scope $scope): ?ClassReflection
	{
		$classNames = $receiverType->getObjectClassNames();
		if (count($classNames) !== 1) {
			return null; // @codeCoverageIgnore a form shape and a replicator are each of one class
		}

		$class = $this->reflectionProvider->hasClass($classNames[0])
			? $this->reflectionProvider->getClass($classNames[0])
			: null;
		$tracked = $class !== null && $class->isAnonymous() ? $class->getParentClass() : $class;
		// PHPStan analyses the file of a class again when an ancestor changes, and the next run knows no anonymous class.
		$own = $scope->isInClass() && !$scope->isInTrait() ? $scope->getClassReflection()->getName() : null;
		if ($tracked === null || $tracked->getName() !== $own) {
			$scope->trackClassDependency($tracked === null ? $classNames[0] : $tracked->getName());
		}

		return $class;
	}

}
