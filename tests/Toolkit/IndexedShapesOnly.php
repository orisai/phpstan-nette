<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\LocalAnswer;
use OriPhpstan\Nette\Forms\Shapes\ShapeAnswer;
use OriPhpstan\Nette\Forms\Shapes\ShapeSelection;
use PHPStan\Reflection\ReflectionProvider;

// The shape selection of a resolver built by hand: every read answered by the indexed shapes, as with
// `forms.internals.tracedShapes` off.
final class IndexedShapesOnly implements FormShapes
{

	public static function selection(
		ReflectionProvider $reflectionProvider,
		DependencyRecorder $recorder
	): ShapeSelection
	{
		return new ShapeSelection(false, new self(), $recorder);
	}

	public function shapeOf(string $ownerClass, string $path): ShapeAnswer
	{
		return new ShapeAnswer(null, [], []);
	}

	public function handlerParam(string $class, string $method, int $index): ShapeAnswer
	{
		return new ShapeAnswer(null, [], []);
	}

	public function property(string $class, string $property): ShapeAnswer
	{
		return new ShapeAnswer(null, [], []);
	}

	public function factoryMethod(string $class, string $method): ShapeAnswer
	{
		return new ShapeAnswer(null, [], []);
	}

	public function buttonForm(string $class, string $method): ShapeAnswer
	{
		return new ShapeAnswer(null, [], []);
	}

	public function script(string $file, string $variable, int $at): LocalAnswer
	{
		return new LocalAnswer(null, []);
	}

	public function functionLocal(string $file, string $function, string $variable, int $at): LocalAnswer
	{
		return new LocalAnswer(null, []);
	}

	public function local(string $class, string $method, string $variable, int $at): LocalAnswer
	{
		return new LocalAnswer(null, []);
	}

	/**
	 * @return non-empty-list<string>|null
	 */
	public function handlerFactories(string $class, string $method): ?array
	{
		return null;
	}

}
