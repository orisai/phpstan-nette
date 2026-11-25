<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

// The form shapes the traced paths build: what an object of the owner class holds at a component path (`a-b` is
// `['a']['b']`) after its constructor and a read of the path, and the form a handler method of a class is given at a
// parameter; null where the trace knows no form there.
interface FormShapes
{

	public function shapeOf(string $ownerClass, string $path): ?ShapeAnswer;

	public function handlerParam(string $class, string $method, int $index): ?ShapeAnswer;

}
