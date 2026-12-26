<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * The classes a type names, judged as one of the given classes or none.
 */
final class Subtypes
{

	/** @var list<ObjectType> */
	private array $supertypes = [];

	/** @var array<string, bool> */
	private array $known = [];

	/**
	 * @param class-string ...$supertypes
	 */
	public function __construct(string ...$supertypes)
	{
		foreach ($supertypes as $supertype) {
			$this->supertypes[] = new ObjectType($supertype);
		}
	}

	/**
	 * Whether the type names a class that is one of the classes, as every type of their objects only does; a nullable
	 * type names none.
	 */
	public function areNamedBy(Type $type): bool
	{
		foreach ($type->getObjectClassNames() as $class) {
			if ($this->known[$class] ??= $this->isSubtype($class)) {
				return true;
			}
		}

		return false;
	}

	private function isSubtype(string $class): bool
	{
		$type = new ObjectType($class);
		foreach ($this->supertypes as $supertype) {
			if ($supertype->isSuperTypeOf($type)->yes()) {
				return true;
			}
		}

		return false;
	}

}
