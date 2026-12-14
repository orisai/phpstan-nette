<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use PHPStan\Reflection\ExtendedPropertyReflection;
use PHPStan\Rules\Properties\ReadWritePropertiesExtension;

/**
 * A template property the build answered for is initialised for PHPStan: every render assigns it, or
 * TemplatePropertyRule reports it at its renderer.
 */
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
