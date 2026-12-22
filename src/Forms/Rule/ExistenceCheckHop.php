<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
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

	public function __construct(ReflectionProvider $reflectionProvider, ?OverriddenReads $overridden = null)
	{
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
	 * One hop: the name it looks for and the Certainty that the receiver holds it once the check has run.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return array{string, string}|null null where the hop cannot be judged at all
	 */
	public function presence(Expr $receiver, Expr $offset, Scope $scope): ?array
	{
		$receiverType = $scope->getType($receiver);
		$shape = $this->shapeOf($receiverType);
		if ($shape === null) {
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

		if ($receiverType instanceof FormReplicatorType && ShapePath::isRowSegment($shape, $name)) {
			return null;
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
		];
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
	 * @return Certainty::HAPPENS|Certainty::NEVER|Certainty::UNKNOWN|null null where the class cannot be resolved
	 */
	private function declaresComponentFactory(Type $receiverType, string $childName, DependencyTracker $scope): ?string
	{
		$classNames = $receiverType->getObjectClassNames();
		if (count($classNames) !== 1) {
			return null; // @codeCoverageIgnore a form shape and a replicator are each of one class
		}

		$scope->trackClassDependency($classNames[0]);
		if (!$this->reflectionProvider->hasClass($classNames[0])) {
			return null; // @codeCoverageIgnore a shape is built for a class PHPStan knows
		}

		return ContainerLazyRead::factoryOf(
			$this->reflectionProvider->getClass($classNames[0])->getNativeReflection(),
			$childName,
		);
	}

}
