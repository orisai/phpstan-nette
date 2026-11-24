<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use PHPStan\Reflection\ClassReflection;

// Handlers code outside a class appends to an event of its objects - the DI container's setup, another class - which a
// trace of the class runs where the event fires, each as an arm the event may skip.
interface EventHandlerSource
{

	public function appendedHandlers(ClassReflection $class, string $event): AppendedHandlers;

	// Which handlers appendedHandlers() answers, as one value over everything the source may answer from: a result kept
	// from a trace firing the event is valid while it stays the same (EventHandlerValues). Asked by name, as a cache
	// validating kept results asks it before anything reflects the class.
	public function handlersValue(string $className, string $event): string;

}
