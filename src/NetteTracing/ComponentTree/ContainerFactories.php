<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;

/**
 * Methods outside the component model that add a new child of a known class to their receiver and return it, which an
 * area knows by its own declarations; the target is null for one the receiver's class does not declare.
 */
interface ContainerFactories
{

	public function factoryOf(
		ClassReflection $receiver,
		string $methodName,
		?ReflectionMethod $target
	): ?ContainerFactory;

}
