<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use function assert;
use function in_array;
use function ltrim;

/**
 * The one point a form read takes its answer at (docs/internals/forms.md#which-answer-a-read-takes): the traced shape,
 * whose dependencies are replayed into the enclosing frame. Without traced shapes (`forms.internals.tracedShapes` off)
 * the indexed shape is the answer.
 */
final class ShapeSelection
{

	private ?FormShapes $traced;

	private DependencyRecorder $recorder;

	/** @var array<string, ShapeAnswer> */
	private array $handlers = [];

	public function __construct(bool $enabled, FormShapes $traced, DependencyRecorder $recorder)
	{
		$this->traced = $enabled ? $traced : null;
		$this->recorder = $recorder;
	}

	public function component(string $ownerClass, string $name, ?FormShape $indexed): ?FormShape
	{
		if ($this->traced === null || !ComponentPath::isValidSegment($name)) {
			return $indexed;
		}

		return $this->select($this->traced->shapeOf($ownerClass, $name));
	}

	// The form a template pairs with a component, and whether it is the trace's.

	/**
	 * @param callable(): (FormShape|null) $indexed
	 * @return array{FormShape|null, bool}
	 */
	public function paired(string $ownerClass, string $name, callable $indexed): array
	{
		if ($this->traced === null || !ComponentPath::isValidSegment($name)) {
			return [$indexed(), false];
		}

		$traced = $this->select($this->traced->shapeOf($ownerClass, $name));

		return [$traced, $traced !== null];
	}

	// The form a first-party method returns where code calls it directly (`$form = $builder->createForm()`).
	public function factory(string $class, string $method, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->traced->factoryMethod($class, $method));
	}

	// The form a container class holds once its constructor returns (`$this['x']` of a form whose constructor adds `x`).
	public function own(string $class, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->traced->shapeOf($class, ''));
	}

	public function property(string $class, string $property, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->traced->property($class, $property));
	}

	public function handler(string $class, string $method, int $index, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->handlerParam($class, $method, $index));
	}

	// The class of the form a handler method is given at a parameter, null where the trace does not know where it comes
	// from.
	public function handlerClass(string $class, string $method, int $index, ?string $indexed): ?string
	{
		return $this->traced === null
			? $indexed
			: self::tracedClassOf($this->select($this->handlerParam($class, $method, $index)));
	}

	// The form a method stored on a button's `onClick` is handed through `$button->getForm()`.
	public function button(string $class, string $method, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->select($this->traced->buttonForm($class, $method));
	}

	// A local of a method holding a form: the trace's form at the read (a name the body adds later is not there yet).
	public function local(string $class, string $method, string $variable, int $at, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null
			? $indexed
			: $this->atRead($this->traced->local($class, $method, $variable, $at));
	}

	// The trace's form of a local at a read where the body created it and no container holds it (a form read through a
	// local alias of a component is the component's).
	public function tracedLocal(string $class, string $method, string $variable, int $at): ?FormShape
	{
		return $this->traced === null ? null : $this->created($this->traced->local($class, $method, $variable, $at));
	}

	// The trace's form of a local of the statements a file runs at its top level, as tracedLocal().
	public function tracedScript(string $file, string $variable, int $at): ?FormShape
	{
		return $this->traced === null ? null : $this->created($this->traced->script($file, $variable, $at));
	}

	// The trace's form of a local of a function declared outside classes, as tracedLocal().
	public function tracedFunctionLocal(string $file, string $function, string $variable, int $at): ?FormShape
	{
		return $this->traced === null ? null : $this->created(
			$this->traced->functionLocal($file, $function, $variable, $at),
		);
	}

	// A local of the statements a file runs at its top level, as local().
	public function script(string $file, string $variable, int $at, ?FormShape $indexed): ?FormShape
	{
		return $this->traced === null ? $indexed : $this->atRead($this->traced->script($file, $variable, $at));
	}

	private function atRead(LocalAnswer $answer): ?FormShape
	{
		$this->recorder->replay($answer->getDependencies());

		return $answer->getShape();
	}

	private function created(LocalAnswer $answer): ?FormShape
	{
		$this->recorder->replay($answer->getDependencies());

		return $answer->isCreated() ? $answer->getShape() : null;
	}

	private function select(ShapeAnswer $answer): ?FormShape
	{
		$this->recorder->replay($answer->getDependencies());

		return $answer->getShape();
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

}
