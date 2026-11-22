<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Component\Type\ComponentTypeNarrowing;
use OriPhpstan\Nette\Forms\Type\FormReplicatorType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

final class FormComponentTypeNarrowing implements ComponentTypeNarrowing
{

	private bool $enabled;

	public function __construct(bool $enabled)
	{
		$this->enabled = $enabled;
	}

	public function narrowedTo(Type $type, string $class): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		if ($type instanceof FormReplicatorType) {
			return $type->withClass($class);
		}

		if ($type instanceof FormShapeType) {
			return new FormShapeType($class, $type->getFormShape(), $type->isValidated());
		}

		return null;
	}

	public function answersChildrenOf(Type $containerType): bool
	{
		return $this->enabled && (new ObjectType(NetteContainer::class))->isSuperTypeOf($containerType)->yes();
	}

}
