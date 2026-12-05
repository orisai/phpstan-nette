<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Type;

use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function count;

// A block parameter Latte binds from arguments unpacking an array: the value at its position, else at its name, when
// every array the arguments' type proves certainly has one of them. Anything less is left open - a key that might be
// missing may leave the parameter's default, and IncludeContractChecker reports what is missing, certainly or
// possibly.
final class BlockArgumentReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{

	public function getClass(): string
	{
		return Helpers::class;
	}

	public function isStaticMethodSupported(MethodReflection $methodReflection): bool
	{
		return $methodReflection->getName() === 'blockArgument';
	}

	public function getTypeFromStaticMethodCall(
		MethodReflection $methodReflection,
		StaticCall $methodCall,
		Scope $scope
	): ?Type
	{
		$args = $methodCall->getArgs();
		if (count($args) !== 3) {
			return null;
		}

		$argsType = $scope->getType($args[0]->value);
		$positions = $scope->getType($args[1]->value)->getConstantScalarValues();
		$names = $scope->getType($args[2]->value)->getConstantStrings();
		if (count($positions) !== 1 || count($names) !== 1) {
			return null;
		}

		$arrays = $argsType->getConstantArrays();
		if ($arrays === []) {
			return new MixedType();
		}

		$position = $positions[0] !== null ? new ConstantIntegerType((int) $positions[0]) : null;
		$name = new ConstantStringType($names[0]->getValue());
		$types = [];
		foreach ($arrays as $array) {
			$hasPosition = $position !== null ? $array->hasOffsetValueType($position) : TrinaryLogic::createNo();
			if ($hasPosition->yes() && $position !== null) {
				$types[] = $array->getOffsetValueType($position);
			} elseif ($hasPosition->no() && $array->hasOffsetValueType($name)->yes()) {
				$types[] = $array->getOffsetValueType($name);
			} else {
				return new MixedType();
			}
		}

		return TypeCombinator::union(...$types);
	}

}
