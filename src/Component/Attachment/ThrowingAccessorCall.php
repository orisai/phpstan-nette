<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Attachment;

use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;

/**
 * Whether one call site of a parent accessor is the throwing form, for the rule and the return-type extension alike;
 * anything unreadable is not.
 */
final class ThrowingAccessorCall
{

	private const THROW_PARAMETER = 'throw';

	private function __construct()
	{
	}

	/**
	 * Whether $method, called here, is a parent accessor that throws rather than answering null when
	 * the receiver has no parent.
	 */
	public static function throwsWhenDetached(
		MethodReflection $method,
		MethodCall $call,
		Scope $scope
	): bool
	{
		$declaringClass = $method->getDeclaringClass()->getName();
		$name = $method->getName();
		$accessor = ParentAccessors::throughAccessor($declaringClass, $name);
		if ($accessor !== null) {
			$receiver = $scope->getType($call->var);
			if (!$receiver->hasMethod($accessor)->yes()) {
				return false; // @codeCoverageIgnore the declaring class declares the accessor it calls
			}

			$called = $receiver->getMethod($accessor, $scope);

			// The vendor body calls it with its default $throw.
			return ParentAccessors::isThrowingAccessor($called->getDeclaringClass()->getName(), $accessor);
		}

		if (!ParentAccessors::isThrowingAccessor($declaringClass, $name)) {
			return false;
		}

		$throwArgument = ParentAccessors::throwArgument($declaringClass, $name);
		if ($throwArgument === null) {
			// No $throw to read: it hands lookup() a hardcoded true.
			return true;
		}

		if ($call->isPartialFunctionApplication()) {
			return false; // @codeCoverageIgnore PHPStan gives its extensions and rules no placeholder call
		}

		$argument = null;
		$position = 0;
		foreach ($call->getArgs() as $arg) {
			if ($arg->unpack) {
				// A spread hides which position anything lands in, $throw included.
				return false;
			}

			if (self::isThrowArgument($arg, $position, $throwArgument)) {
				$argument = $arg;
			}

			$position++;
		}

		// Absent is the default, true for every accessor, also the one whose reflection does not report the parameter.
		return $argument === null || $scope->getType($argument->value)->isTrue()->yes();
	}

	private static function isThrowArgument(Arg $arg, int $position, int $throwArgument): bool
	{
		return $arg->name === null
			? $position === $throwArgument
			: $arg->name->toString() === self::THROW_PARAMETER;
	}

}
