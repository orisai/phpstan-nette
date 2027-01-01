<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;

/** The traced shapes counting what they are asked, for TracedAskCountRule. */
final class CountingFormShapes implements FormShapes
{

	private FormShapes $traced;

	/** @var array<string, int> */
	private array $asked = [];

	private int $localReads = 0;

	public function __construct(FormShapes $traced)
	{
		$this->traced = $traced;
	}

	public function shapeOf(string $ownerClass, string $path): ShapeAnswer
	{
		$key = $ownerClass . '::' . $path;
		$this->asked[$key] = ($this->asked[$key] ?? 0) + 1;

		return $this->traced->shapeOf($ownerClass, $path);
	}

	public function exactShapeOf(string $ownerClass, string $name): ShapeAnswer
	{
		return $this->traced->exactShapeOf($ownerClass, $name);
	}

	public function controlOf(string $ownerClass, string $name): ShapeAnswer
	{
		return $this->traced->controlOf($ownerClass, $name);
	}

	public function handlerParam(string $class, string $method, int $index): ShapeAnswer
	{
		$key = $class . '::' . $method . '()#' . $index;
		$this->asked[$key] = ($this->asked[$key] ?? 0) + 1;

		return $this->traced->handlerParam($class, $method, $index);
	}

	public function property(string $class, string $property): ShapeAnswer
	{
		$key = $class . '::$' . $property;
		$this->asked[$key] = ($this->asked[$key] ?? 0) + 1;

		return $this->traced->property($class, $property);
	}

	public function factoryMethod(string $class, string $method): ShapeAnswer
	{
		return $this->traced->factoryMethod($class, $method);
	}

	public function buttonForm(string $class, string $method): ShapeAnswer
	{
		return $this->traced->buttonForm($class, $method);
	}

	public function script(string $file, string $variable, int $at): LocalAnswer
	{
		$this->localReads++;

		return $this->traced->script($file, $variable, $at);
	}

	public function functionLocal(string $file, string $function, string $variable, int $at): LocalAnswer
	{
		$this->localReads++;

		return $this->traced->functionLocal($file, $function, $variable, $at);
	}

	public function local(string $class, string $method, string $variable, int $at): LocalAnswer
	{
		$this->localReads++;

		return $this->traced->local($class, $method, $variable, $at);
	}

	public function isFirstParty(string $file): bool
	{
		return $this->traced->isFirstParty($file);
	}

	public function getLocalReads(): int
	{
		return $this->localReads;
	}

	/**
	 * @return non-empty-list<string>|null
	 */
	public function handlerFactories(string $class, string $method): ?array
	{
		return $this->traced->handlerFactories($class, $method);
	}

	/**
	 * @return array<string, int>
	 */
	public function getAsked(): array
	{
		return $this->asked;
	}

}
