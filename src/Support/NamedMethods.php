<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\BetterReflection\Reflection\Adapter\ReflectionClass;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionEnum;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use PHPStan\BetterReflection\Util\FileHelper;
use function strlen;
use function strncasecmp;

/**
 * Some of the methods of a class, the others not wrapped by a reflection of their own.
 */
final class NamedMethods
{

	private function __construct()
	{
	}

	/**
	 * The methods whose name starts with the prefix in any case, in the order getMethods() lists them.
	 *
	 * @param ReflectionClass|ReflectionEnum $class
	 * @return list<ReflectionMethod>
	 */
	public static function startingWith($class, string $prefix): array
	{
		$length = strlen($prefix);
		$methods = [];
		foreach ($class->getBetterReflection()->getMethods() as $name => $method) {
			if (strncasecmp($name, $prefix, $length) === 0) {
				$methods[] = new ReflectionMethod($method);
			}
		}

		return $methods;
	}

	/**
	 * The methods the class declares itself or takes from its traits, in the order getMethods() lists them.
	 *
	 * @param ReflectionClass|ReflectionEnum $class
	 * @return list<ReflectionMethod>
	 */
	public static function declaredBy($class): array
	{
		$declaring = $class->getName();
		$methods = [];
		foreach ($class->getBetterReflection()->getMethods() as $method) {
			if ($method->getImplementingClass()->getName() === $declaring) {
				$methods[] = new ReflectionMethod($method);
			}
		}

		return $methods;
	}

	/**
	 * The methods written in the accepted files, each file asked about once, in the order getMethods() lists them.
	 *
	 * @param ReflectionClass|ReflectionEnum $class
	 * @param callable(string): bool $accepts
	 * @return list<ReflectionMethod>
	 */
	public static function writtenIn($class, callable $accepts): array
	{
		$accepted = [];
		$methods = [];
		foreach ($class->getBetterReflection()->getMethods() as $method) {
			$file = $method->getFileName();
			if ($file !== null && ($accepted[$file] ??= $accepts(FileHelper::normalizeSystemPath($file)))) {
				$methods[] = new ReflectionMethod($method);
			}
		}

		return $methods;
	}

}
