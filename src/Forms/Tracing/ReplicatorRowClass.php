<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Kdyby\Replicator\Container as KdybyReplicatorContainer;
use Nette\Forms\Container;
use Nette\Forms\Form;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use function array_key_exists;
use function array_key_first;
use function count;

/**
 * The class of a replicator's rows as the code states it: the row factory's parameter, the `callable(X)` type of the
 * parameter the factory is passed to, the replicator's `createContainer()` or its `$containerClass`.
 */
final class ReplicatorRowClass
{

	/** The key of a replicator's record holding the class last written to its `$containerClass`. */
	public const WRITTEN = "\0containerClass";

	/**
	 * The class the replicator creates its rows of (forms.md, the row class); null where the replicator declares no
	 * `createContainer()` or it declares more than one class.
	 */
	public static function ofReplicator(
		ReflectionProvider $reflectionProvider,
		string $replicatorClass,
		?FieldRecord $record
	): ?string
	{
		if (!$reflectionProvider->hasClass($replicatorClass)) {
			return null;
		}

		$replicator = $reflectionProvider->getClass($replicatorClass);
		if (!$replicator->hasNativeMethod('createContainer')) {
			return null;
		}

		$createContainer = $replicator->getNativeMethod('createContainer');
		if ($createContainer->getDeclaringClass()->getName() !== KdybyReplicatorContainer::class) {
			return self::single(
				$reflectionProvider,
				$createContainer->getVariants()[0]->getReturnType()->getObjectClassNames(),
			);
		}

		$calls = $record === null ? [] : $record->getCalls();
		$written = array_key_exists(self::WRITTEN, $calls)
			? self::rowClass($reflectionProvider, $calls[self::WRITTEN])
			: null;
		$declared = $replicator->getNativeProperty('containerClass')->getReadableType();

		return $written
			?? self::single($reflectionProvider, $declared->getClassStringObjectType()->getObjectClassNames())
			?? Container::class;
	}

	/**
	 * The class a `callable(X)` type of the method's parameter at the position hands its callable.
	 */
	public static function ofCallableParameter(
		ReflectionProvider $reflectionProvider,
		ExtendedMethodReflection $method,
		int $position
	): ?string
	{
		$parameter = $method->getVariants()[0]->getParameters()[$position] ?? null;
		if ($parameter === null) {
			return null;
		}

		$type = TypeCombinator::removeNull($parameter->getType());
		if (!$type->isCallable()->yes()) {
			return null;
		}

		$classes = [];
		foreach ($type->getCallableParametersAcceptors(new OutOfClassScope()) as $acceptor) {
			$first = $acceptor->getParameters()[0] ?? null;
			$class = $first === null
				? null
				: self::single($reflectionProvider, $first->getType()->getObjectClassNames());
			if ($class === null) {
				return null;
			}

			$classes[$class] = true;
		}

		return count($classes) === 1 ? array_key_first($classes) : null;
	}

	/**
	 * The narrowest of the classes each statement gives, the first where two are unrelated.
	 *
	 * @param list<string|null> $classes
	 */
	public static function narrowest(ReflectionProvider $reflectionProvider, array $classes): ?string
	{
		$narrowest = null;
		foreach ($classes as $class) {
			if ($class === null) {
				continue;
			}

			if ($narrowest === null || $reflectionProvider->getClass($class)->is($narrowest)) {
				$narrowest = $class;
			}
		}

		return $narrowest;
	}

	/**
	 * The class name when it is a container a row can be: a known class, no form, no interface.
	 */
	public static function rowClass(ReflectionProvider $reflectionProvider, ?string $class): ?string
	{
		if ($class === null || !$reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $reflectionProvider->getClass($class);

		return $reflection->is(Container::class) && !$reflection->is(Form::class) && !$reflection->isInterface()
			? $reflection->getName()
			: null;
	}

	/**
	 * @param list<string> $classes
	 */
	private static function single(ReflectionProvider $reflectionProvider, array $classes): ?string
	{
		return count($classes) === 1 ? self::rowClass($reflectionProvider, $classes[0]) : null;
	}

}
