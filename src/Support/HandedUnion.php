<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;

/**
 * The union of types a value may have, a value known by its class alone staying one beside a HandedType of the class.
 */
final class HandedUnion
{

	/**
	 * @param list<Type> $types
	 */
	public static function of(array $types): Type
	{
		$handed = self::handedIn($types);
		if ($handed !== null) {
			foreach ($types as $at => $type) {
				$types[$at] = TypeTraverser::map(
					$type,
					static function (Type $type, callable $traverse) use ($handed): Type {
						if ($type instanceof HandedType) {
							return $type;
						}

						return $type instanceof ObjectType ? $handed->unknown($type) : $traverse($type);
					},
				);
			}
		}

		return TypeCombinator::union(...$types);
	}

	/**
	 * @param list<Type> $types
	 */
	public static function holdsHanded(array $types): bool
	{
		return self::handedIn($types) !== null;
	}

	/**
	 * @param list<Type> $types
	 */
	private static function handedIn(array $types): ?HandedType
	{
		$handed = null;
		foreach ($types as $type) {
			TypeTraverser::map($type, static function (Type $type, callable $traverse) use (&$handed): Type {
				if ($type instanceof HandedType) {
					$handed = $type;
				}

				return $handed === null ? $traverse($type) : $type;
			});
		}

		return $handed;
	}

}
