<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use LogicException;
use Nette\DI\Container;
use OriPhpstan\Trace\Support\RuntimeClasses;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;
use function count;
use function implode;
use function lcfirst;
use function preg_match;
use function sprintf;
use function str_replace;

/**
 * The one service of a type in a container, also where the container exports no types and getByType() finds none.
 */
final class ContainerServices
{

	/**
	 * @template T of object
	 * @param class-string<T> $type
	 * @return T
	 * @throws MissingContainerService
	 */
	public static function get(Container $container, string $type): object
	{
		try {
			$service = $container->getByType($type, false);
			if ($service === null) {
				$service = self::byFactoryMethod($container, $type);
			}
		} catch (MissingContainerService $e) {
			throw $e;
		} catch (Throwable $e) {
			throw new MissingContainerService(
				sprintf('getting the service %s threw: %s', $type, $e->getMessage()),
				false,
			);
		}

		if (!$service instanceof $type) {
			throw new LogicException(
				sprintf('The service of type %s is none.', $type),
			); // @codeCoverageIgnore PHP checks the return type of its factory method
		}

		return $service;
	}

	/**
	 * @param class-string $type
	 * @throws MissingContainerService
	 */
	private static function byFactoryMethod(Container $container, string $type): object
	{
		$reflection = new ReflectionClass($container);
		$exact = [];
		$others = [];
		foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			$returned = $method->getReturnType();
			if (
				preg_match('#^createService(.+)#', $method->getName(), $match) !== 1
				|| !$returned instanceof ReflectionNamedType
				|| $returned->isBuiltin()
			) {
				continue;
			}

			$name = lcfirst(str_replace('__', '.', $match[1]));
			if (!$container->hasService($name)) {
				continue;
			}

			if ($returned->getName() === $type) {
				$exact[] = $name;
			} elseif (RuntimeClasses::isA($returned->getName(), $type)) {
				$others[] = $name;
			}
		}

		$names = $exact === [] ? $others : $exact;
		if ($names === []) {
			throw new MissingContainerService(sprintf('it has no service of type %s', $type), true);
		}

		if (count($names) > 1) {
			throw new MissingContainerService(
				sprintf('none of its services of type %s is autowired: %s', $type, implode(', ', $names)),
				false,
			);
		}

		return $container->getService($names[0]);
	}

}
