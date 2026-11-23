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

// A read of a child by a name that is not a constant is the component model's declared type, never the union of the
// children the analysis knows: shapes are treated as closed, while at runtime another package may have added the child
// read, of any type (design ruling of 2026-11-23). A carrier answering an offset of its own, a replicator's row, keeps
// its answer.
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
