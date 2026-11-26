<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

// The inject properties nette/di fills after the constructor are initialised, and written, from outside the class, unless
// the compiled containers create objects of the class and none of them gets the property (ContainerInjections).
final class InjectPropertiesExtension implements ReadWritePropertiesExtension
{

	private ContainerInjections $injections;

	public function __construct(ContainerInjections $injections)
	{
		$this->injections = $injections;
	}

	public function isAlwaysRead(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return false;
	}

	public function isAlwaysWritten(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return $this->isInjected($property, $propertyName);
	}

	public function isInitialized(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return $this->isInjected($property, $propertyName);
	}

	private function isInjected(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return InjectMembers::isProperty($property, $propertyName)
			&& (
				!$this->injections->isActive()
				|| $this->injections->answerFor($property->getDeclaringClass()->getName())->isInjected(
					'$' . $propertyName,
				)
			);
	}

}
