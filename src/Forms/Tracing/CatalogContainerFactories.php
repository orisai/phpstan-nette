<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Catalog\ComponentClassName;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ContainerFactories;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ContainerFactory;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use ReflectionNamedType;
use function count;
use function strncmp;
use function strtolower;

/**
 * The factories of form containers the Forms catalog declares, for a body the trace does not follow: a vendor method
 * whose only `@form-adds` names a class (the child named by that parameter), a replicator factory of the catalog
 * (`addDynamic()`, an extension method of Kdyby's replicator: its container under the first argument), and a method a
 * container does not declare natively whose `@method` returns one component class from an `add*()` name, which adds
 * it under its first argument as the walk's naming convention takes it.
 */
final class CatalogContainerFactories implements ContainerFactories
{

	private ControlAnnotationValueTypeReader $catalog;

	public function __construct(ControlAnnotationValueTypeReader $catalog)
	{
		$this->catalog = $catalog;
	}

	public function factoryOf(
		ClassReflection $receiver,
		string $methodName,
		?ReflectionMethod $target
	): ?ContainerFactory
	{
		if (!$receiver->is(Container::class)) {
			return null;
		}

		if ($target !== null && $receiver->hasNativeMethod($methodName)) {
			$specs = $this->catalog->addsSpecsForMethod($receiver->getNativeMethod($methodName));
			$class = count($specs) === 1 ? $specs[0]->getControlClass() : null;
			if (
				$class !== null
				&& ComponentClassName::isComponent($class)
				&& $this->catalog->getReflectionProvider()->hasClass($class)
			) {
				return new ContainerFactory(
					$this->catalog->getReflectionProvider()->getClass($class)->getName(),
					$specs[0]->getParameterIndex(),
				);
			}
		}

		$declared = $target !== null && $receiver->hasNativeMethod($methodName)
			? $this->catalog->replicatorMetaForMethod($receiver->getNativeMethod($methodName))
			: null;
		if ($declared !== null && $this->concrete($declared->getContainerClass())) {
			return new ContainerFactory(
				$this->catalog->getReflectionProvider()->getClass((string) $declared->getContainerClass())->getName(),
				0,
			);
		}

		$replicator = $this->catalog->replicatorMetaForAddMethod($methodName);
		$class = $replicator === null ? null : $replicator->getContainerClass();
		if ($class !== null && $this->catalog->getReflectionProvider()->hasClass($class)) {
			return new ContainerFactory($this->declaredSubclass($target, $class), 0);
		}

		if (
			$target !== null
			|| strncmp(strtolower($methodName), 'add', 3) !== 0
			|| !$receiver->hasMethod($methodName)
		) {
			return null;
		}

		$class = ComponentClassName::of(
			$receiver->getMethod($methodName, new OutOfClassScope())->getVariants()[0]->getReturnType(),
		);

		return $class === null || !$this->catalog->getReflectionProvider()->hasClass($class)
			? null
			: new ContainerFactory($this->catalog->getReflectionProvider()->getClass($class)->getName(), 0);
	}

	private function concrete(?string $class): bool
	{
		$reflectionProvider = $this->catalog->getReflectionProvider();
		if ($class === null || !$reflectionProvider->hasClass($class)) {
			return false;
		}

		$reflection = $reflectionProvider->getClass($class);

		return !$reflection->isInterface() && !$reflection->isAbstract() && $reflection->is(Container::class);
	}

	// An override of the factory declaring a subclass of the catalog's container it returns (a test double's
	// `addDynamic(): CustomReplicatorContainer`) creates that subclass.

	/**
	 * @return class-string
	 */
	private function declaredSubclass(?ReflectionMethod $target, string $class): string
	{
		$reflectionProvider = $this->catalog->getReflectionProvider();
		$catalogClass = $reflectionProvider->getClass($class)->getName();
		$returned = $target === null ? null : $target->getReturnType();
		if (
			!$returned instanceof ReflectionNamedType
			|| $returned->isBuiltin()
			|| !$reflectionProvider->hasClass($returned->getName())
		) {
			return $catalogClass;
		}

		$declared = $reflectionProvider->getClass($returned->getName());

		return !$declared->isInterface() && !$declared->isAbstract() && $declared->is($catalogClass)
			? $declared->getName()
			: $catalogClass;
	}

}
