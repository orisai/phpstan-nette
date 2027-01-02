<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Nette\Support\TypeTags;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use ReflectionProperty;

final class PropertyTypeResolver
{

	private function __construct()
	{
	}

	/**
	 * @param class-string $class
	 * @return array<string, string> property name => type of every public property of the class
	 * @throws ReflectionException
	 */
	public static function resolveAllPublic(string $class): array
	{
		$types = [];
		$reflection = new ReflectionClass($class);
		foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
			$types[$property->getName()] = self::resolve($property, $reflection);
		}

		return $types;
	}

	/**
	 * @param ReflectionClass<object>|null $leaf the class the property is read on, whose extends tags bind the declaring class's template parameters
	 */
	public static function resolve(ReflectionProperty $property, ?ReflectionClass $leaf = null): string
	{
		$doc = $property->getDocComment();
		$documented = null;
		if ($doc !== false) {
			foreach (TypeTags::grouped(
				$doc,
				TypeTags::Var,
				'\s+(.+?)(?:\s+\$\w+.*)?\s*(?:\*/)?\s*$',
				'm',
			) as $matches) {
				$documented = $matches[0][1] ?? $documented;
			}
		}

		if ($documented !== null) {
			return PhpDocTypeQualifier::qualify($documented, ClassNameScope::forProperty($property, $leaf));
		}

		$type = $property->getType();
		if ($type instanceof ReflectionNamedType) {
			$name = $type->getName();

			return $type->allowsNull() && $name !== 'null' ? $name . '|null' : $name;
		}

		return 'mixed';
	}

}
