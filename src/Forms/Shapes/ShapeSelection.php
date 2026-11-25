<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use PHPStan\Reflection\ReflectionProvider;

/**
 * The one point a form read takes its answer at (docs/internals/forms.md#which-answer-a-read-takes): the indexed shape
 * of a component factory or a handler parameter against the traced one, chosen by ShapePrecision, the indexed one where
 * the trace has none. The files the traced answer was read from are recorded into the enclosing frame whichever answer
 * is taken, because the choice depends on them. Without traced shapes (`forms.internals.tracedShapes` off) the indexed
 * shape is the answer.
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

	private function select(?ShapeAnswer $answer, ?FormShape $indexed): ?FormShape
	{
		if ($answer === null) {
			return $indexed;
		}

		foreach ($answer->getReadFiles() as $file) {
			$this->recorder->record($file);
		}

		return $indexed === null ? $answer->getShape() : $this->precision->select($indexed, $answer->getShape());
	}

}
