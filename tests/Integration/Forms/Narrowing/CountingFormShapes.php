<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;

// The traced shapes counting what they are asked, for TracedAskCountRule.
final class CountingFormShapes implements FormShapes
{

	private FormShapes $traced;

	/** @var array<string, int> */
	private array $asked = [];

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

	public function handlerParam(string $class, string $method, int $index): ShapeAnswer
	{
		$key = $class . '::' . $method . '()#' . $index;
		$this->asked[$key] = ($this->asked[$key] ?? 0) + 1;

		return $this->traced->handlerParam($class, $method, $index);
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
