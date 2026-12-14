<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use Nette\ComponentModel\IComponent;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;

/**
 * Whether a class can be a registered component (an `IComponent`), and the single component class a type names.
 */
final class ComponentClassName
{

	private function __construct()
	{
	}

	/**
	 * @return string|null null when the type names more than one class or a class that is not a component
	 */
	public static function of(Type $type): ?string
	{
		$classes = $type->getObjectClassNames();

		return count($classes) === 1 && self::isComponent($classes[0]) ? $classes[0] : null;
	}

	public static function isComponent(string $className): bool
	{
		return (new ObjectType(IComponent::class))->isSuperTypeOf(new ObjectType($className))->yes();
	}

}
