<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\BetterReflection\Reflection\Adapter\ReflectionClass;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionEnum;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use function strlen;
use function strncasecmp;

/**
 * The methods of a class by their names, inherited ones included.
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

}
