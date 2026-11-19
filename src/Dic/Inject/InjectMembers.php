<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use Nette\DI\Attributes\Inject;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedPropertyReflection;
use function preg_match;
use function strncmp;
use function trim;

// The members nette/di's InjectExtension sets on a service created with inject enabled
// (InjectExtension::getInjectMethods() and getInjectProperties(), nette/di 3.1 and 3.2): every public method whose name
// starts with `inject`, and every public property marked #[Inject] or `@inject` that is neither static nor read-only.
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
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			if (
				$method->isPublic()
				&& !$method->isStatic()
				&& !$method->isAbstract()
				&& strncmp($method->getName(), 'inject', 6) === 0
			) {
				$methods[] = $method->getName();
			}
		}

		return $methods;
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
