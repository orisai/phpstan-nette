<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use Nette\Application\Attributes\Parameter;
use Nette\Application\Attributes\Persistent;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use ReflectionProperty;
use function in_array;
use function preg_match;
use function strncmp;
use function ucfirst;

/**
 * What nette/application reads of a presenter or a component a link targets: its action, render and signal methods
 * and the parameters it declares.
 */
final class LinkTargets
{

	private const PERSISTENT_ANNOTATION = '#[\s*]@persistent(?:\(\s*([^)]*)\s*\)|\s|$)#';

	/**
	 * The action method of the action, else its render method, as nette/application picks the method a link converts
	 * the arguments for.
	 *
	 * @return LinkMethod|false|null null where the presenter has neither, false where its method names are its own
	 */
	public function actionMethod(ClassReflection $presenter, string $action)
	{
		if ($this->overridesNaming($presenter, ['formatActionMethod', 'formatRenderMethod'])) {
			return false;
		}

		return $this->callable($presenter, 'action' . ucfirst($action))
			?? $this->callable($presenter, 'render' . ucfirst($action));
	}

	/**
	 * @return LinkMethod|false|null null where the component has no handler, false where its method names are its own
	 */
	public function signalMethod(ClassReflection $component, string $signal)
	{
		if ($this->overridesNaming($component, ['formatSignalMethod'])) {
			return false;
		}

		return $this->callable($component, 'handle' . $signal);
	}

	/**
	 * The names of the persistent parameters and of the #[Parameter] properties.
	 *
	 * @return array{list<string>, list<string>} persistent, other parameters
	 */
	public function declaredParameters(ClassReflection $class): array
	{
		$persistent = [];
		$parameters = [];
		foreach ($class->getNativeReflection()->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
			if ($property->isStatic()) {
				continue;
			}

			if (
				preg_match(self::PERSISTENT_ANNOTATION, (string) $property->getDocComment()) === 1
				|| $property->getAttributes(Persistent::class) !== []
			) {
				$persistent[] = $property->getName();
			} elseif ($property->getAttributes(Parameter::class) !== []) {
				$parameters[] = $property->getName();
			}
		}

		return [$persistent, $parameters];
	}

	/**
	 * @param list<string> $methods
	 */
	private function overridesNaming(ClassReflection $class, array $methods): bool
	{
		$native = $class->getNativeReflection();
		foreach ($methods as $method) {
			if (
				$native->hasMethod($method)
				&& strncmp($native->getMethod($method)->getDeclaringClass()->getName(), 'Nette\\', 6) !== 0
			) {
				return true;
			}
		}

		return false;
	}

	private function callable(ClassReflection $class, string $name): ?LinkMethod
	{
		$native = $class->getNativeReflection();
		if (!$native->isInstantiable() || !$native->hasMethod($name)) {
			return null;
		}

		$method = $native->getMethod($name);
		if (!$method->isPublic() || $method->isAbstract() || $method->isStatic()) {
			return null;
		}

		return new LinkMethod($method->getDeclaringClass()->getName(), $method->getName(), self::parameters($method));
	}

	/**
	 * @return list<LinkParameter>
	 */
	private static function parameters(ReflectionMethod $method): array
	{
		$parameters = [];
		foreach ($method->getParameters() as $parameter) {
			$type = NetteLinkRuntime::typeOf($parameter);
			$parameters[] = new LinkParameter(
				$parameter->getName(),
				$type,
				!$parameter->isDefaultValueAvailable()
					&& !$parameter->allowsNull()
					&& !in_array($type, ['scalar', 'array', 'iterable'], true),
			);
		}

		return $parameters;
	}

}
