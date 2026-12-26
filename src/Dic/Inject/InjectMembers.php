<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use Nette\DI\Attributes\Inject;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedPropertyReflection;
use function preg_match;
use function strncmp;
use function trim;

/**
 * The members nette/di's InjectExtension sets on a service created with inject enabled: every public method whose name
 * starts with `inject`, and every public non-static, non-read-only property marked #[Inject] or `@inject`.
 */
final class InjectMembers
{

	private function __construct()
	{
	}

	/**
	 * @return list<string>
	 */
	public static function methods(ClassReflection $class): array
	{
		$methods = [];
		foreach ($class->getNativeReflection()->getBetterReflection()->getMethods() as $name => $method) {
			if (strncmp($name, 'inject', 6) === 0 && self::isMethod(new ReflectionMethod($method))) {
				$methods[] = $method->getName();
			}
		}

		return $methods;
	}

	public static function isMethod(ReflectionMethod $method): bool
	{
		return $method->isPublic()
			&& !$method->isStatic()
			&& !$method->isAbstract()
			&& strncmp($method->getName(), 'inject', 6) === 0;
	}

	public static function has(ClassReflection $class): bool
	{
		if (self::methods($class) !== []) {
			return true;
		}

		foreach ($class->getNativeReflection()->getProperties() as $property) {
			if (!$property->isPublic() || $property->isStatic()) {
				continue;
			}

			$name = $property->getName();
			if ($class->hasNativeProperty($name) && self::isProperty($class->getNativeProperty($name), $name)) {
				return true;
			}
		}

		return false;
	}

	public static function isProperty(ExtendedPropertyReflection $property, string $name): bool
	{
		if (!$property->isPublic() || $property->isStatic()) {
			return false;
		}

		$native = $property->getDeclaringClass()->getNativeReflection();
		if ($native->hasProperty($name) && $native->getProperty($name)->isReadOnly()) {
			return false;
		}

		foreach ($property->getAttributes() as $attribute) {
			if ($attribute->getName() === Inject::class) {
				return true;
			}
		}

		$doc = $property->getDocComment();

		return $doc !== null && preg_match('#[\s*]@inject(?=\s|$)#', trim($doc, '/*')) === 1;
	}

}
