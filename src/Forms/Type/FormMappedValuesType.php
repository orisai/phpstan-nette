<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;

// The object a form's values are mapped into (getValues(Dto::class), setMappedType()), with the shape of the form it was
// read from: a property whose control may be missing from the values may be left uninitialized (FormValueReadRule).
final class FormMappedValuesType extends ObjectType
{

	private FormShape $shape;

	public function __construct(string $className, FormShape $shape)
	{
		$this->shape = $shape;
		parent::__construct($className);
	}

	public function getFormShape(): FormShape
	{
		return $this->shape;
	}

	public function equals(Type $type): bool
	{
		return $type instanceof self
			&& parent::equals($type)
			&& $this->shape->describe(VerbosityLevel::precise(), true) === $type->shape->describe(
				VerbosityLevel::precise(),
				true,
			);
	}

}
