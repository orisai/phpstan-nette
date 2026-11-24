<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;

// Methods outside the component model that add a new child of a known class to their receiver and return it, which an
// area knows by its own declarations: a vendor method whose body is not followed, or one the receiver's class does
// not declare (an extension method, `__call()`), whose target is then null.
interface ContainerFactories
{

	public function factoryOf(
		ClassReflection $receiver,
		string $methodName,
		?ReflectionMethod $target
	): ?ContainerFactory;

}
