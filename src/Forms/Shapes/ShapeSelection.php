<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use PHPStan\Reflection\ReflectionProvider;
use function assert;
use function in_array;
use function ltrim;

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

	/** @var array<string, ShapeAnswer> */
	private array $handlers = [];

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

	// The form a template pairs with a component, and whether it is the trace's: the traced form where it is closed,
	// without the indexed walk; an open one where it is at least as precise as the indexed form or there is none;
	// otherwise the rule of select().

	/**
	 * @param callable(): (FormShape|null) $indexed
	 * @return array{FormShape|null, bool}
	 */
	public function paired(string $ownerClass, string $name, callable $indexed): array
	{
		if ($this->traced === null || !ComponentPath::isValidSegment($name)) {
			return [$indexed(), false];
		}

		$answer = $this->traced->shapeOf($ownerClass, $name);
		$this->recorder->replay($answer->getDependencies());
		$traced = $answer->getShape();
		if ($traced !== null && self::closed($traced)) {
			return [$traced, true];
		}

		$old = $indexed();
		if ($old === null || $traced === null) {
			return $old === null ? [$traced, $traced !== null] : [$old, false];
		}

		$compared = $this->precision->compare($traced, $old);
		if ($compared === ShapePrecision::TRACED || $compared === ShapePrecision::EQUAL) {
			return [$traced, true];
		}

		return [
			self::closed($old) ? $this->precision->withPossiblyAdded($old, $traced) : $this->precision->select(
				$old,
				$traced,
			),
			false,
		];
	}

	// The form a first-party method returns where code calls it directly (`$form = $builder->createForm()`).
	public function factory(string $class, string $method, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select(
			$this->traced->factoryMethod($class, $method),
			$indexed,
		);
	}

	// The form a container class holds once its constructor returns (`$this['x']` of a form whose constructor adds `x`).
	public function own(string $class, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->traced->shapeOf($class, ''), $indexed);
	}

	public function property(string $class, string $property, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->traced->property($class, $property), $indexed);
	}

	public function handler(string $class, string $method, int $index, ?FormShape $indexed): ?FormShape
	{
		if ($this->traced === null) {
			return $indexed;
		}

		return $this->select($this->handlerParam($class, $method, $index), $indexed);
	}

	// The class of the form a handler method is given at a parameter: the trace's where it is the old engine's class or
	// a subclass of it, or the old engine has none; a form the trace does not know the origin of keeps the old answer.
	public function handlerClass(string $class, string $method, int $index, ?string $indexed): ?string
	{
		if ($this->traced === null) {
			return $indexed;
		}

		$answer = $this->handlerParam($class, $method, $index);
		$this->recorder->replay($answer->getDependencies());

		return self::tracedClass($answer->getShape(), $indexed, $this->precision);
	}

	// The form a method stored on a button's `onClick` is handed through `$button->getForm()`.
	public function button(string $class, string $method, ?FormShape $indexed): ?FormShape
	{
		if ($this->traced === null) {
			return $indexed;
		}

		return $this->select($this->traced->buttonForm($class, $method), $indexed);
	}

	// A local of a method holding a form: the old engine answers for the whole body, the trace for the read. Where the
	// trace's form at the body's end is at least as precise as the old engine's, the read takes the trace's form at the
	// read (a name the body adds later is not there yet); otherwise the rule of select() between the old engine's answer
	// and the trace's at the body's end.
	public function local(string $class, string $method, string $variable, int $at, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null
			? $indexed
			: $this->atRead($this->traced->local($class, $method, $variable, $at), $indexed);
	}

	// The trace's form of a local at a read where the old engine has none: a form the body created and no container
	// holds (a form read through a local alias of a component is the component's).
	public function tracedLocal(string $class, string $method, string $variable, int $at): ?FormShape
	{
		if ($this->traced === null) {
			return null;
		}

		$answer = $this->traced->local($class, $method, $variable, $at);
		$this->recorder->replay($answer->getDependencies());

		return $answer->isCreated() ? $answer->getShape() : null;
	}

	// A local of the statements a file runs at its top level, as local().
	public function script(string $file, string $variable, int $at, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->atRead(
			$this->traced->script($file, $variable, $at),
			$indexed,
		);
	}

	private function atRead(LocalAnswer $answer, ?FormShape $indexed): ?FormShape
	{
		$this->recorder->replay($answer->getDependencies());
		$traced = $answer->getShape();
		$left = $answer->getLeft();
		if ($indexed === null || $traced === null || $left === null) {
			return $indexed;
		}

		$compared = $this->precision->compare($left, $indexed);
		if (
			$compared === ShapePrecision::TRACED
			|| $compared === ShapePrecision::EQUAL
			|| ($compared === ShapePrecision::CONTRADICTS && $answer->isCreated() && $answer->isThrown())
		) {
			return $traced;
		}

		return $compared === ShapePrecision::CONTRADICTS && !self::closed($indexed)
			? $indexed->joinBranch($traced)->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN)
			: $this->precision->withPossiblyAdded($indexed, $left);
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

	// The class of a traced form a read may take, null where the trace does not know where the form comes from.
	public static function tracedClassOf(?FormShape $traced): ?string
	{
		$class = $traced === null ? null : $traced->getClassName();

		return $traced === null
			|| $class === null
			|| in_array(UnknownReason::UNRESOLVED_ORIGIN, $traced->getUnknown()->getReasons(), true)
			? null
			: ltrim($class, '\\');
	}

	// The form and its class are two read paths of one answer: the trace is asked once.
	private function handlerParam(string $class, string $method, int $index): ShapeAnswer
	{
		assert($this->traced !== null);

		return $this->handlers[$class . "\0" . $method . "\0" . $index]
			??= $this->traced->handlerParam($class, $method, $index);
	}

	private static function tracedClass(?FormShape $traced, ?string $indexed, ShapePrecision $precision): ?string
	{
		$class = self::tracedClassOf($traced);
		if ($class === null) {
			return $indexed;
		}

		return $indexed === null || $precision->classAtLeastAsPrecise($class, $indexed) ? $class : $indexed;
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
