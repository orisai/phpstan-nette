<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Target;

use Nette\Application\UI\ComponentReflection;
use Nette\Application\UI\ParameterConverter;
use ReflectionParameter;
use Throwable;
use function class_exists;

/**
 * The parameter typing and the lossless conversion of the installed nette/application, called on reflection
 * PHPStan gives.
 */
final class NetteLinkRuntime
{

	private function __construct()
	{
	}

	/**
	 * The type a link argument is converted to, as Nette names it.
	 *
	 * @return string|null null where the default value cannot be read
	 */
	public static function typeOf(ReflectionParameter $parameter): ?string
	{
		try {
			if (class_exists(ParameterConverter::class)) {
				return ParameterConverter::getType($parameter);
			}

			return self::legacyTypeName(ComponentReflection::getParameterType($parameter));
		} catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * Whether Nette converts the value to the type losslessly; a class name other than a backed enum only by instanceof.
	 *
	 * @param mixed $value
	 */
	public static function converts($value, string $type): bool
	{
		if (class_exists(ParameterConverter::class)) {
			return ParameterConverter::convertType($value, $type);
		}

		return ComponentReflection::convertType($value, $type);
	}

	/**
	 * Nette 3.1 names a type of a default value by gettype(); the conversion treats those names as the scalars.
	 */
	private static function legacyTypeName(string $type): string
	{
		switch ($type) {
			case 'integer':
				return 'int';
			case 'double':
				return 'float';
			case 'boolean':
				return 'bool';
			default:
				return $type;
		}
	}

}
