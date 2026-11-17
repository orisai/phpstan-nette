<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Dispatch;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use function array_shift;
use function strpos;
use function substr;

// Binds a call of a summarised body to a method for the class the body is composed for: $this-> and static::
// dispatch on that class, so an override or the implementation of an abstract hook in the asking subclass
// answers; self:: and parent:: stay with the class whose source holds the call.
final class CallResolver
{

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	public function resolve($call, ClassReflection $entryClass, ClassReflection $declaringClass): ?ReflectionMethod
	{
		if (!$call->name instanceof Identifier) {
			return null;
		}

		$receiver = $this->receiverClass($call, $entryClass, $declaringClass);
		if ($receiver === null) {
			return null;
		}

		return $this->nativeMethodOn($receiver, $call->name->toString());
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	public function receiverClass($call, ClassReflection $entryClass, ClassReflection $declaringClass): ?ClassReflection
	{
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			return $call->var instanceof Variable && $call->var->name === 'this' ? $entryClass : null;
		}

		if (!$call->class instanceof Name) {
			return null;
		}

		$className = $call->class->toString();

		if ($className === 'static') {
			return $entryClass;
		}

		if ($className === 'self') {
			return $declaringClass;
		}

		if ($className === 'parent') {
			return $declaringClass->getParentClass();
		}

		return null;
	}

	// The name a method is declared with: a trait method a class uses under an alias (`use T { m as n; }`), in a trait
	// used by a trait too, keeps its original name in the trait's source.
	public static function bodyName(ReflectionMethod $method): string
	{
		$name = $method->getName();
		$queue = [$method->getDeclaringClass()];
		while ($queue !== []) {
			$class = array_shift($queue);
			$original = $class->getTraitAliases()[$name] ?? null;
			if ($original !== null) {
				$separator = strpos($original, '::');
				$name = $separator === false ? $original : substr($original, $separator + 2);
			}

			foreach ($class->getTraits() as $trait) {
				$queue[] = $trait;
			}
		}

		return $name;
	}

	public function nativeMethodOn(ClassReflection $class, string $methodName): ?ReflectionMethod
	{
		$native = $class->getNativeReflection();

		return $native->hasMethod($methodName) ? $native->getMethod($methodName) : null;
	}

}
