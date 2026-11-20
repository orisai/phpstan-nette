<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use PHPStan\Reflection\ClassReflection;

// Handlers code outside a class appends to an event of its objects - the DI container's setup, another class - which a
// trace of the class runs where the event fires, each as an arm the event may skip.
interface EventHandlerSource
{

	public function appendedHandlers(ClassReflection $class, string $event): AppendedHandlers;

}
