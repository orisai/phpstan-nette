<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use PHPStan\BetterReflection\Reflection\Adapter\ReflectionClass;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionEnum;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use PHPStan\BetterReflection\Util\FileHelper;

/**
 * The methods of a class by the files they are written in.
 */
final class WrittenMethods
{

	private function __construct()
	{
	}

	/**
	 * The methods written in the accepted files, each file asked about once, in the order getMethods() lists them.
	 *
	 * @param ReflectionClass|ReflectionEnum $class
	 * @param callable(string): bool $accepts
	 * @return list<ReflectionMethod>
	 */
	public static function in($class, callable $accepts): array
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
