<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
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

// One hop of an existence check (`isset($form['a']['b'])`, `offsetExists()`): whether the receiver holds the name once
// the check has run. FormExistenceCheckConstantRule reports a hop never held, and the type side types that hop as
// PHPStan's error type, so PHPStan adds nothing on the hops under it: one decision for both.
final class ExistenceCheckHop
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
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
	 * One hop: the name it looks for and the Certainty that the receiver holds it once the check has
	 * run. Null where the hop cannot be judged at all.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return array{string, string}|null
	 */
	public function presence(Expr $receiver, Expr $offset, Scope $scope): ?array
	{
		$receiverType = $scope->getType($receiver);
		$shape = $this->shapeOf($receiverType);
		if ($shape === null) {
			return null;
		}

		$strings = $scope->getType($offset)->getConstantStrings();
		if (count($strings) !== 1) {
			return null;
		}

		$name = $strings[0]->getValue();

		// Component-path semantics stay in ComponentPath: a name it will not walk as one segment is
		// one this rule has no presence for, so it is refused rather than guessed at.
		if (!ComponentPath::isValidSegment($name)) {
			return null;
		}

		if ($receiverType instanceof FormReplicatorType && ShapePath::isRowSegment($shape, $name)) {
			return null;
		}

		$declaresFactory = $this->declaresComponentFactory($receiverType, $name, $scope);
		if ($declaresFactory === null) {
			return null;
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
	 * Whether the receiver declares Nette's factory for the name; null where the class cannot be
	 * resolved and neither answer is available.
	 *
	 * The walk asks the same question and resolves an unreadable class to TRUE, because there the
	 * true answer keeps the call descendable and a descent degrades. Here TRUE is the answer that
	 * CLAIMS - a declared factory makes the check constantly true - so the same shortcut would
	 * report a constant condition off a class nobody read. The two directions are opposite for the
	 * same reason: whichever answer degrades is the safe one, and which that is depends on what the
	 * consumer does with it.
	 *
	 * @return Certainty::HAPPENS|Certainty::NEVER|Certainty::UNKNOWN|null
	 */
	private function declaresComponentFactory(Type $receiverType, string $childName, DependencyTracker $scope): ?string
	{
		$classNames = $receiverType->getObjectClassNames();
		if (count($classNames) !== 1) {
			return null;
		}

		$scope->trackClassDependency($classNames[0]);
		if (!$this->reflectionProvider->hasClass($classNames[0])) {
			return null;
		}

		return ContainerLazyRead::factoryOf(
			$this->reflectionProvider->getClass($classNames[0])->getNativeReflection(),
			$childName,
		);
	}

}
