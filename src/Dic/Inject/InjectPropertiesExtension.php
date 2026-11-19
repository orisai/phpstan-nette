<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

// The inject properties nette/di fills after the constructor are initialised, and written, from outside the class.
final class InjectPropertiesExtension implements ReadWritePropertiesExtension
{

	public function isAlwaysRead(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return false;
	}

	public function isAlwaysWritten(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return InjectMembers::isProperty($property, $propertyName);
	}

	public function isInitialized(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return InjectMembers::isProperty($property, $propertyName);
	}

}
