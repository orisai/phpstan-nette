<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use PHPStan\Reflection\ReflectionProvider;

/**
 * The one point a form read takes its answer at (docs/internals/forms.md#which-answer-a-read-takes): the indexed shape
 * of a component factory or a handler parameter against the traced one, chosen by ShapePrecision, the indexed one where
 * the trace has none. The trace is asked only where the indexed shape, or a container or a replicator in it, is open or
 * where there is none: a closed indexed shape keeps its answer, since the trace could only narrow a value type of a
 * name both hold or contradict it, and no fixture site does either (FormShapeParityTest). What the traced answer depends
 * on is replayed into the enclosing frame whichever answer is taken, because the choice depends on it. Without traced
 * shapes (`forms.internals.tracedShapes` off) the indexed shape is the answer.
 */
final class ShapeSelection
{

	private ?FormShapes $traced;

	private ShapePrecision $precision;

	private DependencyRecorder $recorder;

	public function __construct(
		bool $enabled,
		FormShapes $traced,
		ReflectionProvider $reflectionProvider,
		DependencyRecorder $recorder
	)
	{
		$this->traced = $enabled ? $traced : null;
		$this->precision = new ShapePrecision($reflectionProvider);
		$this->recorder = $recorder;
	}

	public function component(string $ownerClass, string $name, ?FormShape $indexed): ?FormShape
	{
		if ($this->traced === null || !ComponentPath::isValidSegment($name)) {
			return $indexed;
		}

		return $this->select($this->traced->shapeOf($ownerClass, $name), $indexed);
	}

	public function handler(string $class, string $method, int $index, ?FormShape $indexed): ?FormShape
	{
		if ($this->traced === null) {
			return $indexed;
		}

		return $this->select($this->traced->handlerParam($class, $method, $index), $indexed);
	}

	// A closed indexed shape takes from the trace only the names it says may be there (ShapePrecision::withPossiblyAdded()).
	private function select(ShapeAnswer $answer, ?FormShape $indexed): ?FormShape
	{
		$this->recorder->replay($answer->getDependencies());
		$traced = $answer->getShape();
		if ($indexed === null) {
			return $traced;
		}

		return self::closed($indexed)
			? $this->precision->withPossiblyAdded($indexed, $traced)
			: $this->precision->select($indexed, $traced);
	}

	private static function closed(?FormShape $shape): bool
	{
		if ($shape === null || $shape->getUnknown()->hasUnknown() || $shape->getUnknown()->hasNameUnknown()) {
			return false;
		}

		foreach ($shape->getContainers() as $container) {
			if (!self::closed($container)) {
				return false;
			}
		}

		foreach ($shape->getReplicators() as $replicator) {
			if (!self::closed($replicator->getInner()) || !self::closed($replicator->getOwn())) {
				return false;
			}
		}

		return true;
	}

}
