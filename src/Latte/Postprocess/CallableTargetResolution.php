<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use Closure;
use Latte\Runtime\FilterInfo;
use Latte\Runtime\Template;
use LogicException;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use function function_exists;
use function get_class;
use function is_array;
use function is_object;
use function is_string;
use function method_exists;
use function strpos;
use function substr;

/**
 * Resolves a filter or function callable to the `Class::method` or function it names.
 */
trait CallableTargetResolution
{

	/**
	 * @param callable(mixed...): mixed $callable
	 * @return array{string, string}|null
	 */
	private function resolveStaticTarget(callable $callable): ?array
	{
		if (is_array($callable) && is_string($callable[0])) {
			return [$callable[0], $callable[1]];
		}

		if (is_string($callable)) {
			return strpos($callable, '::') !== false
				? $this->splitStaticCallable($callable)
				: ['', $callable];
		}

		return null;
	}

	/**
	 * Resolves a stock entry: a `Class::method` array (Latte 2), a `[$filters, 'method']` array (Latte 3.0) or a
	 * first-class callable of a method or function (Latte 3.1).
	 *
	 * @param callable(mixed...): mixed $callable
	 * @return array{string, string, bool}|null class (empty for a function), method or function, whether
	 *     `Class::method()` is a valid dispatch
	 */
	private function resolveDefaultTarget(callable $callable): ?array
	{
		$static = $this->resolveStaticTarget($callable);
		if ($static !== null) {
			return [$static[0], $static[1], true];
		}

		if (is_array($callable) && is_object($callable[0])) {
			return $this->methodTarget(get_class($callable[0]), $callable[1]);
		}

		if ($callable instanceof Closure) {
			$function = new ReflectionFunction($callable);
			$scope = $function->getClosureScopeClass();
			$name = $function->getName();
			if (strpos($name, '{closure') !== false) {
				return null;
			}

			if ($scope !== null && method_exists($scope->getName(), $name)) {
				return $this->methodTarget($scope->getName(), $name);
			}

			if ($scope === null && function_exists($name)) {
				return ['', $name, true];
			}
		}

		return null;
	}

	/**
	 * @return array{string, string, bool}
	 */
	private function methodTarget(string $class, string $method): array
	{
		return [$class, $method, (new ReflectionMethod($class, $method))->isStatic()];
	}

	/**
	 * @return array{string, string}
	 */
	private function splitStaticCallable(string $callable): array
	{
		$pos = strpos($callable, '::');
		if ($pos === false) {
			// @codeCoverageIgnoreStart the caller found the '::'
			throw new LogicException("Expected '::' in static callable string '$callable'.");
			// @codeCoverageIgnoreEnd
		}

		return [(string) substr($callable, 0, $pos), (string) substr($callable, $pos + 2)];
	}

	private function isContentAware(string $class, string $method): bool
	{
		return $this->firstParameterTypeIs($class, $method, FilterInfo::class);
	}

	/**
	 * Whether Latte 3's FunctionExecutor hands the template to the function: its first parameter type is exactly
	 * `Latte\Runtime\Template`, not nullable.
	 */
	private function isTemplateAware(string $class, string $method): bool
	{
		$parameters = $this->parametersOf($class, $method);
		$type = $parameters !== [] ? $parameters[0]->getType() : null;

		return $type instanceof ReflectionNamedType
			&& !$type->allowsNull()
			&& $type->getName() === Template::class;
	}

	/**
	 * @param callable(mixed...): mixed $callable
	 * @param bool $extensionHarvest whether the callable comes from a Latte 3 extension, which also hands out
	 *     instance-bound callables
	 * @return array{string, string, bool}|null
	 */
	private function resolveHarvestedTarget(callable $callable, bool $extensionHarvest): ?array
	{
		if ($extensionHarvest) {
			return $this->resolveDefaultTarget($callable);
		}

		$static = $this->resolveStaticTarget($callable);

		return $static !== null ? [$static[0], $static[1], true] : null;
	}

	/**
	 * @return list<ReflectionParameter>
	 */
	private function parametersOf(string $class, string $method): array
	{
		return $class === ''
			? (new ReflectionFunction($method))->getParameters()
			: (new ReflectionMethod($class, $method))->getParameters();
	}

	private function firstParameterTypeIs(string $class, string $method, string $typeName): bool
	{
		$parameters = $this->parametersOf($class, $method);

		if ($parameters === []) {
			return false;
		}

		$type = $parameters[0]->getType();

		return $type instanceof ReflectionNamedType && $type->getName() === $typeName;
	}

}
