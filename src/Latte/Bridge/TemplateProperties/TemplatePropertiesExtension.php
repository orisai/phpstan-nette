<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

// A template property every render assigns is initialised; one TemplatePropertyRule reports at its renderer is handled
// there, so PHPStan's own property.uninitialized does not repeat it.
final class TemplatePropertiesExtension implements ReadWritePropertiesExtension
{

	private TemplatePropertyStore $store;

	public function __construct(TemplatePropertyStore $store)
	{
		$this->store = $store;
	}

	public function isAlwaysRead(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return false;
	}

	public function isAlwaysWritten(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return false;
	}

	public function isInitialized(ExtendedPropertyReflection $property, string $propertyName): bool
	{
		return $this->store->isEnabled()
			&& $this->store->stateOf($property->getDeclaringClass()->getName(), $propertyName) !== null;
	}

}
