<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Type;

use Nette\ComponentModel\IComponent;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ErrorType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;

/**
 * The type of a read of a child by a name that is not a constant: the component model's declared type, or the answer of
 * a carrier answering an offset of its own (a replicator's row).
 */
final class DynamicChildRead
{

	public static function type(Type $receiverType, Type $nameType, string $method, bool $throws, Scope $scope): ?Type
	{
		if ($nameType->getConstantScalarValues() !== [] || !$receiverType->hasMethod($method)->yes()) {
			return null;
		}

		$component = new ObjectType(IComponent::class);
		$declared = TypeUtils::resolveLateResolvableTypes(
			$receiverType->getMethod($method, $scope)->getVariants()[0]->getReturnType(),
		);
		if (!TypeCombinator::removeNull($declared)->isSuperTypeOf($component)->yes()) {
			return null;
		}

		$row = $receiverType->getOffsetValueType($nameType);
		$type = !$row instanceof ErrorType && !$row instanceof NeverType && $component->isSuperTypeOf($row)->yes()
			? $row
			: $component;

		return $throws ? $type : TypeCombinator::addNull($type);
	}

}
